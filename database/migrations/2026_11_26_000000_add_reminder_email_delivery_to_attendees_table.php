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
            $table->string('reminder_email_status')->nullable();
            $table->timestamp('reminder_email_sent_at')->nullable();
            $table->text('reminder_email_error')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendees')) {
            return;
        }

        Schema::table('attendees', function (Blueprint $table): void {
            $table->dropColumn([
                'reminder_email_status',
                'reminder_email_sent_at',
                'reminder_email_error',
            ]);
        });
    }
};
