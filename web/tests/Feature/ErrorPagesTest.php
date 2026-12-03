<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_custom_errors_keep_their_status_content_and_safe_actions_without_a_database(): void
    {
        config([
            'app.debug' => false,
            'database.default' => 'error_page_database_must_not_be_used',
        ]);

        $pages = [
            403 => ['403', 'ACCESS DENIED', 'Access denied', 'You don’t have permission to access this page.', 'Return to Dashboard'],
            419 => ['419', 'PAGE EXPIRED', 'This page has expired', 'Please reopen the page and try again. If you were completing a form, some information may need to be entered again.', 'Reload Page'],
            500 => ['500', 'SERVER ERROR', 'Something went wrong', 'We couldn’t complete your request. Please try again later.', 'Go to Home'],
        ];

        foreach ($pages as $status => $content) {
            Route::get('/__test-errors/'.$status, fn () => abort($status, 'Private diagnostic detail'));

            $response = $this->get('/__test-errors/'.$status)
                ->assertStatus($status)
                ->assertSee($content[1])
                ->assertSee($content[2])
                ->assertSee($content[3])
                ->assertSee($content[4])
                ->assertSee('class="carepulse-error-tv__digit1">'.$content[0][0].'</div>', false)
                ->assertSee('class="carepulse-error-tv__digit2">'.$content[0][1].'</div>', false)
                ->assertSee('class="carepulse-error-tv__digit3">'.$content[0][2].'</div>', false)
                ->assertSee('aria-hidden="true"', false)
                ->assertDontSee('Private diagnostic detail');

            if ($status === 403 || $status === 500) {
                $response->assertSee('href="'.url('/').'"', false);
            }
        }

        Route::get('/__test-errors/not-found', fn () => abort(404));
        $this->get('/__test-errors/not-found')
            ->assertNotFound()
            ->assertSee('NOT FOUND')
            ->assertSee('Page not found')
            ->assertSee('We couldn’t find this page. The link may be incorrect or the page may have been removed.')
            ->assertSee('Go to Home')
            ->assertSee('class="carepulse-error-tv__digit1">4</div>', false)
            ->assertSee('class="carepulse-error-tv__digit2">0</div>', false)
            ->assertSee('class="carepulse-error-tv__digit3">4</div>', false)
            ->assertSee('href="'.url('/').'"', false);
    }

    public function test_expired_page_reopens_only_a_same_origin_get_destination(): void
    {
        config(['app.debug' => false]);
        Route::get('/__test-errors/expired', fn () => abort(419));

        $this->withHeader('Referer', url('/prediction/review?section=health'))
            ->get('/__test-errors/expired')
            ->assertStatus(419)
            ->assertSee('href="'.url('/prediction/review?section=health').'"', false);

        $this->withHeader('Referer', 'https://external.example/private')
            ->get('/__test-errors/expired')
            ->assertStatus(419)
            ->assertSee('href="'.url('/').'"', false)
            ->assertDontSee('external.example');
    }

    public function test_json_errors_remain_json_without_rendering_the_html_error_view(): void
    {
        config([
            'app.debug' => false,
            'database.default' => 'error_page_database_must_not_be_used',
        ]);
        Route::get('/__test-json-forbidden', fn () => abort(403));

        $this->get('/__test-json-not-found', ['Accept' => 'application/json'])
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertDontSee('carepulse-error-tv');

        $this->get('/__test-json-forbidden', ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonStructure(['message'])
            ->assertDontSee('carepulse-error-tv');
    }
}
