<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CdcLifestyleAssessment
{
    public const MODEL = 'cdc_random_forest';

    public const VERSION = 'cdc-rf-lifestyle-prototype-v1.0.0';

    public const SCHEMA = 'cdc_lifestyle_v1';

    public const ENCODER = 'brfss2015-cv4-encoder-v1';

    public const ENCODER_SIGNATURE = 'f705afd23f812010e9590f4b969bcc8abdd932ee49c8735c0150d471451c2438';

    public const THRESHOLD = 0.34274159778638547;

    public const ARTIFACT = '8a0607eddf6e4237a5ab05a0b189fe24f15215684ecd29fd575dee6bbd338c07';

    public const DATASET = 'CDC BRFSS 2015 matched lifestyle cohort';

    public const DATASET_IDENTIFIER = 'sha256:0317a9aa6208edccb0cb958b12955310ba5afc366188ff7c8baa039f3d143170';

    public const FEATURES = ['HighBP', 'HighChol', 'BMI', 'Smoker', 'ActivityMinutes', 'FruitFrequency', 'VegetableFrequency', 'GenHlth', 'Sex', 'Age'];

    public const FOODS = [
        'FRUITJU1' => ['100% pure fruit juice', 'Exclude sweetened fruit drinks; count drinking frequency, not cups.'],
        'FRUIT1' => ['Fruit, excluding juice', 'Include fresh, frozen or canned fruit; exclude jam and fruit preserves.'],
        'FVBEANS' => ['Beans, lentils and soy foods', 'Include tofu, lentils and cooked or canned beans; exclude long green beans.'],
        'FVGREEN' => ['Dark-green vegetables', 'For example spinach, broccoli or dark leafy greens.'],
        'FVORANG' => ['Orange vegetables', 'For example carrots, pumpkin and sweet potato.'],
        'VEGETAB1' => ['Other vegetables', 'Include non-fried white potato or vegetable juice. Exclude categories already counted, fried potatoes, rice, grains and condiments.'],
    ];

    public function activities(): array
    {
        return json_decode(file_get_contents(base_path('../ML/cdc_activity_codes.json')), true, flags: JSON_THROW_ON_ERROR)['activities'];
    }

    public function validate(array $inputs): array
    {
        $rules = [
            'diagnosed' => ['required', Rule::in(['no', 'unknown'])],
            'Sex' => ['required', 'integer', Rule::in([0, 1])],
            'age_years' => ['required', 'integer', 'between:18,99'],
            'height_cm' => ['required', 'numeric', 'between:100,250'],
            'weight_kg' => ['required', 'numeric', 'between:20,400'],
            'HighBP' => ['required', 'integer', Rule::in([0, 1])],
            'HighChol' => ['required', 'integer', Rule::in([0, 1])],
            'Smoker' => ['required', 'integer', Rule::in([0, 1])],
            'GenHlth' => ['required', 'integer', 'between:1,5'],
            'activity_any' => ['required', Rule::in(['yes', 'no'])],
            'activities' => ['exclude_unless:activity_any,yes', 'required', 'array', 'size:2'],
            'diet' => ['required', 'array:'.implode(',', array_keys(self::FOODS))],
        ];
        $codes = array_keys($this->activities());
        foreach ([0, 1] as $index) {
            $prefix = 'activities.'.$index;
            $rules[$prefix] = ['exclude_unless:activity_any,yes', 'required', 'array:code,frequency,period,hours,minutes'];
            $rules[$prefix.'.code'] = ['exclude_unless:activity_any,yes', 'required', 'integer', Rule::in($index === 0 ? $codes : [...$codes, 88])];
            $unused = ($inputs['activity_any'] ?? null) !== 'yes' || ($index === 1 && (string) data_get($inputs, $prefix.'.code') === '88');
            foreach (['frequency' => ['integer', 'between:1,99'], 'period' => [Rule::in(['week', 'month'])], 'hours' => ['integer', 'between:0,9'], 'minutes' => ['integer', 'between:0,59']] as $field => $validation) {
                $rules[$prefix.'.'.$field] = [Rule::excludeIf($unused), 'required', ...$validation];
            }
        }
        foreach (self::FOODS as $field => $definition) {
            $prefix = 'diet.'.$field;
            $rules[$prefix] = ['required', 'array:mode,count,period'];
            $rules[$prefix.'.mode'] = ['required', Rule::in(['frequency', 'never', 'less_monthly'])];
            $unused = data_get($inputs, $prefix.'.mode') !== 'frequency';
            $rules[$prefix.'.count'] = [Rule::excludeIf($unused), 'required', 'integer', 'between:1,99'];
            $rules[$prefix.'.period'] = [Rule::excludeIf($unused), 'required', Rule::in(['day', 'week', 'month'])];
        }
        $validated = Validator::make($inputs, $rules, [
            'in' => 'Choose a known supported answer. Unknown cannot be replaced with No or zero.',
            'required' => 'Please complete this question with an answer you know.',
        ])->validate();
        $validated['activities'] ??= [];
        if ($validated['activity_any'] === 'no') {
            $validated['activities'] = [];
        } else {
            foreach ($validated['activities'] as &$record) {
                if ((string) $record['code'] === '88') {
                    $record = ['code' => $record['code']];
                }
            }
            unset($record);
        }
        foreach ($validated['diet'] as &$record) {
            if ($record['mode'] !== 'frequency') {
                $record = ['mode' => $record['mode']];
            }
        }
        unset($record);
        $bmi = (float) $validated['weight_kg'] / (((float) $validated['height_cm'] / 100) ** 2);
        if (! is_finite($bmi) || $bmi < 12 || $bmi > 98) {
            throw ValidationException::withMessages(['weight_kg' => 'Check height and weight: calculated BMI must be within the supported 12–98 kg/m².']);
        }

        return $validated;
    }

    public function sharedFeatures(array $inputs): array
    {
        $age = (int) $inputs['age_years'];
        $bmi = (float) $inputs['weight_kg'] / (((float) $inputs['height_cm'] / 100) ** 2);

        return ['HighBP' => (int) $inputs['HighBP'], 'HighChol' => (int) $inputs['HighChol'], 'BMI' => (int) round($bmi, 0, PHP_ROUND_HALF_EVEN),
            'Smoker' => (int) $inputs['Smoker'], 'GenHlth' => (int) $inputs['GenHlth'], 'Sex' => (int) $inputs['Sex'],
            'Age' => $age <= 24 ? 1 : min(13, 2 + intdiv($age - 25, 5))];
    }

    public function summary(array $inputs, array $features, float $bmi): array
    {
        $activities = $this->activities();
        $activity = ['Non-work activity in the past month' => ($inputs['activity_any'] ?? '') === 'yes' ? 'Yes' : 'No'];
        foreach ($inputs['activities'] ?? [] as $index => $record) {
            $code = (int) $record['code'];
            $activity['Activity '.($index + 1)] = $code === 88 ? 'No other activity' : ($activities[$code][0].': '.$record['frequency'].' times/'.$record['period'].', '.$record['hours'].' h '.$record['minutes'].' min each time');
        }
        $activity['CDC moderate-equivalent activity'] = $this->featureAnswer('ActivityMinutes', $features['ActivityMinutes']);
        $diet = [];
        foreach (self::FOODS as $field => [$label, $help]) {
            $record = $inputs['diet'][$field];
            $diet[$label] = match ($record['mode']) {
                'never' => 'Never', 'less_monthly' => 'Less than once a month',
                default => $record['count'].' times/'.$record['period'],
            };
        }
        $diet['Combined fruit frequency'] = $this->featureAnswer('FruitFrequency', $features['FruitFrequency']);
        $diet['Combined vegetable frequency'] = $this->featureAnswer('VegetableFrequency', $features['VegetableFrequency']);

        return [
            'about' => ['title' => 'About you', 'answers' => ['Survey sex category' => (int) $inputs['Sex'] === 1 ? 'Male' : 'Female', 'Age' => $inputs['age_years'].' years', 'Height' => $inputs['height_cm'].' cm', 'Weight' => $inputs['weight_kg'].' kg', 'Calculated BMI' => number_format($bmi, 2).' kg/m² (model code '.$features['BMI'].')']],
            'health' => ['title' => 'Health history', 'answers' => ['Reported high blood pressure' => (int) $inputs['HighBP'] === 1 ? 'Yes' : 'No', 'Reported high cholesterol' => (int) $inputs['HighChol'] === 1 ? 'Yes' : 'No', 'At least 100 lifetime cigarettes' => (int) $inputs['Smoker'] === 1 ? 'Yes' : 'No', 'General health' => $this->featureAnswer('GenHlth', $features['GenHlth'])]],
            'activity' => ['title' => 'Physical activity', 'answers' => $activity],
            'diet' => ['title' => 'Fruit and vegetables', 'answers' => $diet],
        ];
    }

    public function featureAnswer(string $feature, mixed $value): string
    {
        return match ($feature) {
            'ActivityMinutes' => number_format((float) $value, 0).' moderate-equivalent min/week',
            'FruitFrequency', 'VegetableFrequency' => number_format((float) $value, 2).' times/day',
            default => (new CdcAssessment)->featureAnswer($feature, $value),
        };
    }
}
