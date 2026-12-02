<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Add the "reversed" status. Before this, reversing a GRN wrote "reversed" into an
     * ENUM that did not allow it, and non-strict MySQL stored an empty string instead.
     * ReverseAction is the only code path that produced such rows, so they are repaired.
     */
    public function up(): void
    {
        Schema::table('grns', function (Blueprint $table) {
            $table->enum('status', ['pending', 'accepted', 'rejected', 'reversed'])->default('pending')->change();
        });

        DB::table('grns')->where('status', '')->update(['status' => 'reversed']);
    }

    public function down(): void
    {
        DB::table('grns')->where('status', 'reversed')->update(['status' => 'rejected']);

        Schema::table('grns', function (Blueprint $table) {
            $table->enum('status', ['pending', 'accepted', 'rejected'])->default('pending')->change();
        });
    }
};
