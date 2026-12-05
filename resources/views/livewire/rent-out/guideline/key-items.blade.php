{{-- Key cards received, editable on the sign page until the owner signs. Laid out
     with the same columns as the printed table (print.rentout.partials.guideline-key-form). --}}
<div>
    <table class="kf-items">
        <thead>
            <tr>
                <th class="kf-i-en">Item</th>
                <th class="kf-i-qty">Qty<span class="ar">العدد</span></th>
                <th class="kf-i-ref">Reference / Remarks<span class="ar">الرقم المرجعي / الملاحظات</span></th>
                <th class="kf-i-ar">الصنف</th>
                <th class="kf-i-x no-print"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $key => $item)
                <tr wire:key="key-item-{{ $key }}">
                    <td class="kf-i-en"><input type="text" class="form-control form-control-sm" wire:model.blur="items.{{ $key }}.item_en" placeholder="e.g. Apartment key card"></td>
                    <td class="kf-i-qty"><input type="number" min="0" inputmode="numeric" class="form-control form-control-sm text-center" wire:model.blur="items.{{ $key }}.qty" placeholder="Qty"></td>
                    <td class="kf-i-ref"><input type="text" class="form-control form-control-sm" wire:model.blur="items.{{ $key }}.reference" placeholder="Card no. / remarks"></td>
                    <td class="kf-i-ar"><input type="text" class="form-control form-control-sm" dir="rtl" wire:model.blur="items.{{ $key }}.item_ar" placeholder="بطاقة دخول الوحدة"></td>
                    <td class="kf-i-x no-print">
                        <button type="button" class="btn btn-sm btn-link text-danger p-0" wire:click="removeItem('{{ $key }}')" title="Remove"><i class="fa fa-times"></i></button>
                    </td>
                </tr>
                @error("items.{$key}.*")
                    <tr><td colspan="5" class="text-danger small">{{ $message }}</td></tr>
                @enderror
            @endforeach
        </tbody>
    </table>
    @can('rent out checklist.edit')
        <div class="d-flex justify-content-between align-items-center gap-2 mt-2 no-print">
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="addItem"><i class="fa fa-plus me-1"></i>Add key / card</button>
            <div class="d-flex align-items-center gap-2">
                @if ($dirty)
                    <small class="text-warning"><i class="fa fa-circle me-1"></i>Unsaved</small>
                @else
                    <small class="text-success"><i class="fa fa-check me-1"></i>Saved</small>
                @endif
                <button type="button" class="btn btn-sm btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save"><i class="fa fa-floppy-o me-1"></i>Save key cards</span>
                    <span wire:loading wire:target="save"><i class="fa fa-spinner fa-spin me-1"></i>Saving…</span>
                </button>
            </div>
        </div>
    @endcan
</div>
