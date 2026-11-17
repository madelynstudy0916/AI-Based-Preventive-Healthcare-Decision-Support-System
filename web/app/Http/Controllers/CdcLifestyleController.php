<?php

namespace App\Http\Controllers;

use App\Models\PredictionResult;
use App\Services\AssessmentNotificationService;
use App\Services\CdcLifestyleAssessment;
use App\Services\CdcLifestylePredictionService;
use App\Services\EmailDeliveryService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class CdcLifestyleController extends Controller
{
    public function create(Request $request, CdcLifestyleAssessment $assessment): View
    {
        $draft = $request->session()->get('cdc_lifestyle_assessment');

        return view('prediction-lifestyle', ['assessment' => $assessment,
            'answers' => is_array($draft) && ($draft['owner_id'] ?? null) === $request->user()->id ? ($draft['inputs'] ?? []) : []]);
    }

    public function review(Request $request, CdcLifestyleAssessment $assessment, CdcLifestylePredictionService $service): View|Response
    {
        if ($request->input('diagnosed') === 'yes') {
            $request->session()->forget('cdc_lifestyle_assessment');

            return view('prediction-diagnosed');
        }
        $inputs = $assessment->validate($request->all());
        try {
            $encoded = $service->encode($inputs);
        } catch (RuntimeException $error) {
            return response()->view('prediction-lifestyle', ['assessment' => $assessment, 'answers' => $inputs, 'apiError' => $error->getMessage()], 503);
        }
        $draft = ['owner_id' => $request->user()->id, 'token' => (string) Str::uuid(), 'created_at' => now()->timestamp,
            'model_version' => CdcLifestyleAssessment::VERSION, 'schema_version' => CdcLifestyleAssessment::SCHEMA,
            'encoder_version' => $encoded['encoder_version'], 'encoder_signature' => $encoded['encoder_signature'],
            'encoding_hash' => $encoded['encoding_hash'], 'inputs' => $encoded['answers'], 'features' => $encoded['features'],
            'bmi' => $encoded['bmi'], 'warnings' => $encoded['warnings'] ?? []];
        $request->session()->put('cdc_lifestyle_assessment', $draft);

        return view('prediction-lifestyle-review', ['draft' => $draft, 'summary' => $assessment->summary($draft['inputs'], $draft['features'], $draft['bmi'])]);
    }

    public function reviewDraft(Request $request, CdcLifestyleAssessment $assessment): View|RedirectResponse
    {
        $draft = $request->session()->get('cdc_lifestyle_assessment');
        if (! $this->validDraft($request, $draft)) {
            return redirect()->route('prediction.create')->with('status', 'Complete and review the current questionnaire again; its draft is missing, expired or from a different version.');
        }

        return view('prediction-lifestyle-review', ['draft' => $draft, 'summary' => $assessment->summary($draft['inputs'], $draft['features'], $draft['bmi'])]);
    }

    public function store(Request $request, CdcLifestyleAssessment $assessment, CdcLifestylePredictionService $service,
        AssessmentNotificationService $notifications, EmailDeliveryService $emailDelivery): RedirectResponse|Response
    {
        $validated = $request->validate(['assessment_token' => ['required', 'uuid'], 'confirmed' => ['accepted']]);
        $user = $request->user();
        $draft = $request->session()->get('cdc_lifestyle_assessment');
        try {
            if (! Schema::hasColumns('prediction_results', ['dataset_name', 'dataset_identifier', 'artifact_id', 'model_score', 'classification_threshold', 'input_snapshot', 'feature_snapshot', 'explanation', 'assessment_token'])
                || ! Schema::hasColumn('health_records', 'assessment_type')) {
                return $this->failure($request, $draft, $assessment, 'Saving is temporarily unavailable. Ask the administrator to check assessment storage. Your answers are retained; no assessment was saved.');
            }
            $existing = $user->predictionResults()->where('assessment_token', $validated['assessment_token'])->first();
        } catch (QueryException) {
            return $this->failure($request, $draft, $assessment, 'Assessment storage is unavailable. Your answers are retained; no assessment was saved.');
        }
        if ($existing) {
            return redirect()->route('prediction.show', $existing->id);
        }
        if (! $this->validDraft($request, $draft) || ! hash_equals($draft['token'], $validated['assessment_token'])) {
            return redirect()->route('prediction.create')->with('status', 'Please complete and review the current questionnaire before generating an assessment.');
        }
        $assessment->validate($draft['inputs']);
        try {
            $result = $service->predict($draft);
        } catch (RuntimeException $error) {
            return $this->failure($request, $draft, $assessment, $error->getMessage());
        }
        try {
            $prediction = DB::transaction(function () use ($user, $draft, $result) {
                $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $existing = $user->predictionResults()->where('assessment_token', $draft['token'])->first();
                if ($existing) {
                    return $existing;
                }
                $timestamp = now();
                $record = $user->healthRecords()->create(['assessment_type' => 'cdc', 'assessment_date' => $timestamp,
                    'measured_at' => $timestamp, 'health_information_submitted_at' => $timestamp,
                    'age' => $draft['inputs']['age_years'], 'bmi' => $draft['bmi']]);
                $provenance = ['schema_version' => $draft['schema_version'], 'encoder_version' => $draft['encoder_version'],
                    'encoder_signature' => $draft['encoder_signature'], 'encoding_hash' => $draft['encoding_hash'],
                    'recall_period' => 'Past month', 'calibration_status' => $result['calibration_status']];

                return $user->predictionResults()->create(['health_record_id' => $record->id, 'assessment_date' => $timestamp,
                    'model_name' => $result['model_family'], 'model_version' => $result['model_version'], 'dataset_name' => $result['dataset'],
                    'dataset_identifier' => $result['dataset_identifier'], 'artifact_id' => $result['artifact_id'],
                    'model_score' => sprintf('%.17g', $result['score']), 'classification_threshold' => sprintf('%.17g', $result['threshold']),
                    'probability_of_outcome_1' => $result['score'], 'predicted_outcome' => $result['predicted_outcome'],
                    'input_snapshot' => [...$draft['inputs'], '_provenance' => $provenance], 'feature_snapshot' => $draft['features'],
                    'explanation' => $result['explanation'], 'assessment_token' => $draft['token']]);
            });
        } catch (QueryException) {
            return $this->failure($request, $draft, $assessment, 'Assessment storage is unavailable. Your reviewed answers are retained; no assessment was saved.');
        }
        DB::afterCommit(function () use ($prediction, $notifications, $emailDelivery): void {
            $notifications->assessmentCompleted($prediction, false, $prediction->classification_threshold);
            $emailDelivery->assessmentReady($prediction);
        });
        $request->session()->forget('cdc_lifestyle_assessment');

        return redirect()->route('prediction.show', $prediction->id);
    }

    public function show(Request $request, int $predictionResult, CdcLifestyleAssessment $assessment): View
    {
        $user = $request->user();
        $owned = $user->predictionResults()->with('healthRecord')->whereHas('healthRecord', fn ($query) => $query->where('user_id', $user->id));
        $prediction = (clone $owned)->findOrFail($predictionResult);
        $recent = (clone $owned)->latest('assessment_date')->latest('id')->limit(6)->get();
        $provenance = $prediction->input_snapshot['_provenance'] ?? [];
        $previous = null;
        $compatible = collect();
        if (is_string($provenance['encoder_signature'] ?? null) && $prediction->artifact_id && $prediction->model_score !== null) {
            $compatible = (clone $owned)->where('model_name', CdcLifestyleAssessment::MODEL)
                ->where('model_version', $prediction->model_version)->where('artifact_id', $prediction->artifact_id)
                ->where('dataset_identifier', $prediction->dataset_identifier)
                ->where('classification_threshold', '=', $prediction->newQuery()
                    ->select('classification_threshold')->whereKey($prediction->id))
                ->whereNotNull('model_score')->where('id', '<', $prediction->id)
                ->where('assessment_date', '<=', $prediction->assessment_date)->latest('assessment_date')->latest('id')->get()
                ->filter(fn ($item) => ($item->input_snapshot['_provenance']['encoder_signature'] ?? null) === $provenance['encoder_signature']
                    && ($item->input_snapshot['_provenance']['encoder_version'] ?? null) === ($provenance['encoder_version'] ?? null)
                    && ($item->input_snapshot['_provenance']['calibration_status'] ?? null) === ($provenance['calibration_status'] ?? null)
                    && ($item->input_snapshot['_provenance']['schema_version'] ?? null) === ($provenance['schema_version'] ?? null));
            $previous = $compatible->first();
        }
        $inputs = $prediction->input_snapshot ?? [];
        $features = $prediction->feature_snapshot ?? [];
        $resultData = $this->resultData($prediction, $inputs, $features);
        $summaryInputs = ['diet', 'height_cm', 'weight_kg', 'age_years', 'Sex', 'HighBP', 'HighChol', 'Smoker'];
        $canSummarize = collect($summaryInputs)->every(fn ($key) => isset($inputs[$key]))
            && ! $resultData['hasMissing']
            && collect(CdcLifestyleAssessment::FEATURES)->every(fn ($key) => isset($features[$key]))
            && collect(array_keys(CdcLifestyleAssessment::FOODS))->every(function ($key) use ($inputs) {
                $food = $inputs['diet'][$key] ?? [];

                return in_array($food['mode'] ?? null, ['never', 'less_monthly'], true)
                    || (($food['mode'] ?? null) === 'frequency' && isset($food['count'], $food['period']));
            });
        $summary = $canSummarize
            ? $assessment->summary($inputs, $prediction->feature_snapshot, (float) $prediction->healthRecord->bmi) : [];
        if (array_key_exists('diagnosed', $inputs)) {
            $summary['confirmation'] = ['title' => 'Assessment confirmation', 'answers' => [
                'Existing diabetes diagnosis reported' => $inputs['diagnosed'] === 'no' ? 'No' : ($inputs['diagnosed'] === 'unknown' ? 'Not sure' : 'Not recorded'),
            ]];
        }
        $latest = (clone $owned)->latest('assessment_date')->latest('id')->first();
        $latestReport = $user->healthReports()->latest('generated_at')->latest('id')->first();
        $compatible = $compatible->reverse()->push($prediction)->values()->all();
        $chartRecords = array_map(function ($item) use ($prediction) {
            $data = $this->resultData($item, $item->input_snapshot ?? [], $item->feature_snapshot ?? []);
            $savedBmi = $item->healthRecord?->bmi;

            return ['id' => $item->id, 'date' => $item->assessment_date, 'selected' => $item->id === $prediction->id,
                'bmi' => $data['flags'][0]['value'] !== null && is_numeric($savedBmi) && is_finite((float) $savedBmi)
                    && $savedBmi >= 12 && $savedBmi <= 98 ? (float) $savedBmi : null,
                'activity' => $data['activity']];
        }, $compatible);
        $comparison = $previous ? $this->comparison($previous, $prediction, $chartRecords) : [];

        return view('prediction-lifestyle-result', compact('prediction', 'recent', 'previous', 'summary', 'resultData', 'latest', 'latestReport', 'compatible', 'comparison', 'chartRecords'));
    }

    /** Presentation-only interpretation of this immutable assessment snapshot. */
    private function resultData(PredictionResult $prediction, array $inputs, array $features): array
    {
        $numeric = static function (mixed $value, float $min, float $max): ?float {
            if ((! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) || ! is_finite((float) $value)) {
                return null;
            }
            $number = (float) $value;

            return $number >= $min && $number <= $max ? $number : null;
        };
        $class = in_array($prediction->predicted_outcome, [0, 1], true) ? $prediction->predicted_outcome : null;
        $height = $numeric($inputs['height_cm'] ?? null, 100, 250);
        $weight = $numeric($inputs['weight_kg'] ?? null, 20, 400);
        $age = $numeric($inputs['age_years'] ?? null, 18, 99);
        $bmi = $height && $weight ? $weight / (($height / 100) ** 2) : null;
        if ($bmi !== null && ($bmi < 12 || $bmi > 98 || ! is_finite($bmi))) {
            $bmi = null;
        }
        $activity = $numeric($features['ActivityMinutes'] ?? null, 0, 99999);
        $fruit = $numeric($features['FruitFrequency'] ?? null, 0, 16);
        $vegetables = $numeric($features['VegetableFrequency'] ?? null, 0, 23);
        $labels = [];
        $reviewIssues = [];
        // Evaluate each rule once for both attention labels and the factual profile.
        $bmiFlag = $bmi !== null && $age !== null && $age > 18
            && ! (($inputs['pregnant'] ?? false) === true || ($inputs['pregnant'] ?? null) === 'yes') ? $bmi >= 23 : null;
        $activityFlag = ($inputs['activity_any'] ?? null) === 'no' ? true : ($activity !== null ? $activity < 150 : null);
        $fruitFlag = $fruit !== null ? $fruit < 1 : null;
        $vegetableFlag = $vegetables !== null ? $vegetables < 1 : null;

        if ($bmi === null) {
            $reviewIssues[] = 'Review height and weight';
        }
        if (! array_key_exists('HighBP', $inputs) || ! in_array($inputs['HighBP'], [0, 1, '0', '1'], true)) {
            $reviewIssues[] = 'Blood pressure history answer not recorded';
        }
        if (! array_key_exists('HighChol', $inputs) || ! in_array($inputs['HighChol'], [0, 1, '0', '1'], true)) {
            $reviewIssues[] = 'Cholesterol history answer not recorded';
        }
        if (! array_key_exists('Smoker', $inputs) || ! in_array($inputs['Smoker'], [0, 1, '0', '1'], true)) {
            $reviewIssues[] = 'Smoking history answer not recorded';
        }
        if ($activity === null) {
            $reviewIssues[] = 'Activity measurement not recorded';
        }
        if ($fruit === null || $vegetables === null) {
            $reviewIssues[] = 'Food frequency values not recorded';
        }
        if (($inputs['HighBP'] ?? null) === 1 || ($inputs['HighBP'] ?? null) === '1') {
            $labels[] = ['icon' => 'heart-pulse', 'title' => 'High blood pressure reported', 'value' => 'Saved answer: Yes', 'detail' => 'You reported a history of high blood pressure. This is reported history, not a current pressure measurement.', 'action' => route('health-records.create'), 'action_label' => 'Review health records'];
        }
        if (($inputs['HighChol'] ?? null) === 1 || ($inputs['HighChol'] ?? null) === '1') {
            $labels[] = ['icon' => 'droplet', 'title' => 'High cholesterol reported', 'value' => 'Saved answer: Yes', 'detail' => 'You reported a history of high cholesterol. This is not a current cholesterol measurement.', 'action' => route('health-records.create'), 'action_label' => 'Review health records'];
        }
        if (($inputs['Smoker'] ?? null) === 1 || ($inputs['Smoker'] ?? null) === '1') {
            $labels[] = ['icon' => 'cigarette', 'title' => 'Smoking history reported', 'value' => '100+ lifetime cigarettes: Yes', 'detail' => 'You reported at least 100 cigarettes in your lifetime. This does not establish whether you currently smoke.', 'action' => route('education.index'), 'action_label' => 'Explore health education'];
        }
        if ($bmiFlag === true) {
            $labels[] = ['icon' => 'scale', 'title' => 'High BMI', 'value' => number_format($bmi, 1).' kg/m²', 'detail' => 'This uses the Malaysian adult BMI reference (attention threshold 23.0 kg/m², 2023). BMI is a screening measure with limitations and is unsuitable during pregnancy; it is not a diagnosis.', 'action' => route('health-records.create'), 'action_label' => 'Review measurements'];
        }
        if ($activityFlag === true && ($activity === 0.0 || ($inputs['activity_any'] ?? null) === 'no')) {
            $labels[] = ['icon' => 'walking', 'title' => 'No activity recorded', 'value' => $activity === null ? 'Saved answer: No' : number_format($activity, 0).' min/week', 'detail' => 'This assessment records non-work activity. It does not establish zero activity across the whole day.', 'action' => route('health-records.create'), 'action_label' => 'Review health records'];
        } elseif ($activityFlag === true) {
            $labels[] = ['icon' => 'walking', 'title' => 'Low recorded activity', 'value' => number_format($activity, 0).' min/week', 'detail' => 'Recorded non-work activity is below the 150-minute adult weekly reference; work and travel activity may not be included.', 'action' => route('education.index'), 'action_label' => 'Explore health education'];
        }
        if ($fruitFlag === true) {
            $labels[] = ['icon' => 'apple', 'title' => 'Low fruit/juice frequency', 'value' => number_format($fruit, 2).' times/day', 'detail' => $fruit == 0 ? 'No fruit/juice consumption recorded.' : 'Less than once a day recorded. This frequency does not measure servings or nutritional adequacy.', 'action' => route('education.index'), 'action_label' => 'Explore health education'];
        }
        if ($vegetableFlag === true) {
            $labels[] = ['icon' => 'leaf', 'title' => 'Low vegetable frequency', 'value' => number_format($vegetables, 2).' times/day', 'detail' => $vegetables == 0 ? 'No vegetable consumption recorded.' : 'Less than once a day recorded. This frequency does not measure portions or nutritional adequacy.', 'action' => route('education.index'), 'action_label' => 'Explore health education'];
        }

        $flags = [
            ['key' => 'bmi', 'label' => 'BMI above reference', 'value' => $bmiFlag === null ? null : (int) $bmiFlag,
                'evidence' => ($bmi === null ? 'BMI not recorded' : number_format($bmi, 1).' kg/m²').'. Malaysian adult BMI reference: 23.0 kg/m² (2023), adults older than 18, excluding pregnancy.'.($bmiFlag === null ? ' Reference not applicable or insufficient saved data.' : '')],
            ['key' => 'activity', 'label' => 'Low recorded activity', 'value' => $activityFlag === null ? null : (int) $activityFlag,
                'evidence' => ($activity === null ? 'Minutes not recorded' : number_format($activity, 0).' moderate-equivalent min/week').'. Non-work activity; no/low recorded activity rule, below 150 min/week.'.(($inputs['activity_any'] ?? null) === 'no' ? ' Saved activity answer: No.' : '')],
            ['key' => 'fruit', 'label' => 'Fruit/juice less than daily', 'value' => $fruitFlag === null ? null : (int) $fruitFlag,
                'evidence' => ($fruit === null ? 'Frequency not recorded' : number_format($fruit, 2).' times/day').'. Fruit including pure juice; review rule: less than 1 time/day.'],
            ['key' => 'vegetables', 'label' => 'Vegetables less than daily', 'value' => $vegetableFlag === null ? null : (int) $vegetableFlag,
                'evidence' => ($vegetables === null ? 'Frequency not recorded' : number_format($vegetables, 2).' times/day').'. Review rule: less than 1 time/day; frequency does not measure dietary adequacy.'],
        ];

        return compact('flags', 'class', 'height', 'weight', 'bmi', 'activity', 'fruit', 'vegetables', 'labels', 'reviewIssues') + ['hasMissing' => $reviewIssues !== []];
    }

    private function comparison(PredictionResult $previous, PredictionResult $current, array $chartRecords): array
    {
        $metrics = [['label' => 'Outcome', 'previous' => $previous->predicted_outcome === 1 ? 'Diabetes predicted' : 'Diabetes not predicted',
            'current' => $current->predicted_outcome === 1 ? 'Diabetes predicted' : 'Diabetes not predicted',
            'difference' => $previous->predicted_outcome === $current->predicted_outcome ? 'Unchanged' : 'Changed']];
        foreach (['ActivityMinutes' => ['Activity', ' min/week', 0], 'BMI' => ['BMI', ' kg/m²', 1]] as $field => [$label, $unit, $precision]) {
            $key = $field === 'BMI' ? 'bmi' : 'activity';
            $a = $chartRecords[count($chartRecords) - 2][$key];
            $b = $chartRecords[count($chartRecords) - 1][$key];
            $valid = fn ($value) => is_numeric($value) && is_finite((float) $value);
            $metrics[] = ['label' => $label, 'previous' => $valid($a) ? number_format((float) $a, $precision).$unit : 'Not comparable',
                'current' => $valid($b) ? number_format((float) $b, $precision).$unit : 'Not comparable',
                'difference' => $valid($a) && $valid($b) ? sprintf('%+.'.($precision).'f', (float) $b - (float) $a).$unit : 'Not comparable'];
        }

        return $metrics;
    }

    private function validDraft(Request $request, mixed $draft): bool
    {
        return is_array($draft) && ($draft['owner_id'] ?? null) === $request->user()->id
            && ($draft['model_version'] ?? null) === CdcLifestyleAssessment::VERSION
            && ($draft['schema_version'] ?? null) === CdcLifestyleAssessment::SCHEMA
            && ($draft['encoder_version'] ?? null) === CdcLifestyleAssessment::ENCODER
            && ($draft['encoder_signature'] ?? null) === CdcLifestyleAssessment::ENCODER_SIGNATURE
            && is_int($draft['created_at'] ?? null) && $draft['created_at'] <= now()->timestamp
            && now()->timestamp - $draft['created_at'] <= config('cdc_assessment.draft_lifetime_seconds', 1800)
            && array_keys($draft['features'] ?? []) === CdcLifestyleAssessment::FEATURES;
    }

    private function failure(Request $request, mixed $draft, CdcLifestyleAssessment $assessment, string $message): Response
    {
        if ($this->validDraft($request, $draft)) {
            return response()->view('prediction-lifestyle-review', ['draft' => $draft,
                'summary' => $assessment->summary($draft['inputs'], $draft['features'], $draft['bmi']), 'apiError' => $message], 503);
        }

        return response()->view('prediction-lifestyle', ['assessment' => $assessment, 'answers' => [], 'apiError' => $message], 503);
    }
}
