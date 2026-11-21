<?php

namespace App\Services;

use App\Models\EducationalArticle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class YouTubeVideoMetadata
{
    /** @param list<?string> $urls @param list<?string> $titles @return list<?string> */
    public function resolveTitles(array $urls, array $titles): array
    {
        $resolved = [];
        foreach ($urls as $index => $url) {
            $manualTitle = trim(is_string($titles[$index] ?? null) ? $titles[$index] : '');
            $resolved[] = $manualTitle !== '' ? $manualTitle : (is_string($url) && filled($url) ? $this->titleFor($url) : null);
        }

        return $resolved;
    }

    public function titleFor(string $url): ?string
    {
        $videoId = (new EducationalArticle)->youtubeVideoId($url);
        if ($videoId === null) {
            return null;
        }

        try {
            $response = Http::acceptJson()->connectTimeout(1)->timeout(3)->get('https://www.youtube.com/oembed', [
                'url' => 'https://www.youtube.com/watch?v='.$videoId,
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $title = $response->json('title');
        if (! is_string($title) || trim(strip_tags($title)) === '') {
            return null;
        }

        return mb_substr(trim(strip_tags($title)), 0, 300);
    }
}
