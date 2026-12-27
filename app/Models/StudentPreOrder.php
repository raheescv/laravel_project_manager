<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A canteen pre-order a parent set up for their child: the meals for one date, or
 * the weekly order with its own meals for each school day (`weekdays` = the days
 * that have meals). Each date is paid by a completed sale (ChargeAction).
 */
class StudentPreOrder extends Model
{
    use BelongsToTenant;

    public const TYPE_DAY = 'day';

    public const TYPE_WEEKLY = 'weekly';

    public const STATUS_ACTIVE = 'active';

    /** A weekly order the parent has switched off for now. */
    public const STATUS_PAUSED = 'paused';

    /** A day order meaning "nothing this day" — it silences the weekly order. */
    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_CANCELLED = 'cancelled';

    /** Most lines and the most of one item a parent can order. */
    public const MAX_LINES = 20;

    public const MAX_QUANTITY = 10;

    protected $fillable = [
        'tenant_id',
        'account_id',
        'guardian_id',
        'type',
        'date',
        'weekdays',
        'status',
        'note',
    ];

    protected $casts = [
        'date' => 'date',
        'weekdays' => 'array',
    ];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /** @return HasMany<StudentPreOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StudentPreOrderItem::class);
    }

    /** @return HasMany<StudentPreOrderCollection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(StudentPreOrderCollection::class);
    }

    public function isWeekly(): bool
    {
        return $this->type === self::TYPE_WEEKLY;
    }

    /**
     * The lines served on [$date]: a weekly order's lines for that weekday, or all of a day order's.
     *
     * @return Collection<int, StudentPreOrderItem>
     */
    public function itemsOn(Carbon $date): Collection
    {
        return $this->itemsForWeekday($date->dayOfWeekIso);
    }

    /**
     * A weekly order's lines for one ISO weekday; a day order's lines whatever the day.
     *
     * @return Collection<int, StudentPreOrderItem>
     */
    public function itemsForWeekday(int $weekday): Collection
    {
        $this->loadMissing('items');

        return $this->isWeekly()
            ? $this->items->where('weekday', $weekday)->values()
            : $this->items;
    }
}
