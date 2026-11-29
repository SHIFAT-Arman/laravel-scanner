<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_attendees', function (Blueprint $table): void {
            $table->text('attendee_uuid')->primary();
        });

        if (Schema::hasTable('attendees')) {
            DB::table('faculty_attendees')->insertUsing(
                ['attendee_uuid'],
                DB::table('attendees')
                    ->select('uuid')
                    ->whereRaw('LOWER(name) LIKE ?', ['%sir%']),
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faculty_attendees');
    }
};
