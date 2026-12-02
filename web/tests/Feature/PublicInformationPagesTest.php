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
            ->assertSee('Random Forest')
            ->assertSee('CDC Behavioral Risk Factor Surveillance System (BRFSS), 2015')
            ->assertSee('441,456')
            ->assertSee('295,016')
            ->assertSee('21,655 respondents')
            ->assertSee('61.6%')
            ->assertSee('85.4%')
            ->assertSee('not a diagnosis')
            ->assertSee('rule-based service')
            ->assertSee('https://www.cdc.gov/brfss/about/index.htm', false)
            ->assertSee('https://scikit-learn.org/stable/modules/ensemble.html#forest', false)
            ->assertDontSee('will be shown here')
            ->assertDontSee('The final input variables will reflect')
            ->assertDontSee('The selected model and its supporting evidence will be published')
            ->assertDontSee('pending verification')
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

    public function test_ai_page_describes_the_verified_model_inputs_and_target_classes(): void
    {
        $this->get(route('public.ai'))
            ->assertOk()
            ->assertSee('high blood pressure')
            ->assertSee('high cholesterol')
            ->assertSee('Body mass index (BMI)')
            ->assertSee('Moderate-equivalent minutes of non-work physical activity per week')
            ->assertSee('Fruit frequency per day')
            ->assertSee('Vegetable frequency per day')
            ->assertSee('Class 1')
            ->assertSee('Class 0')
            ->assertSee('Diabetes predicted')
            ->assertSee('Diabetes not predicted')
            ->assertSee('pregnancy')
            ->assertDontSee('Logistic Regression')
            ->assertDontSee('Pima');
    }
}
