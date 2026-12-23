<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

class Appointment extends Model implements AuditableContracts
{
    use Auditable;
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'account_id',
        'start_time',
        'end_time',
        'color',
        'status',
        'checked_in_at',
        'started_at',
        'notes',
        'sale_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'checked_in_at' => 'datetime',
        'started_at' => 'datetime',
    ];

    /** Statuses of a client who is in the shop: checked in, then being served. */
    public const CHECKED_IN_STATUSES = ['arrived', 'in progress'];

    /**
     * Whatever changes the status (the calendar's status button, an edit, the
     * list's modal), the visit times follow it: checking in stamps the arrival,
     * starting stamps the start, and going back to booked or confirmed clears both.
     */
    protected static function booted(): void
    {
        static::saving(function (Appointment $appointment): void {
            if (! $appointment->isDirty('status')) {
                return;
            }

            match ($appointment->status) {
                'pending', 'confirmed' => $appointment->forceFill(['checked_in_at' => null, 'started_at' => null]),
                'arrived' => $appointment->forceFill(['checked_in_at' => $appointment->checked_in_at ?? now(), 'started_at' => null]),
                'in progress' => $appointment->forceFill(['checked_in_at' => $appointment->checked_in_at ?? now(), 'started_at' => $appointment->started_at ?? now()]),
                default => null,
            };
        });
    }

    public static function rules($id = null, $merge = [])
    {
        return array_merge([
            'branch_id' => ['required'],
            'account_id' => ['required'],
            'start_time' => ['required', 'date'],
            'end_time' => ['required', 'date', 'after:start_time'],
        ], $merge);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** The sale the appointment was checked out into. @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Billed on a sale that went through (not a draft, cancelled or deleted):
     * such an appointment stays finished.
     */
    public function isBilled(): bool
    {
        return $this->sale_id && $this->sale && ! in_array($this->sale->status, ['draft', 'cancelled'], true);
    }

    /** @return HasMany<AppointmentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(AppointmentItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * A non-admin employee without `appointment.view all` sees only the
     * appointments they work on, and never the customer's contact details.
     */
    public static function isStaffScoped(?User $user): bool
    {
        return $user !== null && $user->seesOnlyOwnRecords() && $user->cannot('appointment.view all');
    }

    /** Every appointment, or for a staff-scoped user only those with one of their services. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->when(
            self::isStaffScoped($user),
            fn (Builder $q) => $q->whereHas('items', fn (Builder $items) => $items->where('employee_id', $user->id))
        );
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeNoResponse($query)
    {
        return $query->where('status', 'no response');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['branch_id'] ?? '', fn ($q, $value) => $q->where('appointments.branch_id', $value))
            ->when($filters['customer_id'] ?? '', fn ($q, $value) => $q->where('appointments.account_id', $value))
            ->when($filters['status'] ?? '', fn ($q, $value) => $q->where('appointments.status', $value))
            ->when($filters['from_date'] ?? '', fn ($q, $value) => $q->whereDate('appointments.date', '>=', date('Y-m-d', strtotime($value))))
            ->when($filters['to_date'] ?? '', fn ($q, $value) => $q->whereDate('appointments.date', '<=', date('Y-m-d', strtotime($value))));
    }
}
