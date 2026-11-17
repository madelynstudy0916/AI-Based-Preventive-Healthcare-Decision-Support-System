<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsNotAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user && ! $user->is_active, 403);

        if ($user?->isAdmin()) {
            return redirect()
                ->route('admin.dashboard')
                ->with('status', 'That page is available to regular user accounts only.');
        }

        return $next($request);
    }
}
