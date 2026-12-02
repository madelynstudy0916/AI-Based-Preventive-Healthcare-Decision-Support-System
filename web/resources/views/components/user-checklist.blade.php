@once
@if (auth()->check() && ! auth()->user()->isAdmin() && in_array(\App\Http\Middleware\EnsureUserIsNotAdmin::class, request()->route()?->gatherMiddleware() ?? [], true))
    @php
        try {
            $checklistState = app(\App\Services\UserChecklist::class)->forUser(auth()->user());
        } catch (\Illuminate\Database\QueryException $exception) {
            $checklistState = null;
        }
    @endphp
    <div class="cp-checklist-widget" data-user-checklist data-checklist-url="{{ route('checklist.show') }}">
        <section class="cp-checklist-panel" id="user-checklist-panel" role="dialog" aria-modal="false" aria-labelledby="user-checklist-title" tabindex="-1" hidden>
            <header class="cp-checklist-panel-heading">
                <h2 id="user-checklist-title">Your checklist</h2>
                <button type="button" class="cp-checklist-close secondary" data-checklist-close aria-label="Close your checklist">&times;</button>
            </header>
            <p class="cp-checklist-intro">CarePulse activity reminders, at your pace. These are not medical requirements.</p>
            <p class="cp-checklist-message" data-checklist-message role="status" aria-live="polite" @if ($checklistState) hidden @endif>Your checklist is temporarily unavailable. Try opening it again.</p>
            <div data-checklist-content>
                @if ($checklistState)
                    @foreach ($checklistState['groups'] as $group)
                        <section class="cp-checklist-group" aria-labelledby="checklist-{{ $group['id'] }}-heading">
                            <h3 id="checklist-{{ $group['id'] }}-heading">{{ $group['title'] }}</h3>
                            <p class="cp-checklist-dates">{{ $group['dates'] }}</p>
                            <p class="cp-checklist-progress">{{ $group['summary'] }}</p>
                            <ul>
                                @foreach ($group['items'] as $item)
                                    <li data-checklist-item="{{ $item['id'] }}" data-completed="{{ $item['completed'] ? 'true' : 'false' }}">
                                        <span class="cp-checklist-indicator" aria-hidden="true"><span></span><svg viewBox="0 0 24 24"><path d="M4 12L10 18L20 6" /></svg></span>
                                        <div><strong>{{ $item['title'] }}</strong><span class="sr-only">{{ $item['completed'] ? 'Completed' : 'Not completed' }}.</span><p class="cp-checklist-item-status">{{ $item['status'] }}</p>@unless ($item['completed'])<a href="{{ $item['url'] }}">{{ $item['action'] }}</a>@endunless</div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                @endif
            </div>
            <p class="cp-checklist-footnote">Article activity requires 30 active seconds and visiting every section through the final section. This records engagement, not reading comprehension.</p>
        </section>
        <div class="cp-checklist-controls">
            <button class="cp-checklist-fab" type="button" data-checklist-toggle data-guide-target="daily-checklist-toggle" aria-label="Open your checklist" aria-expanded="false" aria-controls="user-checklist-panel"><span class="cp-checklist-fab-face"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 6 2 2 3-4M11 6h10M3 13l2 2 3-4M11 13h10M3 20l2 2 3-4M11 20h10" /></svg></span></button>
            <button class="cp-checklist-fab" type="button" data-checklist-top aria-label="Back to top"><span class="cp-checklist-fab-face"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7" /></svg></span></button>
        </div>
        <script type="application/json" data-checklist-initial>{!! \Illuminate\Support\Js::encode($checklistState) !!}</script>
    </div>
@endif
@endonce
