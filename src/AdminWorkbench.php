<?php

declare(strict_types=1);

namespace Worxstream\ApiTester;

use Illuminate\Support\Facades\Gate;

final class AdminWorkbench extends Workbench
{
    public function boot(): void
    {
        $ability = config('api-tester.admin_ability');

        abort_unless(is_string($ability) && $ability !== '' && request()->user() !== null, 403);

        Gate::authorize($ability);
    }
}
