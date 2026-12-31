<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The record only tells whether the removal is scheduled, which the previous migration took from this place.
     */
    public function up(): void
    {
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->dropColumn('infiltration_removal_place');
        });
    }

    /**
     * Reverse the migrations.
     *
     * The places already recorded are not restored.
     */
    public function down(): void
    {
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->string('infiltration_removal_place', 20)->nullable()->after('infiltration_remove_at');
        });
    }
};
