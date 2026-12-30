<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pénalité de retard : une ligne à part de l'échéancier, rattachée au solde non réglé à temps. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_schedules', function (Blueprint $table) {
            $table->foreignId('penalty_for_id')->nullable()->unique()->constrained('payment_schedules')->cascadeOnDelete();
            $table->timestamp('penalty_waived_at')->nullable();
        });
        Schema::table('online_payments', fn (Blueprint $table) => $table->unsignedInteger('penalty')->default(0)->after('price'));
        // Aucun effet rétroactif : seules les échéances à partir d'aujourd'hui sont concernées.
        if (Setting::get('penalite_depuis') === null || Setting::get('penalite_depuis') === '') {
            Setting::put('penalite_depuis', now()->toDateString());
        }
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn('penalty'));
        Schema::table('payment_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penalty_for_id');
            $table->dropColumn('penalty_waived_at');
        });
    }
};
