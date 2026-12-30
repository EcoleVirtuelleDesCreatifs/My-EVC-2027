<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paiements en ligne (XPaye) : formation et livres. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();                // notre référence, transmise à XPaye
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);                               // formation | livre
            $table->foreignId('resource_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount');                        // FCFA
            $table->string('status', 12)->default('cree')->index();
            $table->boolean('livemode')->default(false);
            $table->string('provider_id', 80)->nullable()->unique();  // pay_…
            $table->string('checkout_url', 500)->nullable();
            $table->string('method', 40)->nullable();
            $table->unsignedInteger('fee')->nullable();
            $table->string('operator_reference', 120)->nullable();
            $table->string('message', 300)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resource_purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
