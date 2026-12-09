<?php

declare(strict_types=1);

namespace Tests\Feature;

use Anirban5400\LaravelApiTester\GenerateCollections;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ApiTesterTest extends TestCase
{
    private const ENTRY = '/tools/api-tester';

    private const PASSWORD = 'local-demo-test-only';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->actingAs(new GenericUser(['id' => 1]));
        Route::get('/fixture-login', static fn () => 'Sign in')->name('login');
        Route::getRoutes()->refreshNameLookups();

        config(['session.driver' => 'array', 'cache.default' => 'array', 'api-tester.base_url' => 'http://api.example.test']);
        Route::get('/api/items/{item}', [ApiTesterFixtureController::class, 'show'])->name('fixture.items');
        Route::get('/api/items-locked', [ApiTesterFixtureController::class, 'locked']);
        Route::get('/api/items-hidden', [ApiTesterFixtureController::class, 'hidden']);
        $this->artisan('api-tester:generate')->assertSuccessful();
    }

    public function test_guest_must_sign_in_even_with_the_tester_password(): void
    {
        auth()->forgetGuards();

        $this->get(self::ENTRY)->assertRedirect(route('login'));
        $this->post(self::ENTRY, ['password' => self::PASSWORD])->assertRedirect(route('login'));

        config(['api-tester.password' => '']);
        $this->get(self::ENTRY)->assertRedirect(route('login'));
    }

    public function test_signed_in_user_can_open_the_tester_without_an_optional_password(): void
    {
        config(['api-tester.password' => '']);
        $page = $this->get(self::ENTRY)->assertOk()->assertSee('Generate collections')->assertDontSee('Access password');
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches));
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES);
        $this->update($snapshot, ['search' => 'items'], [])->assertOk();

        auth()->forgetGuards();
        $this->update($snapshot)->assertForbidden();
    }

    public function test_disabled_configuration_fails_closed(): void
    {
        config(['api-tester.enabled' => false]);
        $this->get(self::ENTRY)->assertNotFound();
        $this->post(self::ENTRY, ['password' => self::PASSWORD])->assertNotFound();
    }

    public function test_password_form_and_rate_limit(): void
    {
        $this->get(self::ENTRY)->assertOk()->assertSee('Access password')->assertSee('name="_token"', false);
        $this->get(self::ENTRY.'/workbench')->assertNotFound();
        $this->post(self::ENTRY.'/unlock')->assertNotFound();
        $this->post(self::ENTRY.'/lock')->assertNotFound();
        $this->post(self::ENTRY, ['action' => 'unknown'])->assertStatus(400);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(self::ENTRY, ['password' => 'wrong'])->assertSessionHasErrors('password');
        }

        $this->post(self::ENTRY, ['password' => self::PASSWORD])->assertStatus(429);
    }

    public function test_package_discovers_routes_generates_examples_and_sends_api_requests(): void
    {
        Http::preventStrayRequests();
        Http::fake(['http://api.example.test/api/items/*' => Http::response(['result' => 'ready'])]);

        $collection = json_decode(file_get_contents(storage_path(GenerateCollections::FILE)), true);
        $fixture = $collection['GET /api/items/{item}'];
        $this->assertSame(['limit' => 3], json_decode($fixture['example'], true));
        $this->assertSame('Company lookup', $fixture['examples'][1]['label']);
        $this->assertSame(
            ['company_id' => '{{company_id}}', 'url' => 'https://example.test'],
            json_decode($fixture['examples'][1]['payload'], true)
        );
        $this->assertFileDoesNotExist(public_path('api-tester/endpoints.json'));

        $snapshot = $this->selectFixtureEndpoint($this->unlockAndReadSnapshot());
        $this->update($snapshot, [
            'parameters' => ['item' => 'a+b'],
            'payload' => '{"limit":3,"company_id":"{{company_id}}"}',
            'companyId' => '123',
            'userId' => '456',
            'headers' => '{"X-User-Id":"{{user_id}}"}',
            'token' => 'example-token',
        ])->assertOk()->assertSee('ready');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://api.example.test/api/items/a%2Bb?limit=3&company_id=123'
            && $request->hasHeader('Authorization', 'Bearer example-token')
            && $request->hasHeader('X-User-Id', '456'));
    }

    public function test_get_can_send_a_json_body_with_comments_removed(): void
    {
        Http::preventStrayRequests();
        Http::fake(['http://api.example.test/api/items/*' => Http::response(['result' => 'ready'])]);
        $snapshot = $this->selectFixtureEndpoint($this->unlockAndReadSnapshot());

        $this->update($snapshot, [
            'sendGetAsJson' => true,
            'payload' => <<<'JSON'
                {
                    // The route consumes this value.
                    "item": "example",
                    "url": "https://example.test/items"
                }
                JSON,
        ])->assertOk()->assertSee('ready');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'http://api.example.test/api/items/example'
            && $request->hasHeader('Content-Type', 'application/json')
            && $request->data() === ['url' => 'https://example.test/items']);
    }

    public function test_livewire_update_denies_stale_password_expired_and_locked_grants(): void
    {
        Http::fake();
        $snapshot = $this->unlockAndReadSnapshot();

        $this->actingAs(new GenericUser(['id' => 2]));
        $this->update($snapshot)->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 1]));

        config(['api-tester.password' => 'rotated']);
        $this->update($snapshot)->assertForbidden();

        config(['api-tester.password' => self::PASSWORD]);
        $this->travel(31)->minutes();
        $this->update($snapshot)->assertForbidden();
        $this->travelBack();

        $this->post(self::ENTRY, ['action' => 'lock'])->assertRedirect(self::ENTRY);
        $this->get(self::ENTRY)->assertOk()->assertSee('Access password')->assertDontSee('Log out of tester');
        $this->update($snapshot)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_rejects_unlisted_endpoints_and_unsafe_path_parameters(): void
    {
        Http::fake();
        $snapshot = $this->unlockAndReadSnapshot();

        $this->update($snapshot, ['selected' => 'GET https://elsewhere.example/api/items'])->assertOk()
            ->assertSee('Select an endpoint from the collection.');
        $this->update($this->selectFixtureEndpoint($snapshot), [
            'parameters' => ['item' => '../secret'],
        ])->assertOk()->assertSee('Enter a valid path value.');

        Http::assertNothingSent();
    }

    public function test_search_and_endpoint_metadata_in_the_workbench(): void
    {
        Http::fake();
        $collection = json_decode(file_get_contents(storage_path(GenerateCollections::FILE)), true);
        $this->assertArrayNotHasKey('GET /api/items-hidden', $collection);
        $this->assertTrue($collection['GET /api/items-locked']['disabled']);

        $snapshot = $this->unlockAndReadSnapshot();
        $this->update($snapshot, ['search' => 'nothing matches'], [])->assertOk()->assertSee('No matching endpoints.');

        $this->update($snapshot, ['selected' => 'GET /api/items-locked'])->assertOk()
            ->assertSee('This endpoint is locked in the tester.');
        Http::assertNothingSent();
    }

    public function test_cannot_override_the_request_destination_with_headers(): void
    {
        Http::fake();
        $snapshot = $this->selectFixtureEndpoint($this->unlockAndReadSnapshot());

        $this->update($snapshot, ['parameters' => ['item' => '123'], 'headers' => '{"Host":"elsewhere.example"}'])
            ->assertOk()->assertSee('One or more header names or values are unsupported.');

        Http::assertNothingSent();
    }

    public function test_regeneration_reports_bad_examples_and_preserves_route_specific_examples(): void
    {
        $snapshot = $this->selectFixtureEndpoint($this->unlockAndReadSnapshot());
        Route::get('/api/docs/items/read', [ApiTesterFixtureController::class, 'documented'])->name('fixture.docs.read');
        Route::post('/api/docs/items/write', [ApiTesterFixtureController::class, 'documented'])->name('fixture.docs.write');
        Route::get('/api/docs/missing', [ApiTesterFixtureController::class, 'undocumented']);

        $this->update($snapshot, [], [['method' => 'generateCollections', 'params' => []]])
            ->assertOk()->assertSee('endpoints generated')->assertSee('Controller method has no PHPDoc')
            ->assertSee('An example is invalid or incomplete JSON')
            ->assertJsonPath('components.0.effects.html', fn ($html) => str_contains($html, '/api/items/{item}'));

        $collection = json_decode(file_get_contents(storage_path(GenerateCollections::FILE)), true);
        $read = $collection['GET /api/docs/items/read'];
        $this->assertSame('Nested data', $read['examples'][0]['label']);
        $this->assertSame('Use an existing item.', $read['examples'][0]['note']);
        $this->assertSame(['extra' => ['text' => 'https://example.test/{id}']], json_decode($read['example'], true));
        $this->assertNull($read['example_problem']);
        $this->assertSame('{}', $collection['POST /api/docs/items/write']['example']);
        $this->get('/api-tester/endpoints.json')->assertNotFound();
    }

    public function test_failed_regeneration_keeps_the_previous_collection(): void
    {
        $snapshot = $this->unlockAndReadSnapshot();
        $path = storage_path(GenerateCollections::FILE);
        $previous = file_get_contents($path);
        Artisan::shouldReceive('call')->once()->with('api-tester:generate')->andReturn(1);

        $this->update($snapshot, [], [['method' => 'generateCollections', 'params' => []]])
            ->assertOk()->assertSee('Could not generate the API collection.');
        $this->assertSame($previous, file_get_contents($path));
    }

    public function test_payload_path_parameters_are_consumed_and_explicit_fields_take_precedence(): void
    {
        Route::post('/api/items/{item}', [ApiTesterFixtureController::class, 'show']);
        $this->artisan('api-tester:generate')->assertSuccessful();

        Http::preventStrayRequests();
        Http::fake(['http://api.example.test/api/items/*' => Http::response(['result' => 'ready'])]);
        $snapshot = $this->unlockAndReadSnapshot();
        $get = $this->selectFixtureEndpoint($snapshot);

        $this->update($get, [
            'payload' => '{"item":"a+b","limit":3}',
        ])->assertOk()->assertSee('ready');
        $post = $this->update($snapshot, [], [['method' => 'selectEndpoint', 'params' => ['POST /api/items/{item}']]])
            ->assertOk()->json('components.0.snapshot');
        $this->update($post, [
            'parameters' => ['item' => 'override'],
            'payload' => '{"item":"unused","limit":3}',
        ])->assertOk()->assertSee('ready');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'http://api.example.test/api/items/a%2Bb?limit=3');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'http://api.example.test/api/items/override'
            && $request->data() === ['limit' => 3]);
    }

    public function test_older_collections_render_without_report_or_example_notes(): void
    {
        $file = storage_path(GenerateCollections::FILE);
        $collection = json_decode(file_get_contents($file), true);
        foreach ($collection as &$endpoint) {
            unset($endpoint['example_problem']);
            foreach ($endpoint['examples'] as &$example) {
                unset($example['note']);
            }
            unset($example);
        }
        unset($endpoint);
        file_put_contents($file, json_encode($collection, JSON_THROW_ON_ERROR));

        $this->selectFixtureEndpoint($this->unlockAndReadSnapshot());
    }

    public function test_host_admin_component_rechecks_gate_and_login_on_updates(): void
    {
        config(['api-tester.enabled' => false, 'api-tester.admin_ability' => 'view-api-tester']);
        $permitted = true;
        Gate::define('view-api-tester', static function (GenericUser $user) use (&$permitted): bool {
            return $permitted && $user->id === 1;
        });
        Route::middleware('web')->get('/demo-admin/api-tester', static fn () => Blade::render(
            "@extends('api-tester::layout') @section('content') @livewire('laravel-api-tester-admin') @endsection"
        ));

        auth()->forgetGuards();
        $this->get('/demo-admin/api-tester')->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 2]))->get('/demo-admin/api-tester')->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 1]));
        $page = $this->get('/demo-admin/api-tester')->assertOk()->assertSee('Generate collections');
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches));
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES);
        $this->update($snapshot, ['search' => 'items'], [])->assertOk();

        $permitted = false;
        $this->update($snapshot, [], [['method' => 'generateCollections', 'params' => []]])->assertForbidden();
        $permitted = true;
        auth()->forgetGuards();
        $this->flushSession();
        $this->update($snapshot)->assertForbidden();
    }

    private function unlockAndReadSnapshot(): string
    {
        $this->post(self::ENTRY, ['password' => self::PASSWORD])->assertRedirect(self::ENTRY);
        $page = $this->get(self::ENTRY)->assertOk()->assertSee('Log out of tester')->assertSee('livewire.js')->assertSee('Search collections or endpoints');
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES);
    }

    private function selectFixtureEndpoint(string $snapshot): string
    {
        return $this->update($snapshot, ['selected' => 'GET /api/items/{item}'], [])
            ->assertOk()->json('components.0.snapshot');
    }

    private function update(string $snapshot, array $updates = [], ?array $calls = null): TestResponse
    {
        return $this->postJson(route('default-livewire.update'), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates ?: (object) [],
                'calls' => $calls ?? [['method' => 'send', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true']);
    }
}

final class ApiTesterFixtureController
{
    /**
     * Example:
     * {
     *   "limit": 3
     * }
     *
     * Example 2: Company lookup:
     * {
     *   "company_id": {{company_id}}, // Required company
     *   "url": "https://example.test"
     * }
     */
    public function show(): array
    {
        return ['result' => 'ready'];
    }

    /**
     * @api-tester-route fixture.docs.read
     * Example 1: Nested data:
     * {
     *   // Note: Use an existing item.
     *   "extra": {
     *     "text": "https://example.test/{id}"
     *   }
     * }
     * @api-tester-route fixture.docs.write
     * Example: {"incomplete":
     */
    public function documented(): array
    {
        return [];
    }

    public function undocumented(): array
    {
        return [];
    }

    /**
     * @api-tester-disabled
     */
    public function locked(): array
    {
        return [];
    }

    /**
     * @api-tester-hide
     */
    public function hidden(): array
    {
        return [];
    }
}
