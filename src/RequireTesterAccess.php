<?php

declare(strict_types=1);

namespace Worxstream\ApiTester;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireTesterAccess
{
    public const SESSION_KEY = 'worxstream.api-tester.access';

    public function handle(Request $request, Closure $next): Response
    {
        self::ensureConfigured();

        abort_unless(self::granted($request), 403);

        return $next($request);
    }

    public static function ensureConfigured(): void
    {
        abort_unless(config('api-tester.enabled') && self::password() !== '', 404);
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
        $grant = $request->session()->get(self::SESSION_KEY);

        return config('api-tester.enabled') && self::password() !== ''
            && is_array($grant) && $grant['expires_at'] > now()->timestamp
            && hash_equals(self::fingerprint(), $grant['fingerprint']);
    }
}
