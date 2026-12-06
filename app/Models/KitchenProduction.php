<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * A day's batch of food made in the kitchen: completing it adds the produced
 * quantities to the branch stock, cancelling or editing it reverses them.
 */
class KitchenProduction extends Model implements AuditableContracts
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<\Database\Factories\KitchenProductionFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const STATUSES = [
        'pending' => 'Draft',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'date',
        'title',
        'remarks',
        'status',
        'total_quantity',
        'total_cost',
        'created_by',
        'updated_by',
        'completed_by',
        'completed_at',
        'cancelled_by',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'total_quantity' => 'float',
            'total_cost' => 'float',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @param  array<string, mixed>  $merge
     * @return array<string, mixed>
     */
    public static function rules(int|string $id = 0, array $merge = []): array
    {
        return array_merge([
            'branch_id' => ['required'],
            'date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:'.implode(',', array_keys(self::STATUSES))],
        ], $merge);
    }

    /** Printed reference such as KP-0007. */
    public function getReferenceAttribute(): string
    {
        return 'KP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function isDraft(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function scopeCurrentBranch($query)
    {
        return $query->where('branch_id', session('branch_id'));
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /** @return HasMany<KitchenProductionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(KitchenProductionItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
