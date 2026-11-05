<?php

namespace App\Services;

use Cloudinary\Api\Exception\AlreadyExists;
use Cloudinary\Api\Exception\ApiError;
use Cloudinary\Api\Exception\AuthorizationRequired;
use Cloudinary\Api\Exception\BadRequest;
use Cloudinary\Api\Exception\NotAllowed;
use Cloudinary\Api\Exception\NotFound;
use Cloudinary\Api\Exception\RateLimited;
use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

class CloudinaryImageStorage
{
    private const CONNECTION_TIMEOUT_SECONDS = 5;

    private const REQUEST_TIMEOUT_SECONDS = 5;

    private const UPLOAD_TIMEOUT_SECONDS = 12;

    private ?Cloudinary $cloudinary = null;

    /**
     * Upload an application-approved public image using a signed server-side request.
     *
     * @return array{url: string, public_id: string}
     */
    public function upload(UploadedFile $file, string $folder): array
    {
        $path = $file->getRealPath();

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The uploaded image could not be read.');
        }

        try {
            $response = $this->client()->uploadApi()->upload($path, [
                'folder' => trim($folder, '/'),
                'public_id' => (string) Str::uuid(),
                'resource_type' => 'image',
                'overwrite' => false,
            ]);
        } catch (Throwable $exception) {
            $message = $this->sanitisedMessage($exception->getMessage());

            Log::error('Cloudinary image upload failed.', [
                'exception_class' => $exception::class,
                'provider_status' => $this->providerStatus($exception),
                'provider_error' => $exception instanceof ApiError ? $message : null,
                'sanitised_message' => $message,
                'configuration' => $this->configurationPresence(),
                'folder' => trim($folder, '/'),
            ]);

            throw new RuntimeException(
                'The image could not be uploaded to shared storage.',
                0,
                $exception,
            );
        }

        $url = $response['secure_url'] ?? null;
        $publicId = $response['public_id'] ?? null;

        if (
            ! is_string($url)
            || ! Str::startsWith($url, 'https://')
            || ! is_string($publicId)
            || $publicId === ''
        ) {
            throw new RuntimeException('Shared image storage returned an incomplete image reference.');
        }

        return [
            'url' => $url,
            'public_id' => $publicId,
        ];
    }

    public function delete(string $publicId): void
    {
        if ($publicId === '') {
            return;
        }

        try {
            $this->client()->uploadApi()->destroy($publicId, [
                'invalidate' => true,
                'resource_type' => 'image',
            ]);
        } catch (Throwable) {
            throw new RuntimeException('The obsolete shared image could not be removed.');
        }
    }

    private function client(): Cloudinary
    {
        if ($this->cloudinary instanceof Cloudinary) {
            return $this->cloudinary;
        }

        $configuration = config('services.cloudinary');
        $cloudName = $configuration['cloud_name'] ?? null;
        $apiKey = $configuration['api_key'] ?? null;
        $apiSecret = $configuration['api_secret'] ?? null;

        if (
            ! is_string($cloudName) || $cloudName === ''
            || ! is_string($apiKey) || $apiKey === ''
            || ! is_string($apiSecret) || $apiSecret === ''
        ) {
            throw new RuntimeException('Cloudinary image storage is not configured.');
        }

        return $this->cloudinary = new Cloudinary([
            'cloud' => [
                'cloud_name' => $cloudName,
                'api_key' => $apiKey,
                'api_secret' => $apiSecret,
            ],
            'api' => [
                'connection_timeout' => self::CONNECTION_TIMEOUT_SECONDS,
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
                'upload_timeout' => self::UPLOAD_TIMEOUT_SECONDS,
            ],
        ]);
    }

    /**
     * @return array{cloud_name_present: bool, api_key_present: bool, api_secret_present: bool}
     */
    private function configurationPresence(): array
    {
        $configuration = config('services.cloudinary', []);

        return [
            'cloud_name_present' => is_string($configuration['cloud_name'] ?? null)
                && trim($configuration['cloud_name']) !== '',
            'api_key_present' => is_string($configuration['api_key'] ?? null)
                && trim($configuration['api_key']) !== '',
            'api_secret_present' => is_string($configuration['api_secret'] ?? null)
                && trim($configuration['api_secret']) !== '',
        ];
    }

    private function providerStatus(Throwable $exception): ?int
    {
        if (method_exists($exception, 'getResponse')) {
            try {
                $response = $exception->getResponse();

                if ($response instanceof ResponseInterface) {
                    return $response->getStatusCode();
                }
            } catch (Throwable) {
                // Fall back to the Cloudinary exception type below.
            }
        }

        return match ($exception::class) {
            BadRequest::class => 400,
            AuthorizationRequired::class => 401,
            NotAllowed::class => 403,
            NotFound::class => 404,
            AlreadyExists::class => 409,
            RateLimited::class => 429,
            default => ($exception->getCode() >= 100 && $exception->getCode() <= 599)
                ? $exception->getCode()
                : null,
        };
    }

    private function sanitisedMessage(string $message): string
    {
        $message = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message) ?? '';
        $message = preg_replace('~https?://\S+~i', '[redacted-url]', $message) ?? $message;
        $message = preg_replace(
            '~((?:api[_-]?key|api[_-]?secret|password|token|signature))\s*[:=]\s*[^,\s]+~i',
            '$1=[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace('~[A-Za-z]:\\\\[^,\s]+~', '[redacted-path]', $message) ?? $message;

        return Str::limit(trim($message) ?: 'Unknown Cloudinary error', 500);
    }
}
