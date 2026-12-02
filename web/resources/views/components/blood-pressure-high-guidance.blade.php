@props(['hidden' => false])

<aside class="blood-pressure-high-guidance" role="status" aria-live="polite" aria-atomic="true" @if ($hidden) hidden @endif data-bp-high-guidance>
    <h4>Very high reading guidance</h4>
    <p>A systolic reading above 180 mmHg or a diastolic reading above 120 mmHg is very high. The number alone does not confirm a diagnosis.</p>
    <p><strong>If you have chest pain, shortness of breath, weakness, vision changes or difficulty speaking, get emergency medical help now. Do not wait to remeasure.</strong></p>
    <p>If you have no concerning symptoms, wait at least one minute and measure again. If it remains very high, contact a healthcare professional promptly.</p>
    <p>Saving this reading does not mean it is safe.</p>
</aside>
