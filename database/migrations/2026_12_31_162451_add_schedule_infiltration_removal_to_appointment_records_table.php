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
     * Only the infiltrations recorded as removed at this center had their removal scheduled, so the others start with it
     * turned off: editing them must not schedule one.
     */
    public function up(): void
    {
        Schema::table('appointment_records', function (Blueprint $table) {
            $table->boolean('schedule_infiltration_removal')->default(true)->after('infiltration_removal_place');
        });

        DB::table('appointment_records')
            ->whereIn('infiltration_removal_place', ['another_center', 'at_home'])
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('infiltration_removal_place')
                ->where(fn (Builder $query) => $query->whereNotNull('infiltration_site')->orWhereNotNull('infiltration_remove_at')))
            ->update(['schedule_infiltration_removal' => false]);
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
