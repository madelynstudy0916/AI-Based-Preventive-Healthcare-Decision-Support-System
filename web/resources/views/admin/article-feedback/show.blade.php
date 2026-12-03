<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Article Feedback Reply" />
    @include('layouts.partials.assets')
    @vite('resources/css/article-feedback.css')
    @vite('resources/js/admin-article-feedback.js')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="cp-admin-feedback">
        <p><a class="cp-feedback-back" href="{{ route('admin.article-feedback.index') }}">Back to Article Feedback</a></p>
        <header class="cp-admin-feedback-heading">
            <p class="eyebrow">Education Management</p>
            <h1>Article Feedback Detail</h1>
            <p>Review the private submission and, if appropriate, send one private response to its author.</p>
        </header>

        @if (session('status'))<p class="cp-feedback-success" role="status">{{ session('status') }}</p>@endif
        @if ($errors->has('reply'))<p class="cp-feedback-error-banner" role="alert">{{ $errors->first('reply') }}</p>@endif

        <section class="cp-feedback-detail-card" aria-labelledby="feedback-detail-heading">
            <div class="cp-feedback-detail-heading">
                <div><p class="eyebrow">Article and Review Information</p><h2 id="feedback-detail-heading">{{ $review->educationalArticle?->title ?? 'Article removed' }}</h2></div>
            </div>
            <dl class="cp-feedback-detail-meta">
                <div><dt>User</dt><dd>{{ $review->user?->name ?? 'Account removed' }}</dd></div>
                <div><dt>Rating</dt><dd><span class="cp-rating-stars" aria-label="{{ $review->rating }} out of 5 stars">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span> {{ $review->rating }} / 5</dd></div>
                <div><dt>Submitted</dt><dd><time datetime="{{ $review->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($review->created_at) }} MYT</time></dd></div>
                <div><dt>Review status</dt><dd><span class="cp-review-status {{ $review->reviewed_at ? 'is-reviewed' : 'is-pending' }}">{{ $review->reviewed_at ? 'Reviewed' : 'Pending Review' }}</span></dd></div>
                <div><dt>Reply status</dt><dd><span class="cp-review-status {{ $review->admin_replied_at ? 'is-replied' : 'is-not-replied' }}">{{ $review->admin_replied_at ? 'Replied' : 'Not Replied' }}</span></dd></div>
            </dl>
        </section>

        <section class="cp-feedback-detail-card cp-feedback-original" aria-labelledby="original-feedback-heading">
            <div class="cp-feedback-detail-copy">
                <p class="eyebrow">Original User Feedback</p>
                <h2 id="original-feedback-heading">Reader's feedback</h2>
                <p>{{ $review->feedback_text ?: 'No written feedback was submitted.' }}</p>
            </div>
        </section>

        @if ($review->admin_response !== null)
            <section class="cp-admin-response-card cp-admin-response-existing" aria-labelledby="existing-response-heading">
                <div class="cp-feedback-detail-heading">
                    <div><p class="eyebrow">Private Admin Response</p><h2 id="existing-response-heading">Existing Admin Response</h2></div>
                    <span class="cp-review-status is-replied">Replied</span>
                </div>
                <p class="cp-admin-response-text">{{ $review->admin_response }}</p>
                <p class="cp-review-submitted">Sent by {{ $review->adminReplier?->name ?? 'CarePulse Education Team' }} on <time datetime="{{ $review->admin_replied_at?->toIso8601String() }}">{{ \App\Support\DisplayTime::format($review->admin_replied_at) }} MYT</time>.</p>
                <p class="cp-muted">Private to this review's author and authorised administrators. This response is read-only, cannot be edited, and is the one official response allowed per review.</p>
            </section>
        @else
            <section class="cp-admin-response-card cp-admin-response-pending" aria-labelledby="reply-form-heading">
                <div class="cp-feedback-detail-heading">
                    <div><p class="eyebrow">Private response</p><h2 id="reply-form-heading">Reply to the review author</h2></div>
                    <span class="cp-review-status is-not-replied">Not Replied</span>
                </div>
                <p class="cp-feedback-safety-note">Keep replies courteous and general. Do not provide a diagnosis, personal medical assessment, or individualized treatment instructions. Custom replies are not automatically screened or verified for medical accuracy. The reply will be visible only to this review's author and authorized administrators.</p>
                <form method="POST" action="{{ route('admin.article-feedback.reply', $review) }}" class="cp-admin-reply-form" data-admin-reply-form>
                    @csrf
                    <label for="reply-template">Reply template</label>
                    <select id="reply-template" name="template" required data-reply-template>
                        @foreach ($templates as $key => $template)
                            <option value="{{ $key }}" data-content="{{ $template['content'] }}" @selected(old('template', 'appreciation') === $key)>{{ $template['label'] }}</option>
                        @endforeach
                    </select>
                    @error('template')<p class="cp-feedback-error" role="alert">{{ $message }}</p>@enderror

                    <label for="reply-text">Admin response</label>
                    <textarea id="reply-text" name="reply_text" rows="6" maxlength="{{ $maxReplyLength }}" required data-reply-text>{{ old('reply_text', old('template') ? '' : $templates['appreciation']['content']) }}</textarea>
                    <div class="cp-feedback-meta"><span>Do not include private feedback or personal health advice.</span><span data-reply-count>0 / {{ number_format($maxReplyLength) }}</span></div>
                    @error('reply_text')<p class="cp-feedback-error" role="alert">{{ $message }}</p>@enderror
                    <label class="cp-reply-safety-check"><input type="checkbox" name="safety_acknowledged" value="1" required @checked(old('safety_acknowledged'))> I confirm this is a general educational response, not a diagnosis or personal treatment advice.</label>
                    @error('safety_acknowledged')<p class="cp-feedback-error" role="alert">{{ $message }}</p>@enderror
                    <input type="hidden" name="send_confirmed" value="0" data-send-confirmed>
                    <button class="cp-feedback-submit" type="submit">Send Private Reply</button>
                </form>
            </section>
        @endif
    </main>
    <dialog class="cp-review-confirm-dialog" data-reply-confirmation aria-labelledby="reply-confirm-title" aria-describedby="reply-confirm-description">
        <div class="cp-review-confirm-content">
            <p class="eyebrow">One official response</p>
            <h2 id="reply-confirm-title">Send this private response?</h2>
            <p id="reply-confirm-description">This is general educational information, not a diagnosis or personal treatment advice. After sending, the response cannot be changed or sent again. It will be visible to the review author and authorized administrators.</p>
            <div class="cp-review-confirm-actions">
                <button class="cp-review-cancel secondary" type="button" data-cancel-reply>Cancel</button>
                <button class="cp-feedback-submit" type="button" data-confirm-reply>Confirm and Send</button>
            </div>
        </div>
    </dialog>
    <x-footer />
</body>
</html>
