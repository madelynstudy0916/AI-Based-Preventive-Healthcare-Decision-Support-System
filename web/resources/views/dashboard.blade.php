@extends('layouts.experience')
@section('title', 'Dashboard')
@section('authenticated-navigation', 'true')
@section('navigation')
    <x-app-navigation :unread-notification-count="$unreadNotificationCount" />
@endsection
@section('content')
@php
    $assessmentHistory = $history->filter(fn ($record) => $record->isCdc())->reverse()->values();
    $latestAssessment = $latestCdcAssessment?->isCdc() && $latestCdcAssessment->healthRecord?->isCdc()
        ? $latestCdcAssessment : null;
    $assessmentRecord = $latestAssessment?->healthRecord ?? ($latestRecord?->isCdc() ? $latestRecord : null);
    $assessmentDate = $latestAssessment?->assessment_date ?? $assessmentRecord?->measured_at ?? $assessmentRecord?->assessment_date;
@endphp
<div class="user-dashboard">
    <header class="dashboard-welcome">
        <div>
            <p class="eyebrow"><x-icon name="heart-pulse" size="18" /> Your health overview</p>
            <h1>Hello, {{ $user->name }}</h1>
            <p>Your health information and recent assessments, in one place.</p>
        </div>
        <div class="dashboard-welcome-actions">
            <a class="button" href="{{ route('prediction.create') }}"><x-icon name="plus" size="18" /> Start a new assessment</a>
            <a class="text-action" href="{{ route('health-trends') }}"><x-icon name="chart" size="18" /> View health trends</a>
        </div>
    </header>

    <section class="dashboard-education" aria-labelledby="dashboard-education-heading">
        <div class="dashboard-section-heading">
            <div>
                <h2 id="dashboard-education-heading">Selected for your interests</h2>
                <p>Explore health articles matched to your saved preferences.</p>
            </div>
            <a class="text-action" href="{{ route('education.index') }}">View all articles <x-icon name="arrow" size="18" /></a>
        </div>
        @if (! $educationPreview['has_preferences'])
            <div class="dashboard-education-empty">
                <span class="icon-tile tone-blue"><x-icon name="book" size="22" /></span>
                <div><p>Save a food pattern or activity interest to personalise this section.</p><a class="text-action" href="{{ route('profile.preferences.edit') }}">Set your preferences <x-icon name="arrow" size="16" /></a></div>
            </div>
        @elseif ($educationPreview['cards']->isEmpty())
            <div class="dashboard-education-empty">
                <span class="icon-tile tone-blue"><x-icon name="book" size="22" /></span>
                <div><p>No matching articles are available yet.</p><a class="text-action" href="{{ route('education.index') }}">Browse health education <x-icon name="arrow" size="16" /></a></div>
            </div>
        @else
            <div class="dashboard-education-grid">
                @foreach ($educationPreview['cards'] as $card)
                    <article class="dashboard-education-card">
                        <div class="dashboard-education-card-top">
                            <x-icon name="book" size="20" />
                            <span>{{ implode(' / ', array_column($card['matches'], 'category')) }}</span>
                        </div>
                        <h3>{{ $card['article']->title }}</h3>
                        <div class="dashboard-education-matches">
                            @foreach ($card['matches'] as $match)
                                <p>{{ $match['label'] }}</p>
                            @endforeach
                        </div>
                        <a class="text-action" href="{{ route('education.show', $card['article']) }}">Read article<span class="sr-only">: {{ $card['article']->title }}</span> <x-icon name="arrow" size="16" /></a>
                    </article>
                @endforeach
            </div>
            <p class="dashboard-education-note">As in the article library, dietary restrictions do not affect these matches.</p>
        @endif
    </section>

    <div class="dashboard-assessment-grid">
        <section class="dashboard-panel dashboard-latest" id="latest-assessment-result" aria-labelledby="latest-assessment-heading">
            <div class="dashboard-section-heading">
                <div>
                    <p class="eyebrow">Your latest check-in</p>
                    <h2 id="latest-assessment-heading">Latest health assessment</h2>
                </div>
                <span class="icon-tile tone-teal"><x-icon name="assessment" size="24" /></span>
            </div>
            @if ($assessmentRecord)
                <p class="dashboard-date">
                    <x-icon name="clock" size="16" />
                    <time datetime="{{ $assessmentDate->format('c') }}">{{ \App\Support\DisplayTime::format($assessmentDate, 'j M Y, g:i a') }} MYT</time>
                </p>
                <h3 class="dashboard-summary-heading">Assessment summary</h3>
                <x-dashboard-assessment-summary :result="$latestAssessment" class="dashboard-summary" data-guide-target="dashboard-assessment" />
                <div class="dashboard-inputs-heading">
                    <h3>Measurements from your latest assessment</h3>
                    <p>Saved with this assessment on {{ \App\Support\DisplayTime::format($assessmentDate, 'j M Y') }}.</p>
                </div>
                <dl class="dashboard-inputs">
                    @foreach (\App\Support\DashboardAssessment::inputs($latestAssessment, $assessmentRecord->bmi) as $label => $input)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $input['value'] }}@if ($input['value'] !== 'Not recorded') <span>{{ $input['unit'] }}</span>@endif</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($latestAssessment)
                    <a class="text-action dashboard-detail-link" href="{{ route('prediction.show', $latestAssessment->id) }}">View assessment and explanation <x-icon name="arrow" size="18" /></a>
                @endif
            @else
                <div class="dashboard-empty-assessment" data-guide-target="dashboard-assessment" data-guide-state="empty">
                    <span class="icon-tile tone-blue"><x-icon name="records" size="24" /></span>
                    <h3>No saved assessments yet</h3>
                    <p>Start an assessment using the button above. Your summary and recorded inputs will appear here.</p>
                </div>
            @endif
        </section>

        <aside class="dashboard-panel dashboard-quick-actions" aria-labelledby="quick-actions-heading" data-guide-target="dashboard-quick-actions">
            <p class="eyebrow">Keep everything together</p>
            <h2 id="quick-actions-heading">Quick actions</h2>
            <p>Find the details you need, whenever you need them.</p>
            <ul>
                <li>
                    <a href="{{ route('dashboard') }}#assessment-history">
                        <span class="icon-tile tone-blue"><x-icon name="clock" size="22" /></span>
                        <span><strong>Assessment history</strong><small>Revisit your saved assessments</small></span>
                        <x-icon name="arrow" size="18" />
                    </a>
                </li>
                <li>
                    <a href="{{ route('health-reports.index') }}">
                        <span class="icon-tile tone-teal"><x-icon name="document-download" size="22" /></span>
                        <span><strong>Health reports</strong><small>Review or create a health summary</small></span>
                        <x-icon name="arrow" size="18" />
                    </a>
                </li>
                <li>
                    <a href="{{ route('my-health') }}">
                        <span class="icon-tile tone-lavender"><x-icon name="records" size="22" /></span>
                        <span><strong>My health records</strong><small>Manage your recorded measurements</small></span>
                        <x-icon name="arrow" size="18" />
                    </a>
                </li>
            </ul>
        </aside>
    </div>

    <section class="dashboard-panel dashboard-history" id="assessment-history" aria-labelledby="history-heading">
        <div class="dashboard-section-heading">
            <div>
                <h2 id="history-heading">Assessment history</h2>
                <p>Review your previous assessments, with the most recent first.</p>
            </div>
            <span class="dashboard-history-count">{{ $assessmentHistory->count() }} {{ $assessmentHistory->count() === 1 ? 'assessment' : 'assessments' }} in this period</span>
        </div>
        <p id="dashboard-history-filter-help" class="dashboard-timezone">Filter assessment history only. Your selected articles and latest assessment above are shown independently of this date range.</p>
        <form class="dashboard-filter" method="GET" action="{{ route('dashboard') }}#assessment-history" aria-label="Filter assessment history" aria-describedby="dashboard-history-filter-help dashboard-timezone">
            <div>
                <label for="dashboard-start-date">From date</label>
                <input id="dashboard-start-date" type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" aria-describedby="dashboard-timezone @error('start_date') dashboard-start-error @enderror" @error('start_date') aria-invalid="true" @enderror>
                @error('start_date')<span id="dashboard-start-error" class="dashboard-error" role="alert">{{ $message }}</span>@enderror
            </div>
            <div>
                <label for="dashboard-end-date">To date</label>
                <input id="dashboard-end-date" type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" aria-describedby="dashboard-timezone @error('end_date') dashboard-end-error @enderror" @error('end_date') aria-invalid="true" @enderror>
                @error('end_date')<span id="dashboard-end-error" class="dashboard-error" role="alert">{{ $message }}</span>@enderror
            </div>
            <div class="dashboard-filter-actions">
                <button type="submit">Filter assessment history</button>
                <a class="text-action" href="{{ route('dashboard') }}#assessment-history">Reset</a>
            </div>
        </form>
        <p id="dashboard-timezone" class="dashboard-timezone">Dates and times are shown in Malaysia time (MYT).</p>
        @if ($assessmentHistory->isEmpty())
            <div class="dashboard-history-empty">
                <x-icon name="records" size="28" />
                <h3>{{ empty($filters['start_date']) && empty($filters['end_date']) ? 'Your assessment history starts here' : 'No assessments in this period' }}</h3>
                <p>{{ empty($filters['start_date']) && empty($filters['end_date']) ? 'Saved assessments will appear here after you complete one.' : 'Try a different date range or reset the filters to see all your assessments.' }}</p>
            </div>
        @else
            <div class="dashboard-table-wrap" role="region" tabindex="0" aria-label="Scrollable assessment history">
                <table class="dashboard-table">
                    <caption class="sr-only">Saved health assessment summaries, newest first</caption>
                    <thead>
                        <tr><th scope="col">Assessment date</th><th scope="col">Assessment summary</th><th scope="col">View details</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($assessmentHistory as $record)
                        @php($savedResults = $record->predictionResults->filter(fn ($result) => $result->isCdc())->sortByDesc('id'))
                        @forelse ($savedResults as $savedResult)
                            <tr>
                                <th scope="row"><time datetime="{{ ($record->measured_at ?? $record->assessment_date)->format('c') }}">{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i a') }} MYT</time></th>
                                <td><x-dashboard-assessment-summary :result="$savedResult" /></td>
                                <td><a class="text-action" href="{{ route('prediction.show', $savedResult->id) }}" aria-label="View assessment from {{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i a') }} MYT">View details <x-icon name="arrow" size="16" /></a></td>
                            </tr>
                        @empty
                            <tr>
                                <th scope="row"><time datetime="{{ ($record->measured_at ?? $record->assessment_date)->format('c') }}">{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i a') }} MYT</time></th>
                                <td>No saved result is available for this assessment.</td>
                                <td><span class="dashboard-muted">Details unavailable</span></td>
                            </tr>
                        @endforelse
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="dashboard-about" aria-label="Assessment limitations">
        <p>
            <x-icon name="shield" size="20" />
            <span>This prototype provides health-awareness support, not a diagnosis. Discuss health concerns with a qualified healthcare professional.</span>
        </p>
        <details>
            <summary>About this assessment</summary>
            <div>
                <p>Assessments compare your recorded answers with patterns in a United States health survey. The survey relies on self-reported information. Differences between populations and reporting may introduce bias; this prototype has not been clinically validated or calibrated for Malaysian users.</p>
                <p>The survey separates reports of diabetes from other included statuses, including no diabetes, prediabetes or borderline diabetes, and diabetes reported only during pregnancy. A result in the other survey-status group does not exclude prediabetes or diabetes reported only during pregnancy. Unknown, refused and missing statuses are excluded. An assessment cannot confirm or rule out diabetes, or show your chance of developing it in the future. Results from different assessment methods are not evidence of improvement or worsening health.</p>
                <a class="text-action" href="{{ route('public.ai') }}">Learn how assessments work <x-icon name="arrow" size="16" /></a>
            </div>
        </details>
    </section>
</div>
@endsection
