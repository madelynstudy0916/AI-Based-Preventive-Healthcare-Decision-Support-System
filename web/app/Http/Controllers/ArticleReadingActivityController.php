<?php

namespace App\Http\Controllers;

use App\Models\ArticleReadingActivity;
use App\Models\EducationalArticle;
use App\Services\UserChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArticleReadingActivityController extends Controller
{
    public function store(Request $request, int $article): JsonResponse
    {
        $article = EducationalArticle::published()->findOrFail($article);
        $sections = array_keys($article->readingSections());
        abort_if($sections === [], 422, 'This article has no reading sections.');
        abort_if(array_diff(array_keys($request->all()), ['_token', 'event', 'token', 'section']) !== [], 422);
        $data = $request->validate(['event' => ['required', Rule::in(['start', 'resume', 'pause', 'pulse', 'visit', 'final'])],
            'token' => ['nullable', 'uuid'], 'section' => ['nullable', Rule::in($sections)]]);
        $week = UserChecklist::weekStart()->toDateString();
        $identity = ['user_id' => $request->user()->id, 'educational_article_id' => $article->id, 'week_started_on' => $week];
        $headers = ['Cache-Control' => 'private, no-store'];
        if (ArticleReadingActivity::where($identity)->exists()) {
            return response()->json(['completed' => true], 200, $headers);
        }
        $key = 'article_reading.'.$article->id;
        if ($data['event'] === 'start') {
            $progress = ['token' => (string) Str::uuid(), 'user_id' => $request->user()->id, 'week' => $week, 'seconds' => 0, 'last' => now()->getTimestampMs(), 'active' => true, 'visited' => [], 'final' => false];
        } else {
            $progress = $request->session()->get($key);
            abort_unless(is_array($progress) && $progress['user_id'] === $request->user()->id && $progress['week'] === $week && hash_equals($progress['token'], $data['token'] ?? ''), 409, 'Start a fresh reading session.');
            $elapsed = (now()->getTimestampMs() - $progress['last']) / 1000;
            if ($data['event'] === 'pulse' && $progress['active'] && $elapsed >= 0 && $elapsed <= 15) {
                $progress['seconds'] += min($elapsed, 7);
            }
            if ($data['event'] === 'resume') {
                $progress['active'] = true;
            } elseif ($data['event'] === 'pause') {
                $progress['active'] = false;
            }
            if (in_array($data['event'], ['pulse', 'resume', 'pause'], true)) {
                $progress['last'] = now()->getTimestampMs();
            }
            if ($progress['active'] && filled($data['section'] ?? null) && in_array($data['event'], ['visit', 'final'], true)) {
                $progress['visited'] = array_values(array_unique([...$progress['visited'], $data['section']]));
                if ($data['event'] === 'final' && $data['section'] === end($sections)) {
                    $progress['final'] = true;
                }
            }
        }
        $complete = $progress['seconds'] >= 30 && $progress['final'] && array_diff($sections, $progress['visited']) === [];
        if ($complete) {
            ArticleReadingActivity::firstOrCreate($identity, ['completed_at' => now()]);
            $request->session()->forget($key);
        } else {
            $request->session()->put($key, $progress);
        }

        return response()->json(['completed' => $complete, 'token' => $progress['token']], 200, $headers);
    }
}
