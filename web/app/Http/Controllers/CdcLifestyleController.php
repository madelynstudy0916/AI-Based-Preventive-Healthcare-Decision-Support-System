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
        $provenance = $prediction->input_snapshot['_provenance'] ?? [];
        $previous = null;
        $compatible = collect();
        $identityFields = ['encoder_signature', 'encoder_version', 'calibration_status', 'schema_version', 'recall_period'];
        $hasIdentity = collect($identityFields)->every(fn ($key) => is_string($provenance[$key] ?? null) && $provenance[$key] !== '');
        // The frozen encoder signature defines the feature meanings and units. Unknown contracts fail closed.
        if ($hasIdentity && $provenance['encoder_signature'] === CdcLifestyleAssessment::ENCODER_SIGNATURE
            && $provenance['schema_version'] === CdcLifestyleAssessment::SCHEMA
            && $provenance['encoder_version'] === CdcLifestyleAssessment::ENCODER
            && $provenance['recall_period'] === 'Past month'
            && $prediction->model_name === CdcLifestyleAssessment::MODEL && $prediction->model_version
            && $prediction->artifact_id && $prediction->dataset_identifier && $prediction->model_score !== null
            && $prediction->classification_threshold !== null
            && in_array($prediction->predicted_outcome, [0, 1], true)
            && array_keys($prediction->feature_snapshot ?? []) === CdcLifestyleAssessment::FEATURES) {
            $compatible = (clone $owned)->where('model_name', CdcLifestyleAssessment::MODEL)
                ->where('model_version', $prediction->model_version)->where('artifact_id', $prediction->artifact_id)
                ->where('dataset_identifier', $prediction->dataset_identifier)
                ->where('classification_threshold', '=', $prediction->newQuery()
                    ->select('classification_threshold')->whereKey($prediction->id))
                ->whereNotNull('model_score')
                ->whereIn('predicted_outcome', [0, 1])
                ->where(fn ($query) => $query->where('assessment_date', '<', $prediction->assessment_date)
                    ->orWhere(fn ($query) => $query->where('assessment_date', '=', $prediction->assessment_date)->where('id', '<', $prediction->id)))
                ->latest('assessment_date')->latest('id')->get()
                ->filter(fn ($item) => collect($identityFields)->every(fn ($key) => data_get($item->input_snapshot, '_provenance.'.$key) === $provenance[$key])
                    && array_keys($item->feature_snapshot ?? []) === CdcLifestyleAssessment::FEATURES);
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
            ? $assessment->summary($inputs, $features, $resultData['bmi']) : [];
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

            return ['id' => $item->id, 'date' => $item->assessment_date, 'selected' => $item->id === $prediction->id,
                'bmi' => $data['bmi'], 'activity' => $data['activity'], 'fruit' => $data['fruit'], 'vegetables' => $data['vegetables'],
                'height' => $data['height'], 'weight' => $data['weight']];
        }, $compatible);
        $comparison = $previous ? $this->comparison($previous, $prediction, $chartRecords) : [];

        return view('prediction-lifestyle-result', compact('prediction', 'previous', 'summary', 'resultData', 'latest', 'latestReport', 'comparison', 'chartRecords'));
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
        // Evaluate each rule once for the attention shortcuts, chart and cards.
        $bmiUnavailable = match (true) {
            $bmi === null => 'Saved height or weight is missing or outside the supported range, so BMI cannot be calculated.',
            $age === null => 'Age was not recorded in the supported range; adult reference eligibility cannot be established.',
            $age <= 18 => 'Saved age is 18 years; this adult reference applies only to people older than 18.',
            in_array($inputs['pregnant'] ?? null, [true, 'yes'], true) => 'Pregnancy was recorded; this adult BMI reference is not applicable during pregnancy.',
            ! in_array($inputs['pregnant'] ?? null, [false, 'no'], true) => 'Pregnancy status was not recorded. This questionnaire does not collect it, so reference eligibility cannot be confirmed.',
            default => null,
        };
        $bmiFlag = $bmiUnavailable === null ? $bmi >= 23 : null;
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
        $flags = [
            ['key' => 'bmi', 'value' => $bmiFlag === null ? null : (int) $bmiFlag],
            ['key' => 'activity', 'value' => $activityFlag === null ? null : (int) $activityFlag],
            ['key' => 'fruit', 'value' => $fruitFlag === null ? null : (int) $fruitFlag],
            ['key' => 'vegetables', 'value' => $vegetableFlag === null ? null : (int) $vegetableFlag],
        ];

        $details = [
            'bmi' => [
                'name' => 'Body mass index (BMI)', 'icon' => 'scale',
                'saved' => $bmi === null ? 'Not recorded' : number_format($bmi, 2).' kg/m²',
                'explanation' => $bmiUnavailable ?? ($bmiFlag ? 'Your calculated BMI meets or exceeds the adult review reference.' : 'Your calculated BMI is below the adult review reference. This does not establish overall health.'),
                'rule' => 'Review suggested at BMI ≥23.0 kg/m², using the unrounded calculation, only when saved eligibility is established (age >18 and not pregnant).',
                'calculation' => $bmi === null ? 'BMI requires valid saved height and weight.' : 'Saved weight '.number_format($weight, 2).' kg ÷ (saved height '.number_format($height, 2).' cm ÷ 100)² = '.number_format($bmi, 4).' kg/m².'
                    .($bmiFlag !== null ? ' Difference from 23.0 kg/m²: '.sprintf('%+.4f', $bmi - 23).' kg/m².' : ' No reference difference is shown because eligibility is unavailable.'),
                'reference' => 'Malaysian CPG: Management of Obesity (2023), adult BMI classification',
                'reference_url' => 'https://www.moh.gov.my/moh/resources/Penerbitan/CPG/Endocrine/CPG_Management_of_Obesity_%28Second_Edition%29_2023.pdf',
                'limitations' => 'BMI is a screening measure, not a diagnosis or a measure of body fat. Missing eligibility is never inferred from profile data or survey sex.',
                'next' => $bmiFlag === null ? 'Review your saved measurements and discuss the appropriate reference with a healthcare professional.' : 'Review your measurements; discuss any concerns with a healthcare professional.',
                'action' => route('health-records.create'), 'action_label' => 'Review measurements',
            ],
            'activity' => [
                'name' => 'Non-work physical activity', 'icon' => 'walking',
                'saved' => $activity === null ? 'Minutes not recorded' : number_format($activity, 2).' moderate-equivalent min/week',
                'explanation' => $activity === null ? (($inputs['activity_any'] ?? null) === 'no' ? 'You answered No to non-work activity; a weekly minute value was not saved.' : 'A valid weekly activity value was not saved.') : ($activity === 0.0 ? 'No activity recorded in the saved non-work activity estimate.' : 'Your saved non-work activity estimate is '.number_format($activity, 2).' moderate-equivalent min/week.'),
                'rule' => 'Application review rule: saved non-work activity below 150 moderate-equivalent min/week, or an explicit No to non-work activity.',
                'calculation' => 'Uses the saved encoder estimate for up to two reported non-work activities; vigorous minutes count twice. Monthly frequencies are converted to weekly estimates before multiplying by duration, with encoder rounding.',
                'reference' => 'WHO physical activity guidelines: at a glance',
                'reference_url' => 'https://www.who.int/europe/publications/i/item/9789240014886',
                'limitations' => 'WHO guidance covers total activity across all domains. This survey encoder excludes sessions shorter than 10 minutes and some activity codes; WHO guidance counts activity of any duration. Work and travel may be omitted. No numerical shortfall against total-activity guidance is calculated, and an untriggered rule does not prove sufficient activity.',
                'next' => 'Consider your activity across the whole day and choose a manageable activity in the recommendations module.',
                'action' => route('recommendations.index', ['prediction_result' => $prediction->id]), 'action_label' => 'Explore activity recommendations',
            ],
        ];
        foreach (['fruit' => $fruit, 'vegetables' => $vegetables] as $key => $frequency) {
            $isFruit = $key === 'fruit';
            $details[$key] = [
                'name' => $isFruit ? 'Fruit including 100% pure juice' : 'Vegetables', 'icon' => $isFruit ? 'apple' : 'leaf',
                'saved' => $frequency === null ? 'Frequency not recorded' : number_format($frequency, 2).' times/day',
                'explanation' => $frequency === null ? 'A valid food frequency value was not saved.' : ($frequency == 0 ? ($isFruit ? 'No fruit/juice consumption recorded.' : 'No vegetable consumption recorded.') : ($frequency < 1 ? 'Less than once a day recorded.' : 'Daily or more frequent consumption recorded. This does not establish adequate dietary intake.')),
                'rule' => 'Application review rule: frequency <1 time/day. This is a review prompt, not a clinical dietary recommendation.',
                'calculation' => $isFruit ? 'Saved combined frequency of fruit and 100% pure fruit juice, expressed as times/day by the saved encoder.' : 'Saved combined frequency across the four vegetable categories, expressed as times/day by the saved encoder.',
                'reference' => 'WHO healthy diet: general dietary guidance',
                'reference_url' => 'https://www.who.int/news-room/fact-sheets/detail/healthy-diet',
                'limitations' => 'Frequency does not measure portions, grams or nutritional adequacy. WHO quantity guidance cannot be compared numerically with these answers.'.($isFruit ? ' Fruit and pure juice are combined in this assessment; they are not nutritionally interchangeable.' : ''),
                'next' => 'Review food variety and amounts with the diet guidance in your recommendations.',
                'action' => route('recommendations.index', ['prediction_result' => $prediction->id]), 'action_label' => 'Explore diet recommendations',
            ];
        }
        foreach ($flags as &$flag) {
            $flag = array_merge($flag, $details[$flag['key']]);
            $flag['status'] = $flag['value'] === null ? 'Review unavailable' : ($flag['value'] === 1 ? 'Review suggested' : 'Review rule not triggered');
        }
        unset($flag);

        return compact('flags', 'class', 'height', 'weight', 'bmi', 'activity', 'fruit', 'vegetables', 'labels', 'reviewIssues') + ['hasMissing' => $reviewIssues !== []];
    }

    private function comparison(PredictionResult $previous, PredictionResult $current, array $chartRecords): array
    {
        $metrics = [['label' => 'Outcome', 'previous' => $previous->predicted_outcome === 1 ? 'Diabetes predicted' : 'Diabetes not predicted',
            'current' => $current->predicted_outcome === 1 ? 'Diabetes predicted' : 'Diabetes not predicted',
            'difference' => $previous->predicted_outcome === $current->predicted_outcome ? 'Unchanged' : 'Changed']];
        foreach (['bmi' => ['Calculated BMI', ' kg/m²', 2], 'height' => ['Height', ' cm', 2], 'weight' => ['Weight', ' kg', 2],
            'activity' => ['Non-work activity (moderate-equivalent)', ' min/week', 2],
            'fruit' => ['Fruit including pure juice frequency', ' times/day', 2], 'vegetables' => ['Vegetable frequency', ' times/day', 2]] as $key => [$label, $unit, $precision]) {
            $a = $chartRecords[count($chartRecords) - 2][$key];
            $b = $chartRecords[count($chartRecords) - 1][$key];
            $valid = fn ($value) => is_numeric($value) && is_finite((float) $value);
            $metrics[] = ['label' => $label, 'previous' => $valid($a) ? number_format((float) $a, $precision).$unit : 'Not comparable',
                'current' => $valid($b) ? number_format((float) $b, $precision).$unit : 'Not comparable',
                'difference' => $valid($a) && $valid($b) ? sprintf('%+.'.($precision).'f', (float) $b - (float) $a).$unit : 'Not comparable'];
        }
        foreach (['HighBP' => 'Reported high blood pressure', 'HighChol' => 'Reported high cholesterol', 'Smoker' => 'At least 100 lifetime cigarettes'] as $key => $label) {
            $answer = static fn ($value) => in_array($value, [0, 1, '0', '1'], true) ? ((int) $value === 1 ? 'Yes' : 'No') : 'Not recorded';
            $a = $answer($previous->input_snapshot[$key] ?? null);
            $b = $answer($current->input_snapshot[$key] ?? null);
            $metrics[] = ['label' => $label, 'previous' => $a, 'current' => $b,
                'difference' => $a === 'Not recorded' || $b === 'Not recorded' ? 'Not comparable' : ($a === $b ? 'Unchanged' : 'Changed')];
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
