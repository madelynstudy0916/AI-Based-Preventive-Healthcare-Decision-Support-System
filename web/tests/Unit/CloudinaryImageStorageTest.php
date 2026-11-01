<?php

namespace Tests\Unit;

use App\Services\CloudinaryImageStorage;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class CloudinaryImageStorageTest extends TestCase
{
    public function test_cloudinary_client_uses_bounded_connection_and_request_timeouts(): void
    {
        Config::set('services.cloudinary', [
            'cloud_name' => 'test-cloud',
            'api_key' => 'test-key',
            'api_secret' => 'test-secret',
            'folder' => 'carepulse/educational-articles',
        ]);

        $storage = new CloudinaryImageStorage;
        $clientMethod = new \ReflectionMethod($storage, 'client');
        $clientMethod->setAccessible(true);
        $cloudinary = $clientMethod->invoke($storage);
        $uploadApi = $cloudinary->uploadApi();
        $apiClientProperty = (new \ReflectionClass($uploadApi))->getProperty('apiClient');
        $apiClientProperty->setAccessible(true);
        $apiClient = $apiClientProperty->getValue($uploadApi);
        $httpClient = $apiClient->httpClient;
        $apiConfigProperty = (new \ReflectionClass($apiClient))->getProperty('api');
        $apiConfigProperty->setAccessible(true);
        $apiConfig = $apiConfigProperty->getValue($apiClient);

        $this->assertSame(
            'https://api.cloudinary.com/v1_1/test-cloud/image/upload',
            $uploadApi->getUploadUrl('image'),
        );
        $this->assertNull($httpClient->getConfig('proxy'));
        $this->assertTrue($httpClient->getConfig('verify'));
        $this->assertSame(5, $httpClient->getConfig('connect_timeout'));
        $this->assertSame(5, $httpClient->getConfig('timeout'));
        $this->assertSame(12, $apiConfig->uploadTimeout);
    }
}
