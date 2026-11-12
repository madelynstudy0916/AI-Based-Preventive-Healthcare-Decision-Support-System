<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class BloodPressureOcrService
{
    private const UNREADABLE = "We couldn't clearly read the monitor display.\nTry another photo with:\n- the full display visible\n- the camera directly in front of the screen\n- good lighting\n- minimal glare\n- sharp focus\nYou can also enter the values manually.";

    private const UNAVAILABLE = 'Image scanning is temporarily unavailable. You can still enter the blood pressure values manually.';

    /** @return array{status:int,payload:array<string,mixed>} */
    public function scan(UploadedFile $image): array
    {
        $baseUrl = rtrim((string) config('services.ml_api.url'), '/');
        $url = parse_url($baseUrl);
        if (! is_array($url)
            || ! in_array($url['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)
            || ($url['scheme'] ?? '') !== 'http'
            || isset($url['user'])
            || isset($url['query'])
            || isset($url['fragment'])) {
            return $this->unavailable();
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(90)
                ->withOptions(['allow_redirects' => false])
                ->attach(
                    'image',
                    $image->get(),
                    'blood-pressure-monitor.'.$image->extension(),
                    ['Content-Type' => $image->getMimeType()],
                )
                ->post($baseUrl.'/ocr/blood-pressure');
        } catch (ConnectionException) {
            return $this->unavailable();
        }

        if ($response->status() === 422) {
            return ['status' => 422, 'payload' => ['success' => false, 'message' => self::UNREADABLE]];
        }
        if (! $response->successful()) {
            return $this->unavailable();
        }

        $result = $response->json();
        if (! is_array($result)
            || ($result['success'] ?? null) !== true
            || ($result['needs_review'] ?? null) !== true
            || ! $this->isReading($result['systolic'] ?? null)
            || ! $this->isReading($result['diastolic'] ?? null)
            || ! $this->isOptionalReading($result['pulse'] ?? null)) {
            return ['status' => 422, 'payload' => ['success' => false, 'message' => self::UNREADABLE]];
        }

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'systolic' => $result['systolic'],
                'diastolic' => $result['diastolic'],
                'pulse' => $result['pulse'],
                'needs_review' => true,
            ],
        ];
    }

    private function isReading(mixed $value): bool
    {
        return is_int($value) && $value >= 0 && $value <= 400;
    }

    private function isOptionalReading(mixed $value): bool
    {
        return $value === null || $this->isReading($value);
    }

    /** @return array{status:int,payload:array<string,mixed>} */
    private function unavailable(): array
    {
        return ['status' => 503, 'payload' => ['success' => false, 'message' => self::UNAVAILABLE]];
    }
}
