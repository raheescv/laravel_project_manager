<div>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-3 px-4 py-3">
            <div class="flex-grow-1" style="min-width: 0">
                <h5 class="mb-1">Website access</h5>
                <div class="d-flex align-items-center gap-1 small text-body-secondary" x-data="copyText()">
                    <span class="text-truncate font-monospace" dir="ltr" x-ref="text">{{ $endpoint }}</span>
                    <button type="button" class="btn btn-sm btn-link py-0 px-1 text-body-secondary" title="Copy API address" aria-label="Copy API address" x-on:click="copy($refs.text)">
                        <i class="fa" x-bind:class="copied ? 'fa-check text-success' : 'fa-copy'"></i>
                    </button>
                </div>
            </div>
            @can('api client.create')
                <button type="button" class="btn btn-primary" wire:click="add" wire:loading.attr="disabled" wire:target="add">
                    <i class="fa fa-plus me-1"></i> Add API client
                </button>
            @endcan
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="small text-body-secondary">
                        <th class="ps-4 fw-semibold">Name</th>
                        <th class="fw-semibold">Projects</th>
                        <th class="fw-semibold">Status</th>
                        <th class="fw-semibold">Expires</th>
                        <th class="fw-semibold">Last used</th>
                        <th class="pe-4"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clients as $client)
                        @php
                            $token = $client->activeToken;
                            [$state, $color] = match (true) {
                                ! $token => ['Revoked', 'danger'],
                                (bool) $token->expires_at?->isPast() => ['Expired', 'warning'],
                                default => ['Active', 'success'],
                            };
                        @endphp
                        <tr wire:key="api-client-{{ $client->id }}">
                            <td class="ps-4 py-3 fw-semibold text-nowrap">{{ $client->name }}</td>
                            <td class="py-3" style="min-width: 14rem">{{ $client->groups->pluck('name')->join(', ') ?: '—' }}</td>
                            <td class="py-3"><span class="badge rounded-pill bg-{{ $color }}-subtle text-{{ $color }}-emphasis">{{ $state }}</span></td>
                            <td class="py-3 text-nowrap text-body-secondary">{{ $token?->expires_at ? systemDate($token->expires_at) : ($token ? 'No expiry' : '—') }}</td>
                            <td class="py-3 text-nowrap text-body-secondary" @if ($token?->last_used_at) title="{{ systemDateTime($token->last_used_at) }}" @endif>
                                {{ $token?->last_used_at?->diffForHumans() ?? ($token ? 'Never' : '—') }}
                            </td>
                            <td class="pe-4 py-3 text-end">
                                @canany(['api client.create', 'api client.revoke'])
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                                            aria-label="Actions for {{ $client->name }}">
                                            <i class="fa fa-ellipsis-h"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            @can('api client.create')
                                                <li><button type="button" class="dropdown-item" wire:click="edit({{ $client->id }})"><i class="fa fa-pencil fa-fw me-2"></i>Edit</button></li>
                                                <li><button type="button" class="dropdown-item" wire:click="renew({{ $client->id }})"><i class="fa fa-key fa-fw me-2"></i>New token</button></li>
                                            @endcan
                                            @can('api client.revoke')
                                                @if ($token)
                                                    <li><button type="button" class="dropdown-item" wire:click="revoke({{ $client->id }})"
                                                            wire:confirm="Revoke access? The website stops receiving unit details immediately."><i class="fa fa-ban fa-fw me-2"></i>Revoke</button></li>
                                                @endif
                                                <li><button type="button" class="dropdown-item text-danger" wire:click="delete({{ $client->id }})"
                                                        wire:confirm="Delete this API client? Its token stops working immediately and this cannot be undone."><i class="fa fa-trash fa-fw me-2"></i>Delete</button></li>
                                            @endcan
                                        </ul>
                                    </div>
                                @endcanany
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <div class="fw-semibold">No API clients yet</div>
                                <div class="small text-body-secondary">Add one to give a website its own token.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($clients->hasPages())
            <div class="card-footer bg-transparent px-4 py-3">{{ $clients->links() }}</div>
        @endif
    </div>

    @teleport('body')
        <div class="modal fade" id="ApiClientModal" tabindex="-1" aria-labelledby="ApiClientModalTitle" aria-hidden="true" data-bs-backdrop="static" wire:ignore.self>
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content border-0 shadow" wire:submit="{{ ['token' => 'replaceToken', 'form' => $editingId ? 'update' : 'create'][$step] ?? '' }}">
                    <div class="modal-header px-4">
                        <h5 class="modal-title" id="ApiClientModalTitle">
                            {{ match (true) {
                                $step === 'created' => 'Copy the token',
                                $step === 'token' => 'New token',
                                (bool) $editingId => 'Edit API client',
                                default => 'Add API client',
                            } }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body px-4 py-4">
                        @if ($step === 'created')
                            <label class="form-label fw-semibold" for="api_client_token">Token for {{ $newTokenFor }}</label>
                            <div class="input-group" x-data="copyText()">
                                <input type="text" id="api_client_token" class="form-control font-monospace" readonly dir="ltr" x-ref="text" value="{{ $newToken }}" x-on:focus="$el.select()">
                                <button type="button" class="btn btn-primary" x-on:click="copy($refs.text)">
                                    <i class="fa me-1" x-bind:class="copied ? 'fa-check' : 'fa-copy'"></i><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                                </button>
                            </div>
                            <div class="form-text">Save it now. It cannot be shown again after you close this window.</div>
                        @else
                            @if ($step === 'token')
                                <p>The current token for <strong>{{ $name }}</strong> stops working as soon as you create a new one.</p>
                            @else
                                <div class="mb-4">
                                    <label class="form-label fw-semibold" for="api_client_name">Name</label>
                                    <input type="text" id="api_client_name" class="form-control" maxlength="100" required placeholder="e.g. 3D website" wire:model="name">
                                </div>
                                <fieldset class="{{ $editingId ? '' : 'mb-4' }}">
                                    <legend class="form-label fw-semibold fs-6">Projects it can read</legend>
                                    <div class="list-group">
                                        @foreach ($groups as $id => $group)
                                            <label class="list-group-item list-group-item-action d-flex align-items-center gap-2" wire:key="project-{{ $id }}">
                                                <input type="checkbox" class="form-check-input m-0 flex-shrink-0" value="{{ $id }}" wire:model="property_group_ids">
                                                <span>{{ $group }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endif
                            @if ($step === 'token' || ! $editingId)
                                <div>
                                    <label class="form-label fw-semibold" for="api_client_days">Token expires after</label>
                                    <select id="api_client_days" class="form-select" wire:model="days">
                                        @foreach ($lifetimes as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        @endif
                    </div>

                    <div class="modal-footer px-4">
                        @if ($step === 'created')
                            <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Done</button>
                        @else
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $step === 'form' && $editingId ? 'Save' : 'Create token' }}</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    @endteleport
</div>

@script
    <script>
        const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('ApiClientModal'));
        $wire.on('api-client-modal-open', () => modal().show());
        $wire.on('api-client-modal-close', () => modal().hide());
        document.addEventListener('hidden.bs.modal', (event) => {
            if (event.target.id === 'ApiClientModal') {
                $wire.resetForm();
            }
        });
    </script>
@endscript

@assets
    <script>
        window.copyText = () => ({
            copied: false,
            async copy(el) {
                const text = el.value ?? el.textContent.trim();
                if (navigator.clipboard) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const area = Object.assign(document.createElement('textarea'), { value: text });
                    el.parentNode.appendChild(area);
                    area.select();
                    document.execCommand('copy');
                    area.remove();
                }
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            },
        });
    </script>
@endassets
