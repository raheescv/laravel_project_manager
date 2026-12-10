<div>
    <div class="modal-header bg-primary text-white py-2">
        <h6 class="modal-title d-flex align-items-center mb-0 text-white">
            <i class="fa fa-user-plus me-2"></i> Customer Information
            @if (isset($accounts['id']))
                <span class="badge bg-white text-primary ms-2 fw-normal">ID: {{ $accounts['id'] }}</span>
            @endif
        </h6>
        <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <form wire:submit="save">
        <div class="modal-body p-3">

            {{-- Personal Details --}}
            <div class="mb-3">
                <h6 class="text-secondary fw-semibold border-bottom pb-2 mb-3">
                    <i class="fa fa-user me-1"></i> Personal Details
                </h6>
                <div class="row g-3 align-items-center">
                    {{-- Profile Photo --}}
                    <div class="col-12 col-sm-auto text-center">
                        @php
                            $previewUrl = $photo
                                ? $photo->temporaryUrl()
                                : (! empty($accounts['image'])
                                    ? asset('storage/' . $accounts['image'])
                                    : secure_asset('assets/img/profile-photos/1.png'));
                        @endphp
                        <div class="customer-photo-uploader position-relative d-inline-block" wire:loading.class="opacity-50" wire:target="photo">
                            <img src="{{ $previewUrl }}" alt="Customer Photo" class="customer-photo-preview rounded-circle border shadow-sm">
                            <label for="customer_photo_input" class="customer-photo-edit position-absolute bottom-0 end-0 d-flex align-items-center justify-content-center rounded-circle shadow"
                                title="Upload photo">
                                <i class="fa fa-camera"></i>
                            </label>
                            <div wire:loading wire:target="photo" class="customer-photo-spinner position-absolute top-50 start-50 translate-middle">
                                <span class="spinner-border spinner-border-sm text-primary"></span>
                            </div>
                            @if ($photo || !empty($accounts['image']))
                                <button type="button" wire:click="removePhoto" class="customer-photo-remove position-absolute top-0 end-0 d-flex align-items-center justify-content-center rounded-circle shadow"
                                    title="Remove photo">
                                    <i class="fa fa-times"></i>
                                </button>
                            @endif
                        </div>
                        <input type="file" id="customer_photo_input" class="d-none" wire:model="photo" accept="image/png,image/jpeg,image/webp">
                        <div class="small text-muted mt-1" style="font-size: 0.65rem;">JPG / PNG / WEBP · max 5MB</div>
                        @error('photo')
                            <div class="text-danger small mt-1"><i class="fa fa-exclamation-circle me-1"></i>{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col">
                        <div class="row g-2">
                            <div class="col-md-7">
                                <div class="form-floating">
                                    {{ html()->input('name')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.name')->placeholder('Full Name') }}
                                    <label><i class="fa fa-user me-1 text-muted"></i> Full Name <span class="text-danger">*</span></label>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div wire:ignore>
                                    <label class="form-label small mb-1 text-secondary">
                                        <i class="fa fa-tag me-1"></i> Customer Type <span class="text-danger">*</span>
                                    </label>
                                    {{ html()->select('customer_type_id', $customerTypes ?? [])->value(old('customer_type_id', $accounts['customer_type_id'] ?? ''))->class('tomSelect')->id('modal_customer_type_id')->placeholder('Select customer type')->attribute('wire:model.live', 'accounts.customer_type_id')->attribute('style', 'width:100%') }}
                                    @error('accounts.customer_type_id')
                                        <div class="text-danger small mt-1"><i class="fa fa-exclamation-circle me-1"></i>{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-7">
                                <div class="form-floating">
                                    {{ html()->input('name_arabic')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.name_arabic')->attribute('dir', 'rtl')->attribute('lang', 'ar')->placeholder('الاسم بالعربية') }}
                                    <label><i class="fa fa-language me-1 text-muted"></i> Name in Arabic</label>
                                </div>
                                @error('accounts.name_arabic')
                                    <div class="text-danger small mt-1"><i class="fa fa-exclamation-circle me-1"></i>{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-5 d-flex align-items-center">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="small text-secondary"><i class="fa fa-building-o me-1"></i> Entity</span>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Company or individual">
                                        @foreach (\App\Enums\Account\EntityType::cases() as $entityType)
                                            <input type="radio" class="btn-check" name="entity_type" id="customer_entity_{{ $entityType->value }}" value="{{ $entityType->value }}" wire:model.live="accounts.entity_type">
                                            <label class="btn btn-outline-primary" for="customer_entity_{{ $entityType->value }}">{{ $entityType->label() }}</label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Contact Information --}}
            <div class="mb-3">
                <h6 class="text-secondary fw-semibold border-bottom pb-2 mb-3">
                    <i class="fa fa-credit-card me-1"></i> Contact Information
                </h6>
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <div class="form-floating">
                            {{ html()->input('mobile')->value('')->class('form-control form-control-sm')->attribute('wire:model.live', 'accounts.mobile')->placeholder('Mobile') }}
                            <label><i class="fa fa-mobile me-1 text-muted"></i> Mobile <span class="text-danger">*</span></label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            {{ html()->input('whatsapp_mobile')->value('')->class('form-control form-control-sm')->attribute('wire:model.live', 'accounts.whatsapp_mobile')->placeholder('WhatsApp') }}
                            <label><i class="fa fa-whatsapp me-1 text-success"></i> WhatsApp Number</label>
                        </div>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <div class="form-floating">
                            {{ html()->email('email')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.email')->placeholder('Email') }}
                            <label><i class="fa fa-envelope me-1 text-muted"></i> Email Address</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            {{ html()->input('company')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.company')->placeholder('Company') }}
                            <label><i class="fa fa-building me-1 text-muted"></i> Company</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Additional Details --}}
            <div class="mb-3">
                <h6 class="text-secondary fw-semibold border-bottom pb-2 mb-3">
                    <i class="fa fa-credit-card me-1"></i> Additional Details
                </h6>
                <div class="row g-2">
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->date('dob')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.dob')->placeholder('DOB') }}
                            <label><i class="fa fa-birthday-cake me-1 text-muted"></i> Date of Birth</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('id_no')->value('')->class('form-control form-control-sm')->attribute('wire:model.live', 'accounts.id_no')->placeholder('ID Number') }}
                            <label><i class="fa fa-credit-card me-1 text-muted"></i> ID Number</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div wire:ignore>
                            <label class="form-label small mb-1 text-secondary">
                                <i class="fa fa-globe me-1"></i> Nationality
                            </label>
                            {{ html()->select('nationality', $countries)->value('')->class('tomSelect')->id('modal_nationality')->placeholder('Select nationality')->attribute('wire:model.live', 'accounts.nationality')->attribute('style', 'width:100%') }}
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('tax_no')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.tax_no')->placeholder('Tax Number') }}
                            <label><i class="fa fa-file-text-o me-1 text-muted"></i> Tax Number</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('po_box')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.po_box')->placeholder('PO Box') }}
                            <label><i class="fa fa-envelope-o me-1 text-muted"></i> PO Box</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('authorized_by')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.authorized_by')->placeholder('Authorized By') }}
                            <label><i class="fa fa-user me-1 text-muted"></i> Authorized By</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- CR & EID Details --}}
            @php
                $isIndividualCustomer = ($accounts['entity_type'] ?? null) === \App\Enums\Account\EntityType::Individual->value;
            @endphp
            <div class="mb-3">
                <h6 class="text-secondary fw-semibold border-bottom pb-2 mb-3">
                    <i class="fa fa-file-text-o me-1"></i> {{ $isIndividualCustomer ? 'EID Details' : 'CR & EID Details' }}
                </h6>
                @unless ($isIndividualCustomer)
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('cr_number')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.cr_number')->placeholder('CR Number') }}
                            <label><i class="fa fa-file-text-o me-1 text-muted"></i> CR Number</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->date('cr_issue_date')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.cr_issue_date')->placeholder('CR Issue Date') }}
                            <label><i class="fa fa-calendar me-1 text-muted"></i> CR Issue Date</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->date('cr_expiry_date')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.cr_expiry_date')->placeholder('CR Expiry Date') }}
                            <label><i class="fa fa-calendar me-1 text-muted"></i> CR Expiry Date</label>
                        </div>
                    </div>
                </div>
                @endunless
                <div class="row g-2">
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->input('eid_number')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.eid_number')->placeholder('EID Number') }}
                            <label><i class="fa fa-credit-card me-1 text-muted"></i> EID Number</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->date('eid_issue_date')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.eid_issue_date')->placeholder('EID Issue Date') }}
                            <label><i class="fa fa-calendar me-1 text-muted"></i> EID Issue Date</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->date('eid_expiry_date')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.eid_expiry_date')->placeholder('EID Expiry Date') }}
                            <label><i class="fa fa-calendar me-1 text-muted"></i> EID Expiry Date</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Credit Information --}}
            <div class="mb-2">
                <h6 class="text-secondary fw-semibold border-bottom pb-2 mb-3">
                    <i class="fa fa-credit-card me-1"></i> Credit Information
                </h6>
                <div class="row g-2">
                    <div class="col-md-4">
                        <div class="form-floating">
                            {{ html()->number('credit_period_days')->value('')->class('form-control form-control-sm')->attribute('wire:model', 'accounts.credit_period_days')->placeholder('Credit Period')->attribute('min', '0')->attribute('step', '1') }}
                            <label><i class="fa fa-calendar me-1 text-muted"></i> Credit Period (Days)</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Validation Errors --}}
            @if ($this->getErrorBag()->count())
                <div class="alert alert-danger py-2 px-3 mb-0 mt-3">
                    <strong class="small"><i class="fa fa-exclamation-triangle me-1"></i> Please correct the following:</strong>
                    <ul class="mb-0 small ps-3 mt-1">
                        @foreach ($this->getErrorBag()->toArray() as $field => $errors)
                            <li>{{ $errors[0] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Similar Customers --}}
            @if (count($existingCustomers))
                <div class="mt-3 border rounded p-3 bg-light">
                    <h6 class="text-warning fw-semibold mb-2">
                        <i class="fa fa-exclamation-circle me-1"></i> Similar Customers Found
                    </h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="small">Name</th>
                                    <th class="small">Mobile</th>
                                    <th class="small">Email</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($existingCustomers as $item)
                                    <tr wire:click="selectCustomer('{{ $item->id }}')" style="cursor:pointer;">
                                        <td class="small"><i class="fa fa-user me-1 text-muted"></i> {{ $item['name'] }}</td>
                                        <td class="small"><i class="fa fa-phone me-1 text-muted"></i> {{ $item['mobile'] }}</td>
                                        <td class="small"><i class="fa fa-envelope-o me-1 text-muted"></i> {{ $item['email'] ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="modal-footer py-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                <i class="fa fa-times me-1"></i> Cancel
            </button>
            <button type="button" wire:click="save(1)" class="btn btn-sm btn-success">
                <i class="fa fa-save me-1"></i> Save & Add New
            </button>
            <button type="submit" class="btn btn-sm btn-primary">
                <i class="fa fa-check me-1"></i> Save Customer
            </button>
        </div>
    </form>
    @push('scripts')
        <script>
            $(document).ready(function() {
                $('#modal_nationality').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('accounts.nationality', value);
                });
                window.addEventListener('SelectDropDownValues', event => {
                    var data = event.detail[0];
                    @this.set('accounts.nationality', data.nationality);
                    var tomSelectInstance = document.querySelector('#modal_nationality').tomselect;
                    if (data.nationality) {
                        preselectedData = {
                            id: data.nationality,
                            name: data.nationality,
                        };
                        console.log(preselectedData);
                        tomSelectInstance.addOption(preselectedData);
                        tomSelectInstance.addItem(preselectedData.id);
                    } else {
                        tomSelectInstance.clear();
                    }
                    @this.set('accounts.customer_type_id', data.customer_type_id);
                    var tomSelectInstance = document.querySelector('#modal_customer_type_id').tomselect;
                    if (data.customer_type_id) {
                        preselectedData = {
                            id: data.customer_type_id,
                            name: data.customer_type['name'],
                        };
                        console.log(preselectedData);
                        tomSelectInstance.addOption(preselectedData);
                        tomSelectInstance.addItem(preselectedData.id);
                    } else {
                        tomSelectInstance.clear();
                    }
                });
            });
        </script>
    @endpush
    @push('styles')
        <style>
            .customer-photo-preview {
                width: 90px;
                height: 90px;
                object-fit: cover;
                background: #f1f3f5;
            }

            .customer-photo-edit {
                width: 28px;
                height: 28px;
                background: var(--bs-primary, #0d6efd);
                color: #fff;
                cursor: pointer;
                font-size: 0.75rem;
                border: 2px solid #fff;
                transition: transform 0.2s ease, background 0.2s ease;
            }

            .customer-photo-edit:hover {
                transform: scale(1.1);
                background: var(--bs-primary, #0b5ed7);
            }

            .customer-photo-remove {
                width: 22px;
                height: 22px;
                background: #dc3545;
                color: #fff;
                cursor: pointer;
                font-size: 0.65rem;
                border: 2px solid #fff;
                padding: 0;
                line-height: 1;
            }

            .customer-photo-remove:hover {
                background: #bb2d3b;
            }
        </style>
    @endpush
</div>
