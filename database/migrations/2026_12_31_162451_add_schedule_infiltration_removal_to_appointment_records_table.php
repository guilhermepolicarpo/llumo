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
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->boolean('schedule_infiltration_removal')->default(true)->after('infiltration_removal_place');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->dropColumn('schedule_infiltration_removal');
        });
    }
};
