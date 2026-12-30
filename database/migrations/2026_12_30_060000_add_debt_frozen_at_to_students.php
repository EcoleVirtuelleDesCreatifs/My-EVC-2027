<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dette gelée pendant une suspension ou un abandon ; au retour, les échéances sont décalées d'autant. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->date('debt_frozen_at')->nullable());
        DB::table('students')->whereIn('status', ['suspendu', 'abandon'])->update(['debt_frozen_at' => now()->toDateString()]);
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('debt_frozen_at'));
    }
};
