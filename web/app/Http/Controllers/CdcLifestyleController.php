<?php

namespace App\Http\Controllers;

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
        $owned = $user->predictionResults()->whereHas('healthRecord', fn ($query) => $query->where('user_id', $user->id));
        $prediction = (clone $owned)->findOrFail($predictionResult);
        $recent = (clone $owned)->latest('assessment_date')->latest('id')->limit(6)->get();
        $provenance = $prediction->input_snapshot['_provenance'] ?? [];
        $previous = null;
        if (is_string($provenance['encoder_signature'] ?? null) && $prediction->artifact_id && $prediction->model_score !== null) {
            $previous = (clone $owned)->where('model_name', CdcLifestyleAssessment::MODEL)
                ->where('model_version', $prediction->model_version)->where('artifact_id', $prediction->artifact_id)
                ->where('dataset_identifier', $prediction->dataset_identifier)
                ->where('classification_threshold', '=', $prediction->newQuery()
                    ->select('classification_threshold')->whereKey($prediction->id))
                ->where('id', '<', $prediction->id)->latest('assessment_date')->latest('id')->cursor()
                ->first(fn ($item) => ($item->input_snapshot['_provenance']['encoder_signature'] ?? null) === $provenance['encoder_signature']
                    && ($item->input_snapshot['_provenance']['encoder_version'] ?? null) === ($provenance['encoder_version'] ?? null)
                    && ($item->input_snapshot['_provenance']['calibration_status'] ?? null) === ($provenance['calibration_status'] ?? null)
                    && ($item->input_snapshot['_provenance']['schema_version'] ?? null) === ($provenance['schema_version'] ?? null));
        }
        $inputs = $prediction->input_snapshot ?? [];
        $summary = isset($inputs['diet'], $inputs['height_cm'], $inputs['weight_kg']) && count($prediction->feature_snapshot ?? []) === 10
            ? $assessment->summary($inputs, $prediction->feature_snapshot, (float) $prediction->healthRecord->bmi) : [];

        return view('prediction-lifestyle-result', compact('prediction', 'recent', 'previous', 'summary'));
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
