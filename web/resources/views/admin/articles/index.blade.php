<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Manage Education Articles" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main class="education-article-list">
    <header class="education-list-header">
        <div>
            <div class="eyebrow">Administrator tools</div>
            <h1>Education articles</h1>
            <p class="muted">Keep content general and educational; do not include diagnoses or personal treatment advice.</p>
            <nav class="article-view-switch" aria-label="Article management view">
                <a href="{{ route('admin.articles.index') }}" aria-current="page">List</a>
                <a href="{{ route('admin.articles.calendar') }}">Calendar</a>
            </nav>
        </div>
        <a class="button" href="{{ route('admin.articles.create') }}">Create article</a>
    </header>

    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->has('delete'))
        <div class="alert-error" role="alert">{{ $errors->first('delete') }}</div>
    @endif

    @php($activeDateFilters = $filters['from'] !== '' || $filters['to'] !== '')
    @php($hasActiveFilters = $filters['search'] !== '' || $filters['category'] !== '' || $filters['preference'] !== '' || $filters['status'] !== 'all' || $activeDateFilters)
    <form class="article-filter-panel" method="GET" action="{{ route('admin.articles.index') }}" aria-label="Filter education articles">
        <div class="article-filter-grid">
            <div class="filter-field filter-search">
                <label for="article-search">Search by article title</label>
                <input id="article-search" name="search" type="search" maxlength="120" value="{{ $filters['search'] }}" placeholder="Enter title keywords">
            </div>
            <div class="filter-field">
                <label for="article-category">Main category</label>
                <select id="article-category" name="category">
                    <option value="">All categories</option>
                    @foreach ($preferenceGroups as $key => $group)
                        <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $group['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field filter-preference">
                <label for="article-preference">Subcategory / preference value</label>
                <select id="article-preference" name="preference">
                    <option value="" @selected($filters['preference'] === '')>All values</option>
                    @foreach ($preferenceGroups as $groupKey => $group)
                        <optgroup label="{{ $group['label'] }}" data-preference-group="{{ $groupKey }}">
                            @foreach ($group['options'] as $value => $label)
                                <option value="{{ $groupKey }}:{{ $value }}" @selected($filters['preference'] === ($groupKey.':'.$value))>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="filter-field filter-status">
                <label for="article-status">Publication status</label>
                <select id="article-status" name="status">
                    <option value="all" @selected($filters['status'] === 'all')>All statuses</option>
                    <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                    <option value="published" @selected($filters['status'] === 'published')>Published</option>
                    <option value="scheduled" @selected($filters['status'] === 'scheduled')>Scheduled</option>
                </select>
            </div>
        </div>

        <details class="advanced-article-filters" @if ($activeDateFilters || $errors->has('to')) open @endif>
            <summary>
                <span>Advanced filters</span>
                @if ($activeDateFilters)<span class="filter-active-indicator">Date filters active</span>@endif
            </summary>
            <div class="advanced-filter-grid">
                <div class="filter-field">
                    <label for="article-date-basis">Date basis</label>
                    <select id="article-date-basis" name="date_basis">
                        <option value="created_at" @selected($filters['date_basis'] === 'created_at')>Created date (can find drafts)</option>
                        <option value="updated_at" @selected($filters['date_basis'] === 'updated_at')>Last updated date (can find drafts)</option>
                        <option value="published_at" @selected($filters['date_basis'] === 'published_at')>Published date (published only)</option>
                        <option value="scheduled_at" @selected($filters['date_basis'] === 'scheduled_at')>Scheduled date (pending schedules)</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="article-date-from">From date (MYT)</label>
                    <input id="article-date-from" name="from" type="date" value="{{ $filters['from'] }}">
                </div>
                <div class="filter-field">
                    <label for="article-date-to">To date (MYT)</label>
                    <input id="article-date-to" name="to" type="date" value="{{ $filters['to'] }}">
                </div>
            </div>
            <p class="filter-note">Created and updated date filters can match drafts. Published-date filters use the actual publication time; scheduled-date filters match pending schedules.</p>
        </details>

        @if ($errors->has('preference'))<p class="filter-error" role="alert">{{ $errors->first('preference') }}</p>@endif
        @if ($errors->has('to'))<p class="filter-error" role="alert">{{ $errors->first('to') }}</p>@endif
        <div class="article-filter-actions">
            <button type="submit">Apply filters</button>
            <a href="{{ route('admin.articles.index') }}">Clear filters</a>
        </div>
    </form>

    <div class="article-results-toolbar" aria-live="polite">
        <p class="result-count">
            @if ($articles->total() > 0)
                Showing {{ $articles->firstItem() }}–{{ $articles->lastItem() }} of {{ number_format($articles->total()) }} articles
            @else
                0 articles found
            @endif
        </p>
        @if ($hasActiveFilters)<span class="active-filters-label">Filters applied</span>@endif
    </div>

    @forelse ($articles as $article)
        @php($metadata = $article->listingPreferenceMetadata())
        @php($mappingCategories = array_column($metadata['mappings'], 'category'))
        @php($unmappedMainCategories = array_values(array_diff($metadata['main_categories'], $mappingCategories)))
        <article id="article-{{ $article->getKey() }}" class="article article-card" @if (($focusArticleId ?? null) === $article->getKey()) data-calendar-target tabindex="-1" @endif>
            <div class="article-card-content">
                <div class="article-card-heading">
                    <h2>{{ $article->title ?: 'Untitled article' }}</h2>
                    @php($publicationStatus = $article->isPublished() ? 'published' : ($article->isScheduled() ? 'scheduled' : 'draft'))
                    <span class="publication-badge is-{{ $publicationStatus }}">{{ ucfirst($publicationStatus) }}</span>
                </div>
                <div class="article-classifications" aria-label="Article categories and preferences">
                    @foreach ($unmappedMainCategories as $category)
                        <span class="article-category-chip">{{ $category }}</span>
                    @endforeach
                    @foreach ($metadata['mappings'] as $mapping)
                        @forelse ($mapping['values'] as $value)
                            <span class="preference-mapping"><strong>{{ $mapping['category'] }}:</strong> {{ $value }}</span>
                        @empty
                            <span class="preference-mapping"><strong>{{ $mapping['category'] }}:</strong> No preference values recorded</span>
                        @endforelse
                    @endforeach
                    @if ($metadata['main_categories'] === [])
                        <span class="article-category-chip">No category mapping recorded</span>
                    @endif
                </div>
                <div class="article-timestamps">
                    @if ($article->created_at)<span><strong>Created</strong> <time datetime="{{ $article->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($article->created_at, 'j M Y, g:i A') }} MYT</time></span>@endif
                    @if ($article->updated_at)<span><strong>Last updated</strong> <time datetime="{{ $article->updated_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($article->updated_at, 'j M Y, g:i A') }} MYT</time></span>@endif
                    @if ($article->published_at)<span><strong>Published</strong> <time datetime="{{ $article->published_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($article->published_at, 'j M Y, g:i A') }} MYT</time></span>@endif
                    @if ($article->isScheduled() && $article->scheduled_at)<span><strong>Scheduled</strong> <time datetime="{{ $article->scheduled_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($article->scheduled_at, 'j M Y, g:i A') }} MYT</time></span>@endif
                </div>
            </div>
            <div class="actions article-actions">
                <a class="button secondary article-edit-action" href="{{ route('admin.articles.edit', ['article' => $article, ...$listingQuery]) }}">Edit</a>
                @if ($article->isPublished())
                    <form method="POST" action="{{ route('admin.articles.unpublish', ['article' => $article, ...$listingQuery]) }}">
                        @csrf
                        @method('PATCH')
                        <button class="danger article-unpublish-action" type="submit">Unpublish</button>
                    </form>
                @elseif ($article->isScheduled())
                    <form method="POST" action="{{ route('admin.articles.publish', ['article' => $article, ...$listingQuery]) }}">
                        @csrf
                        @method('PATCH')
                        <button class="article-publish-action" type="submit">Publish now</button>
                    </form>
                    <form method="POST" action="{{ route('admin.articles.schedule.cancel', ['article' => $article, ...$listingQuery]) }}" data-confirm-action data-confirm-title="Cancel this schedule?" data-confirm-message="This article will remain unpublished and return to Draft." data-confirm-label="Cancel schedule">
                        @csrf
                        @method('PATCH')
                        <button class="secondary article-cancel-schedule-action" type="submit">Cancel schedule</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.articles.publish', ['article' => $article, ...$listingQuery]) }}">
                        @csrf
                        @method('PATCH')
                        <button class="article-publish-action" type="submit">Publish now</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.articles.destroy', ['article' => $article, ...$listingQuery, 'page' => $articles->currentPage()]) }}"
                      data-confirm-action data-confirm-danger data-confirm-title="Delete article?"
                      data-confirm-message="Delete “{{ filled($article->title) ? $article->title : 'Untitled article' }}”? This removes the article from users’ access and cancels any scheduled publication. Ratings, feedback and historical records will be preserved."
                      data-confirm-label="Delete article">
                    @csrf
                    @method('DELETE')
                    <button class="danger article-delete-action" type="submit" data-loading-label="Deleting…" aria-label="Delete {{ filled($article->title) ? $article->title : 'Untitled article' }}">Delete</button>
                </form>
            </div>
        </article>
    @empty
        <section class="empty article-empty" aria-live="polite">
            @if ($articles->total() === 0 && ! $hasActiveFilters)
                <h2>No articles yet</h2>
                <p>Create an article to start the health education library.</p>
                <a class="button" href="{{ route('admin.articles.create') }}">Create article</a>
            @else
                <h2>No articles match these filters</h2>
                <p>Try changing the search, category, status, or date range.</p>
                <a class="button secondary" href="{{ route('admin.articles.index') }}">Clear filters</a>
            @endif
        </section>
    @endforelse

    @if ($articles->hasPages())<div class="pagination-wrap">{{ $articles->links('admin.articles.pagination') }}</div>@endif
</main>
@if (($focusArticleId ?? null) !== null)
    <script>
        (() => {
            const card = document.querySelector('[data-calendar-target]');
            if (!card) return;
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            card.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
            card.focus({ preventScroll: true });
            window.setTimeout(() => card.removeAttribute('data-calendar-target'), 4500);
        })();
    </script>
@endif
<x-confirmation-dialog />
<x-footer />
</body>
</html>
