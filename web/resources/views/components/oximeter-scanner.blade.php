<section class="bp-ocr-panel" aria-labelledby="oximeter-heading" data-oximeter-ocr data-ocr-url="{{ route('my-health.oximeter-ocr') }}">
    <h4 id="oximeter-heading">Scan finger-clip pulse oximeter</h4>
    <p class="health-update-help">Experimental data-entry aid. Check every value against your physical device before saving. SpO₂ is for temporary review only; Save measurement records Heart Rate only. This is not a certified pulse oximeter or diagnostic tool.</p>
    <p class="health-update-help">Use a sharp photo of the full display with both SpO₂ and PR labels visible. Stacked and side-by-side OLED layouts are supported experimentally; unreadable or ambiguous values are left blank.</p>
    <label class="bp-ocr-file" for="oximeter-image">Take a photo or choose an image
        <input id="oximeter-image" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" data-oximeter-file>
    </label>
    <p class="health-update-help">JPEG, PNG or WEBP, up to 2 MB. Scanning never saves a measurement.</p>
    <img class="bp-ocr-preview" alt="Selected pulse oximeter photo" hidden data-oximeter-preview>
    <div class="bp-ocr-actions"><button class="button secondary" type="button" data-oximeter-scan>Scan oximeter photo</button></div>
    <p class="bp-ocr-status" role="status" aria-live="polite" data-oximeter-status></p>
    <p class="health-update-help">Read about device limitations in <a href="https://www.fda.gov/consumers/consumer-updates/pulse-oximeter-basics" target="_blank" rel="noopener noreferrer">FDA Pulse Oximeter Basics</a>.</p>
</section>
