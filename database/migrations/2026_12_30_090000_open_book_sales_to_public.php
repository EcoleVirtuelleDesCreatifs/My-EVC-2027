<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Livres vendus par lien partagé : l'acheteur extérieur n'a pas de compte étudiant, seulement un nom et un e-mail. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', fn (Blueprint $table) => $table->boolean('public_sale')->default(true)->after('price'));
        Schema::table('resource_purchases', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')->nullable()->change();
            $table->string('buyer_name', 120)->nullable()->after('student_id');
            $table->string('buyer_email', 150)->nullable()->after('buyer_name')->index();
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')->nullable()->change();
            $table->string('buyer_name', 120)->nullable()->after('student_id');
            $table->string('buyer_email', 150)->nullable()->after('buyer_name')->index();
            $table->string('buyer_token', 40)->nullable()->unique()->after('buyer_email');   // adresse privée de la commande
        });
    }

    /** « student_id » reste facultatif : les ventes à l'extérieur déjà faites ne sont pas effacées. */
    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropUnique(['buyer_token']);
            $table->dropIndex(['buyer_email']);
            $table->dropColumn(['buyer_name', 'buyer_email', 'buyer_token']);
        });
        Schema::table('resource_purchases', function (Blueprint $table) {
            $table->dropIndex(['buyer_email']);
            $table->dropColumn(['buyer_name', 'buyer_email']);
        });
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn('public_sale'));
    }
};
