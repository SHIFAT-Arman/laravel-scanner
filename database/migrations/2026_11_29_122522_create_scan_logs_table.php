<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('attendee_uuid')->nullable();
            $table->text('attendee_name')->nullable();
            $table->string('source', 20);
            $table->string('outcome', 30);
            $table->timestamp('scanned_at')->index();
            $table->index(['attendee_uuid', 'scanned_at']);
            $table->index(['user_id', 'scanned_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scan_logs');
    }
};
