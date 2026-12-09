# Laravel API Tester

A standalone workbench for testing an application's registered API endpoints. Requires PHP 8.4+, Laravel 13, and Livewire 4. It uses the host application's session and cache drivers.

## Install from GitHub

Run these commands in the consuming application:

```sh
composer config repositories.api-tester git https://github.com/anirban5400/laravel-api-tester.git
composer require anirban5400/laravel-api-tester:^1.1
```

Set a distinct password in the consuming application's environment:

```dotenv
API_TESTER_ENABLED=true
API_TESTER_PATH=laravel-api-tester
API_TESTER_PASSWORD="replace-with-a-long-random-password"
```

The tester uses the consuming application's `APP_URL` as its API base URL. Set `API_TESTER_BASE_URL` to use a different trusted API base. Use HTTPS for deployed tester pages and remote API targets. If the app caches configuration or routes, rebuild those caches using its usual deployment steps after changing these settings.

Open the configured path, such as `/laravel-api-tester`, on the consuming application's domain. Enter the configured password to open the workbench at that same URL. Generate the collection from the workbench or the command line. The grant lasts 30 minutes. **Lock tester** ends that grant without signing the user out of the host application. Change the environment password and reload configuration to revoke previous grants.

```sh
php artisan api-tester:generate
```

Run the command or click **Generate collections** in the workbench after changing API routes or request examples. Both replace the same private collection at `storage/app/private/api-tester/endpoints.json`. The workbench also shows a report for application controller routes with missing or invalid examples. It includes GET, POST, PUT, PATCH, and DELETE routes under `/api` without a domain constraint. Controller methods can provide an inline `Example: {"limit": 3}` or a JSON object on the following lines. Numbered examples are selectable in the request editor. Add a `// Note: ...` line inside an example to display guidance beside that example. If controller routes share a method, use `@api-tester-route route.name` to start route-specific PHPDoc. An annotation can list several space-separated route names. PHPDoc above the first annotation applies to every route. Use @api-tester-hide to omit a controller endpoint from the collection or @api-tester-disabled to display it without allowing requests. Routes without an example start with an empty JSON object.

Search the endpoint sidebar, choose an endpoint, fill any path parameters, and enter an API bearer token when required. The request editor accepts a JSON payload and safe custom headers. Use {{company_id}} and {{user_id}} in payloads or headers with the corresponding environment fields. Bearer tokens are cleared after a send. The browser remembers the sidebar, layout, and active tabs. An example or JSON payload can supply named path parameters. A dedicated path field takes precedence, and the tester removes values used as path parameters from the outgoing query or body. GET payloads become query parameters. Other supported methods send a JSON body. The workbench displays the HTTP status, selected response headers, and up to 64 KiB of response text. API authentication continues to be handled by the destination application.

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

Publish releases from the package repository. On a consuming application, run `composer update anirban5400/laravel-api-tester` to pick up new compatible tags. To uninstall, run `composer remove anirban5400/laravel-api-tester`, remove the tester environment variables, and refresh application caches. The consumer owns its generated collection file.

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
@livewire('worxstream-api-tester-admin')
```
