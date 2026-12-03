<?php

namespace App\Services;

use App\Models\ArticleReadingActivity;
use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class UserChecklist
{
    public static function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfWeek(CarbonImmutable::MONDAY);
    }

    public function forUser(User $user): array
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfDay();
        $week = self::weekStart();
        $measurements = $user->healthMeasurements()->where('measured_at', '>=', $today->utc())
            ->where('measured_at', '<', $today->addDay()->utc())
            ->where('measured_at', '<=', now())
            ->where(function (Builder $valid): void {
                foreach (HealthMeasurement::TYPES as $type) {
                    $valid->orWhere(function (Builder $reading) use ($type): void {
                        $reading->where('measurement_type', $type)->where('unit', HealthMeasurement::UNITS[$type])
                            ->whereBetween('value_primary', [0, in_array($type, ['blood_glucose', 'weight'], true) ? 1000 : 400]);
                        if ($type === 'blood_pressure') {
                            $reading->whereBetween('value_secondary', [0, 400]);
                        }
                    });
                }
            })->select('measurement_type')->selectRaw('MAX(measured_at) AS completed_at')->groupBy('measurement_type')->get()->keyBy('measurement_type');
        $completed = [];
        foreach (['glucose' => 'blood_glucose', 'body' => 'weight', 'pressure' => 'blood_pressure', 'heart' => 'heart_rate'] as $key => $type) {
            $completed[$key] = isset($measurements[$type]) ? CarbonImmutable::parse($measurements[$type]->getRawOriginal('completed_at'), 'UTC') : null;
        }

        // The retained manual-update endpoint writes only submitted fields. It
        // requires an explicit measurement time here; assessment copies never count.
        $manual = $user->healthRecords()->whereNull('assessment_type')->whereDoesntHave('predictionResults')
            ->whereNotNull('health_information_submitted_at')->where('measured_at', '>=', $today->utc())
            ->where('measured_at', '<', $today->addDay()->utc())->where('measured_at', '<=', now())
            ->latest('measured_at')->get(['glucose', 'bmi', 'measured_at']);
        foreach ($manual as $record) {
            foreach (['glucose' => 'glucose', 'body' => 'bmi'] as $key => $field) {
                if (is_numeric($record->{$field}) && is_finite((float) $record->{$field}) && (float) $record->{$field} >= 0
                    && ($completed[$key] === null || $record->measured_at->greaterThan($completed[$key]))) {
                    $completed[$key] = $record->measured_at;
                }
            }
        }
        $assessment = $user->predictionResults()->whereIn('model_name', [CdcAssessment::MODEL, CdcLifestyleAssessment::MODEL])
            ->whereIn('predicted_outcome', [0, 1])->whereBetween('model_score', [0, 1])
            ->where('assessment_date', '>=', $week->utc())->where('assessment_date', '<', $week->addWeek()->utc())
            ->where('assessment_date', '<=', now())
            ->whereHas('healthRecord', fn (Builder $record) => $record->where('user_id', $user->id)->where('assessment_type', 'cdc'))
            ->latest('assessment_date')->first(['assessment_date']);
        $reading = ArticleReadingActivity::where('user_id', $user->id)->where('completed_at', '>=', $week->utc())
            ->where('completed_at', '<', $week->addWeek()->utc())->where('completed_at', '<=', now())->latest('completed_at')->first(['completed_at']);

        $daily = [];
        foreach (['glucose' => ['Record blood glucose.', 'blood_glucose'], 'body' => ['Record body measurements / BMI.', 'weight'],
            'pressure' => ['Record blood pressure.', 'blood_pressure'], 'heart' => ['Record heart rate.', 'heart_rate']] as $key => [$title, $type]) {
            $daily[] = $this->item($key, $title, $completed[$key], route('health-records.create', ['type' => $type]), 'Record now',
                $key === 'body' ? 'Record today’s weight in My Health.' : 'No qualifying measurement for today.');
        }
        $weekly = [
            $this->item('assessment', 'Complete a diabetes assessment.', $assessment?->assessment_date, route('prediction.create'), 'Start assessment', 'No saved completed assessment this week.'),
            $this->item('article', 'Read one health article.', $reading?->completed_at, route('education.index'), 'Explore articles', 'No qualifying article activity this week.'),
        ];

        return ['period_key' => $today->toDateString().'|'.$week->toDateString(), 'timezone' => 'Asia/Kuala_Lumpur',
            'groups' => [
                ['id' => 'today', 'title' => 'Today', 'dates' => $today->format('l, j M Y').' (MYT)', 'items' => $daily,
                    'summary' => 'Today: '.count(array_filter($daily, fn ($item) => $item['completed'])).' of 4 completed.'],
                ['id' => 'week', 'title' => 'This week', 'dates' => $week->format('j M').' - '.$week->addDays(6)->format('j M Y').' (MYT)', 'items' => $weekly,
                    'summary' => 'This week: '.count(array_filter($weekly, fn ($item) => $item['completed'])).' of 2 completed.'],
            ]];
    }

    private function item(string $id, string $title, mixed $time, string $url, string $action, string $pending): array
    {
        return ['id' => $id, 'title' => $title, 'completed' => $time !== null,
            'status' => $time === null ? $pending : 'Completed '.DisplayTime::format($time).' MYT', 'url' => $url, 'action' => $action];
    }
}
