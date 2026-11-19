@props(['guides'])

@php($measurementIcons = ['blood_glucose' => 'droplet', 'blood_pressure' => 'pulse', 'weight' => 'scale', 'heart_rate' => 'heart'])

<dialog class="cp-dialog measurement-guide-dialog" data-measurement-guide-dialog aria-labelledby="measurement-guide-title">
    <header class="measurement-guide-header">
        <div class="measurement-guide-heading">
            <span class="measurement-guide-icon" aria-hidden="true">
                @foreach ($measurementIcons as $type => $icon)
                    <x-icon :name="$icon" size="22" data-measurement-guide-icon="{{ $type }}" hidden />
                @endforeach
            </span>
            <h2 id="measurement-guide-title" data-measurement-guide-title></h2>
        </div>
        <button type="button" class="measurement-guide-close secondary" data-measurement-guide-close aria-label="Close measurement guide" autofocus><x-icon name="x-circle" size="22" /></button>
    </header>
    <div id="measurement-guide-content" class="measurement-guide-body" data-measurement-guide-content role="region" aria-labelledby="measurement-guide-title" tabindex="0"></div>
    <footer class="measurement-guide-footer">
        <button type="button" class="button" data-measurement-guide-close>Close guide</button>
    </footer>
</dialog>

@foreach ($guides as $type => $guide)
    <template data-measurement-guide-template="{{ $type }}">
        <section class="measurement-guide-equipment">
            <h3>What you need</h3>
            <p>{{ $guide['equipment'] }}</p>
        </section>
        <section class="measurement-guide-preparation">
            <h3>Before measuring</h3>
            @if (! empty($guide['preparation']))
                <ul class="measurement-guide-checklist">
                    @foreach ($guide['preparation'] as $item)
                        <li><x-icon name="check" size="18" /><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            @else
                <p>Follow the instructions for your device or usual method.</p>
            @endif
        </section>
        <section class="measurement-guide-method">
            <h3>Steps</h3>
            <ol class="measurement-guide-steps" role="list">
                @foreach ($guide['steps'] as $step)
                    <li><span class="measurement-guide-step-number" aria-hidden="true">{{ $loop->iteration }}</span><span>{{ $step }}</span></li>
                @endforeach
            </ol>
        </section>
        <section class="measurement-guide-recording">
            <h3>What to record</h3>
            <p>{{ $guide['recording'] }}</p>
        </section>
        <section class="measurement-guide-important">
            <h3>Important</h3>
            <p>{{ $guide['important'] }}</p>
        </section>
    </template>
@endforeach
