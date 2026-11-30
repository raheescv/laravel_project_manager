<?php

namespace App\Models;

use App\Enums\RentOut\PaymentMode;
use App\Enums\RentOut\SecurityStatus;
use App\Enums\RentOut\SecurityType;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * @property SecurityStatus|null $status
 */
class RentOutSecurity extends Model implements AuditableContracts
{
    use Auditable, BelongsToTenant, SoftDeletes;

    /** RentOutTransaction source for security deposit collection/refund rows. */
    public const SOURCE = 'SecurityDeposit';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'rent_out_id',
        'amount',
        'account_id',
        'payment_mode',
        'bank_name',
        'cheque_no',
        'status',
        'type',
        'due_date',
        'collected_date',
        'returned_date',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'payment_mode' => PaymentMode::class,
        'status' => SecurityStatus::class,
        'type' => SecurityType::class,
        'due_date' => 'date',
        'collected_date' => 'date',
        'returned_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public static function rules($id = 0): array
    {
        return [
            'rent_out_id' => 'required|exists:rent_outs,id',
            'amount' => 'required|numeric|min:0',
            'account_id' => 'nullable|exists:accounts,id',
        ];
    }

    /** @return BelongsTo<RentOut, $this> */
    public function rentOut(): BelongsTo
    {
        return $this->belongsTo(RentOut::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
