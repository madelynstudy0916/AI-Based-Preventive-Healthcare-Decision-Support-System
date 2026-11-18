@props(['sections', 'label' => 'Evaluation sections'])

<nav class="evaluation-section-nav" data-evaluation-navigation aria-label="{{ $label }}">
    <div class="evaluation-section-strip" data-section-strip>
        <button type="button" class="secondary evaluation-section-scroll-button" data-section-scroll="previous" aria-label="Scroll section links left" aria-controls="evaluation-section-links" hidden><span aria-hidden="true">‹</span></button>
        <div class="evaluation-section-window" data-section-window>
            <div class="evaluation-section-links" id="evaluation-section-links" data-section-links>
                @foreach ($sections as $id => $title)
                    <a href="#{{ $id }}">{{ $title }}</a>
                @endforeach
            </div>
        </div>
        <button type="button" class="secondary evaluation-section-scroll-button" data-section-scroll="next" aria-label="Scroll section links right" aria-controls="evaluation-section-links" hidden><span aria-hidden="true">›</span></button>
    </div>
    <div class="evaluation-section-picker" data-section-picker>
        <span class="evaluation-section-picker-label" id="evaluation-section-picker-label">Jump to section</span>
        <button type="button" class="secondary evaluation-section-trigger" data-section-trigger aria-expanded="false" aria-controls="evaluation-section-menu" aria-labelledby="evaluation-section-picker-label evaluation-section-current">
            <x-icon name="records" size="18" />
            <span id="evaluation-section-current" data-section-current>{{ collect($sections)->first() }}</span>
            <x-icon name="chevron-down" size="18" class="evaluation-section-chevron" />
        </button>
        <div class="evaluation-section-menu" id="evaluation-section-menu" data-section-menu hidden>
            <p class="evaluation-section-menu-title" id="evaluation-section-menu-label">Jump to section</p>
            <ul aria-labelledby="evaluation-section-menu-label">
                @foreach ($sections as $id => $title)
                    <li>
                        <a href="#{{ $id }}" class="evaluation-section-option" data-section-label="{{ $title }}">
                            <span class="evaluation-section-number">{{ \Illuminate\Support\Str::before($title, ' ') }}</span>
                            <span class="evaluation-section-option-label">{{ \Illuminate\Support\Str::after($title, ' ') }}</span>
                            <x-icon name="check" size="18" class="evaluation-section-option-check" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</nav>
