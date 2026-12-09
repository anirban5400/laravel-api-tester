<?php

declare(strict_types=1);

namespace Anirban5400\LaravelApiTester;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

final class AccessController
{
    public function show(Request $request): Response
    {
        RequireTesterAccess::ensureConfigured();

        $view = RequireTesterAccess::granted($request) ? 'api-tester::page' : 'api-tester::unlock';

        return response()->view($view)->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request): RedirectResponse
    {
        RequireTesterAccess::ensureConfigured();

        return match ($request->input('action', 'unlock')) {
            'unlock' => $this->unlock($request),
            'lock' => $this->lock($request),
            default => abort(400),
        };
    }

    private function unlock(Request $request): RedirectResponse
    {
        if (RequireTesterAccess::password() === '') {
            return redirect()->route('api-tester.entry');
        }

        $key = 'laravel-api-tester:unlock:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);

        $password = $request->input('password');

        if (! is_string($password) || strlen($password) > 4096 || ! hash_equals(RequireTesterAccess::password(), $password)) {
            RateLimiter::hit($key, 60);

            return redirect()->route('api-tester.entry')->withErrors(['password' => 'Incorrect password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate(true);
        $request->session()->put(RequireTesterAccess::SESSION_KEY, [
            'user_id' => (string) $request->user()->getAuthIdentifier(),
            'expires_at' => now()->addMinutes(30)->timestamp,
            'fingerprint' => RequireTesterAccess::fingerprint(),
        ]);

        return redirect()->route('api-tester.entry');
    }

    private function lock(Request $request): RedirectResponse
    {
        $request->session()->forget(RequireTesterAccess::SESSION_KEY);
        $request->session()->regenerateToken();

        return redirect()->route('api-tester.entry');
    }
}
