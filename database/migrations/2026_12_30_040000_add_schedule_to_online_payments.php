<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paiement en ligne des tranches de formation : échéance réglée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->foreignId('payment_schedule_id')->nullable()->after('resource_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('payment_schedule_id'));
    }
};
