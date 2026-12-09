<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Worxstream\ApiTester\GenerateCollections;

final class ApiTesterTest extends TestCase
{
    private const ENTRY = '/tools/api-tester';

    private const PASSWORD = 'local-demo-test-only';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Sec-Fetch-Site', 'same-origin');

        config(['session.driver' => 'array', 'cache.default' => 'array', 'api-tester.base_url' => 'http://api.example.test']);
        Route::get('/api/items/{item}', [ApiTesterFixtureController::class, 'show'])->name('fixture.items');
        Route::get('/api/items-locked', [ApiTesterFixtureController::class, 'locked']);
        Route::get('/api/items-hidden', [ApiTesterFixtureController::class, 'hidden']);
        $this->artisan('api-tester:generate')->assertSuccessful();
    }

    public function test_missing_password_and_disabled_configuration_fail_closed(): void
    {
        config(['api-tester.password' => '']);
        $this->get(self::ENTRY)->assertNotFound();
        $this->post(self::ENTRY.'/unlock', ['password' => ''])->assertNotFound();

        config(['api-tester.password' => self::PASSWORD, 'api-tester.enabled' => false]);
        $this->get(self::ENTRY.'/workbench')->assertNotFound();
    }

    public function test_password_form_and_rate_limit(): void
    {
        $this->get(self::ENTRY)->assertOk()->assertSee('Access password')->assertSee('name="_token"', false);
        $this->get(self::ENTRY.'/workbench')->assertForbidden();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(self::ENTRY.'/unlock', ['password' => 'wrong'])->assertSessionHasErrors('password');
        }

        $this->post(self::ENTRY.'/unlock', ['password' => self::PASSWORD])->assertStatus(429);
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

    public function test_livewire_update_denies_stale_password_expired_and_locked_grants(): void
    {
        Http::fake();
        $snapshot = $this->unlockAndReadSnapshot();

        config(['api-tester.password' => 'rotated']);
        $this->update($snapshot)->assertForbidden();

        config(['api-tester.password' => self::PASSWORD]);
        $this->travel(31)->minutes();
        $this->update($snapshot)->assertForbidden();
        $this->travelBack();

        $this->post(self::ENTRY.'/lock')->assertRedirect(self::ENTRY);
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

    private function unlockAndReadSnapshot(): string
    {
        $this->post(self::ENTRY.'/unlock', ['password' => self::PASSWORD])->assertRedirect(self::ENTRY.'/workbench');
        $page = $this->get(self::ENTRY.'/workbench')->assertOk()->assertSee('Lock tester')->assertSee('livewire.js')->assertSee('Search collections or endpoints');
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
