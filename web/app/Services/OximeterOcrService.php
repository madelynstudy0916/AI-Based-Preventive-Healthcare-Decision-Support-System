<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class OximeterOcrService
{
    /** @return array{status:int,payload:array<string,mixed>} */
    public function scan(UploadedFile $image): array
    {
        $baseUrl = rtrim((string) config('services.ml_api.url'), '/');
        $url = parse_url($baseUrl);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'http'
            || ! in_array($url['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)
            || isset($url['user']) || isset($url['query']) || isset($url['fragment'])) {
            return $this->failure(503);
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(90)
                ->withOptions(['allow_redirects' => false])
                ->attach('image', $image->get(), 'oximeter.'.$image->extension(), ['Content-Type' => $image->getMimeType()])
                ->post($baseUrl.'/ocr/pulse-oximeter');
        } catch (ConnectionException) {
            return $this->failure(503);
        }

        if (! $response->successful()) {
            return $this->failure($response->status() === 422 ? 422 : 503);
        }
        $result = $response->json();
        if (! is_array($result) || ($result['success'] ?? null) !== true || ($result['needs_review'] ?? null) !== true) {
            return $this->failure(422);
        }
        $pulse = $this->reading($result['pulse_rate'] ?? null, 400);
        $oxygen = $this->reading($result['oxygen_saturation'] ?? null, 100);
        if ($pulse === null && $oxygen === null) {
            return $this->failure(422);
        }

        return ['status' => 200, 'payload' => [
            'success' => true, 'pulse_rate' => $pulse, 'oxygen_saturation' => $oxygen, 'needs_review' => true,
        ]];
    }

    private function reading(mixed $value, int $max): ?int
    {
        return is_int($value) && $value >= 1 && $value <= $max ? $value : null;
    }

    private function failure(int $status): array
    {
        return ['status' => $status, 'payload' => ['success' => false, 'message' => $status === 422
            ? 'Could not clearly read the labelled oximeter display. Try another photo or enter the values manually.'
            : 'Image scanning is temporarily unavailable. You can still enter the values manually.']];
    }
}
