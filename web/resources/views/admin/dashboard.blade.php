<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Admin Dashboard" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <x-admin-navigation />
    <main id="main-content" class="admin-dashboard" data-admin-dashboard data-endpoint="{{ route('admin.dashboard') }}">
        @if (session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
        <header class="admin-dashboard-heading admin-entrance">
            <div><p class="eyebrow admin-eyebrow"><span></span> Platform overview</p><h1>Admin Dashboard</h1><p>Monitor user activity, educational content and platform performance.</p></div>
            <div class="admin-heading-actions">
                <span class="admin-date"><x-icon name="calendar" size="18" /> {{ $date }} <span class="sr-only">Malaysia time</span></span>
                <div class="admin-heading-buttons">
                    <a class="button admin-create" href="{{ route('admin.articles.create') }}"><x-icon name="plus" size="18" /> Create Article</a>
                    @if (auth()->user()->isSuperAdmin())
                        <a class="button-secondary admin-create-admin" href="{{ route('admin.admins.create') }}"><x-icon name="user-plus" size="18" /> Create Admin</a>
                    @endif
                </div>
            </div>
        </header>
        <section class="admin-stats" aria-label="Platform statistics">
            @php
                $stats = [
                    ['label' => 'Total Registered Users', 'value' => $totalUsers, 'icon' => 'users', 'detail' => '+'.number_format($newUsersToday).' registered today', 'tag' => 'Lifetime', 'route' => route('admin.users.index'), 'link_label' => 'View all users'],
                    ['label' => 'New Users Today', 'value' => $newUsersToday, 'icon' => 'user-plus', 'detail' => 'Registrations since midnight MYT', 'tag' => 'Today'],
                    ['label' => 'Total Articles', 'value' => $totalArticles, 'icon' => 'book', 'detail' => number_format($publishedArticles).' Published Â· '.number_format($draftArticles).' Drafts', 'tag' => 'Lifetime', 'route' => route('admin.articles.index'), 'link_label' => 'Manage articles'],
                    ['label' => 'Published Today', 'value' => $publishedToday, 'icon' => 'check', 'detail' => 'Based on publication date Â· MYT', 'tag' => 'Today'],
                ];
            @endphp
            @foreach ($stats as $stat)
                <x-card :as="isset($stat['route']) ? 'a' : 'article'" :href="$stat['route'] ?? null" class="admin-stat admin-entrance {{ isset($stat['route']) ? 'admin-stat-link' : '' }}" style="--entrance-delay: {{ $loop->index * 45 }}ms">
                    <div class="admin-stat-top"><span class="admin-icon-tile"><x-icon :name="$stat['icon']" size="21" /></span><span class="admin-stat-scope">{{ $stat['tag'] }}</span></div>
                    <h2>{{ $stat['label'] }}</h2><p class="admin-stat-value">{{ number_format($stat['value']) }}</p><p class="admin-stat-detail">{{ $stat['detail'] }}</p>
                    @if (isset($stat['route']))
                        <span class="admin-stat-link-label"><span>{{ $stat['link_label'] }}</span><x-icon name="arrow" size="16" class="admin-stat-link-arrow" /></span>
                    @endif
                </x-card>
            @endforeach
        </section>
        <div class="admin-reporting admin-entrance">
            <div><h2>Activity & insights</h2><p data-period-range>{{ $activity['range'] }}</p></div>
            <form method="GET" action="{{ route('admin.dashboard') }}" class="admin-periods" data-period-form aria-label="Reporting period">
                @foreach (['today' => 'Today', '7d' => 'Last 7 Days', '30d' => 'Last 30 Days'] as $key => $label)
                    <button class="secondary" type="submit" name="period" value="{{ $key }}" aria-pressed="{{ $activity['period'] === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </form>
            <form method="GET" action="{{ route('admin.dashboard.report') }}" class="admin-report-form" data-report-form data-async-submit>
                <input type="hidden" name="period" value="{{ $activity['period'] }}" data-report-period>
                <button class="button-secondary" type="submit" data-report-button><x-icon name="document-download" size="18" /> Generate report</button>
            </form>
        </div>
        <p class="admin-loading-message" data-period-status aria-live="polite"></p>
        <div class="admin-activity-columns">
            <div class="admin-dashboard-column admin-dashboard-column--left">
                <x-card class="admin-panel admin-entrance" aria-labelledby="registration-heading">
                    <div class="admin-panel-heading"><div><h2 id="registration-heading">User Registration Trend</h2><p>New regular users across the selected period.</p></div><span class="admin-panel-icon"><x-icon name="chart" size="21" /></span></div>
                    <p class="admin-chart-summary"><strong data-period-registrations>{{ number_format($activity['registrations']) }}</strong> registrations <span>during selected period</span></p>
                    <div data-registration-chart data-async-region>@include('admin.partials.registration-chart')</div>
                </x-card>
                <x-card class="admin-panel admin-entrance" aria-labelledby="engagement-heading">
                    <div class="admin-panel-heading"><div><h2 id="engagement-heading">User Engagement Overview</h2><p>Completed health assessments, in aggregate.</p></div><span class="admin-panel-icon"><x-icon name="pulse" size="21" /></span></div>
                    <dl class="admin-engagement">
                        <div><dt>Users Who Have Completed an Assessment</dt><dd>{{ number_format($engagedUsers) }}</dd><dd class="admin-engagement-detail">Distinct regular users Â· all time</dd></div>
                        <div data-async-region><dt>Assessments During Selected Period</dt><dd data-period-assessments>{{ number_format($activity['assessments']) }}</dd><dd class="admin-engagement-detail">Successful saved assessments</dd></div>
                    </dl>
                </x-card>
                <x-card class="admin-panel admin-entrance" aria-labelledby="attention-heading">
                    <div class="admin-panel-heading"><div><h2 id="attention-heading">Attention Centre</h2><p>Items that may require administrator action.</p></div><span class="admin-panel-icon"><x-icon name="records" size="21" /></span></div>
                    @if ($draftArticles === 0 && $missingContent === 0 && $reviewSuggested === 0)
                        <div class="admin-clear-state"><span class="admin-icon-tile"><x-icon name="check" /></span><p>Everything is up to date. No outstanding content tasks.</p></div>
                    @else
                        <ul class="admin-task-list">
                            @foreach ([['count' => $draftArticles, 'label' => 'Unpublished article drafts', 'icon' => 'records'], ['count' => $missingContent, 'label' => 'Missing required text or publication details', 'icon' => 'book'], ['count' => $reviewSuggested, 'label' => 'Review suggested Â· not updated in six months', 'icon' => 'clock']] as $task)
                                @if ($task['count'] > 0)<li><a href="{{ route('admin.articles.index') }}"><x-icon :name="$task['icon']" size="18" /><span>{{ $task['label'] }}</span><strong>{{ number_format($task['count']) }}</strong><x-icon name="arrow" size="16" /></a></li>@endif
                            @endforeach
                        </ul>
                    @endif
                </x-card>
                <x-card class="admin-feedback admin-entrance" aria-labelledby="feedback-heading">
                    <span class="admin-feedback-icon"><x-icon name="message" size="28" /></span>
                    <div class="admin-feedback-content">
                        <div class="admin-feedback-heading"><h2 id="feedback-heading">Article Feedback</h2></div>
                        <p>Monitor reader ratings, article helpfulness and feedback activity.</p>
                        @if ($feedbackSummary['reviewCount'] > 0)
                            <dl class="admin-feedback-stats" aria-label="Article feedback summary">
                                <div><dt>Total Feedback</dt><dd>{{ number_format($feedbackSummary['reviewCount']) }}</dd></div>
                                <div><dt>Average Rating</dt><dd>{{ number_format($feedbackSummary['averageRating'], 1) }} <span>/ 5</span></dd></div>
                                <div><dt>Articles Reviewed</dt><dd>{{ number_format($feedbackSummary['articlesReviewed']) }}</dd></div>
                            </dl>
                        @else
                            <p class="admin-feedback-empty" role="status">No feedback submissions yet.</p>
                        @endif
                        <a class="admin-feedback-link" href="{{ route('admin.article-feedback.index') }}">View Article Feedback <x-icon name="arrow" size="16" /></a>
                    </div>
                </x-card>
            </div>
            <div class="admin-dashboard-column admin-dashboard-column--right">
                <x-card class="admin-panel admin-entrance" aria-labelledby="category-heading">
                    @include('admin.partials.content-distribution')
                </x-card>
                <x-card class="admin-panel admin-maintenance admin-entrance" aria-labelledby="maintenance-heading">
                    <div class="admin-panel-heading"><div><h2 id="maintenance-heading">Article Content Maintenance</h2><p>A little care for your content library.</p></div></div>
                    <dl class="admin-maintenance-list">
                        <div><dt><x-icon name="calendar" size="18" /> Most recently published</dt><dd>@if ($latestPublication)<time datetime="{{ $latestPublication->toIso8601String() }}">{{ $latestPublication->format('j M Y, g:i A') }} MYT</time>@else No published articles yet @endif</dd></div>
                        <div><dt><x-icon name="clock" size="18" /> Review suggested</dt><dd><strong>{{ number_format($reviewSuggested) }}</strong> {{ $reviewSuggested === 1 ? 'article' : 'articles' }} not updated in six months</dd></div>
                        <div><dt><x-icon name="book" size="18" /> Categories without published articles</dt><dd>{{ count($emptyCategories) ? implode(' Â· ', $emptyCategories) : 'Every category has published content' }}</dd></div>
                    </dl>
                    <p class="admin-editorial-note">Six months is an editorial reminder, not an indication that medical content is outdated.</p>
                </x-card>
            </div>
        </div>
        <x-card class="admin-panel admin-recent admin-entrance" aria-labelledby="recent-heading">
            <div class="admin-panel-heading"><div><h2 id="recent-heading">Recently Updated Articles</h2><p>The latest changes to your educational content.</p></div></div>
            @if ($recentArticles->isEmpty())
                <div class="admin-clear-state"><span class="admin-icon-tile"><x-icon name="book" /></span><p>No articles yet. Create your first article to get started.</p></div>
            @else
                <div class="table-wrap admin-article-table" role="region" aria-label="Recently updated articles" tabindex="0">
                    <table><caption class="sr-only">Five most recently updated educational articles. Dates in Malaysia time.</caption>
                        <thead><tr><th scope="col">Article title</th><th scope="col">Category</th><th scope="col">Publication status</th><th scope="col">Last updated</th><th scope="col">Action</th></tr></thead>
                        <tbody>@foreach ($recentArticles as $article)<tr>
                            <th scope="row"><a href="{{ route('admin.articles.edit', $article) }}">{{ $article->title ?: 'Untitled article' }}</a></th>
                            <td>{{ count($recentArticleCategories[$article->id] ?? []) ? implode(', ', $recentArticleCategories[$article->id]) : 'Uncategorised' }}</td>
                            <td><x-badge :tone="$article->isPublished() ? 'success' : 'neutral'">{{ $article->isPublished() ? 'Published' : 'Draft' }}</x-badge></td>
                            <td>@if ($article->updated_at)<time datetime="{{ $article->updated_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($article->updated_at, 'j M Y') }}</time>@else Not recorded @endif</td>
                            <td><a class="admin-edit-link" href="{{ route('admin.articles.edit', $article) }}" aria-label="Edit {{ $article->title ?: 'untitled article' }}">Edit <x-icon name="arrow" size="14" /></a></td>
                        </tr>@endforeach</tbody>
                    </table>
                </div>
            @endif
            <a class="admin-view-all" href="{{ route('admin.articles.index') }}">View All Articles <x-icon name="arrow" size="16" /></a>
        </x-card>
    </main>
    <x-footer />
    <x-loading-overlay />
</body>
</html>
