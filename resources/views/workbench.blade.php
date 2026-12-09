<div class="tester"
    x-data="{
        sidebar: true,
        split: false,
        requestTab: 'payload',
        responseTab: 'payload',
        preferenceKey: 'laravel-api-tester:layout:' + window.location.pathname,
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(this.preferenceKey)) || {};
                this.sidebar = saved.sidebar !== false;
                this.split = saved.split === true;
                this.requestTab = saved.requestTab === 'headers' ? 'headers' : 'payload';
                this.responseTab = saved.responseTab === 'headers' ? 'headers' : 'payload';
            } catch {}
        },
        savePreferences() {
            const { sidebar, split, requestTab, responseTab } = this;
            try {
                localStorage.setItem(this.preferenceKey, JSON.stringify({ sidebar, split, requestTab, responseTab }));
            } catch {}
        }
    }"
    x-effect="savePreferences()">
    <div class="tester-generation">
        <button type="button" wire:click="generateCollections" wire:loading.attr="disabled" wire:target="generateCollections">Generate collections</button>
        <span role="status">
            <span wire:loading wire:target="generateCollections">Generating collections…</span>
            <span wire:loading.remove wire:target="generateCollections">{{ $generationMessage }}</span>
        </span>
        @if ($this->missingExamples !== [])
            <details>
                <summary>Missing or invalid examples ({{ count($this->missingExamples) }})</summary>
                <ul>
                    @foreach ($this->missingExamples as $key => $endpoint)
                        <li><strong>{{ $key }}</strong> {{ $endpoint['name'] }}<br>
                            <code>{{ $endpoint['example_problem']['action'] }}</code>
                            {{ $endpoint['example_problem']['reason'] }}
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
    <div class="tester-environment">
        <label>URL <input type="url" readonly value="{{ $this->baseUrl }}"></label>
        <label>Token <input type="password" wire:model="token" autocomplete="new-password" placeholder="API bearer token"></label>
        <label>company_id <input wire:model="companyId" inputmode="numeric" autocomplete="off"></label>
        <label>user_id <input wire:model="userId" inputmode="numeric" autocomplete="off"></label>
        <button type="button" wire:click="clearEnvironment">Clear</button>
    </div>
    @if ($errors->any())
        <div class="tester-errors" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @if ($this->endpoints === [])
        <p>Generate collections to load the registered API endpoints.</p>
    @else
        <div class="tester-grid" :class="{ 'tester-with-sidebar': sidebar }">
            <aside class="tester-sidebar" aria-label="API collections" x-show="sidebar">
                <div class="tester-search">
                    <input type="search" aria-label="Search collections or endpoints" placeholder="Search collections or endpoints" wire:model.live.debounce.300ms="search">
                    <span>{{ count($this->collections) }} groups</span>
                </div>
                <div class="tester-tree">
                    @forelse ($this->collections as $group => $subgroups)
                        @php($expanded = trim($search) !== '' || ($expandedGroups[$group] ?? false))
                        <div class="tester-group" wire:key="api-group-{{ $group }}">
                            <button type="button" class="tester-group-title" aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                                wire:click="toggleGroup(@js($group))">{{ $expanded ? '▾' : '▸' }} {{ str_replace('-', ' ', $group) }} <span>{{ array_sum(array_map('count', $subgroups)) }}</span></button>
                            @if ($expanded)
                                @foreach ($subgroups as $subgroup => $endpoints)
                                    @if ($subgroup !== '')
                                        <div class="tester-subgroup">{{ str_replace('-', ' ', $subgroup) }}</div>
                                    @endif
                                    @foreach ($endpoints as $key => $endpoint)
                                        <button type="button" class="tester-endpoint"
                                            wire:key="api-endpoint-{{ md5($key) }}"
                                            wire:click="selectEndpoint(@js($key))"
                                            @if ($selected === $key) aria-current="true" @endif>
                                            <span class="tester-method" data-method="{{ $endpoint['method'] }}">{{ $endpoint['method'] }}</span>
                                            <span title="{{ $endpoint['path'] }}">{{ ltrim($endpoint['path'], '/') }}</span>
                                            @if ($endpoint['disabled'] ?? false)<small>Locked</small>@endif
                                        </button>
                                    @endforeach
                                @endforeach
                            @endif
                        </div>
                    @empty
                        <p>No matching endpoints.</p>
                    @endforelse
                </div>
            </aside>
            <form wire:submit="send" class="tester-request">
                <div class="tester-toolbar">
                    <button type="button" @click="sidebar = !sidebar" :aria-pressed="sidebar" aria-label="Toggle endpoint sidebar" title="Toggle endpoint sidebar">☰</button>
                    <span class="tester-method" data-method="{{ $this->selectedEndpoint['method'] ?? '' }}">{{ $this->selectedEndpoint['method'] ?? '—' }}</span>
                    <input aria-label="Endpoint path" readonly value="{{ $this->selectedEndpoint['path'] ?? '' }}" placeholder="Select an endpoint">
                    <button type="submit" class="tester-send" wire:loading.attr="disabled" wire:target="send"
                        @disabled(! $this->selectedEndpoint || ($this->selectedEndpoint['disabled'] ?? false))>Send</button>
                </div>
                <div class="tester-display">
                    @if (count($this->selectedEndpoint['examples'] ?? []) > 1)
                        <label class="tester-example">Example
                            <select wire:model.live="exampleIndex">
                                @foreach ($this->selectedEndpoint['examples'] as $index => $example)
                                    <option value="{{ $index }}">{{ $example['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($note = $this->selectedEndpoint['examples'][$exampleIndex]['note'] ?? null)
                        <small>{{ $note }}</small>
                    @endif
                    <button type="button" @click="split = false" :aria-pressed="!split">Stacked</button>
                    <button type="button" @click="split = true" :aria-pressed="split">Split</button>
                </div>
                @if ($parameterNames !== [])
                    <div class="tester-parameters">
                        @foreach ($parameterNames as $parameter)
                            <label wire:key="api-param-{{ $parameter }}">{{ $parameter }}
                                <input wire:model="parameters.{{ $parameter }}" autocomplete="off">
                            </label>
                        @endforeach
                    </div>
                @endif
                <div class="tester-editors" :class="{ 'tester-split': split }">
                    <section class="tester-card" aria-label="Request editor">
                        <div class="tester-card-header">
                            <div>
                                <h2>{{ ($this->selectedEndpoint['method'] ?? '') === 'GET' ? 'Query' : 'Body' }}</h2>
                                <small>JSON with optional company_id and user_id placeholders.</small>
                            </div>
                            <div class="tester-tabs">
                                <button type="button" @click="requestTab = 'headers'" :aria-pressed="requestTab === 'headers'">Headers</button>
                                <button type="button" @click="requestTab = 'payload'" :aria-pressed="requestTab === 'payload'">Payload</button>
                                @unless ($this->selectedEndpoint['disabled'] ?? false)
                                    <button type="button" aria-label="Copy request" @click="navigator.clipboard.writeText((requestTab === 'headers' ? $refs.requestHeaders : $refs.requestPayload).value)">Copy</button>
                                @endunless
                            </div>
                        </div>
                        @if ($this->selectedEndpoint['disabled'] ?? false)
                            <p class="tester-locked">This endpoint is locked in the tester.</p>
                        @else
                            <textarea x-ref="requestPayload" x-show="requestTab === 'payload'" aria-label="Request payload" wire:model="payload" spellcheck="false"></textarea>
                            <textarea x-ref="requestHeaders" x-cloak x-show="requestTab === 'headers'" aria-label="Request headers" wire:model="headers" spellcheck="false"></textarea>
                        @endif
                    </section>
                    <section class="tester-card" aria-label="Response editor">
                        <div class="tester-card-header">
                            <div>
                                <h2>Response Body</h2>
                                <small aria-live="polite">
                                    <span wire:loading.remove wire:target="send">Status {{ $status ?? '—' }} · Time {{ $duration === null ? '—' : $duration.' ms' }} · Size {{ $responseSize === null ? '—' : number_format($responseSize).' B' }}</span>
                                    <span wire:loading wire:target="send">Sending request…</span>
                                </small>
                            </div>
                            <div class="tester-tabs">
                                <button type="button" @click="responseTab = 'headers'" :aria-pressed="responseTab === 'headers'">Headers</button>
                                <button type="button" @click="responseTab = 'payload'" :aria-pressed="responseTab === 'payload'">Payload</button>
                                <button type="button" aria-label="Copy response" title="Copy response" @click="navigator.clipboard.writeText((responseTab === 'headers' ? $refs.responseHeaders : $refs.responseBody).textContent)">Copy</button>
                            </div>
                        </div>
                        <pre x-ref="responseBody" x-show="responseTab === 'payload'" tabindex="0">{{ $responseBody }}</pre>
                        <pre x-ref="responseHeaders" x-cloak x-show="responseTab === 'headers'" tabindex="0">{{ $responseHeaders === [] ? '' : json_encode($responseHeaders, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre>
                    </section>
                </div>
            </form>
        </div>
    @endif
</div>
