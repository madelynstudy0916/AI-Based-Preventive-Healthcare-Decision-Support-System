@php
    $sections = ['Article content', 'Categories and preferences', 'References and videos', 'Preview and publish'];
    $selectedGroups = session()->hasOldInput() ? old('preference_categories', []) : array_keys($article?->article_preferences ?? []);
    $selectedGroups = is_array($selectedGroups) ? $selectedGroups : [];
    $selections = session()->hasOldInput() ? old('article_preferences', []) : ($article?->article_preferences ?? []);
    $references = old('references', $article?->referenceEntries() ?? []);
    $references = is_array($references) && count($references) ? $references : [['url' => '', 'label' => '']];
    $scheduledAt = old('scheduled_at', \App\Support\DisplayTime::localInput($article?->scheduled_at));
    $text = static fn ($value) => is_string($value) ? $value : '';
@endphp
<form class="article-editor-form ae-form" method="POST" action="{{ $action }}" novalidate data-article-editor data-errors="{{ json_encode($errors->keys()) }}" data-youtube-title-endpoint="{{ route('admin.articles.youtube-title') }}">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    @if ($errors->any())
        <div class="ae-error-summary" role="alert" tabindex="-1">
            <strong>The article was not saved or published. Your entries are kept below.</strong>
            <ul>
                @foreach ($errors->getMessages() as $field => $messages)
                    <li><a href="#" data-error-link="{{ $field }}">{{ $messages[0] }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="ae-layout">
        <nav class="ae-navigation" aria-label="Article sections">
            <p class="ae-section-indicator" data-section-indicator>Section 1 of 4</p>
            <label class="ae-mobile-menu" for="article-section-menu">Go to section</label>
            <select class="ae-mobile-menu" id="article-section-menu" data-section-menu>
                @foreach ($sections as $name)<option value="{{ $loop->index }}">{{ $loop->iteration }} — {{ $name }}</option>@endforeach
            </select>
            <ol class="ae-section-list">
                @foreach ($sections as $name)
                    <li><button class="secondary" type="button" data-go-section="{{ $loop->index }}"><span class="ae-step-number">{{ $loop->iteration }}</span><span>{{ $name }}<small data-section-status="{{ $loop->index }}">Incomplete</small></span></button></li>
                @endforeach
            </ol>
            <label for="article-progress">Publication readiness</label>
            <progress id="article-progress" max="3" value="0"></progress>
            <p class="ae-help" data-progress-label>Complete the content, categories and references.</p>
            <button type="submit" class="secondary ae-sidebar-save" name="intent" value="draft" data-save-draft>Save draft</button>
        </nav>
        <div class="ae-workspace">
            <section data-editor-section="0" aria-labelledby="article-content-heading">
                <h2 id="article-content-heading" tabindex="-1">1 — Article content</h2>
                <p class="ae-help">Required before publishing: title, summary and content. You can save an incomplete draft at any time.</p>
                <label for="title">Title <span>(required to publish)</span></label>
                <input id="title" name="title" maxlength="180" value="{{ $text(old('title', $article?->title)) }}" aria-describedby="error-title" @if ($errors->has('title')) aria-invalid="true" @endif>
                @include('admin.articles.field-errors', ['field' => 'title'])
                <label for="summary">Short article summary <span>(required to publish)</span></label>
                <textarea id="summary" name="summary" maxlength="500" rows="3" aria-describedby="error-summary">{{ $text(old('summary', $article?->summary)) }}</textarea>
                @include('admin.articles.field-errors', ['field' => 'summary'])
                <label for="body">Plain-text article content <span>(required to publish)</span></label>
                <textarea class="ae-body-input" id="body" name="body" maxlength="50000" rows="15" aria-describedby="body-help error-body">{{ $text(old('body', $article?->body)) }}</textarea>
                <p class="ae-help" id="body-help">Paragraph breaks are preserved. HTML is displayed as text. Resize the field for comfortable writing.</p>
                @include('admin.articles.field-errors', ['field' => 'body'])
                <fieldset>
                    <legend>Key takeaways <span>(optional, up to three)</span></legend>
                    @php($takeaways = old('takeaways', $article?->takeaways ?? []))
                    @for ($i = 0; $i < 3; $i++)
                        <label for="takeaway-{{ $i }}">Takeaway {{ $i + 1 }}</label>
                        <input id="takeaway-{{ $i }}" name="takeaways[]" maxlength="240" value="{{ $text(is_array($takeaways) ? ($takeaways[$i] ?? '') : '') }}" aria-describedby="error-takeaways-{{ $i }}">
                        @include('admin.articles.field-errors', ['field' => "takeaways.$i"])
                    @endfor
                    @include('admin.articles.field-errors', ['field' => 'takeaways'])
                </fieldset>
                <label for="practical_example">Practical everyday example <span>(optional)</span></label>
                <textarea id="practical_example" name="practical_example" maxlength="2000" rows="4" aria-describedby="error-practical_example">{{ $text(old('practical_example', $article?->practical_example)) }}</textarea>
                @include('admin.articles.field-errors', ['field' => 'practical_example'])
            </section>
            <section data-editor-section="1" aria-labelledby="article-categories-heading">
                <h2 id="article-categories-heading" tabindex="-1">2 — Categories and preferences</h2>
                <p class="ae-help" id="categories-help">Choose one, two or all three categories. These tags describe article relevance; they do not establish medical suitability for a dietary restriction.</p>
                @include('admin.articles.field-errors', ['field' => 'preference_categories', 'children' => true])
                @include('admin.articles.field-errors', ['field' => 'article_preferences'])
                @foreach ($preferenceGroups as $key => $group)
                    <fieldset class="ae-preference-group" data-preference-group="{{ $key }}">
                        <legend>
                            <label class="ae-chip ae-main-chip" for="category-{{ $key }}">
                                <input id="category-{{ $key }}" type="checkbox" name="preference_categories[]" value="{{ $key }}" @checked(in_array($key, $selectedGroups, true)) aria-controls="options-{{ $key }}" aria-describedby="categories-help error-preference_categories error-article_preferences-{{ $key }}">
                                <span>{{ $group['label'] }}</span>
                            </label>
                        </legend>
                        <div id="options-{{ $key }}" class="ae-options" data-group-options>
                            <p class="ae-help" id="rule-{{ $key }}">Choose at least one option. Leave at least one option unselected.</p>
                            <p class="ae-help" data-selection-count></p>
                            <div class="ae-chips">
                                @foreach ($group['options'] as $value => $label)
                                    <label class="ae-chip" for="option-{{ $key }}-{{ $value }}">
                                        <input id="option-{{ $key }}-{{ $value }}" type="checkbox" name="article_preferences[{{ $key }}][]" value="{{ $value }}" @checked(in_array($value, is_array($selections[$key] ?? null) ? $selections[$key] : [], true)) aria-describedby="rule-{{ $key }} limit-{{ $key }} error-article_preferences-{{ $key }}">
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <p id="limit-{{ $key }}" class="ae-help" data-selection-limit role="status"></p>
                        </div>
                        @include('admin.articles.field-errors', ['field' => "article_preferences.$key", 'children' => true])
                    </fieldset>
                @endforeach
                <aside class="ae-note">Published articles use configured preference tags for matching. Where an article has no tag for a preference group, its legacy category and target preference remain the fallback. Dietary restriction tags do not currently drive reader recommendations.</aside>
                @if ($article?->category)
                    <p class="ae-help">This record's existing {{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? $article->category }} classification and legacy preference target are retained. A configured tag takes precedence for its corresponding preference group; legacy fields remain the fallback where that group is not tagged.</p>
                @endif
            </section>
            <section data-editor-section="2" aria-labelledby="article-references-heading">
                <h2 id="article-references-heading" tabindex="-1">3 — References and videos</h2>
                <h3>References</h3>
                <p class="ae-help" id="references-help">Publishing requires 1–10 distinct HTTP/HTTPS links. Add an optional source or title label to credit each reference. Blank rows are ignored; a label needs a URL.</p>
                @include('admin.articles.field-errors', ['field' => 'references'])
                <div data-reference-rows>
                    @foreach ($references as $index => $reference)
                        @php($reference = is_array($reference) ? $reference : [])
                        <div class="ae-reference" data-reference-row>
                            <h4 data-reference-title>Reference {{ $loop->iteration }}</h4>
                            <label for="reference-url-{{ $index }}" data-reference-url-label>Reference URL</label>
                            <input id="reference-url-{{ $index }}" data-reference-url type="url" name="references[{{ $index }}][url]" maxlength="2048" value="{{ is_string($reference['url'] ?? null) ? $reference['url'] : '' }}" aria-describedby="references-help error-references-{{ $index }}-url error-references-{{ $index }}">
                            @include('admin.articles.field-errors', ['field' => "references.$index.url"])
                            <label for="reference-label-{{ $index }}" data-reference-label-label>Source or title <span>(optional)</span></label>
                            <input id="reference-label-{{ $index }}" data-reference-label name="references[{{ $index }}][label]" maxlength="180" value="{{ is_string($reference['label'] ?? null) ? $reference['label'] : '' }}" aria-describedby="error-references-{{ $index }}-label">
                            @include('admin.articles.field-errors', ['field' => "references.$index.label"])
                            @include('admin.articles.field-errors', ['field' => "references.$index"])
                            <button class="secondary" type="button" data-remove-reference @if ($loop->first) hidden @endif aria-label="Remove reference {{ $loop->iteration }}">Remove</button>
                        </div>
                    @endforeach
                </div>
                <p class="ae-help" data-reference-count>{{ count($references) }} of 10 references</p>
                <button class="secondary" type="button" data-add-reference>Add another reference</button>
                <p class="ae-help" data-reference-announcement role="status" aria-live="polite"></p>
                <h3>YouTube videos <span>(optional)</span></h3>
                <p class="ae-help">Up to three links. Readers choose when to play a video.</p>
                @php($youtubeUrls = old('youtube_urls', $article?->youtube_urls ?? []))
                @php($youtubeTitles = old('youtube_titles', $article?->youtube_titles ?? []))
                <p class="ae-help" id="youtube-title-help">Enter a YouTube link to look up its title. If we cannot retrieve it, enter a title yourself. A title is required when a link is provided.</p>
                @for ($i = 0; $i < 3; $i++)
                    @php($youtubeUrl = $text(is_array($youtubeUrls) ? ($youtubeUrls[$i] ?? '') : ''))
                    @php($youtubeTitle = $text(is_array($youtubeTitles) ? ($youtubeTitles[$i] ?? '') : ''))
                    <div class="ae-video-entry" data-youtube-entry>
                        <h4>YouTube Video {{ $i + 1 }}</h4>
                        <label for="youtube-url-{{ $i }}">YouTube link {{ $i + 1 }}</label>
                        <input id="youtube-url-{{ $i }}" name="youtube_urls[]" type="url" maxlength="2048" placeholder="Enter YouTube URL" value="{{ $youtubeUrl }}" aria-describedby="youtube-title-help youtube-title-status-{{ $i }} error-youtube_urls-{{ $i }}" data-youtube-url>
                        @include('admin.articles.field-errors', ['field' => "youtube_urls.$i"])
                        <label for="youtube-title-{{ $i }}">Video title {{ $i + 1 }}</label>
                        <input id="youtube-title-{{ $i }}" name="youtube_titles[]" type="text" maxlength="300" placeholder="Enter video title" value="{{ $youtubeTitle }}" aria-describedby="youtube-title-help youtube-title-status-{{ $i }} error-youtube_titles-{{ $i }}" data-youtube-title>
                        @include('admin.articles.field-errors', ['field' => "youtube_titles.$i"])
                        <p class="ae-help ae-video-status" id="youtube-title-status-{{ $i }}" data-youtube-title-status aria-live="polite"></p>
                        <div class="ae-video-thumbnail-preview" data-youtube-thumbnail-preview hidden>
                            <img alt="Thumbnail preview for video {{ $i + 1 }}" loading="lazy">
                            <span>Thumbnail preview</span>
                        </div>
                        <button class="secondary ae-video-remove" type="button" data-remove-video @if (! filled($youtubeUrl) && ! filled($youtubeTitle)) hidden @endif aria-label="Remove video {{ $i + 1 }}">Remove video</button>
                    </div>
                @endfor
                @include('admin.articles.field-errors', ['field' => 'youtube_urls'])
            </section>
            <section data-editor-section="3" aria-labelledby="article-preview-heading">
                <h2 id="article-preview-heading" tabindex="-1">4 — Preview and publish</h2>
                <div class="ae-readiness" data-readiness aria-live="polite"></div>
                <div class="ae-preview" data-preview></div>
                <aside class="ae-note">General education only, not a diagnosis or personal medical treatment. Relevance tags do not establish medical suitability. Consult a qualified health professional for personal concerns.</aside>
                <p class="ae-help">Save draft keeps this article private. Publish saves the entered version and makes it visible to readers. References do not imply a medical review.</p>
                @if (! $article?->isPublished())
                    <details class="ae-schedule-details" @if ($article?->isScheduled()) open @endif>
                        <summary>Schedule publication</summary>
                        <fieldset class="ae-schedule-fields">
                            <legend>Malaysia time (Asia/Kuala_Lumpur)</legend>
                            <label for="scheduled_at">Date and time</label>
                            <x-time-wheel label="Publish time" :minute-step="5">
                                <input id="scheduled_at" name="scheduled_at" type="datetime-local" step="60" value="{{ $scheduledAt }}" aria-describedby="scheduled-at-help error-scheduled_at" @if ($errors->has('scheduled_at')) aria-invalid="true" @endif>
                            </x-time-wheel>
                            <p class="ae-help" id="scheduled-at-help">Choose a future time. CarePulse publishes the article automatically when it is due.</p>
                            @include('admin.articles.field-errors', ['field' => 'scheduled_at'])
                            <button type="submit" class="secondary" name="intent" value="schedule" data-schedule>
                                {{ $article?->isScheduled() ? 'Update schedule' : 'Schedule article' }}
                            </button>
                        </fieldset>
                    </details>
                @else
                    <p class="ae-help">This article is already published. Saving published updates keeps it visible and preserves its original publication time. Future revisions cannot be scheduled.</p>
                @endif
                @if ($article?->isScheduled())
                    <button type="submit" name="intent" value="publish" data-publish>Publish now</button>
                @elseif ($article?->isPublished())
                    <button type="submit" name="intent" value="publish" data-publish>Save published updates</button>
                @else
                    <button type="submit" name="intent" value="publish" data-publish>Publish now</button>
                @endif
            </section>
            <div class="ae-actions">
                <button type="submit" class="secondary" name="intent" value="draft">Save draft</button>
                <div class="ae-pagination"><button type="button" class="secondary" data-previous>Previous</button><button type="button" data-next>Next</button></div>
            </div>
            <p class="ae-help" data-save-status role="status" hidden></p>
        </div>
    </div>
    <dialog class="cp-dialog ae-schedule-confirm-dialog" data-schedule-confirmation aria-labelledby="schedule-confirmation-title" aria-describedby="schedule-confirmation-message">
        <div class="confirmation-dialog-content">
            <h2 id="schedule-confirmation-title">Confirm article schedule</h2>
            <p id="schedule-confirmation-message" data-schedule-confirmation-message>Review these details before scheduling the article.</p>
            <dl class="ae-schedule-confirm-details">
                <div><dt>Article</dt><dd data-schedule-confirmation-title-value></dd></div>
                <div><dt>Publication date</dt><dd data-schedule-confirmation-date></dd></div>
                <div><dt>Malaysia time</dt><dd data-schedule-confirmation-time></dd></div>
            </dl>
            <div class="confirmation-dialog-actions">
                <button type="button" class="secondary" data-schedule-confirm-cancel autofocus>Go back</button>
                <button type="button" class="button" data-schedule-confirm-submit>Schedule article</button>
            </div>
        </div>
    </dialog>
</form>
