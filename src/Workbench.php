<?php

declare(strict_types=1);

namespace Worxstream\ApiTester;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use stdClass;

final class Workbench extends Component
{
    public string $selected = '';

    public string $payload = '{}';

    public array $parameters = [];

    public string $token = '';

    #[Locked]
    public ?int $status = null;

    #[Locked]
    public string $responseBody = '';

    #[Locked]
    public array $responseHeaders = [];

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

    public function updatedSelected(): void
    {
        $this->reset('parameters', 'status', 'responseBody', 'responseHeaders');
        $this->resetValidation();
        $this->payload = $this->selectedEndpoint['example'] ?? '{}';
    }

    public function send(): void
    {
        $this->reset('status', 'responseBody', 'responseHeaders');
        $this->validate([
            'selected' => 'required|string',
            'payload' => 'required|string|max:65536',
            'token' => ['nullable', 'string', 'max:4096', 'regex:/^[\x21-\x7e]+$/D'],
        ]);

        $endpoint = $this->selectedEndpoint;
        if ($endpoint === null || ! in_array($endpoint['method'], GenerateCollections::METHODS, true)) {
            throw ValidationException::withMessages(['selected' => 'Select an endpoint from the collection.']);
        }

        $payload = json_decode($this->payload);
        if (! $payload instanceof stdClass) {
            throw ValidationException::withMessages(['payload' => 'Enter a valid JSON object.']);
        }

        $path = preg_replace_callback('/\/?\{([a-zA-Z_][a-zA-Z_0-9]*)(\?)?\}/', function (array $match): string {
            $value = $this->parameters[$match[1]] ?? '';

            if ($value === '' && isset($match[2])) {
                return '';
            }

            if (! is_string($value) || ! preg_match('/^[a-zA-Z0-9._~+@-]{1,250}$/D', $value) || in_array($value, ['.', '..'], true)) {
                throw ValidationException::withMessages(['parameters.'.$match[1] => 'Enter a valid path value.']);
            }

            return (str_starts_with($match[0], '/') ? '/' : '').rawurlencode($value);
        }, $endpoint['path']);

        $base = rtrim((string) (config('api-tester.base_url') ?: config('app.url')), '/');
        $parts = parse_url($base);
        if (! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || empty($parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: [])) !== []) {
            throw ValidationException::withMessages(['selected' => 'Configure a valid HTTP or HTTPS API base URL.']);
        }

        if (! preg_match('~^/api(?:/[a-zA-Z0-9._\~%+@-]+)*/?$~D', $path)
            || preg_match('~/(?:\.|\.\.)(?:/|$)|%(?!2B|40)~i', $path)) {
            throw ValidationException::withMessages(['selected' => 'This endpoint path is unsupported.']);
        }

        $client = Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
        if ($this->token !== '') {
            $client->withToken($this->token);
        }

        try {
            $options = $endpoint['method'] === 'GET' ? ['query' => (array) $payload] : ['json' => $payload];
            $response = $client->send($endpoint['method'], $base.$path, $options);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['selected' => 'Could not connect to the configured API.']);
        } finally {
            $this->reset('token');
        }

        $this->status = $response->status();
        $this->responseHeaders = array_intersect_key(
            array_change_key_case($response->headers(), CASE_LOWER),
            array_flip(['content-type', 'content-length', 'location', 'retry-after', 'x-request-id'])
        );
        $this->responseBody = mb_convert_encoding(substr($response->body(), 0, 65536), 'UTF-8', 'UTF-8');
    }

    public function render(): View
    {
        preg_match_all('/\{([a-zA-Z_][a-zA-Z_0-9]*)\??\}/', $this->selectedEndpoint['path'] ?? '', $matches);

        return view('api-tester::workbench', ['parameterNames' => $matches[1]]);
    }
}
