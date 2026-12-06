<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The second hand-over document was renamed from "Owner Guidelines" to the Key
 * Handover Form, and its stored value (also its URL slug) from owner_guidelines to
 * key_handover_form. Moves every tenant's saved wording and every signature across.
 * Runs on all tenants at once, so the query builder is used, not the tenant-scoped models.
 */
return new class() extends Migration
{
    private const OLD = 'owner_guidelines';

    private const NEW = 'key_handover_form';

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD);
    }

    private function rename(string $from, string $to): void
    {
        DB::table('configurations')
            ->where('key', 'rent_out_guideline_'.$from)
            ->update(['key' => 'rent_out_guideline_'.$to]);

        DB::table('rent_out_guideline_signatures')
            ->where('document', $from)
            ->update(['document' => $to]);
    }
};
