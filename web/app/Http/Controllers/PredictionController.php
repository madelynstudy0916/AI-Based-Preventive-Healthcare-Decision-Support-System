<?php

namespace App\Http\Controllers;

use App\Services\AssessmentNotificationService;
use App\Services\CdcAssessment;
use App\Services\CdcPredictionService;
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

class PredictionController extends Controller
{
    public function create(Request $request, CdcAssessment $assessment): View
    {
        $draft = $request->session()->get('cdc_assessment', []);

        return view('prediction', [
            'sections' => $assessment->sections(),
            'answers' => ($draft['owner_id'] ?? null) === $request->user()->id ? ($draft['inputs'] ?? []) : [],
        ]);
    }

    public function review(Request $request, CdcAssessment $assessment): View
    {
        if ($request->input('diagnosed') === 'yes') {
            $request->session()->forget('cdc_assessment');

            return view('prediction-diagnosed');
        }
        $validated = $assessment->validate($request->all());
        $draft = [...$validated, 'model_version' => CdcAssessment::VERSION, 'owner_id' => $request->user()->id, 'token' => (string) Str::uuid()];
        $request->session()->put('cdc_assessment', $draft);

        return view('prediction-review', ['draft' => $draft, 'summary' => $assessment->summary($draft['inputs'])]);
    }

    public function store(
        Request $request,
        CdcPredictionService $service,
        CdcAssessment $assessment,
        AssessmentNotificationService $notifications,
        EmailDeliveryService $emailDelivery,
    ): RedirectResponse|View|Response {
        $validated = $request->validate(['assessment_token' => ['required', 'uuid'], 'confirmed' => ['accepted']]);
        $user = $request->user();
        $draft = $request->session()->get('cdc_assessment');
        try {
            if (! Schema::hasColumns('prediction_results', ['dataset_name', 'dataset_identifier', 'artifact_id', 'model_score', 'classification_threshold', 'input_snapshot', 'feature_snapshot', 'explanation', 'assessment_token'])
                || ! Schema::hasColumn('health_records', 'assessment_type')) {
                return $this->storageFailure($request, $assessment, $draft);
            }
            $existing = $user->predictionResults()->where('assessment_token', $validated['assessment_token'])->first();
        } catch (QueryException) {
            return $this->storageFailure($request, $assessment, $draft);
        }
        if ($existing) {
            return redirect()->route('prediction.show', $existing->id);
        }
        if (! is_array($draft) || ($draft['owner_id'] ?? null) !== $user->id
            || ! hash_equals($draft['token'] ?? '', $validated['assessment_token'])) {
            return redirect()->route('prediction.create')->with('status', 'Please complete and review your questionnaire before generating an assessment.');
        }
        if (($draft['model_version'] ?? null) !== CdcAssessment::VERSION
            || array_keys($draft['features'] ?? []) !== CdcAssessment::FEATURES) {
            return redirect()->route('prediction.create')->with('status', 'The assessment now uses ten indicators. Please review the four updated sections before generating a new result.');
        }
        $draft = [...$draft, ...$assessment->validate($draft['inputs'])];
        try {
            $result = $service->predict($draft['features']);
        } catch (RuntimeException $error) {
            return response()->view('prediction-review', [
                'draft' => $draft, 'summary' => $assessment->summary($draft['inputs']), 'apiError' => $error->getMessage(),
            ], 503);
        }
        try {
            $prediction = DB::transaction(function () use ($user, $draft, $result) {
                $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $existing = $user->predictionResults()->where('assessment_token', $draft['token'])->first();
                if ($existing) {
                    return $existing;
                }
                $timestamp = now();
                $record = $user->healthRecords()->create([
                    'assessment_type' => 'cdc',
                    'assessment_date' => $timestamp,
                    'measured_at' => $timestamp,
                    'health_information_submitted_at' => $timestamp,
                    'age' => $draft['inputs']['age_years'],
                    'bmi' => $draft['bmi'],
                ]);

                return $user->predictionResults()->create([
                    'health_record_id' => $record->id,
                    'assessment_date' => $timestamp,
                    'model_name' => $result['model_family'],
                    'model_version' => $result['model_version'],
                    'dataset_name' => $result['dataset'],
                    'dataset_identifier' => $result['dataset_identifier'],
                    'artifact_id' => $result['artifact_id'],
                    'model_score' => sprintf('%.17g', $result['score']),
                    'classification_threshold' => sprintf('%.17g', $result['threshold']),
                    'probability_of_outcome_1' => $result['score'],
                    'predicted_outcome' => $result['predicted_outcome'],
                    'input_snapshot' => $draft['inputs'],
                    'feature_snapshot' => $draft['features'],
                    'explanation' => $result['explanation'],
                    'assessment_token' => $draft['token'],
                ]);
            });
        } catch (QueryException) {
            return $this->storageFailure($request, $assessment, $draft);
        }
        DB::afterCommit(function () use ($prediction, $notifications, $emailDelivery): void {
            $notifications->assessmentCompleted($prediction, false, $prediction->classification_threshold);
            $emailDelivery->assessmentReady($prediction);
        });
        $request->session()->forget('cdc_assessment');

        return redirect()->route('prediction.show', $prediction->id);
    }

    public function reviewDraft(Request $request, CdcAssessment $assessment): RedirectResponse|View
    {
        $draft = $request->session()->get('cdc_assessment');
        if (! is_array($draft) || ($draft['owner_id'] ?? null) !== $request->user()->id) {
            return redirect()->route('prediction.create');
        }
        if (($draft['model_version'] ?? null) !== CdcAssessment::VERSION) {
            return redirect()->route('prediction.create')->with('status', 'Please review the updated four-section questionnaire.');
        }

        return view('prediction-review', ['draft' => $draft, 'summary' => $assessment->summary($draft['inputs'])]);
    }

    public function show(Request $request, int $predictionResult, CdcAssessment $assessment): View
    {
        $user = $request->user();
        $owned = $user->predictionResults()->whereHas('healthRecord', fn ($query) => $query->where('user_id', $user->id));
        $prediction = (clone $owned)->with('healthRecord')->findOrFail($predictionResult);
        $recent = (clone $owned)->latest('assessment_date')->latest('id')->limit(6)->get();
        $latest = (clone $owned)->latest('assessment_date')->latest('id')->first();
        $previous = $prediction->isCdc() && $prediction->artifact_id && $prediction->model_score !== null
            ? (clone $owned)->where('model_name', CdcAssessment::MODEL)
                ->where('model_version', $prediction->model_version)->where('artifact_id', $prediction->artifact_id)
                ->where('dataset_identifier', $prediction->dataset_identifier)
                ->whereNotNull('model_score')->whereNotNull('feature_snapshot')
                ->where('id', '<', $prediction->id)->latest('id')->first()
            : null;
        $changes = [];
        if ($previous) {
            foreach ($prediction->feature_snapshot ?? [] as $feature => $value) {
                $before = $previous->feature_snapshot[$feature] ?? null;
                if ($before !== null && $value !== $before) {
                    $changes[$feature] = ['before' => $assessment->featureAnswer($feature, $before), 'after' => $assessment->featureAnswer($feature, $value)];
                }
            }
        }
        $contributions = collect($prediction->explanation['contributions'] ?? []);

        return view('prediction-result', [
            'prediction' => $prediction, 'latest' => $latest, 'recent' => $recent, 'previous' => $previous, 'changes' => $changes,
            'summary' => $prediction->isCdc() ? $assessment->summary($prediction->input_snapshot ?? [], $prediction->featureNames()) : [],
            'positiveContributions' => $contributions->where('value', '>', 0)->sortByDesc('value')->take(3),
            'negativeContributions' => $contributions->where('value', '<', 0)->sortBy('value')->take(3),
        ]);
    }

    private function storageFailure(Request $request, CdcAssessment $assessment, mixed $draft): Response
    {
        $message = 'Saving assessments is temporarily unavailable. A database update or connection check is required by the project administrator. No assessment was saved. Your reviewed answers are retained so you can try again later.';
        if (is_array($draft) && ($draft['owner_id'] ?? null) === $request->user()->id
            && ($draft['model_version'] ?? null) === CdcAssessment::VERSION) {
            return response()->view('prediction-review', [
                'draft' => $draft, 'summary' => $assessment->summary($draft['inputs']), 'apiError' => $message,
            ], 503);
        }

        $answers = is_array($draft) && ($draft['owner_id'] ?? null) === $request->user()->id ? ($draft['inputs'] ?? []) : [];

        return response()->view('prediction', ['sections' => $assessment->sections(), 'answers' => $answers, 'apiError' => $message], 503);
    }
}
