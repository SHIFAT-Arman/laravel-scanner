<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faculty_attendees', function (Blueprint $table): void {
            $table->boolean('excluded')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('faculty_attendees', function (Blueprint $table): void {
            $table->dropColumn('excluded');
        });
    }
};
