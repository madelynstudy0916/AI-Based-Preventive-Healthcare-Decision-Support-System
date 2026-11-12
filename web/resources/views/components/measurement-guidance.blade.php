@props(['guides'])

<dialog class="cp-dialog measurement-guide-dialog health-update-guide-dialog" data-measurement-guide-dialog aria-labelledby="measurement-guide-title" aria-describedby="measurement-guide-content">
    <div class="measurement-guide-content health-update-guide-content">
        <div class="measurement-guide-header health-update-guide-header">
            <h2 id="measurement-guide-title" data-measurement-guide-title></h2>
            <button type="button" class="button secondary" data-measurement-guide-close aria-label="Close measurement guide">Close</button>
        </div>
        <div id="measurement-guide-content" data-measurement-guide-content></div>
    </div>
</dialog>

@foreach ($guides as $type => $guide)
    <template data-measurement-guide-template="{{ $type }}">
        <section>
            <h3>What you need</h3>
            <p>{{ $guide['equipment'] }}</p>
        </section>
        <section>
            <h3>Before measuring</h3>
            @if (! empty($guide['preparation']))
                <ul>
                    @foreach ($guide['preparation'] as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @else
                <p>Follow the instructions for your device or usual method.</p>
            @endif
        </section>
        <section>
            <h3>Steps</h3>
            <ol>
                @foreach ($guide['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </section>
        <section>
            <h3>What to record</h3>
            <p>{{ $guide['recording'] }}</p>
        </section>
        <section class="measurement-guide-important">
            <h3>Important</h3>
            <p>{{ $guide['important'] }}</p>
        </section>
    </template>
@endforeach
