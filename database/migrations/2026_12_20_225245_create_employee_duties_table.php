<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Employee → Duty Roster: when each employee works.
     *
     * A row with a weekday (0 = Sunday) is the employee's weekly pattern for
     * that day; a row with a date is a change for that one date only and wins
     * over the pattern. An employee with no rows works the salon's hours from
     * Settings → Working Day, so nothing has to be set up before the first day.
     *
     * mode: business = the salon's hours that day, own = start_time–end_time
     * (cut to the salon's hours), off = not working. A break is optional.
     */
    public function up(): void
    {
        Schema::create('employee_duties', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->date('date')->nullable();
            $table->string('mode', 12)->default('business');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->time('break_start')->nullable();
            $table->time('break_end')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'employee_id', 'weekday'], 'employee_duties_weekday_unique');
            $table->unique(['tenant_id', 'employee_id', 'date'], 'employee_duties_date_unique');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_duties');
    }
};
