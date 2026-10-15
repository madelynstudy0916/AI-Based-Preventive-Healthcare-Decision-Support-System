<style>
    label { display: block; margin: 15px 0 6px; color: #40564f; font-weight: 700; }
    input, textarea, select { width: 100%; border: 1px solid #cbdad2; border-radius: 8px; padding: 11px; color: #18332d; background: #fff; font: inherit; }
    textarea { min-height: 150px; resize: vertical; }
    select { min-height: 46px; }
    input:focus-visible, textarea:focus-visible, select:focus-visible, button:focus-visible, a:focus-visible {
        outline: 3px solid #65a987;
        outline-offset: 2px;
        border-color: #18704f;
    }
    .hint, .error { color: #62766e; font-size: .88rem; line-height: 1.5; }
    .error { color: #a33f3f; }
    .field-error { margin: 4px 0; }
    .field-group { margin-top: 20px; padding-top: 16px; border-top: 1px solid #e6eee9; }
    .image-preview { display: block; max-width: min(100%, 420px); max-height: 260px; margin-top: 10px; object-fit: contain; border-radius: 8px; }
    .supporting-item { margin: 14px 0; padding: 14px; border: 1px solid #dce9e2; border-radius: 10px; }
    .supporting-item img { max-width: 180px; max-height: 140px; object-fit: contain; }
    .inline-control { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
    .inline-control input { width: auto; }
    .inline-control label { margin: 0; }
    .form-button { margin-top: 20px; border: 0; border-radius: 8px; padding: 11px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
    .form-button:disabled { cursor: wait; opacity: .7; }
    .secondary-button { border: 1px solid #b9d1c4; border-radius: 8px; padding: 9px 12px; color: #18704f; background: #e9f3ed; font: inherit; font-weight: 700; cursor: pointer; }
    @media (max-width: 600px) { form { padding: 18px !important; } }
</style>

<form class="article-editor-form" method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    @if ($errors->any())
        <div class="error" role="alert" aria-labelledby="form-errors-heading">
            <strong id="form-errors-heading">The article was not saved. Fix the following and submit again:</strong>
            <ul>
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <label for="title">Title</label>
    <input id="title" name="title" type="text" maxlength="180" required value="{{ old('title', $article?->title) }}">
    @error('title') <p class="error">{{ $message }}</p> @enderror

    <label for="summary">Short article summary</label>
    <textarea id="summary" name="summary" maxlength="500" rows="3" required>{{ old('summary', $article?->summary) }}</textarea>
    @error('summary') <p class="error">{{ $message }}</p> @enderror

    <label for="body">Article content</label>
    <textarea id="body" name="body" maxlength="50000" required>{{ old('body', $article?->body) }}</textarea>
    @error('body') <p class="error">{{ $message }}</p> @enderror

    <fieldset class="field-group" style="border-right:0;border-bottom:0;border-left:0;padding-right:0;padding-left:0">
        <legend><strong>Key takeaways</strong></legend>
        <p class="hint">Add up to three short takeaways. Leave unused fields blank.</p>
        @php($takeaways = old('takeaways', $article?->takeaways ?? []))
        @for ($i = 0; $i < 3; $i++)
            <label for="takeaway-{{ $i }}">Takeaway {{ $i + 1 }}</label>
            <input id="takeaway-{{ $i }}" name="takeaways[]" type="text" maxlength="240" value="{{ $takeaways[$i] ?? '' }}">
            @error("takeaways.$i") <p class="error">{{ $message }}</p> @enderror
        @endfor
    </fieldset>

    <label for="practical_example">Practical everyday example</label>
    <textarea id="practical_example" name="practical_example" maxlength="2000" rows="4">{{ old('practical_example', $article?->practical_example) }}</textarea>
    @error('practical_example') <p class="error">{{ $message }}</p> @enderror

    <label for="category">Education category</label>
    <select id="category" name="category" required>
        <option value="">Choose a category</option>
        @foreach ($categories as $value => $label)
            <option value="{{ $value }}" @selected(old('category', $article?->category) === $value)>{{ $label }}</option>
        @endforeach
    </select>
    @error('category') <p class="error">{{ $message }}</p> @enderror

    <label for="target_preference">Preference match</label>
    <select id="target_preference" name="target_preference">
        <option value="">All users with any preference</option>
        <optgroup label="Food pattern" data-category="diet">
            @foreach ($foodPatterns as $value => $label)
                <option value="{{ $value }}" data-category="diet" @selected(old('target_preference', $article?->target_preference) === $value)>{{ $label }}</option>
            @endforeach
        </optgroup>
        <optgroup label="Activity interest" data-category="activity">
            @foreach ($movementInterests as $value => $label)
                <option value="{{ $value }}" data-category="activity" @selected(old('target_preference', $article?->target_preference) === $value)>{{ $label }}</option>
            @endforeach
        </optgroup>
    </select>
    @error('target_preference') <p class="error">{{ $message }}</p> @enderror
    <p class="hint">Preference matching selects general published learning resources using a user's saved preference; it is not a diagnosis or personalized medical advice.</p>

    <div class="field-group">
        <h2>Source and review</h2>
        <p class="hint">A source and review date are required before publishing. Drafts may be saved without them.</p>
        <label for="source_name">Source name</label>
        <input id="source_name" name="source_name" type="text" maxlength="180" value="{{ old('source_name', $article?->source_name) }}">
        @error('source_name') <p class="error">{{ $message }}</p> @enderror
        <label for="source_url">Source URL</label>
        <input id="source_url" name="source_url" type="url" maxlength="2048" value="{{ old('source_url', $article?->source_url) }}">
        @error('source_url') <p class="error">{{ $message }}</p> @enderror
        <label for="reviewed_at">Content last reviewed</label>
        <input id="reviewed_at" name="reviewed_at" type="date" value="{{ old('reviewed_at', $article?->reviewed_at?->format('Y-m-d')) }}">
        @error('reviewed_at') <p class="error">{{ $message }}</p> @enderror
    </div>

    <div class="field-group">
        <h2>Cover image</h2>
        <p class="hint">One optional JPEG/JPG, PNG, or WebP cover image, up to 10 MB. The full request, including article text and all selected images, must be no larger than 128 MB. MP4/video uploads are not accepted.</p>
        @if ($article?->cover_image_path)
            <img class="image-preview" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}">
            <div class="inline-control">
                <input id="remove_cover_image" name="remove_cover_image" type="checkbox" value="1">
                <label for="remove_cover_image">Remove current cover image</label>
            </div>
        @endif
        <label for="cover_image">Upload cover image</label>
        <input id="cover_image" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp">
        <img id="cover-preview" class="image-preview" alt="" hidden>
        @error('cover_image') <p class="error">{{ $message }}</p> @enderror
        <label for="cover_image_alt">Cover image alt text</label>
        <input id="cover_image_alt" name="cover_image_alt" type="text" maxlength="250" value="{{ old('cover_image_alt', $article?->cover_image_alt) }}">
        @error('cover_image_alt') <p class="error">{{ $message }}</p> @enderror
    </div>

    <div class="field-group">
        <h2>Supporting images</h2>
        <p class="hint">Up to 10 optional JPEG/JPG, PNG, or WebP supporting images, 10 MB each. The full request, including article text and all selected images, must be no larger than 128 MB. Add descriptive alt text for every image. MP4/video uploads are not accepted.</p>
        @php($supportingImages = $article?->supporting_images ?? [])
        @foreach ($supportingImages as $index => $image)
            <div class="supporting-item">
                <img src="{{ $article->supportingImageUrl($image['path']) }}" alt="{{ $image['alt'] }}">
                <label for="existing-supporting-alt-{{ $index }}">Alt text</label>
                <input id="existing-supporting-alt-{{ $index }}" name="existing_supporting_image_alts[{{ $index }}]" type="text" maxlength="250" value="{{ old("existing_supporting_image_alts.$index", $image['alt']) }}">
                <div class="inline-control">
                    <input id="remove-supporting-{{ $index }}" name="remove_supporting_images[]" type="checkbox" value="{{ $index }}">
                    <label for="remove-supporting-{{ $index }}">Remove image</label>
                </div>
            </div>
        @endforeach
        <div id="supporting-upload-rows"></div>
        <button id="add-supporting-image" class="secondary-button" type="button">Add supporting image</button>
        @error('supporting_images') <p class="error">{{ $message }}</p> @enderror
        @foreach ($errors->getMessages() as $key => $messages)
            @if (str_starts_with($key, 'supporting_image_alts.'))
                <p class="error">{{ $messages[0] }}</p>
            @endif
        @endforeach
    </div>

    <div class="field-group">
        <h2>YouTube links</h2>
        <p class="hint">Add up to three YouTube video links. Playback is user-initiated. Video uploads are not supported.</p>
        @php($youtubeUrls = old('youtube_urls', $article?->youtube_urls ?? []))
        @for ($i = 0; $i < 3; $i++)
            <label for="youtube-url-{{ $i }}">YouTube link {{ $i + 1 }}</label>
            <input id="youtube-url-{{ $i }}" name="youtube_urls[]" type="url" maxlength="2048" value="{{ $youtubeUrls[$i] ?? '' }}" placeholder="https://www.youtube.com/watch?v=...">
            @error("youtube_urls.$i") <p class="error">{{ $message }}</p> @enderror
        @endfor
    </div>

    <button id="article-save-button" class="form-button" type="submit">Save article</button>
    <p id="article-saving-status" class="hint" role="status" aria-live="polite" hidden>Saving article and uploaded images…</p>
</form>

<script>
    const articleForm = document.querySelector('form[enctype="multipart/form-data"]');
    const saveButton = document.getElementById('article-save-button');
    const savingStatus = document.getElementById('article-saving-status');
    let articleFormSubmitting = false;

    articleForm.addEventListener('submit', (event) => {
        if (articleFormSubmitting) {
            event.preventDefault();
            return;
        }

        articleFormSubmitting = true;
        saveButton.disabled = true;
        saveButton.textContent = 'Saving…';
        savingStatus.hidden = false;
    });

    const categoryField = document.getElementById('category');
    const preferenceField = document.getElementById('target_preference');

    function updatePreferenceOptions() {
        const category = categoryField.value;

        for (const option of preferenceField.querySelectorAll('option[data-category]')) {
            option.hidden = option.dataset.category !== category;
            if (option.hidden && option.selected) {
                preferenceField.value = '';
            }
        }

        for (const group of preferenceField.querySelectorAll('optgroup[data-category]')) {
            group.hidden = group.dataset.category !== category;
        }
    }

    categoryField.addEventListener('change', updatePreferenceOptions);
    updatePreferenceOptions();

    const supportingRows = document.getElementById('supporting-upload-rows');
    const existingImageCount = {{ count($supportingImages) }};
    const addImageButton = document.getElementById('add-supporting-image');
    const coverInput = document.getElementById('cover_image');
    const coverPreview = document.getElementById('cover-preview');
    let uploadIndex = 0;

    function updateImageButton() {
        const removedCount = document.querySelectorAll('input[name="remove_supporting_images[]"]:checked').length;
        const uploadLimit = 10 - (existingImageCount - removedCount);
        addImageButton.hidden = supportingRows.children.length >= uploadLimit;
    }

    function addSupportingImageRow() {
        const row = document.createElement('div');
        row.className = 'supporting-item';
        row.innerHTML = `<label for="supporting-image-${uploadIndex}">Supporting image</label>
            <input id="supporting-image-${uploadIndex}" name="supporting_images[${uploadIndex}]" type="file" accept="image/jpeg,image/png,image/webp" required>
            <img class="image-preview" alt="" hidden>
            <label for="supporting-alt-${uploadIndex}">Descriptive alt text</label>
            <input id="supporting-alt-${uploadIndex}" name="supporting_image_alts[${uploadIndex}]" type="text" maxlength="250" required>
            <button class="secondary-button remove-upload" type="button">Remove selected upload</button>`;
        const fileInput = row.querySelector('input[type="file"]');
        const preview = row.querySelector('img');
        fileInput.addEventListener('change', () => {
            preview.src = fileInput.files[0] ? URL.createObjectURL(fileInput.files[0]) : '';
            preview.hidden = !fileInput.files.length;
        });
        row.querySelector('.remove-upload').addEventListener('click', () => {
            row.remove();
            updateImageButton();
        });
        supportingRows.append(row);
        uploadIndex++;
        updateImageButton();
    }

    addImageButton.addEventListener('click', addSupportingImageRow);
    document.querySelectorAll('input[name="remove_supporting_images[]"]').forEach((input) => {
        input.addEventListener('change', updateImageButton);
    });
    coverInput.addEventListener('change', () => {
        coverPreview.src = coverInput.files[0] ? URL.createObjectURL(coverInput.files[0]) : '';
        coverPreview.hidden = !coverInput.files.length;
    });
    updateImageButton();
</script>
