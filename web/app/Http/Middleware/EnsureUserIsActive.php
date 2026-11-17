<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // A just-registered model may not yet include database-defaulted fields.
        if ($user && ! array_key_exists('is_active', $user->getAttributes())) {
            $user->refresh();
        }

        abort_unless($user?->is_active, 403);

        return $next($request);
    }
}
