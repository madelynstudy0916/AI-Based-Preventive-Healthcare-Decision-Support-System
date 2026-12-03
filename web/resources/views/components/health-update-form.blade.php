@props(['measurementType' => null, 'measurement' => null, 'embedded' => false, 'datePrefill' => null, 'pulsePrefill' => null])

@php
    $guides = [
        'blood_glucose' => [
            'title' => 'How to record blood glucose',
            'equipment' => 'A blood glucose meter and the compatible testing supplies recommended for that device.',
            'preparation' => [],
            'steps' => [
                'Follow the instructions supplied with your glucose meter.',
                'Take the measurement using your usual healthcare guidance.',
                'Read the result displayed by the meter.',
                'Enter the value in mmol/L.',
                'Select the appropriate measurement context when known.',
            ],
            'recording' => 'Record the displayed value in mmol/L and, when known, select Fasting, Before meal, After meal, Bedtime, Random or Other. For before or after meal, you may also select Breakfast, Lunch, Dinner or Other.',
            'important' => 'Blood glucose monitoring schedules may differ between individuals. Follow the instructions provided with your device and advice from your healthcare professional where applicable.',
        ],
        'blood_pressure' => [
            'title' => 'How to measure blood pressure',
            'equipment' => 'An automatic upper-arm blood pressure monitor with an appropriately sized cuff.',
            'preparation' => [
                'Sit quietly for around 5 minutes before measuring.',
                'Sit with your back supported, both feet flat on the floor and legs uncrossed.',
                'Support your arm so the cuff is approximately at heart level.',
                'Place the cuff on bare skin rather than over clothing.',
                'Avoid talking while the measurement is being taken.',
            ],
            'steps' => [
                'Sit in the recommended position.',
                'Position the cuff correctly on the upper arm.',
                'Start the monitor.',
                'Wait until the measurement completes.',
                'Record the displayed systolic and diastolic values.',
                'Record pulse if the device displays it.',
            ],
            'recording' => 'Record both displayed values in mmHg. SYS means systolic blood pressure; DIA means diastolic blood pressure. Record pulse too if displayed.',
            'important' => 'CarePulse records the values you enter for personal monitoring. It does not verify whether the original measurement was taken correctly and does not diagnose high blood pressure.',
        ],
        'weight' => [
            'title' => 'How to measure weight',
            'equipment' => 'A digital weighing scale placed on a firm, level surface.',
            'preparation' => [],
            'steps' => [
                'Place the scale on a firm, flat surface.',
                'Use the same scale where practical.',
                'Remove heavy items such as shoes or bags before measuring.',
                'Stand still and centred on the scale.',
                'Wait until the displayed value stabilises.',
                'Record the value in kilograms.',
            ],
            'recording' => 'Record the displayed value in kilograms. When comparing weight over time, recording measurements under similar conditions can make the history easier to compare.',
            'important' => 'CarePulse stores the value you enter for personal monitoring and does not assess BMI or set weight targets.',
        ],
        'heart_rate' => [
            'title' => 'How to record heart rate',
            'equipment' => 'A device capable of displaying heart rate, such as an appropriate monitor, or another method you already use to obtain a reading.',
            'preparation' => [],
            'steps' => [
                'If recording a resting heart rate, allow yourself to settle before recording.',
                "Follow the measuring device's instructions.",
                'Wait for the displayed reading to stabilise.',
                'Record the value in beats per minute (bpm).',
                'Select the relevant context when available, such as resting or after activity.',
            ],
            'recording' => 'Record the value in beats per minute (bpm) and select the relevant context when available.',
            'important' => 'CarePulse records the value you enter and does not interpret the reading or provide target heart-rate zones.',
        ],
    ];
    $isGlucose = $measurementType === 'blood_glucose';
    $isPressure = $measurementType === 'blood_pressure';
    $isNewHeartRate = $measurementType === 'heart_rate' && $measurement === null;
    $primaryPrefill = $measurementType === 'oxygen_saturation' && $measurement
        ? (int) $measurement->value_primary
        : ($measurement?->value_primary ?? $pulsePrefill);
    $isActivityContext = in_array($measurementType, ['blood_pressure', 'heart_rate'], true);
    $storedLocalTime = \App\Support\DisplayTime::localInput($measurement?->measured_at);
    $measuredDate = old('measured_date', $datePrefill ?? ($storedLocalTime ? substr($storedLocalTime, 0, 10) : ''));
    $measuredTime = old('measured_time', $storedLocalTime ? substr($storedLocalTime, 11, 5) : '');
    $earliestDate = now()->setTimezone(config('app.display_timezone'))->subDays(3)->format('Y-m-d');
    if ($measurement !== null && $storedLocalTime && $storedLocalTime < $earliestDate.'T00:00') {
        $earliestDate = substr($storedLocalTime, 0, 10);
    }
    $latestDate = now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
@endphp

<style>
    .health-update-selection { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; margin-top: 1rem; }
    .health-update-option { display: grid; align-content: start; justify-items: start; gap: .45rem; border: 1px solid var(--cp-border); border-radius: .7rem; background: var(--cp-surface); padding: 1rem; }
    .health-update-option > a { display: grid; gap: .25rem; color: var(--cp-text); text-decoration: none; }
    .health-update-option > a:focus-visible, .health-update-option > a:hover { text-decoration: underline; text-underline-offset: .15em; }
    .health-update-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-top: 1.25rem; }
    .health-update-field { display: grid; align-content: start; gap: .4rem; }
    .health-update-field-wide { grid-column: 1 / -1; }
    .health-update-form-grid label { font-weight: 650; }
    .health-update-form-grid input, .health-update-form-grid select, .health-update-form-grid textarea { width: 100%; min-height: 2.75rem; border: 1px solid var(--cp-input-border, #6d827c); border-radius: .5rem; padding: .6rem .75rem; background: var(--cp-surface); color: var(--cp-text); font: inherit; }
    .health-update-form-grid textarea { min-height: 6rem; resize: vertical; }
    .health-update-help { margin: 0; color: var(--cp-muted); font-size: .875rem; line-height: 1.5; }
    .health-update-error { margin: 0; color: var(--cp-danger); font-size: .875rem; }
    .health-update-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1.25rem; }
    .health-update-actions .button { cursor: pointer; }
    .health-update-actions .secondary { border: 1px solid var(--cp-border); background: transparent; color: var(--cp-text) !important; }
    .health-update-form-grid :focus-visible, .health-update-actions :focus-visible, .health-update-selection :focus-visible { outline: 3px solid var(--cp-primary); outline-offset: 3px; }
    .bp-ocr-panel { display: grid; gap: .65rem; margin: 1rem 0; border: 1px solid var(--cp-border); border-radius: .65rem; padding: 1rem; background: var(--cp-surface); }
    .bp-ocr-panel h4 { margin: 0; color: var(--cp-text); }
    .bp-ocr-panel p { margin: 0; }
    .bp-ocr-file { display: grid; gap: .4rem; font-weight: 650; }
    .bp-ocr-file input { width: 100%; min-height: 2.75rem; color: var(--cp-text); }
    .bp-ocr-actions { display: flex; flex-wrap: wrap; gap: .6rem; }
    .bp-ocr-preview { max-width: 100%; max-height: 18rem; object-fit: contain; justify-self: start; border-radius: .5rem; }
    .bp-ocr-preview[hidden] { display: none; }
    .bp-ocr-panel :focus-visible { outline: 3px solid var(--cp-primary); outline-offset: 3px; }
    .bp-reading-fields { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
    .bp-reading-check { display: grid; gap: .75rem; }
    .bp-reading-check > button { justify-self: start; }
    .bp-reading-check > [hidden] { display: none; }
    .bp-reading-review { display: grid; gap: .65rem; border: 1px solid var(--cp-border); border-radius: .5rem; padding: 1rem; background: var(--cp-surface); }
    .bp-reading-review[hidden] { display: none; }
    .bp-reading-review h4, .bp-reading-review p { margin: 0; }
    .bp-pulse-neutral { color: var(--cp-muted); }
    .bp-pulse-normal { color: #18794e; }
    .bp-pulse-caution { color: #8a5a00; }
    .bp-pulse-warning { color: #b42318; }
    .bp-pulse-neutral, .bp-pulse-normal, .bp-pulse-caution, .bp-pulse-warning { border-left: .25rem solid currentColor; padding-left: .75rem; font-weight: 650; }
    .bp-pulse-acknowledgement { display: grid; gap: .45rem; border-radius: .5rem; padding: .75rem; background: var(--cp-surface-alt, rgba(180, 35, 24, .06)); }
    .bp-pulse-acknowledgement[hidden] { display: none; }
    .bp-pulse-acknowledgement label { display: flex; align-items: flex-start; gap: .55rem; font-weight: 650; cursor: pointer; }
    .bp-pulse-acknowledgement input { width: 1.1rem; height: 1.1rem; min-height: 1.1rem; margin-top: .15rem; flex: 0 0 auto; }
    @media (max-width: 640px) { .health-update-form-grid, .bp-reading-fields { grid-template-columns: 1fr; } .health-update-field-wide { grid-column: auto; } }
</style>

@if (! $measurementType && ! $measurement)
    <h3>Choose a measurement</h3>
    <div class="health-update-selection" @if ($embedded) data-border-spotlight="measurement" data-spotlight-intensity="1" @endif>
        @foreach (array_intersect_key(\App\Models\HealthMeasurement::LABELS, array_flip(\App\Models\HealthMeasurement::TYPES)) as $type => $label)
            @php
                $selectionUrl = $embedded
                    ? route('my-health', array_filter(['month' => request('month'), 'date' => request('date'), 'type' => $type, 'add' => 1])) . '#add-update'
                    : route('health-records.create', ['type' => $type]);
            @endphp
            <article class="health-update-option">
                <a href="{{ $selectionUrl }}"><strong>{{ $label }}</strong><span class="muted">{{ \App\Models\HealthMeasurement::UNITS[$type] }}</span></a>
                <button class="button secondary" type="button" data-measurement-guide="{{ $type }}" data-measurement-guide-title="{{ $guides[$type]['title'] }}">How to measure</button>
            </article>
        @endforeach
    </div>
@else
    <h3>{{ $measurement ? 'Edit ' : '' }}{{ \App\Models\HealthMeasurement::LABELS[$measurementType] }}</h3>
    @unless ($measurement)
        <button class="button secondary" type="button" data-measurement-guide="{{ $measurementType }}" data-measurement-guide-title="{{ $guides[$measurementType]['title'] }}">How to measure</button>
    @endunless
    @if ($isPressure && ! $measurement)
        <section class="bp-ocr-panel" aria-labelledby="bp-ocr-heading" data-bp-ocr data-ocr-url="{{ route('my-health.blood-pressure-ocr') }}">
            <h4 id="bp-ocr-heading">Scan blood pressure monitor</h4>
            <p class="health-update-help">OCR reads the values displayed by your monitor. It does not verify whether the blood pressure measurement itself was taken correctly.</p>
            <x-measurement-image-upload id="bp-ocr-image" label="Upload blood-pressure image" kind="blood-pressure" />
            <p class="health-update-help">Use a sharp, upright photo tightly framed around the full display, with minimal glare. Review and edit the scanned readings in the form below before saving.</p>
            <div class="bp-ocr-actions">
                <button class="button secondary" type="button" data-bp-ocr-scan>Scan blood pressure monitor</button>
            </div>
        </section>
    @endif
    @if ($isNewHeartRate)
        <x-oximeter-scanner />
    @endif

    <form method="POST" action="{{ $measurement ? route('health-measurements.update', $measurement) : route('health-records.store') }}" data-guide-protect-unsaved @if ($isPressure) data-blood-pressure-form="true" novalidate @endif>
        @csrf
        @if ($measurement)
            @method('PUT')
        @endif
        @if ($embedded && ! $measurement)
            <input type="hidden" name="return_to" value="my-health">
        @endif
        <input type="hidden" name="measurement_type" value="{{ $measurementType }}">

        @if ($isPressure)
            <x-blood-pressure-high-guidance :hidden="true" />
        @endif

        <div class="health-update-form-grid">
            @if ($isPressure)
                <div class="bp-reading-fields health-update-field-wide">
            @endif
            <div class="health-update-field">
                <label for="value_primary">{{ $isPressure ? 'Systolic' : \App\Models\HealthMeasurement::LABELS[$measurementType] }} <span class="muted">({{ \App\Models\HealthMeasurement::UNITS[$measurementType] }})</span></label>
                <input id="value_primary" name="value_primary" type="number" inputmode="{{ $measurementType === 'oxygen_saturation' ? 'numeric' : 'decimal' }}" step="{{ $measurementType === 'oxygen_saturation' ? '1' : '0.01' }}" min="{{ $isPressure ? '60' : ($measurementType === 'oxygen_saturation' ? '1' : '0') }}" @if ($isPressure) max="260" aria-describedby="systolic-reading-error" @elseif ($measurementType === 'oxygen_saturation') max="100" @endif @if ($isPressure && $errors->has('value_primary')) aria-invalid="true" @endif value="{{ old('value_primary', $primaryPrefill) }}" required>
                @if ($isPressure)
                    <p id="systolic-reading-error" class="health-update-error" role="alert" data-bp-systolic-error>@error('value_primary'){{ $message }}@enderror</p>
                @else
                    @error('value_primary') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
                @endif
            </div>

            @if ($isNewHeartRate)
                <div class="health-update-field">
                    <label for="oxygen_saturation">Oxygen saturation <span class="muted">(%, optional)</span></label>
                    <input id="oxygen_saturation" type="text" inputmode="numeric" autocomplete="off" aria-describedby="oxygen-save-help">
                    <p id="oxygen-save-help" class="health-update-help">SpO₂ is shown for review only. It is not submitted or saved. Save measurement records Heart Rate only.</p>
                </div>
            @endif

            @if ($isPressure)
                <div class="health-update-field">
                    <label for="value_secondary">Diastolic <span class="muted">(mmHg)</span></label>
                    <input id="value_secondary" name="value_secondary" type="number" inputmode="decimal" step="0.01" min="40" max="215" aria-describedby="diastolic-reading-error" @if ($errors->has('value_secondary')) aria-invalid="true" @endif value="{{ old('value_secondary', $measurement?->value_secondary) }}" required>
                    <p id="diastolic-reading-error" class="health-update-error" role="alert" data-bp-diastolic-error>@error('value_secondary'){{ $message }}@enderror</p>
                </div>
                <div class="health-update-field">
                    <label for="bp_ocr_pulse">Pulse <span class="muted">(bpm, optional)</span></label>
                    <input id="bp_ocr_pulse" type="text" inputmode="numeric" autocomplete="off" aria-describedby="bp-pulse-help">
                    <p id="bp-pulse-help" class="health-update-help">Pulse is used for this reading check only and is not saved in your health history.</p>
                </div>
                </div>
                <div class="bp-reading-check health-update-field-wide">
                    <button class="button secondary" type="button" aria-controls="bp-measurement-review" data-bp-check-reading>Check Reading</button>
                    <p class="health-update-help" role="status" aria-live="polite" hidden data-bp-check-status></p>
                    <section id="bp-measurement-review" class="bp-reading-review" role="status" aria-live="polite" aria-atomic="true" aria-labelledby="bp-measurement-review-heading" hidden data-bp-reading-review>
                        <h4 id="bp-measurement-review-heading">Measurement Review</h4>
                        <p data-bp-review-pressure></p>
                        <p data-bp-review-pulse></p>
                        <div class="bp-pulse-acknowledgement" hidden data-bp-pulse-acknowledgement>
                            <label for="bp-pulse-review-ack">
                                <input id="bp-pulse-review-ack" type="checkbox" data-bp-pulse-checkbox>
                                <span>I have reviewed the displayed readings and understand this warning.</span>
                            </label>
                        </div>
                        <p class="health-update-help">One measurement alone cannot diagnose hypertension. A typical pulse does not confirm that a blood pressure reading is safe.</p>
                        <p class="health-update-help">Rest quietly for at least five minutes, with your back supported, feet flat and arm supported at heart level. Avoid talking. For home monitoring, take two measurements at least one minute apart.</p>
                        <p class="health-update-help">Incorrect digit? Edit it or rescan the photo. Unsuitable measuring conditions? Take a new reading on the monitor. Rescanning the same photo does not produce a new measurement.</p>
                        <p class="health-update-help">American Heart Association guidance: <a href="https://www.heart.org/en/health-topics/high-blood-pressure/the-facts-about-high-blood-pressure/all-about-heart-rate-pulse" target="_blank" rel="noopener noreferrer">Adult resting pulse</a> · <a href="https://www.heart.org/en/health-topics/high-blood-pressure/understanding-blood-pressure-readings/monitoring-your-blood-pressure-at-home" target="_blank" rel="noopener noreferrer">Home blood pressure measurement</a>.</p>
                    </section>
                </div>
            @endif

            <div class="health-update-field">
                <label for="measured_date">Date measured <span class="muted">(Malaysia date)</span></label>
                <input id="measured_date" name="measured_date" type="date" min="{{ $earliestDate }}" max="{{ $latestDate }}" value="{{ $measuredDate }}" required>
                @error('measured_date') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="health-update-field">
                <label for="measured_time">Time measured <span class="muted">(Malaysia time)</span></label>
                <x-time-wheel label="Measurement time" :minute-step="1">
                    <input id="measured_time" name="measured_time" type="time" value="{{ $measuredTime }}" required
                        aria-describedby="measured-time-errors" @if ($errors->has('measured_time') || $errors->has('measured_at')) aria-invalid="true" @endif>
                </x-time-wheel>
                <div id="measured-time-errors">
                    @error('measured_time') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
                    @error('measured_at') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($isGlucose || $isActivityContext)
                <div class="health-update-field">
                    <label for="measurement_context">{{ $isGlucose ? 'Measurement context' : 'Context' }} <span class="muted">(optional)</span></label>
                    <select id="measurement_context" name="measurement_context">
                        <option value="">Not specified</option>
                        @foreach ($isGlucose ? \App\Models\HealthMeasurement::GLUCOSE_CONTEXTS : \App\Models\HealthMeasurement::ACTIVITY_CONTEXTS as $value => $label)
                            <option value="{{ $value }}" @selected(old('measurement_context', $measurement?->measurement_context) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('measurement_context') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
                </div>
            @endif

            @if ($isGlucose)
                <div class="health-update-field">
                    <label for="meal_context">Meal context <span class="muted">(optional)</span></label>
                    <select id="meal_context" name="meal_context">
                        <option value="">Not specified</option>
                        @foreach (\App\Models\HealthMeasurement::MEAL_CONTEXTS as $value => $label)
                            <option value="{{ $value }}" @selected(old('meal_context', $measurement?->meal_context) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('meal_context') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="health-update-field health-update-field-wide">
                <label for="notes">Notes <span class="muted">(optional)</span></label>
                <textarea id="notes" name="notes" maxlength="2000">{{ old('notes', $measurement?->notes) }}</textarea>
                @error('notes') <p class="health-update-error" role="alert">{{ $message }}</p> @enderror
            </div>
        </div>

        <p class="health-update-help">You may enter a measurement taken within the last 3 days. Please use the actual date and time the measurement was taken.</p>
        <p class="health-update-help">CarePulse stores the value you provide for your personal history. It does not interpret this measurement or run a diabetes prediction.</p>
        <div class="health-update-actions">
            <button class="button" type="submit">{{ $measurement ? 'Save changes' : 'Save measurement' }}</button>
            @if ($embedded)
                <a class="button secondary" href="{{ route('my-health', array_filter(['month' => request('month'), 'date' => request('date')])) }}#add-update">Cancel</a>
            @elseif ($measurement)
                <a class="button secondary" href="{{ route('my-health', ['month' => \App\Support\DisplayTime::format($measurement->measured_at, 'Y-m'), 'date' => \App\Support\DisplayTime::format($measurement->measured_at, 'Y-m-d')]) }}">Cancel</a>
            @else
                <a class="button secondary" href="{{ route('my-health') }}">Cancel</a>
            @endif
        </div>
    </form>
@endif

<x-measurement-guidance :guides="$guides" />
