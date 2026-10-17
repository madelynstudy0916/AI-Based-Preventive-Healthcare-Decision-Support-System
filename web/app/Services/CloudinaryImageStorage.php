<?php

namespace App\Services;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CloudinaryImageStorage
{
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
        } catch (Throwable) {
            throw new RuntimeException('The image could not be uploaded to shared storage.');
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
        ]);
    }
}
