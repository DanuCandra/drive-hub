<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            $table->string('default_vehicle_origin', 4)->nullable();
        });

        foreach (['AST', 'MESS'] as $origin) {
            $matchingDrivers = DB::table('passengers as p')->join('users as u', 'u.id', '=', 'p.user_id')
                ->where('u.role', 'user')->where('u.is_active', true)->whereNotNull('p.default_driver_id')
                ->select('p.default_driver_id')->groupBy('p.default_driver_id')
                ->havingRaw('COUNT(*) = SUM(CASE WHEN p.default_return_destination = ? THEN 1 ELSE 0 END)', [$origin]);

            DB::table('drivers')->whereIn('id', $matchingDrivers)->update(['default_vehicle_origin' => $origin]);
        }

        Schema::table('passengers', function (Blueprint $table): void {
            $table->dropColumn('default_return_destination');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('passengers', function (Blueprint $table): void {
            $table->string('default_return_destination', 4)->nullable();
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->dropColumn('default_vehicle_origin');
        });
    }
};
