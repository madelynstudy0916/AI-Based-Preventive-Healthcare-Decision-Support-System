<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Services\BloodPressureOcrService;
use App\Services\OximeterOcrService;
use App\Support\BloodPressureEntryPolicy;
use App\Support\DisplayTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HealthMeasurementController extends Controller
{
    public function scanOximeter(Request $request, OximeterOcrService $ocr): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $result = $ocr->scan($validated['image']);

        return response()->json($result['payload'], $result['status'])->header('Cache-Control', 'no-store');
    }

    public function scanBloodPressure(Request $request, BloodPressureOcrService $ocr): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $result = $ocr->scan($validated['image']);

        return response()->json($result['payload'], $result['status']);
    }

    public function edit(Request $request, HealthMeasurement $healthMeasurement): View
    {
        $measurement = $request->user()->healthMeasurements()->findOrFail($healthMeasurement->id);

        return view('health-records.create', [
            'measurementType' => $measurement->measurement_type,
            'measurement' => $measurement,
        ]);
    }

    public function update(Request $request, HealthMeasurement $healthMeasurement): RedirectResponse
    {
        $measurement = $request->user()->healthMeasurements()->findOrFail($healthMeasurement->id);
        $this->save($request, $measurement);
        $localDate = DisplayTime::format($measurement->measured_at, 'Y-m-d');

        return redirect()
            ->route('my-health', ['month' => substr($localDate, 0, 7), 'date' => $localDate])
            ->with('status', "{$measurement->label()} measurement updated.")
            ->with('highBloodPressureReading', BloodPressureEntryPolicy::isVeryHigh(
                $measurement->value_primary,
                $measurement->value_secondary,
            ));
    }

    public function store(Request $request): RedirectResponse
    {
        $measurement = $this->save($request);
        $localDate = DisplayTime::format($measurement->measured_at, 'Y-m-d');
        $isFirstRecordForDay = $request->user()->healthMeasurements()
            ->where('measured_at', '>=', DisplayTime::localDayStartUtc($localDate))
            ->where('measured_at', '<', DisplayTime::localDayEndExclusiveUtc($localDate))
            ->count() === 1;
        $treeGrewToday = $isFirstRecordForDay
            && $localDate === now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
        $destination = $request->input('return_to') === 'my-health'
            ? route('my-health', ['month' => substr($localDate, 0, 7), 'date' => $localDate])
            : route('health-records.index');

        return redirect()
            ->to($destination)
            ->with('status', "{$measurement->label()} measurement saved.")
            ->with('highBloodPressureReading', BloodPressureEntryPolicy::isVeryHigh(
                $measurement->value_primary,
                $measurement->value_secondary,
            ))
            ->with('treeGrowth', $treeGrewToday);
    }

    public function destroy(Request $request, HealthMeasurement $healthMeasurement): RedirectResponse
    {
        $measurement = $request->user()->healthMeasurements()->findOrFail($healthMeasurement->id);
        $label = $measurement->label();
        $localDate = DisplayTime::format($measurement->measured_at, 'Y-m-d');
        $measurement->delete();

        return redirect()
            ->route('my-health', ['month' => substr($localDate, 0, 7), 'date' => $localDate])
            ->with('status', "{$label} measurement deleted.");
    }

    private function save(Request $request, ?HealthMeasurement $measurement = null): HealthMeasurement
    {
        if ($request->exists('measured_date') || $request->exists('measured_time')) {
            $dateAndTime = Validator::make($request->all(), [
                'measured_date' => ['required', 'date_format:Y-m-d'],
                'measured_time' => ['required', 'date_format:H:i'],
            ])->validate();
            $request->merge(['measured_at' => $dateAndTime['measured_date'].'T'.$dateAndTime['measured_time']]);
        }

        $validator = Validator::make($request->all(), $this->rules($request, $measurement));
        if ($request->input('measurement_type') === 'blood_pressure') {
            $validator->setAttributeNames([
                'value_primary' => 'systolic reading',
                'value_secondary' => 'diastolic reading',
            ]);
            $validator->setCustomMessages([
                'value_primary.required' => 'Enter a systolic reading between 60 and 260 mmHg. Please check your monitor and the value entered.',
                'value_primary.numeric' => 'Enter a systolic reading between 60 and 260 mmHg. Please check your monitor and the value entered.',
                'value_primary.min' => 'Enter a systolic reading between 60 and 260 mmHg. Please check your monitor and the value entered.',
                'value_primary.max' => 'Enter a systolic reading between 60 and 260 mmHg. Please check your monitor and the value entered.',
                'value_primary.decimal' => 'Enter the systolic reading using no more than two decimal places.',
                'value_secondary.required' => 'Enter a diastolic reading between 40 and 215 mmHg. Please check your monitor and the value entered.',
                'value_secondary.numeric' => 'Enter a diastolic reading between 40 and 215 mmHg. Please check your monitor and the value entered.',
                'value_secondary.min' => 'Enter a diastolic reading between 40 and 215 mmHg. Please check your monitor and the value entered.',
                'value_secondary.max' => 'Enter a diastolic reading between 40 and 215 mmHg. Please check your monitor and the value entered.',
                'value_secondary.decimal' => 'Enter the diastolic reading using no more than two decimal places.',
            ]);
        }
        $validator->after(function ($validator) use ($request, $measurement): void {
            $measuredAt = $request->input('measured_at');
            if (! $validator->errors()->has('measured_at') && is_string($measuredAt)) {
                $measuredUtc = DisplayTime::localToUtc($measuredAt);
                if ($measuredUtc > now()) {
                    $validator->errors()->add('measured_at', 'The measurement date and time may not be in the future.');
                }

                $earliestAllowedDate = now()
                    ->setTimezone(config('app.display_timezone'))
                    ->subDays(3)
                    ->format('Y-m-d');
                $isUnchangedExistingTime = $measurement !== null
                    && DisplayTime::localInput($measurement->measured_at) === $measuredAt;
                if (substr($measuredAt, 0, 10) < $earliestAllowedDate && ! $isUnchangedExistingTime) {
                    $validator->errors()->add('measured_at', 'Measurements can only be entered for today or the previous 3 days.');
                }
            }

            foreach (['value_primary', 'value_secondary'] as $field) {
                $value = $request->input($field);
                if ($value !== null && $value !== '' && ! $validator->errors()->has($field)
                    && (! is_numeric($value) || ! is_finite((float) $value))) {
                    $validator->errors()->add($field, 'Enter a finite numeric value.');
                }
            }

            if ($request->input('measurement_type') === 'blood_pressure'
                && ! $validator->errors()->has('value_primary')
                && ! $validator->errors()->has('value_secondary')) {
                $systolic = (float) $request->input('value_primary');
                $diastolic = (float) $request->input('value_secondary');
                if ($systolic === $diastolic) {
                    $validator->errors()->add(
                        'value_secondary',
                        'Systolic and diastolic readings cannot be the same. Please check your monitor or measure again.',
                    );
                } elseif ($systolic < $diastolic) {
                    $validator->errors()->add(
                        'value_primary',
                        'Systolic pressure must be higher than diastolic pressure. Please check both readings.',
                    );
                }
            }
        });
        $validated = $validator->validate();
        $type = $validated['measurement_type'];

        $attributes = [
            'measurement_type' => $type,
            'value_primary' => $validated['value_primary'],
            'value_secondary' => $type === 'blood_pressure' ? $validated['value_secondary'] : null,
            'unit' => HealthMeasurement::UNITS[$type],
            'measurement_context' => $validated['measurement_context'] ?? null,
            'meal_context' => in_array($validated['measurement_context'] ?? null, ['before_meal', 'after_meal'], true)
                ? ($validated['meal_context'] ?? null)
                : null,
            'measured_at' => DisplayTime::localToUtc($validated['measured_at']),
            'notes' => $validated['notes'] ?? null,
        ];

        if ($measurement !== null) {
            $measurement->update($attributes);

            return $measurement->refresh();
        }

        return $request->user()->healthMeasurements()->create($attributes);
    }

    private function rules(Request $request, ?HealthMeasurement $measurement = null): array
    {
        $type = $request->input('measurement_type');
        $isBloodPressure = $type === 'blood_pressure';
        $primaryMax = match ($type) {
            'blood_glucose' => 1000,
            'blood_pressure' => 400,
            'weight' => 1000,
            'heart_rate' => 400,
            'oxygen_saturation' => 100,
            default => 100000,
        };
        $primaryRules = $isBloodPressure
            ? ['required', 'numeric', 'min:'.BloodPressureEntryPolicy::MIN_SYSTOLIC, 'max:'.BloodPressureEntryPolicy::MAX_SYSTOLIC, 'decimal:0,2']
            : ['required', 'numeric', $type === 'oxygen_saturation' ? 'min:1' : 'min:0', "max:{$primaryMax}",
                Rule::when($type === 'oxygen_saturation', ['integer'])];
        $secondaryRules = $isBloodPressure
            ? ['required', 'numeric', 'min:'.BloodPressureEntryPolicy::MIN_DIASTOLIC, 'max:'.BloodPressureEntryPolicy::MAX_DIASTOLIC, 'decimal:0,2']
            : ['nullable', 'numeric', 'min:0', 'max:400', 'required_if:measurement_type,blood_pressure'];

        return [
            'measurement_type' => ['required', Rule::in($measurement?->measurement_type
                ? [$measurement->measurement_type]
                : HealthMeasurement::TYPES)],
            'value_primary' => $primaryRules,
            'value_secondary' => $secondaryRules,
            'measurement_context' => [
                'nullable',
                'string',
                Rule::in($type === 'blood_glucose'
                    ? array_keys(HealthMeasurement::GLUCOSE_CONTEXTS)
                    : (in_array($type, ['blood_pressure', 'heart_rate'], true)
                        ? array_keys(HealthMeasurement::ACTIVITY_CONTEXTS)
                        : ['']),
                ),
            ],
            'meal_context' => ['nullable', 'string', Rule::in(array_keys(HealthMeasurement::MEAL_CONTEXTS))],
            'measured_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
