<?php

declare(strict_types=1);

namespace Anirban5400\LaravelApiTester;

use Illuminate\Http\Request;

final class RequireTesterAccess
{
    public const SESSION_KEY = 'laravel-api-tester.access';

    public static function ensureConfigured(): void
    {
        abort_unless(config('api-tester.enabled'), 404);
    }

    public static function password(): string
    {
        return (string) config('api-tester.password');
    }

    public static function fingerprint(): string
    {
        return hash_hmac('sha256', self::password(), (string) config('app.key'));
    }

    public static function granted(Request $request): bool
    {
        $user = $request->user();
        if (! config('api-tester.enabled') || $user === null) {
            return false;
        }

        if (self::password() === '') {
            return true;
        }

        $grant = $request->session()->get(self::SESSION_KEY);

        return is_array($grant) && ($grant['user_id'] ?? null) === (string) $user->getAuthIdentifier()
            && $grant['expires_at'] > now()->timestamp
            && hash_equals(self::fingerprint(), $grant['fingerprint']);
    }
}
