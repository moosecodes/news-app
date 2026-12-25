<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin pages answer 404 to everyone not listed in ADMIN_EMAILS. */
class EnsureUserIsAdmin
{
    public static function allows(?User $user): bool
    {
        return $user !== null && in_array(strtolower($user->email), config('analytics.admin_emails'), true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allows($request->user()), 404);

        return $next($request);
    }
}
