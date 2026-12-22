<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Email Log shows about the sending side of a message: the From name and
 * address it went out under, the mail server it went through, and the files attached.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table): void {
            $table->string('from_email', 120)->nullable()->after('email_template_id');
            $table->string('from_name', 120)->nullable()->after('from_email');
            $table->string('sent_via', 160)->nullable()->after('reply_to');
            $table->json('attachments')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table): void {
            $table->dropColumn(['from_email', 'from_name', 'sent_via', 'attachments']);
        });
    }
};
