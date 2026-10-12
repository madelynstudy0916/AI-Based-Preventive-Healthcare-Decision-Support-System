<form method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <label for="title">Title</label>
    <input id="title" name="title" type="text" maxlength="180" required value="{{ old('title', $article?->title) }}">
    @error('title') <p class="error">{{ $message }}</p> @enderror

    <label for="summary">Summary</label>
    <input id="summary" name="summary" type="text" maxlength="500" required value="{{ old('summary', $article?->summary) }}">
    @error('summary') <p class="error">{{ $message }}</p> @enderror

    <label for="body">Article content</label>
    <textarea id="body" name="body" maxlength="50000" required>{{ old('body', $article?->body) }}</textarea>
    @error('body') <p class="error">{{ $message }}</p> @enderror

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
    <p class="hint">Leave the preference match blank to show the card to users in this category regardless of their saved preference. Only publish reviewed, approved general education content.</p>

    <button type="submit">Save article</button>
</form>

<script>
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
</script>
