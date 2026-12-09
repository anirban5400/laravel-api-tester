# Laravel API Tester

A standalone workbench for testing an application's registered API endpoints. Requires PHP 8.4+, Laravel 13, and Livewire 4. It uses the host application's session and cache drivers.

## Install from GitHub

Run these commands in the consuming application:

```sh
composer config repositories.api-tester git https://github.com/anirban5400/laravel-api-tester.git
composer require anirban5400/laravel-api-tester:dev-main
```

Set the path in the consuming application's environment. Add a distinct tester password if you want a second gate after sign-in:

```dotenv
API_TESTER_ENABLED=true
API_TESTER_PATH=laravel-api-tester
API_TESTER_PASSWORD="replace-with-a-long-random-password"
```

Use a path that the application has available. The tester uses `APP_URL` as the API base URL by default. Set `API_TESTER_BASE_URL` if the endpoints use a different trusted base. If the application caches configuration or routes, rebuild those caches using its normal deployment steps after changing these settings.

Open `/laravel-api-tester`, or the custom path you configured. The tester requires the application's normal login through its default authentication guard. The host must provide a named `login` route or configure Laravel's guest redirect so unauthenticated visitors can sign in.

Leave `API_TESTER_PASSWORD` empty to open the workbench immediately after signing in. If you set it, the workbench also requires the tester password and grants access for 30 minutes. **Log out of tester** clears that grant and preserves the host login. When using host login alone, sign out of the host app to end tester access. Changing the tester password and reloading configuration revokes earlier grants.

## Generate API documentation and examples

Run this in the **consuming Laravel application**:

```sh
php artisan api-tester:generate
```

The command discovers registered GET, POST, PUT, PATCH, and DELETE routes under `/api` without a domain constraint. It reads request examples from controller method PHPDoc and replaces the workbench's private JSON collection at `storage/app/private/api-tester/endpoints.json`. Rerun it after changing routes or PHPDoc, or click the refresh button beside the workbench's collection search. The workbench reports application controller endpoints with missing or invalid examples.

### Add a payload example

In the host app's `routes/api.php`, register a route such as:

```php
use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::patch('/projects/{project}', [ProjectController::class, 'update'])
    ->name('api.projects.update');
```

On the corresponding controller method, add PHPDoc above its declaration:

```php
/**
 * Example 1: Rename project:
 * {
 *   // Note: Use a project ID from your test data.
 *   "project": 42,
 *   "name": "Demo project"
 * }
 *
 * Example 2: Archive project:
 * {"project": 42, "archived": true}
 */
```

These are illustrative payloads. Use the fields your controller validates. After regeneration, choose a labeled example in the request editor. In the first example, `project` fills `{project}` and the request body contains only `{"name":"Demo project"}`. A dedicated path field overrides the value from the payload.

- A one-line example can be written as `Example: {"limit": 10}`.
- When multiple routes share a controller method, start each route-specific block with `@api-tester-route` followed by the route name. A block can list several space-separated names. PHPDoc above the first annotation applies to every route.
- Use `@api-tester-hide` to omit an endpoint or `@api-tester-disabled` to list it with sending disabled. Routes without an example start with an empty JSON object.

## Send and inspect a request

1. Search for an endpoint in the sidebar and select it.
2. Enter the API bearer token if the endpoint requires one. Use `{{company_id}}` and `{{user_id}}` in payloads or headers to insert the corresponding environment values.
3. Choose an example or edit the payload. The payload accepts a JSON object and optional `//` comments. For GET, the editor contents become query parameters by default. Select **Send GET payload as JSON body** if the endpoint expects a body. The other supported methods send JSON.
4. Click **Send** to inspect the HTTP status, timing, size, selected headers, and response body. The display shows up to 64 KiB of response text.

The API endpoint applies its own authentication. The workbench clears bearer tokens after a send and remembers the sidebar, layout, and active tabs.

## Develop and test

Clone the package into a directory adjacent to an independent Laravel 13 demo app. In that app, run:

```sh
composer config repositories.api-tester path ../laravel-api-tester
composer require anirban5400/laravel-api-tester:dev-main
```

Enable the tester in the demo environment and set the test password to `local-demo-test-only`. Copy `tests/ApiTesterTest.php` from the package to `tests/Feature/ApiTesterTest.php` in the demo, then run:

```sh
php artisan test --compact tests/Feature/ApiTesterTest.php
```

## Versioning and feature upgrades

Every release increases the version. Use a patch bump for compatible fixes, a minor bump for compatible features, and a major bump for breaking changes. Composer reads the version from the Git tag.

Check the published tags, verify the release in an independent Laravel app, and tag the tested commit. Publish the commit and its annotated tag together. Update the install command to require the new release as its minimum version, and verify the tag on GitHub before sharing the command.

The next planned release is `v2.0.0` because the PHP namespace, Livewire aliases, and standalone routes changed. The install command above uses `dev-main` until the new tag is published.

For a feature release, remove the old package and reinstall the new version **in the consuming Laravel application**. Once `v2.0.0` is published, run:

```sh
composer remove anirban5400/laravel-api-tester
composer require 'anirban5400/laravel-api-tester:^2.0.0'
php artisan api-tester:generate
composer show anirban5400/laravel-api-tester
```

Keep the existing `API_TESTER_*` settings during the reinstall. If the app manually registers the provider, remove the old registration and use Composer discovery. Update imports to `Anirban5400\LaravelApiTester` and embedded components to `laravel-api-tester-admin` where applicable. Refresh config and route caches if the app uses them, then sign in to the tester again.

To uninstall permanently, remove the Composer package and its environment settings, then refresh application caches. The generated collection belongs to the consuming app.

## Embed in an existing admin area

Set `API_TESTER_ADMIN_ABILITY=view-api-tester` and define that Gate ability using the host application's admin policy. The embedded component uses the host's authenticated web session and rechecks the ability on each Livewire request. The standalone password route can be disabled independently.

Register a host-owned route and use your existing middleware:

```php
Route::view('/admin/api-tester', 'admin.api-tester')
    ->middleware(['auth', 'can:view-api-tester']);
```

In the admin layout, load Livewire styles and scripts once and include the workbench stylesheet in the document head.

```blade
@include('api-tester::styles')
```

Mount the admin workbench in your page content.

```blade
@livewire('laravel-api-tester-admin')
```
