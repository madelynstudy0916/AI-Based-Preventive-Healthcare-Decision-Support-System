<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CdcAssessment
{
    public const MODEL = 'cdc_logistic_regression';

    public const VERSION = 'cdc-lr-10-v2.0.0';

    public const DATASET = 'diabetes_binary_health_indicators_BRFSS2015.csv';

    public const FEATURE_LABELS = [
        'HighBP' => 'Reported high blood pressure', 'HighChol' => 'Reported high cholesterol',
        'CholCheck' => 'Cholesterol check within five years', 'BMI' => 'Body mass index',
        'Smoker' => 'Lifetime cigarette exposure', 'Stroke' => 'Reported stroke history',
        'HeartDiseaseorAttack' => 'Reported coronary disease / heart attack', 'PhysActivity' => 'Leisure physical activity',
        'Fruits' => 'Daily fruit frequency', 'Veggies' => 'Daily vegetable frequency',
        'HvyAlcoholConsump' => 'Survey heavy-alcohol category', 'AnyHealthcare' => 'Healthcare coverage',
        'NoDocbcCost' => 'Cost barrier to seeing a doctor', 'GenHlth' => 'Self-rated general health',
        'MentHlth' => 'Poor mental-health days', 'PhysHlth' => 'Poor physical-health days',
        'DiffWalk' => 'Serious walking difficulty', 'Sex' => 'Survey sex category',
        'Age' => 'Age band', 'Education' => 'US education category', 'Income' => 'US household-income category',
    ];

    public const FEATURES = [
        'HighBP', 'HighChol', 'BMI', 'Smoker', 'PhysActivity',
        'Fruits', 'Veggies', 'GenHlth', 'Sex', 'Age',
    ];

    public const LEGACY_FEATURES = [
        'HighBP', 'HighChol', 'CholCheck', 'BMI', 'Smoker', 'Stroke',
        'HeartDiseaseorAttack', 'PhysActivity', 'Fruits', 'Veggies',
        'HvyAlcoholConsump', 'AnyHealthcare', 'NoDocbcCost', 'GenHlth',
        'MentHlth', 'PhysHlth', 'DiffWalk', 'Sex', 'Age', 'Education', 'Income',
    ];

    public const AGE_BANDS = [
        1 => '18–24 years', 2 => '25–29 years', 3 => '30–34 years',
        4 => '35–39 years', 5 => '40–44 years', 6 => '45–49 years',
        7 => '50–54 years', 8 => '55–59 years', 9 => '60–64 years',
        10 => '65–69 years', 11 => '70–74 years', 12 => '75–79 years', 13 => '80 years or older',
    ];

    /** @return array<string, array{title: string, guidance: string, questions: array}> */
    private function legacySections(): array
    {
        $yesNo = [0 => 'No', 1 => 'Yes', 'unknown' => 'Not sure / prefer not to answer'];
        $binary = fn (string $label, string $help): array => ['label' => $label, 'help' => $help, 'options' => $yesNo];

        return [
            'about' => [
                'title' => 'About you',
                'guidance' => 'The model uses age bands, a recorded sex category and body mass index. These describe survey inputs, not your identity or a diagnosis. Use measurements you already know. If an answer is unavailable, pause and return when you can answer accurately.',
                'questions' => [
                    'Sex' => ['label' => 'Which recorded sex category applies for this survey input?', 'help' => 'The original survey supports only female (0) and male (1). This limited model input is not a judgement about gender identity. Prefer not to answer has no supported numeric encoding; we cannot score an assessment with that answer.', 'options' => [0 => 'Female', 1 => 'Male', 'unknown' => 'Prefer not to answer']],
                    'age_years' => ['label' => 'How old are you, in completed years?', 'help' => 'The survey covers adults aged 18 and over. For example, age 35 maps to the 35–39 band. Ages 80 and over share the final band. The category code is not your age.', 'min' => 18, 'max' => 120, 'step' => 1, 'unit' => 'years'],
                    'height_cm' => ['label' => 'What is your height?', 'help' => 'Enter centimetres, for example 170. Height and weight calculate BMI; they are not separate model features. If unsure, check a recent reliable measurement.', 'min' => 100, 'max' => 250, 'step' => 'any', 'unit' => 'cm'],
                    'weight_kg' => ['label' => 'What is your weight?', 'help' => 'Enter kilograms, for example 72. BMI = weight ÷ height in metres squared. We show your calculated BMI and round to a whole number (ties to even) to match the prepared training CSV. The supported model BMI is 12–98 kg/m².', 'min' => 20, 'max' => 400, 'step' => 'any', 'unit' => 'kg'],
                ],
            ],
            'medical' => [
                'title' => 'Medical history',
                'guidance' => 'Use what a healthcare professional has told you. These are self-reported history indicators, not new clinical measurements. “No” and “not sure” mean different things. Every model indicator needs a supported answer; no answer is silently replaced by zero.',
                'questions' => [
                    'HighBP' => $binary('Has a healthcare professional ever told you that you have high blood pressure?', 'Report a history of high blood pressure. The source excludes a diagnosis only during pregnancy and borderline/pre-high blood pressure from its yes category. This does not ask for a current blood-pressure reading.'),
                    'HighChol' => $binary('Has a healthcare professional ever told you that your blood cholesterol is high?', 'Use a known test result, not a guess based on diet. If you have never been tested and cannot answer, choose not sure. This records reported cholesterol history.'),
                    'CholCheck' => $binary('Have you had your blood cholesterol checked within the past five years?', 'Answer yes for a test within five years, whether or not the result was high. A test more than five years ago or no test means no. This indicates screening history.'),
                    'Stroke' => $binary('Has a healthcare professional ever told you that you had a stroke?', 'Use your known medical history. Do not infer a stroke from symptoms alone. The model uses a survey-reported history indicator.'),
                    'HeartDiseaseorAttack' => $binary('Have you ever been told you had a heart attack, angina or coronary heart disease?', 'A professional diagnosis of any one counts as yes. Other heart conditions alone do not meet this specific survey indicator. If unsure of a previous diagnosis, check your record.'),
                    'DiffWalk' => $binary('Do you have serious difficulty walking or climbing stairs?', 'This asks about serious difficulty, not simply disliking stairs. It records functional difficulty in the survey. If unsure how to answer, do not substitute an assumed no.'),
                ],
            ],
            'lifestyle' => [
                'title' => 'Lifestyle habits',
                'guidance' => 'Use the stated time periods. Smoking means lifetime cigarette exposure, including former smoking. Activity excludes work. Food questions ask frequency, not serving size. These statistical indicators do not prove that a habit caused an outcome.',
                'questions' => [
                    'Smoker' => $binary('Have you smoked at least 100 cigarettes in your entire life?', 'About five packs of 20 cigarettes counts as 100. Answer yes even if you stopped. This does not mean “are you currently a smoker?” Vaping alone is not cigarette exposure in this variable.'),
                    'PhysActivity' => $binary('During the past 30 days, did you do any physical activity or exercise outside your regular job?', 'Examples include walking for exercise, running, gardening or golf. Exclude activity performed as part of your regular job. Any such leisure activity counts as yes.'),
                    'Fruits' => $binary('Over the past month, did you consume fruit at least once a day on average?', 'The survey total combines fruit and 100% fruit juice; exclude fruit-flavoured drinks. Count occasions, not portions. An apple daily counts as yes; fruit three times a week alone does not.'),
                    'Veggies' => $binary('Over the past month, did you eat vegetables at least once a day on average?', 'The survey combines dried beans, dark-green vegetables, orange vegetables and other vegetables. Exclude fried potatoes, potato chips and rice. Count eating occasions, not portions. A daily vegetable dish counts as yes.'),
                    'HvyAlcoholConsump' => $binary('During the past 30 days, did your average alcohol consumption exceed the survey threshold?', 'Female: more than 7 drinks per week. Male: more than 14 drinks per week. Use average weekly consumption, not a single occasion. A survey drink is about 355 ml beer, 148 ml wine or 44 ml spirits. Non-drinkers answer no. These are survey definitions, not recommended drinking limits.'),
                ],
            ],
            'general' => [
                'title' => 'General health',
                'guidance' => 'Describe your own health. Count days in the past 30 days. A day may count for both mental and physical health. Zero means no poor-health days; it is never a default for an unknown answer.',
                'questions' => [
                    'GenHlth' => ['label' => 'In general, how would you describe your health?', 'help' => 'Choose the description that best reflects your overall health. These are the five original survey categories and are not a clinical rating.', 'options' => [1 => 'Excellent', 2 => 'Very good', 3 => 'Good', 4 => 'Fair', 5 => 'Poor', 'unknown' => 'Not sure / prefer not to answer']],
                    'MentHlth' => ['label' => 'For how many of the past 30 days was your mental health not good?', 'help' => 'Include stress, depression and problems with emotions. Enter a whole number from 0 to 30; for example, 4 days. This does not diagnose a mental health condition. If unsure, pause rather than guessing zero.', 'min' => 0, 'max' => 30, 'step' => 1, 'unit' => 'days'],
                    'PhysHlth' => ['label' => 'For how many of the past 30 days was your physical health not good?', 'help' => 'Include physical illness and injury. Enter a whole number from 0 to 30. Three days with an injury means 3. The model uses a recent self-reported count.', 'min' => 0, 'max' => 30, 'step' => 1, 'unit' => 'days'],
                ],
            ],
            'access' => [
                'title' => 'Healthcare access',
                'guidance' => 'These US questions describe coverage and barriers to care. Malaysia’s public healthcare arrangements differ. A nearby clinic alone does not establish coverage. If the original category cannot be interpreted accurately for your circumstances, choose not sure and stop the assessment.',
                'questions' => [
                    'AnyHealthcare' => $binary('Do you have any kind of healthcare coverage under the survey definition?', 'The US question includes insurance, prepaid plans such as HMOs, and government plans such as Medicare or Indian Health Service. It does not simply ask whether care exists nearby. Malaysian eligibility is not automatically mapped to US plans.'),
                    'NoDocbcCost' => $binary('In the past 12 months, was there a time you needed to see a doctor but could not because of cost?', 'Answer yes if cost prevented a needed visit at least once. Answer no if this did not happen. This records a financial barrier, not a judgement about your healthcare system.'),
                ],
            ],
            'social' => [
                'title' => 'Education and income',
                'guidance' => 'These sensitive inputs use original 2015 US survey categories. There is no validated mapping to Malaysian qualifications or RM income. Current currency conversion does not establish equivalence to 2015 US household income. Continue only if the original categories are directly meaningful and accurate for you; otherwise choose “cannot answer accurately”.',
                'questions' => [
                    'Education' => ['label' => 'What is the highest grade or year of school you completed, using the original US categories?', 'help' => 'GED is a US high-school equivalency qualification. Do not assume SPM, STPM, a Malaysian diploma or a degree is equivalent without a validated mapping. This socioeconomic proxy can introduce bias.', 'options' => [1 => 'Never attended school / kindergarten only', 2 => 'Grades 1–8 (elementary)', 3 => 'Grades 9–11 (some high school)', 4 => 'Grade 12 / GED (high-school graduate)', 5 => 'College 1–3 years (some college / technical school)', 6 => 'College 4 years or more (college graduate)', 'unknown' => 'Cannot answer accurately / prefer not to answer']],
                    'Income' => ['label' => 'Which original US annual household-income category applies, from all sources?', 'help' => 'These are annual household US dollar amounts from the 2015 survey, not monthly income, personal salary or RM bands. No currency conversion or purchasing-power adjustment is provided. This model requires this input; other CarePulse features do not.', 'options' => [1 => 'Less than US$10,000', 2 => 'US$10,000 to less than US$15,000', 3 => 'US$15,000 to less than US$20,000', 4 => 'US$20,000 to less than US$25,000', 5 => 'US$25,000 to less than US$35,000', 6 => 'US$35,000 to less than US$50,000', 7 => 'US$50,000 to less than US$75,000', 8 => 'US$75,000 or more', 'unknown' => 'Cannot answer accurately / prefer not to answer']],
                ],
            ],
        ];
    }

    /** The active four-section questionnaire; legacy definitions are for saved V1 records only. */
    public function sections(): array
    {
        $legacy = $this->legacySections();
        $about = $legacy['about']['questions'];
        $about['Sex']['options'] = [0 => 'Female', 1 => 'Male'];
        $about['Sex']['help'] = 'The source dataset records female (0) and male (1) only. This limited sex variable does not represent all gender identities. If you do not wish to provide a supported answer, you can leave without generating a score.';
        $medical = array_intersect_key($legacy['medical']['questions'], array_flip(['HighBP', 'HighChol']));
        $lifestyle = array_intersect_key($legacy['lifestyle']['questions'], array_flip(['Smoker', 'PhysActivity', 'Fruits', 'Veggies']));
        foreach ($medical as &$question) {
            $question['options'] = [1 => 'Yes', 0 => 'No'];
        }
        unset($question);
        foreach ($lifestyle as &$question) {
            $question['options'] = [1 => 'Yes', 0 => 'No'];
        }
        unset($question);
        $lifestyle['Veggies']['help'] = 'Over the past month, count occasions eating dried beans, dark-green, orange or other vegetables. Examples include kangkung, sawi, carrots or a vegetable dish. Exclude fried potatoes, potato chips and rice. The survey threshold is once a day on average, not a recommended portion size.';
        $general = $legacy['general']['questions']['GenHlth'];
        $general['label'] = 'How would you describe your general health?';
        unset($general['options']['unknown']);

        return [
            'about' => ['title' => 'About You', 'guidance' => 'Age band, recorded sex and body mass index help describe patterns in the source survey. Enter measurements you already know; we calculate BMI for you.', 'questions' => [
                'age_years' => $about['age_years'], 'Sex' => $about['Sex'],
                'height_cm' => $about['height_cm'], 'weight_kg' => $about['weight_kg'],
            ]],
            'medical' => ['title' => 'Health History', 'guidance' => 'Use what a healthcare professional has told you. A reported diagnosis is different from a single measurement. Yes and No are the supported survey answers; use the help below a question if you are unsure.', 'questions' => $medical],
            'lifestyle' => ['title' => 'Lifestyle Habits', 'guidance' => 'Use each question’s original survey definition and time period. For smoking, consider your lifetime exposure. For exercise and food, consider the stated recent period. These are model associations, not medical causes.', 'questions' => $lifestyle],
            'general' => ['title' => 'General Health', 'guidance' => 'Self-rated health is your own overall view of your health. Choose the original survey description that fits best; this is not a clinical rating.', 'questions' => ['GenHlth' => $general]],
        ];
    }

    /** @return array{inputs: array, features: array, bmi: float} */
    public function validate(array $input): array
    {
        $rules = ['diagnosed' => ['required', 'in:no,unknown']];
        $messages = [
            'diagnosed.in' => 'This classifier cannot confirm an existing diagnosis. Please use your existing health information and professional care.',
        ];
        foreach ($this->sections() as $section) {
            foreach ($section['questions'] as $name => $question) {
                $rules[$name] = isset($question['options'])
                    ? ['required', 'integer', 'in:'.implode(',', array_filter(array_keys($question['options']), fn ($key) => is_int($key)))]
                    : ['required', $question['step'] === 1 ? 'integer' : 'numeric', 'between:'.$question['min'].','.$question['max']];
                $messages[$name.'.in'] = 'Choose one of the supported answers, or pause using the question help.';
                $messages[$name.'.integer'] = isset($question['options']) ? $messages[$name.'.in'] : 'Enter a whole number in the stated range.';
                if (isset($question['options'])) {
                    $messages[$name.'.required'] = match ($name) {
                        'Sex' => 'Select Female or Male, or pause the assessment.',
                        'GenHlth' => 'Choose a general-health description.',
                        default => 'Choose Yes or No, or use the question help to pause.',
                    };
                }
            }
        }
        $validator = Validator::make($input, $rules, $messages);
        $validator->after(function ($validator) use ($input, $rules): void {
            foreach (array_keys($rules) as $field) {
                if ($field === 'diagnosed') {
                    continue;
                }
                $value = $input[$field] ?? null;
                if (is_bool($value) || (is_numeric($value) && ! is_finite((float) $value))) {
                    $validator->errors()->add($field, 'Enter a supported numeric answer, not an unknown, boolean or non-finite value.');
                }
            }
        });
        $validated = $validator->validate();
        $bmi = (float) $validated['weight_kg'] / (((float) $validated['height_cm'] / 100) ** 2);
        if (! is_finite($bmi) || $bmi < 12 || $bmi > 98) {
            throw ValidationException::withMessages(['weight_kg' => 'The calculated BMI must be within the supported 12–98 kg/m² range. Check your height and weight.']);
        }
        $features = [];
        foreach (self::FEATURES as $feature) {
            $features[$feature] = match ($feature) {
                'BMI' => (int) round($bmi, 0, PHP_ROUND_HALF_EVEN),
                'Age' => self::ageCategory((int) $validated['age_years']),
                default => (int) $validated[$feature],
            };
        }

        return ['inputs' => $validated, 'features' => $features, 'bmi' => $bmi];
    }

    public static function ageCategory(int $years): int
    {
        return $years < 25 ? 1 : min(13, intdiv($years - 25, 5) + 2);
    }

    public function summary(array $inputs, ?array $featureNames = null): array
    {
        $summary = [];
        foreach ($featureNames === self::LEGACY_FEATURES ? $this->legacySections() : $this->sections() as $key => $section) {
            $answers = [];
            foreach ($section['questions'] as $name => $question) {
                $value = $inputs[$name] ?? null;
                $answers[$question['label']] = $value === null ? 'Not recorded' : ($question['options'][$value] ?? ($value.' '.($question['unit'] ?? '')));
            }
            $summary[$key] = ['title' => $section['title'], 'answers' => $answers];
        }

        return $summary;
    }

    public function featureAnswer(string $feature, int $value): string
    {
        if ($feature === 'Age') {
            return self::AGE_BANDS[$value] ?? 'Unknown age band';
        }
        if ($feature === 'BMI') {
            return $value.' kg/m² (rounded model input)';
        }
        foreach ($this->legacySections() as $section) {
            $question = $section['questions'][$feature] ?? null;
            if ($question !== null) {
                return $question['options'][$value] ?? ($value.' '.($question['unit'] ?? ''));
            }
        }

        return (string) $value;
    }
}
