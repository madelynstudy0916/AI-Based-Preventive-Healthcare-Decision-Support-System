<?php

namespace App\Http\Controllers;

use App\Services\ModelSelection;
use App\Support\DisplayTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class HealthRecordController extends Controller
{
    private const FIELDS = [
        'pregnancies',
        'glucose',
        'blood_pressure',
        'skin_thickness',
        'insulin',
        'bmi',
        'diabetes_pedigree_function',
        'age',
    ];

    public function create(): View
    {
        return view('health-records.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = array_fill_keys(self::FIELDS, ['nullable', 'numeric']);
        $rules['pregnancies'][] = 'integer';
        $rules['age'][] = 'integer';
        $rules['measured_at'] = ['nullable', 'date_format:Y-m-d\TH:i'];

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request): void {
            $hasValue = false;

            foreach (self::FIELDS as $field) {
                $value = $request->input($field);
                if ($value === null || $value === '') {
                    continue;
                }

                $hasValue = true;
                if (! is_numeric($value) || ! is_finite((float) $value)) {
                    $validator->errors()->add($field, 'Enter a finite numeric value.');
                }
            }

            if (! $hasValue) {
                $validator->errors()->add(
                    'health_information',
                    'Enter at least one piece of information you already have available.'
                );
            }

            $measuredAt = $request->input('measured_at');
            if (
                ! $validator->errors()->has('measured_at')
                && is_string($measuredAt)
                && $measuredAt !== ''
                && DisplayTime::localToUtc($measuredAt) > now()
            ) {
                $validator->errors()->add('measured_at', 'The measurement date and time may not be in the future.');
            }
        });

        $validated = $validator->validate();
        $attributes = array_fill_keys(self::FIELDS, null);
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] !== '') {
                $attributes[$field] = $validated[$field];
            }
        }

        $attributes['assessment_date'] = now();
        $attributes['health_information_submitted_at'] = now();
        $attributes['measured_at'] = filled($validated['measured_at'] ?? null)
            ? DisplayTime::localToUtc($validated['measured_at'])
            : null;

        $request->user()->healthRecords()->create($attributes);

        return redirect()
            ->route('health-records.create')
            ->with('status', 'Your health information update has been saved.');
    }

    public function index(Request $request, ModelSelection $modelSelection): View
    {
        $user = $request->user();
        $selectedModel = $modelSelection->requireResults()['selection']['selected_model'];
        $records = $user
            ->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->where('model_name', $selectedModel),
            ])
            ->latest('assessment_date')
            ->paginate(20);

        return view('health-records.index', ['records' => $records]);
    }
}
