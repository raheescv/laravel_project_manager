<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a pre-order. A weekly order keeps its own lines for each school
 * day (`weekday`, ISO 1–7); a day order's lines have weekday 0.
 */
class StudentPreOrderItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'student_pre_order_id',
        'product_id',
        'weekday',
        'quantity',
    ];

    protected $casts = [
        'weekday' => 'integer',
        'quantity' => 'integer',
    ];

    /** @return BelongsTo<StudentPreOrder, $this> */
    public function preOrder(): BelongsTo
    {
        return $this->belongsTo(StudentPreOrder::class, 'student_pre_order_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
