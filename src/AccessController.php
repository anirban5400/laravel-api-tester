<?php

declare(strict_types=1);

namespace Worxstream\ApiTester;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

final class AccessController
{
    public function show(Request $request): Response|RedirectResponse
    {
        RequireTesterAccess::ensureConfigured();

        if (RequireTesterAccess::granted($request)) {
            return redirect()->route('api-tester.workbench');
        }

        return response()->view('api-tester::unlock')->header('Cache-Control', 'no-store');
    }

    public function unlock(Request $request): RedirectResponse
    {
        RequireTesterAccess::ensureConfigured();

        $key = 'worxstream:api-tester:unlock:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);

        $password = $request->input('password');

        if (! is_string($password) || strlen($password) > 4096 || ! hash_equals(RequireTesterAccess::password(), $password)) {
            RateLimiter::hit($key, 60);

            return redirect()->route('api-tester.entry')->withErrors(['password' => 'Incorrect password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate(true);
        $request->session()->put(RequireTesterAccess::SESSION_KEY, [
            'expires_at' => now()->addMinutes(30)->timestamp,
            'fingerprint' => RequireTesterAccess::fingerprint(),
        ]);

        return redirect()->route('api-tester.workbench');
    }

    public function lock(Request $request): RedirectResponse
    {
        RequireTesterAccess::ensureConfigured();
        $request->session()->forget(RequireTesterAccess::SESSION_KEY);
        $request->session()->regenerateToken();

        return redirect()->route('api-tester.entry');
    }

    public function workbench(): Response
    {
        return response()->view('api-tester::page')->header('Cache-Control', 'no-store');
    }
}
