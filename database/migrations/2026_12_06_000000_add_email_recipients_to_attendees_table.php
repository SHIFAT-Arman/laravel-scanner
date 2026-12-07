<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendees')) {
            return;
        }

        Schema::table('attendees', function (Blueprint $table): void {
            $table->text('invitation_email_recipient')->nullable();
            $table->text('reminder_email_recipient')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table): void {
            $table->dropColumn(['invitation_email_recipient', 'reminder_email_recipient']);
        });
    }
};
