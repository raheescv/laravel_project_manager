<?php

namespace App\Models;

use App\Enums\RentOut\AgreementType;
use App\Enums\RentOut\PaymentMode;
use App\Enums\RentOut\RentOutBookingStatus;
use App\Enums\RentOut\RentOutStatus;
use App\Traits\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * @property AgreementType|null $agreement_type
 */
class RentOut extends Model implements AuditableContracts
{
    use Auditable, BelongsToTenant, SoftDeletes;

    /**
     * Configuration key holding the tenant-wide default list of mandatory
     * document type ids (comma-separated). New bookings copy this list into
     * their own `mandatory_documents` column, after which the per-booking
     * value becomes the source of truth.
     */
    public const MANDATORY_DOCUMENTS_CONFIG_KEY = 'rent_out_mandatory_document_types';

    /**
     * Configuration key holding the account ids (comma-separated) offered as
     * the Category on the rent-out Services tab. Empty means no restriction.
     */
    public const SERVICE_CATEGORIES_CONFIG_KEY = 'rent_out_service_categories';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'property_id',
        'property_building_id',
        'property_type_id',
        'property_group_id',
        'account_id',
        'salesman_id',
        'agreement_type',
        'booking_type',
        'status',
        'booking_status',
        'start_date',
        'end_date',
        'vacate_date',
        'rent',
        'no_of_terms',
        'payment_frequency',
        'discount',
        'free_month',
        'broker_agreement_date',
        'asking_rent',
        'minimum_rent',
        'available_from',
        'launch_incentive_en',
        'launch_incentive_ar',
        'total',
        'collection_starting_day',
        'collection_payment_mode',
        'collection_bank_name',
        'collection_cheque_no',
        'management_fee',
        'management_fee_payment_method_id',
        'management_fee_remarks',
        'down_payment',
        'down_payment_payment_method_id',
        'down_payment_remarks',
        'include_electricity_water',
        'include_ac',
        'include_wifi',
        'actual_move_in_date',
        'actual_move_out_date',
        'facility_coordinator_id',
        'leasing_coordinator_id',
        'move_in_remarks',
        'move_out_remarks',
        'remark',
        'cancellation_policy_ar',
        'cancellation_policy_en',
        'payment_terms_ar',
        'payment_terms_en',
        'payment_terms_extended_ar',
        'payment_terms_extended_en',
        'mandatory_documents',
        'reservation_fees_disclaimer_en',
        'reservation_fees_disclaimer_ar',
        'handover_terms',
        'key_handover',
        'payment_term_rent',
        'payment_term_discount',
        'payment_term_total',
        'total_paid',
        'total_current_rent',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'financial_approved_by',
        'financial_approved_at',
        'completed_by',
        'completed_at',
    ];

    protected $casts = [
        'agreement_type' => AgreementType::class,
        'status' => RentOutStatus::class,
        'booking_status' => RentOutBookingStatus::class,
        'collection_payment_mode' => PaymentMode::class,
        'start_date' => 'date',
        'end_date' => 'date',
        'vacate_date' => 'date',
        'actual_move_in_date' => 'date',
        'actual_move_out_date' => 'date',
        'broker_agreement_date' => 'date',
        'available_from' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'financial_approved_at' => 'datetime',
        'completed_at' => 'datetime',
        'reservation_fees_disclaimer_en' => 'array',
        'reservation_fees_disclaimer_ar' => 'array',
        'handover_terms' => 'array',
        'key_handover' => 'array',
        'rent' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'management_fee' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'asking_rent' => 'decimal:2',
        'minimum_rent' => 'decimal:2',
    ];

    public static function rules($id = 0, array $merge = []): array
    {
        return array_merge([
            'account_id' => 'required',
            'property_id' => 'required',
            'booking_type' => 'required',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent' => 'required|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'collection_starting_day' => 'required|numeric|min:1|max:31',
            'collection_payment_mode' => 'required',
            'broker_agreement_date' => 'nullable|date',
            'asking_rent' => 'nullable|numeric|min:0',
            'minimum_rent' => 'nullable|numeric|min:0',
            'available_from' => 'nullable|date',
            'launch_incentive_en' => 'nullable|string|max:255',
            'launch_incentive_ar' => 'nullable|string|max:255',
        ], $merge);
    }

    public static array $bookingRules = [
        'account_id' => 'required',
        'start_date' => 'required|date',
        'end_date' => 'required|date|after:start_date',
        'rent' => 'required|numeric|min:0',
        'total' => 'required|numeric|min:0',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            if ($model->exists && $model->isDirty(['end_date', 'vacate_date']) && ! $model->isDirty('status')) {
                $model->status = $model->statusForDates() ?? $model->status;
            }

            $model->total = $model->rent * $model->totalStay() - $model->discount;
            if ($model->property_id) {
                $property = $model->property;
                if ($property) {
                    $model->property_type_id = $property->property_type_id;
                    $model->property_building_id = $property->property_building_id;
                    $building = $property->building;
                    if ($building) {
                        $model->property_group_id = $building->property_group_id;
                    }
                }
            }
        });
    }

    /**
     * The lifecycle status the agreement's dates call for: Vacated once the vacate
     * date is reached, Expired once the end date has passed, otherwise Occupied.
     * Bookings and cancelled agreements are not date-driven, so they return null.
     */
    public function statusForDates(): ?RentOutStatus
    {
        if (! in_array($this->status, [RentOutStatus::Occupied, RentOutStatus::Vacated, RentOutStatus::Expired], true)) {
            return null;
        }

        $today = Carbon::today();

        if ($this->vacate_date && $this->vacate_date->lte($today)) {
            return RentOutStatus::Vacated;
        }

        if ($this->end_date && $this->end_date->lt($today)) {
            return RentOutStatus::Expired;
        }

        return RentOutStatus::Occupied;
    }

    // Scopes
    public function scopeOccupied($query)
    {
        return $query->where('status', RentOutStatus::Occupied);
    }

    public function scopeVacated($query)
    {
        return $query->where('status', RentOutStatus::Vacated);
    }

    public function scopeExpired($query)
    {
        return $query->where('status', RentOutStatus::Expired);
    }

    public function scopeBooked($query)
    {
        return $query->where('status', RentOutStatus::Booked);
    }

    /**
     * Agreements only — bookings live on their own Booking page.
     */
    public function scopeExcludingBookings($query)
    {
        return $query->where('status', '!=', RentOutStatus::Booked)
            ->where(fn ($q) => $q->where('status', '!=', RentOutStatus::Cancelled)->orWhereNull('booking_status'));
    }

    /**
     * Booking page rows — live bookings plus bookings that were cancelled
     * (agreements never carry a booking_status, so a cancelled row with one was a booking).
     */
    public function scopeBookings($query)
    {
        return $query->where(fn ($q) => $q->where('status', RentOutStatus::Booked)
            ->orWhere(fn ($q) => $q->where('status', RentOutStatus::Cancelled)->whereNotNull('booking_status')));
    }

    public function scopeRental($query)
    {
        return $query->where('agreement_type', AgreementType::Rental);
    }

    public function scopeLease($query)
    {
        return $query->where('agreement_type', AgreementType::Lease);
    }

    // Relationships
    /** @return BelongsTo<Account, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function salesman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesman_id');
    }

    /** @return HasMany<PropertyAppointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(PropertyAppointment::class)->latest('id');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** @return BelongsTo<PropertyBuilding, $this> */
    public function building(): BelongsTo
    {
        return $this->belongsTo(PropertyBuilding::class, 'property_building_id')->withTrashed();
    }

    /** @return BelongsTo<PropertyGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(PropertyGroup::class, 'property_group_id');
    }

    /** @return BelongsTo<PropertyType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class, 'property_type_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function managementFeePaymentMethod(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'management_fee_payment_method_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function downPaymentPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'down_payment_payment_method_id');
    }

    /** @return HasMany<RentOutCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(RentOutCommission::class);
    }

    /** @return HasMany<RentOutSecurity, $this> */
    public function securities(): HasMany
    {
        return $this->hasMany(RentOutSecurity::class);
    }

    /** @return HasMany<RentOutExtend, $this> */
    public function extends(): HasMany
    {
        return $this->hasMany(RentOutExtend::class);
    }

    /** @return HasMany<RentOutCheque, $this> */
    public function cheques(): HasMany
    {
        return $this->hasMany(RentOutCheque::class);
    }

    /** @return HasMany<RentOutUtilityTerm, $this> */
    public function utilityTerms(): HasMany
    {
        return $this->hasMany(RentOutUtilityTerm::class);
    }

    /** @return HasMany<RentOutService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(RentOutService::class);
    }

    /** @return HasMany<RentOutRoi, $this> */
    public function rois(): HasMany
    {
        return $this->hasMany(RentOutRoi::class);
    }

    /** @return HasMany<RentOutNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(RentOutNote::class);
    }

    /** @return HasMany<RentOutDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(RentOutDocument::class);
    }

    /**
     * Parse a comma-separated list of document-type ids into a clean,
     * de-duplicated array of positive integers.
     */
    public static function parseDocumentTypeIds(?string $csv): array
    {
        return collect(explode(',', (string) $csv))
            ->map(fn ($id) => (int) trim($id))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The account ids mapped as service heads in Rent Out settings.
     */
    public static function serviceCategoryIds(): array
    {
        return self::parseDocumentTypeIds(
            Configuration::where('key', self::SERVICE_CATEGORIES_CONFIG_KEY)->value('value')
        );
    }

    /**
     * Category filter options, id => name: the service categories mapped in
     * Rent Out settings, plus any ids already stored on transactions (a head
     * later unmapped still has history to show and filter).
     *
     * @param  iterable<int|string>  $usedIds
     * @return \Illuminate\Support\Collection<int, string>
     */
    public static function serviceCategoryOptions(iterable $usedIds = []): \Illuminate\Support\Collection
    {
        $ids = collect(self::serviceCategoryIds())
            ->merge($usedIds)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique();

        return Account::whereIn('id', $ids)->orderBy('name')->pluck('name', 'id');
    }

    /**
     * The tenant-wide default mandatory document type ids configured in settings.
     */
    public static function defaultMandatoryDocumentTypeIds(): array
    {
        return self::parseDocumentTypeIds(
            Configuration::where('key', self::MANDATORY_DOCUMENTS_CONFIG_KEY)->value('value')
        );
    }

    /**
     * The mandatory document type ids that apply to this booking. Falls back to
     * the settings default only while the booking has never been configured
     * (null column) — an explicit empty selection is respected.
     */
    public function mandatoryDocumentTypeIds(): array
    {
        if ($this->mandatory_documents === null) {
            return self::defaultMandatoryDocumentTypeIds();
        }

        return self::parseDocumentTypeIds($this->mandatory_documents);
    }

    /** @return HasMany<RentOutPaymentTerm, $this> */
    public function paymentTerms(): HasMany
    {
        return $this->hasMany(RentOutPaymentTerm::class);
    }

    /** @return HasMany<RentOutTransaction, $this> */
    public function rentOutTransactions(): HasMany
    {
        return $this->hasMany(RentOutTransaction::class);
    }

    /** @return HasMany<Journal, $this> */
    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'model_id')->where('model', self::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function financialApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'financial_approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return HasMany<RentOutChecklistLine, $this> */
    public function checklistLines(): HasMany
    {
        return $this->hasMany(RentOutChecklistLine::class, 'rent_out_id')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<RentOutChecklistSignature, $this> */
    public function checklistSignatures(): HasMany
    {
        return $this->hasMany(RentOutChecklistSignature::class, 'rent_out_id');
    }

    /**
     * The owner's signatures under the hand-over guideline documents.
     *
     * @return HasMany<RentOutGuidelineSignature, $this>
     */
    public function guidelineSignatures(): HasMany
    {
        return $this->hasMany(RentOutGuidelineSignature::class, 'rent_out_id');
    }

    /**
     * Fixture Comments blocks — one per area of the unit, each holding its own entries.
     *
     * @return HasMany<RentOutFixtureArea, $this>
     */
    public function fixtureAreas(): HasMany
    {
        return $this->hasMany(RentOutFixtureArea::class, 'rent_out_id')->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function facilityCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'facility_coordinator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function leasingCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leasing_coordinator_id');
    }

    // Helper Methods
    public function getAgreementNoAttribute(): string
    {
        $yearCode = date('y', strtotime($this->start_date));
        $id = str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);

        if ($this->agreement_type === AgreementType::Rental) {
            return "BAS/{$yearCode}-{$id}";
        }

        return "BAS/S/{$yearCode}-{$id}";
    }

    public function getReferenceNoAttribute(): string
    {
        $yearCode = date('y', strtotime($this->start_date));
        $id = str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);

        if ($this->agreement_type === AgreementType::Rental) {
            return "BAS/L/{$yearCode} - {$id}";
        }

        return "BAS/S/{$yearCode} - {$id}";
    }

    /**
     * The agreement's view page under its own module (Rent or Sale).
     */
    public function viewUrl(): string
    {
        $route = $this->agreement_type === AgreementType::Lease ? 'property::sale::view' : 'property::rent::view';

        return route($route, $this->id);
    }

    public function checklistSignatureFor($phase, $role): ?RentOutChecklistSignature
    {
        $phase = $phase instanceof \App\Enums\RentOut\ChecklistPhase ? $phase->value : $phase;
        $role = $role instanceof \App\Enums\RentOut\ChecklistSignatoryRole ? $role->value : $role;

        return $this->checklistSignatures->first(function ($s) use ($phase, $role) {
            return $s->phase->value === $phase && $s->role->value === $role;
        });
    }

    /**
     * The Fixture Comments block for a checklist category, or null when that area has
     * none. Reads the loaded collection so a print view can call it per category
     * without firing a query each time.
     */
    public function fixtureAreaFor(?string $category): ?RentOutFixtureArea
    {
        return $this->fixtureAreas->first(fn ($a) => $a->category === $category);
    }

    public function checklistDamageTotal(): float
    {
        return (float) $this->checklistLines->sum('damage_cost');
    }

    public function daysUntil($date): int
    {
        return (int) Carbon::now()->diffInDays($date, false);
    }

    public function vacateDaysLeft(): string
    {
        return $this->vacate_date ? (string) $this->daysUntil($this->vacate_date) : '';
    }

    public function totalStay(): int
    {
        $start = Carbon::parse($this->start_date);
        $end = Carbon::parse($this->end_date);
        $months = ($end->year - $start->year) * 12 + ($end->month - $start->month);
        if ($end->day >= $start->day) {
            $months++;
        }

        return max($months, 0);
    }

    public function remaining(): int
    {
        $months = (int) date('m', strtotime($this->start_date)) - (int) date('m') + 1
            + 12 * ((int) date('Y', strtotime($this->end_date)) - (int) date('Y'));

        return max($months, 0);
    }

    public static function getOverlapping($propertyId, $startDate, $endDate, $excludeId = null)
    {
        $statuses = [
                RentOutStatus::Occupied,
                RentOutStatus::Vacated,
                RentOutStatus::Expired,
        ];

        return static::where('property_id', $propertyId)
            ->whereIn('status', $statuses)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->when($excludeId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->with('customer')
            ->get();
    }
}
