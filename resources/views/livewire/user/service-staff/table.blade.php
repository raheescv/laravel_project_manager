<div>
    <div class="card shadow-sm">
        <div class="card-header bg-light py-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-secondary-subtle"><i class="fa fa-search"></i></span>
                        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search main category..." class="form-control border-secondary-subtle shadow-sm" autocomplete="off">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-secondary-subtle"><i class="fa fa-sitemap"></i></span>
                        <select wire:model.live="branch_id" class="form-select form-select-sm border-secondary-subtle shadow-sm" title="Show the employees of this branch">
                            <option value="">All branches</option>
                            @foreach ($branches as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-5 d-flex justify-content-md-end">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="allCategories" wire:model.live="allCategories">
                        <label class="form-check-label small" for="allCategories">Include main categories without services</label>
                    </div>
                </div>
            </div>
            <div class="small text-muted mt-3">
                <i class="fa fa-info-circle me-1"></i>
                Tick who does each category's services. A booking then offers only them for those services.
                A category with nobody ticked can be booked with <strong>anyone</strong>.
            </div>
        </div>
        <div class="card-body p-0">
            @if ($employees->isEmpty())
                <div class="text-center text-muted py-5">
                    <i class="fa fa-users fs-1 d-block mb-3 opacity-50"></i>
                    <h5 class="fw-semibold mb-1">No active employees</h5>
                    <p class="mb-0">There are no active employees in this branch.</p>
                </div>
            @elseif ($categories->isEmpty())
                <div class="text-center text-muted py-5">
                    <i class="fa fa-tags fs-1 d-block mb-3 opacity-50"></i>
                    <h5 class="fw-semibold mb-1">No categories found</h5>
                    <p class="mb-0">Main categories appear here once they have services.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="position-sticky start-0 bg-body-tertiary" style="min-width: 220px; z-index: 2;">
                                    <i class="fa fa-tags me-1 text-secondary small"></i> Main Category
                                </th>
                                @foreach ($employees as $employee)
                                    <th class="text-center fw-normal" style="min-width: 96px;">
                                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis fw-semibold small mb-1"
                                            style="width: 32px; height: 32px;">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($employee->name, 0, 2)) }}</span>
                                        <div class="small fw-semibold text-truncate mx-auto" style="max-width: 110px;" title="{{ $employee->name }}">{{ $employee->name }}</div>
                                        <div class="text-muted text-truncate mx-auto" style="font-size: .7rem; max-width: 110px;">{{ $employee->designation?->name ?? '—' }}</div>
                                    </th>
                                @endforeach
                                @if ($canEdit)
                                    <th class="text-end" style="min-width: 120px;">Quick</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($categories as $category)
                                @php
                                    $assigned = $links->get($category->id, []);
                                    $visibleAssigned = $employees->whereIn('id', $assigned)->count();
                                @endphp
                                <tr wire:key="category-{{ $category->id }}">
                                    <td class="position-sticky start-0 bg-body" style="z-index: 1;">
                                        <div class="fw-semibold">{{ $category->name }}</div>
                                        <div class="d-flex flex-wrap gap-1 align-items-center mt-1">
                                            <span class="text-muted small">{{ $category->services_count }} {{ \Illuminate\Support\Str::plural('service', $category->services_count) }}</span>
                                            @if (! count($assigned))
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis" title="Nobody ticked: any employee can be booked">Anyone</span>
                                            @elseif (! $visibleAssigned)
                                                <span class="badge bg-warning-subtle text-warning-emphasis" title="Only employees of other branches are ticked">No one here</span>
                                            @else
                                                <span class="badge bg-primary-subtle text-primary-emphasis">{{ count($assigned) }} {{ \Illuminate\Support\Str::plural('employee', count($assigned)) }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    @foreach ($employees as $employee)
                                        @php $on = in_array($employee->id, $assigned, true); @endphp
                                        <td class="text-center">
                                            @if ($canEdit)
                                                <button type="button" wire:click="toggle({{ $category->id }}, {{ $employee->id }})" wire:loading.attr="disabled"
                                                    wire:target="toggle({{ $category->id }}, {{ $employee->id }})"
                                                    class="btn btn-sm rounded-circle p-0 {{ $on ? 'btn-primary' : 'btn-outline-secondary opacity-50' }}" style="width: 32px; height: 32px;"
                                                    title="{{ $on ? 'Remove '.$employee->name.' from '.$category->name : 'Add '.$employee->name.' to '.$category->name }}">
                                                    <i class="fa {{ $on ? 'fa-check' : 'fa-plus' }}" wire:loading.remove wire:target="toggle({{ $category->id }}, {{ $employee->id }})"></i>
                                                    <i class="fa fa-spinner fa-spin" wire:loading wire:target="toggle({{ $category->id }}, {{ $employee->id }})"></i>
                                                </button>
                                            @elseif ($on)
                                                <i class="fa fa-check-circle fs-5 text-primary"></i>
                                            @else
                                                <span class="text-muted opacity-50">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    @if ($canEdit)
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-light" wire:click="assignAll({{ $category->id }})" title="Tick every employee shown">All</button>
                                            <button type="button" class="btn btn-sm btn-light" wire:click="clear({{ $category->id }})" title="Untick every employee shown"
                                                @disabled(! $visibleAssigned)>Clear</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
