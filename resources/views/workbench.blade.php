<div>
    @if ($this->endpoints === [])
        <section class="panel">
            <p>No API endpoints are available. Run <code>php artisan api-tester:generate</code> and reload this page.</p>
        </section>
    @else
        <div class="grid">
            <form class="panel" wire:submit="send">
                <h2>Request</h2>
                <label for="endpoint">Endpoint</label>
                <select id="endpoint" wire:model.live="selected">
                    <option value="">Select an endpoint</option>
                    @foreach ($this->endpoints as $key => $endpoint)
                        <option value="{{ $key }}">{{ $key }}</option>
                    @endforeach
                </select>
                @error('selected') <p class="error" role="alert">{{ $message }}</p> @enderror
                @if ($this->selectedEndpoint)
                    @foreach ($parameterNames as $parameter)
                        <label for="param-{{ $parameter }}">{{ $parameter }}</label>
                        <input id="param-{{ $parameter }}" wire:model="parameters.{{ $parameter }}">
                        @error('parameters.'.$parameter) <p class="error" role="alert">{{ $message }}</p> @enderror
                    @endforeach
                    <label for="api-token">API bearer token</label>
                    <input id="api-token" type="password" wire:model="token" autocomplete="off">
                    @error('token') <p class="error" role="alert">{{ $message }}</p> @enderror
                    <label for="payload">{{ $this->selectedEndpoint['method'] === 'GET' ? 'Query parameters (JSON)' : 'Request body (JSON)' }}</label>
                    <textarea id="payload" wire:model="payload" rows="11" spellcheck="false"></textarea>
                    @error('payload') <p class="error" role="alert">{{ $message }}</p> @enderror
                    <button type="submit" class="submit" wire:loading.attr="disabled">Send request</button>
                @endif
            </form>
            <section class="panel" aria-live="polite">
                <h2>Response</h2>
                <p wire:loading wire:target="send">Sending request…</p>
                @if ($status !== null)
                    <p>HTTP {{ $status }}</p>
                    @if ($responseHeaders !== [])
                        <details><summary>Response headers</summary><pre>{{ json_encode($responseHeaders, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre></details>
                    @endif
                    <pre>{{ $responseBody }}</pre>
                @else
                    <p>Send a request to see the response.</p>
                @endif
            </section>
        </div>
    @endif
</div>
