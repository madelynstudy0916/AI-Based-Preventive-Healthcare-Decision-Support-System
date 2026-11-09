<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicInformationPagesTest extends TestCase
{
    public function test_information_pages_and_about_page_are_public(): void
    {
        $this->get(route('public.ai'))
            ->assertOk()
            ->assertSee('How Our AI Works')
            ->assertSee('data-reveal', false)
            ->assertSee('Final dataset details will be shown here once the selected assessment model is finalised and verified.')
            ->assertSee('Final held-out evaluation results will be displayed after the selected model is finalised and verified.')
            ->assertDontSee('Pima');

        $this->get(route('public.privacy'))
            ->assertOk()
            ->assertSee('Privacy &amp; My Health Data', false)
            ->assertSee('data-reveal', false)
            ->assertSee('encrypted by Laravel');

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('About CarePulse')
            ->assertSee('data-reveal', false)
            ->assertSee('How Our AI Works')
            ->assertDontSee('Pima Indian women aged 21 and older');
    }

    public function test_public_footer_links_to_all_information_pages(): void
    {
        $this->get(route('public.ai'))
            ->assertOk()
            ->assertSee('href="'.route('about').'"', false)
            ->assertSee('href="'.route('public.ai').'"', false)
            ->assertSee('href="'.route('public.privacy').'"', false)
            ->assertSee('Privacy &amp; My Health Data', false);
    }

    public function test_ai_page_shows_no_unverified_model_metrics_or_metadata(): void
    {
        $this->get(route('public.ai'))
            ->assertOk()
            ->assertSee('The final input variables will reflect the selected validated prototype model configuration.')
            ->assertDontSee('Accuracy')
            ->assertDontSee('ROC-AUC:')
            ->assertDontSee('Logistic Regression');
    }
}
