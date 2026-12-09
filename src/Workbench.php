<?php

declare(strict_types=1);

namespace Anirban5400\LaravelApiTester;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use stdClass;
use Throwable;

class Workbench extends Component
{
    public string $selected = '';

    public string $search = '';

    public array $expandedGroups = [];

    public int $exampleIndex = 0;

    public string $headers = '{}';

    public string $companyId = '';

    public string $userId = '';

    #[Locked]
    public ?int $duration = null;

    #[Locked]
    public ?int $responseSize = null;

    public string $payload = '{}';

    public bool $sendGetAsJson = false;

    public array $parameters = [];

    public string $token = '';

    #[Locked]
    public ?int $status = null;

    #[Locked]
    public string $responseBody = '';

    #[Locked]
    public array $responseHeaders = [];

    #[Locked]
    public string $generationMessage = '';

    public function boot(): void
    {
        RequireTesterAccess::ensureConfigured();
        abort_unless(RequireTesterAccess::granted(request()), 403);
    }

    #[Computed]
    public function endpoints(): array
    {
        $file = storage_path(GenerateCollections::FILE);

        return File::exists($file) ? json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    #[Computed]
    public function selectedEndpoint(): ?array
    {
        return $this->endpoints[$this->selected] ?? null;
    }

    #[Computed]
    public function baseUrl(): string
    {
        return rtrim((string) (config('api-tester.base_url') ?: config('app.url')), '/');
    }

    #[Computed]
    public function collections(): array
    {
        $search = mb_strtolower(trim($this->search));
        $collections = [];

        foreach ($this->endpoints as $key => $endpoint) {
            $parts = explode('/', trim($endpoint['path'], '/'));
            $folder = preg_match('/^v\d+$/i', $parts[1] ?? '') ? 2 : 1;
            $group = $parts[$folder] ?? 'api';
            $subgroup = $parts[$folder + 1] ?? '';
            $subgroup = isset($parts[$folder + 2]) && ! str_starts_with($subgroup, '{') ? $subgroup : '';
            $label = $key.' '.($endpoint['name'] ?? '').' '.$group.' '.$subgroup;

            if ($search === '' || str_contains(mb_strtolower($label), $search)) {
                $collections[$group][$subgroup][$key] = $endpoint;
            }
        }

        ksort($collections, SORT_NATURAL | SORT_FLAG_CASE);

        return $collections;
    }

    #[Computed]
    public function missingExamples(): array
    {
        return array_filter($this->endpoints, static fn (array $endpoint): bool => isset($endpoint['example_problem']));
    }

    public function generateCollections(): void
    {
        try {
            if (Artisan::call('api-tester:generate') !== 0) {
                $this->generationMessage = 'Could not generate the API collection.';

                return;
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->generationMessage = 'Could not generate the API collection.';

            return;
        }

        unset($this->endpoints, $this->selectedEndpoint, $this->collections, $this->missingExamples);
        if ($this->selected !== '' && $this->selectedEndpoint === null) {
            $this->selectEndpoint('');
        }
        $this->generationMessage = count($this->endpoints).' endpoints generated.';
    }

    public function selectEndpoint(string $key): void
    {
        $this->selected = $key;
        unset($this->selectedEndpoint);
        $this->updatedSelected();
    }

    public function toggleGroup(string $group): void
    {
        if (isset($this->collections[$group])) {
            $this->expandedGroups[$group] = ! ($this->expandedGroups[$group] ?? false);
        }
    }

    public function selectExample(int $index): void
    {
        if (! isset($this->selectedEndpoint['examples'][$index]) || ($this->selectedEndpoint['disabled'] ?? false)) {
            return;
        }

        $this->exampleIndex = $index;
        $this->updatedExampleIndex();
    }

    public function updatedExampleIndex(): void
    {
        $example = $this->selectedEndpoint['examples'][$this->exampleIndex] ?? null;

        if ($example !== null && ! ($this->selectedEndpoint['disabled'] ?? false)) {
            $this->payload = $example['payload'];
        }
    }

    public function clearEnvironment(): void
    {
        $this->reset('token', 'headers', 'companyId', 'userId');
        $this->resetValidation();
    }

    public function updatedSelected(): void
    {
        $this->reset('exampleIndex', 'parameters', 'status', 'responseBody', 'responseHeaders', 'duration', 'responseSize');
        $this->resetValidation();
        $this->payload = ($this->selectedEndpoint['disabled'] ?? false) ? '{}' : ($this->selectedEndpoint['example'] ?? '{}');
    }

    public function send(): void
    {
        $this->reset('status', 'responseBody', 'responseHeaders', 'duration', 'responseSize');
        $this->validate([
            'selected' => 'required|string',
            'payload' => 'required|string|max:65536',
            'headers' => 'required|string|max:16384',
            'companyId' => 'nullable|digits_between:1,20',
            'userId' => 'nullable|digits_between:1,20',
            'token' => ['nullable', 'string', 'max:4096', 'regex:/^[\x21-\x7e]+$/D'],
        ]);

        $endpoint = $this->selectedEndpoint;
        if ($endpoint === null || ! in_array($endpoint['method'], GenerateCollections::METHODS, true)) {
            throw ValidationException::withMessages(['selected' => 'Select an endpoint from the collection.']);
        }

        if ($endpoint['disabled'] ?? false) {
            throw ValidationException::withMessages(['selected' => 'This endpoint is locked in the tester.']);
        }

        $substitutions = ['{{company_id}}' => $this->companyId, '{{user_id}}' => $this->userId];
        $requestJson = preg_replace(<<<'REGEX'
~"(?:[^"\\]|\\.)*"(*SKIP)(*F)|//[^\r\n]*~
REGEX, '', $this->payload);
        $payload = json_decode(strtr($requestJson ?? $this->payload, $substitutions));
        if (! $payload instanceof stdClass) {
            throw ValidationException::withMessages(['payload' => 'Enter a valid JSON object.']);
        }

        $consumed = [];
        $path = preg_replace_callback('/\/?\{([a-zA-Z_][a-zA-Z_0-9]*)(\?)?\}/', function (array $match) use ($payload, &$consumed): string {
            $name = $match[1];
            $consumed[] = $name;
            $value = $this->parameters[$name] ?? '';
            if ($value === '') {
                $value = $payload->{$name} ?? '';
                if (is_int($value)) {
                    $value = (string) $value;
                }
            }

            if ($value === '' && isset($match[2])) {
                return '';
            }

            if (! is_string($value) || ! preg_match('/^[a-zA-Z0-9._~+@-]{1,250}$/D', $value) || in_array($value, ['.', '..'], true)) {
                throw ValidationException::withMessages(['parameters.'.$match[1] => 'Enter a valid path value.']);
            }

            return (str_starts_with($match[0], '/') ? '/' : '').rawurlencode($value);
        }, $endpoint['path']);

        foreach ($consumed as $name) {
            unset($payload->{$name});
        }

        $base = $this->baseUrl;
        $parts = parse_url($base);
        if (! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || empty($parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: [])) !== []) {
            throw ValidationException::withMessages(['selected' => 'Configure a valid HTTP or HTTPS API base URL.']);
        }

        if (! preg_match('~^/api(?:/[a-zA-Z0-9._\~%+@-]+)*/?$~D', $path)
            || preg_match('~/(?:\.|\.\.)(?:/|$)|%(?!2B|40)~i', $path)) {
            throw ValidationException::withMessages(['selected' => 'This endpoint path is unsupported.']);
        }

        $headerObject = json_decode(strtr($this->headers, $substitutions));
        if (! $headerObject instanceof stdClass) {
            throw ValidationException::withMessages(['headers' => 'Enter headers as a JSON object.']);
        }

        $headers = [];
        foreach ($headerObject as $name => $value) {
            $name = strtolower($name);
            if (! preg_match('/^(?:accept|content-type|if-match|if-none-match|idempotency-key|x-[a-z0-9-]+)$/D', $name)
                || preg_match('/^x-(?:forwarded|original|rewrite|http-method|real-ip)/', $name)
                || ! is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw ValidationException::withMessages(['headers' => 'One or more header names or values are unsupported.']);
            }

            $headers[$name] = $value;
        }

        $client = Http::acceptJson()->withHeaders($headers)->connectTimeout(5)->timeout(15)->withoutRedirecting();
        if ($this->token !== '') {
            $client->withToken($this->token);
        }

        $started = hrtime(true);
        try {
            $options = $endpoint['method'] === 'GET' && ! $this->sendGetAsJson
                ? ['query' => (array) $payload]
                : ['json' => $payload];
            $response = $client->send($endpoint['method'], $base.$path, $options);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['selected' => 'Could not connect to the configured API.']);
        } finally {
            $this->reset('token');
            $this->duration = (int) round((hrtime(true) - $started) / 1_000_000);
        }

        $this->status = $response->status();
        $this->responseHeaders = array_intersect_key(
            array_change_key_case($response->headers(), CASE_LOWER),
            array_flip(['content-type', 'content-length', 'location', 'retry-after', 'x-request-id'])
        );
        $body = $response->body();
        $this->responseSize = strlen($body);
        $formatted = $this->responseSize <= 65536 && json_validate($body)
            ? json_encode(json_decode($body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
            : $body;
        $this->responseBody = mb_convert_encoding(substr($formatted, 0, 65536), 'UTF-8', 'UTF-8');
    }

    public function render(): View
    {
        preg_match_all('/\{([a-zA-Z_][a-zA-Z_0-9]*)\??\}/', $this->selectedEndpoint['path'] ?? '', $matches);

        return view('api-tester::workbench', ['parameterNames' => array_unique($matches[1])]);
    }
}
