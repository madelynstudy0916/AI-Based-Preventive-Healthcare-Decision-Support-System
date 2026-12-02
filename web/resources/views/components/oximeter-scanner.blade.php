<section class="bp-ocr-panel" aria-labelledby="oximeter-heading" data-oximeter-ocr data-ocr-url="{{ route('my-health.oximeter-ocr') }}">
    <h4 id="oximeter-heading">Scan finger-clip pulse oximeter</h4>
    <p class="health-update-help">Experimental data-entry aid. Check every value against your physical device before saving. SpO₂ is for temporary review only; Save measurement records Heart Rate only. This is not a certified pulse oximeter or diagnostic tool.</p>
    <p class="health-update-help">Use a sharp photo of the full display with both SpO₂ and PR labels visible. Stacked and side-by-side OLED layouts are supported experimentally; unreadable or ambiguous values are left blank.</p>
    <x-measurement-image-upload id="heart-rate-ocr-image" label="Upload heart-rate image" kind="heart-rate" />
    <div class="bp-ocr-actions"><button class="button secondary" type="button" data-oximeter-scan>Scan oximeter photo</button></div>
    <p class="health-update-help">Read about device limitations in <a href="https://www.fda.gov/consumers/consumer-updates/pulse-oximeter-basics" target="_blank" rel="noopener noreferrer">FDA Pulse Oximeter Basics</a>.</p>
</section>
