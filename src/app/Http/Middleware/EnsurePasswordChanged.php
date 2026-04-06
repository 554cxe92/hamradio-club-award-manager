<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirect users with must_change_password=true to the change-password page.
 * Allows the change-password route and logout through unconditionally.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            $allowed = [
                route('auth.change-password'),
                route('auth.change-password.update'),
                route('auth.logout'),
            ];

            if (!in_array($request->url(), $allowed, true)) {
                return redirect()->route('auth.change-password')
                    ->with('warning', 'You must change your password before continuing.');
            }
        }

        return $next($request);
    }
}
