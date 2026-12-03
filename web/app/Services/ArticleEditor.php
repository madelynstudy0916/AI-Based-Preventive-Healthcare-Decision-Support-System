<?php

namespace App\Services;

use App\Models\EducationalArticle;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ArticleEditor
{
    private const IMAGE_FIELDS = [
        'cover_image', 'cover_image_path', 'cover_image_public_id', 'cover_image_alt',
        'remove_cover_image', 'supporting_images', 'supporting_image_alts',
        'existing_supporting_image_alts', 'remove_supporting_images',
        'cover_image_caption', 'supporting_image_captions',
    ];

    public function rejectImages(array $input): void
    {
        Validator::make($input, array_fill_keys(self::IMAGE_FIELDS, ['missing']), [
            '*.missing' => 'Article image submissions are no longer supported.',
        ])->validate();
    }

    public function validate(array $input, bool $publishing = false, ?EducationalArticle $article = null): array
    {
        $data = $this->validator($input, $publishing, $article)->validate();
        $preferences = [];
        foreach ($data['preference_categories'] ?? [] as $group) {
            $preferences[$group] = $data['article_preferences'][$group] ?? [];
        }

        $validated = [
            'title' => $data['title'] ?? '',
            'summary' => $data['summary'] ?? '',
            'body' => $data['body'] ?? '',
            'takeaways' => array_values(array_filter($data['takeaways'] ?? [], fn ($value) => filled($value))),
            'practical_example' => $data['practical_example'] ?? null,
            'youtube_urls' => [],
            'youtube_titles' => [],
            'article_preferences' => $preferences,
            'references' => array_values(array_filter($data['references'] ?? [], fn ($row) => filled($row['url'] ?? null) || filled($row['label'] ?? null))),
        ];
        foreach ($data['youtube_urls'] ?? [] as $index => $url) {
            if (! filled($url)) {
                continue;
            }
            $validated['youtube_urls'][] = trim($url);
            $submittedVideoTitle = $data['youtube_titles'][$index] ?? null;
            $videoTitle = trim(is_string($submittedVideoTitle) ? $submittedVideoTitle : '');
            $validated['youtube_titles'][] = $videoTitle !== '' ? $videoTitle : null;
        }

        return $validated;
    }

    public function validator(array $input, bool $publishing = false, ?EducationalArticle $article = null): ValidatorContract
    {
        if (is_string($input['title'] ?? null)) {
            $input['title'] = trim($input['title']);
        }

        $groups = EducationalArticle::preferenceGroups();
        $required = $publishing ? 'required' : 'nullable';
        $rules = [
            'intent' => ['sometimes', Rule::in(['draft', 'publish', 'schedule'])],
            'title' => [$required, 'string', 'max:180'],
            'summary' => [$required, 'string', 'max:500'],
            'body' => [$required, 'string', 'max:50000'],
            'takeaways' => ['nullable', 'array', 'list', 'max:3'],
            'takeaways.*' => ['nullable', 'string', 'max:240'],
            'practical_example' => ['nullable', 'string', 'max:2000'],
            'preference_categories' => [$required, 'array', 'list', 'max:3'],
            'preference_categories.*' => ['required', 'string', 'distinct:strict', Rule::in(array_keys($groups))],
            'article_preferences' => ['nullable', 'array:'.implode(',', array_keys($groups))],
            'references' => ['nullable', 'array', 'list'],
            'references.*' => ['array:url,label'],
            'references.*.url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'references.*.label' => ['nullable', 'string', 'max:180'],
            'youtube_urls' => ['nullable', 'array', 'list', 'max:3'],
            'youtube_urls.*' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'youtube_titles' => ['nullable', 'array', 'list', 'max:3'],
            'youtube_titles.*' => ['nullable', 'string', 'max:300'],
            ...array_fill_keys(self::IMAGE_FIELDS, ['missing']),
            // Legacy metadata is read-only. It must never overwrite the new selections.
            'category' => ['missing'], 'target_preference' => ['missing'],
            'source_name' => ['missing'], 'source_url' => ['missing'], 'reviewed_at' => ['missing'],
        ];
        foreach ($groups as $key => $group) {
            $rules["article_preferences.$key"] = ['nullable', 'array', 'list', 'max:'.count($group['options'])];
            $rules["article_preferences.$key.*"] = ['required', 'string', 'distinct:strict', Rule::in(array_keys($group['options']))];
        }

        $validator = Validator::make($input, $rules, [
            'preference_categories.required' => 'Select at least one category before publishing.',
            'article_preferences.array' => 'Choose only the listed preference groups.',
            'references.*.url.url' => 'Enter a valid HTTP or HTTPS reference URL.',
            'references.*.array' => 'Each reference must contain only a URL and an optional label.',
        ]);
        $validator->after(function ($validator) use ($input, $groups, $publishing, $article): void {
            $title = $input['title'] ?? null;
            if (is_string($title) && $title !== '' && ! $validator->errors()->has('title')) {
                $normalizedTitle = mb_strtolower($title);
                $duplicate = EducationalArticle::query()
                    ->when($article?->exists, fn ($query) => $query->where('id', '<>', $article->getKey()))
                    ->get(['id', 'title'])
                    ->contains(fn (EducationalArticle $existing): bool => mb_strtolower(trim($existing->title)) === $normalizedTitle);

                if ($duplicate) {
                    $validator->errors()->add('title', 'An article with this title already exists. Please use a different title.');
                }
            }

            $selected = is_array($input['preference_categories'] ?? null) ? $input['preference_categories'] : [];
            foreach ($groups as $key => $group) {
                $values = $input['article_preferences'][$key] ?? [];
                if (! is_array($values)) {
                    continue;
                }
                if (! in_array($key, $selected, true) && count($values) > 0) {
                    $validator->errors()->add("article_preferences.$key", 'Select this category before choosing its options.');
                } elseif ($publishing && in_array($key, $selected, true) && (count($values) < 1 || count($values) >= count($group['options']))) {
                    $validator->errors()->add("article_preferences.$key", 'Choose at least one option. Leave at least one option unselected.');
                }
            }

            $references = is_array($input['references'] ?? null) ? $input['references'] : [];
            $count = 0;
            $seen = [];
            foreach ($references as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $url = $row['url'] ?? null;
                $label = $row['label'] ?? null;
                if (blank($url) && blank($label)) {
                    continue;
                }
                $count++;
                if (blank($url)) {
                    $validator->errors()->add("references.$index.url", 'Add a URL for this reference, or clear the label to leave the row blank.');
                } elseif (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
                    $canonical = $this->canonicalUrl($url);
                    if (in_array($canonical, $seen, true)) {
                        $validator->errors()->add("references.$index.url", 'This reference URL has already been added.');
                    }
                    $seen[] = $canonical;
                }
            }
            if ($count > 10 || ($publishing && $count < 1)) {
                $validator->errors()->add('references', 'Publishing requires between one and ten distinct reference URLs. Drafts may leave references blank.');
            }
            $videoTitles = is_array($input['youtube_titles'] ?? null) ? $input['youtube_titles'] : [];
            foreach (is_array($input['youtube_urls'] ?? null) ? $input['youtube_urls'] : [] as $index => $url) {
                if (is_string($url) && filled($url) && (new EducationalArticle)->youtubeVideoId($url) === null) {
                    $validator->errors()->add("youtube_urls.$index", 'Enter a valid YouTube video link.');
                } elseif (is_string($url) && filled($url) && ! $validator->errors()->has('youtube_urls') && ! $validator->errors()->has("youtube_urls.$index") && blank($videoTitles[$index] ?? null)) {
                    $validator->errors()->add("youtube_titles.$index", 'Enter a title for this video.');
                }
            }
        });

        return $validator;
    }

    private function canonicalUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        $port = $parts['port'] ?? null;
        $port = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80) ? null : $port;

        return $scheme.'://'.($parts['user'] ?? '').(isset($parts['pass']) ? ':'.$parts['pass'] : '')
            .(isset($parts['user']) ? '@' : '').strtolower($parts['host'] ?? '')
            .($port ? ':'.$port : '').($parts['path'] ?? '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
