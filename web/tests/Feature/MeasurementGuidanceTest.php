<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class MeasurementGuidanceTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_every_guide_preserves_its_original_content_and_heading_order_on_my_health(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('my-health', ['add' => 1]))
            ->assertOk()->assertSee('Close guide')->assertSee('Close measurement guide')
            ->assertDontSee('health-update-guide-dialog');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $originalContentHashes = [
            'blood_glucose' => '2bdd0f870448cf72ba8510d0a4f1073b2a644e26ae4495f2a1d16a8e811d4065',
            'blood_pressure' => '62d02e17f3e6d05850fb6756896bcb63f8823b8ea0b4c3f5317610ed793d335c',
            'weight' => '83cf4a0793eebd53570a7b93fe0ce0548339cb9a1553bb51e4e65834c7a7ca45',
            'heart_rate' => 'ab444fd0f8161b190f6e9b27841893f7272860697b31be7438767f2e132636cf',
        ];

        $this->assertSame(1, $xpath->query('//dialog[@data-measurement-guide-dialog]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@data-measurement-guide-dialog]/header')->length);
        $this->assertSame(1, $xpath->query('//dialog[@data-measurement-guide-dialog]/div[@data-measurement-guide-content]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@data-measurement-guide-dialog]/footer')->length);
        foreach ($originalContentHashes as $type => $hash) {
            $template = $xpath->query('//template[@data-measurement-guide-template="'.$type.'"]')->item(0);
            $headings = $xpath->query('.//h3', $template);
            $this->assertSame(['What you need', 'Before measuring', 'Steps', 'What to record', 'Important'], array_map(fn ($heading) => $heading->textContent, iterator_to_array($headings)));
            foreach ($xpath->query('.//*[@aria-hidden="true"]', $template) as $decoration) {
                $decoration->parentNode?->removeChild($decoration);
            }
            $this->assertSame($hash, hash('sha256', preg_replace('/\s+/u', ' ', trim($template->textContent))), $type.' guide content must remain unchanged');
        }

        if (getenv('CAREPULSE_UI_PREVIEW') === '1') {
            $directory = storage_path('framework/testing/measurement-guidance-ui');
            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            file_put_contents($directory.'/my-health.html', $response->getContent());
        }
    }

    public function test_standalone_measurement_entry_uses_the_same_shared_modal(): void
    {
        $this->actingAs(User::factory()->create())->get(route('health-records.create', ['type' => 'weight']))
            ->assertOk()->assertSee('class="cp-dialog measurement-guide-dialog"', false)
            ->assertSee('class="measurement-guide-body"', false)->assertSee('Close guide')
            ->assertDontSee('health-update-guide-dialog');
    }
}
