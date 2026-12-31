<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
     * Only the infiltrations with their removal scheduled get their place back, the center itself, so running the
     * migrations again keeps them scheduled. The other places are not restored.
     */
    public function down(): void
    {
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->string('infiltration_removal_place', 20)->nullable()->after('infiltration_remove_at');
        });

        DB::table('appointment_records')
            ->where('schedule_infiltration_removal', true)
            ->where(fn (Builder $query) => $query->whereNotNull('infiltration_site')->orWhereNotNull('infiltration_remove_at'))
            ->update(['infiltration_removal_place' => 'at_the_center']);
    }
};
