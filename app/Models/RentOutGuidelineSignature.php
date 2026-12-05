<?php

namespace App\Models;

use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * An owner's signature under a hand-over guideline document, with a copy of the
 * wording and cover details exactly as they were signed.
 *
 * @see \App\Support\RentOutHandoverGuidelines
 */
class RentOutGuidelineSignature extends Model implements AuditableContracts
{
    use Auditable, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'rent_out_id',
        'document',
        'role',
        'signer_name',
        'signature_path',
        'content',
        'cover',
        'signed_by',
        'signed_at',
    ];

    /** The signed copy is large and never changes — keep it out of the audit trail. */
    protected array $auditExclude = ['content'];

    protected function casts(): array
    {
        return [
            'document' => HandoverGuideline::class,
            'role' => GuidelineSignatory::class,
            'content' => 'array',
            'cover' => 'array',
            'signed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<RentOut, $this> */
    public function rentOut(): BelongsTo
    {
        return $this->belongsTo(RentOut::class, 'rent_out_id');
    }

    /** @return BelongsTo<User, $this> */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }
}
