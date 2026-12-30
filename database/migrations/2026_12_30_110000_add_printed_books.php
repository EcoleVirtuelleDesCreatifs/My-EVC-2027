<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Livres imprimés : prix et stock par livre, zones de livraison, commandes à expédier. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->boolean('pickup')->default(false);           // retrait sur place : pas d'adresse à demander
            $table->unsignedInteger('fee')->default(0);          // FCFA
            $table->string('delay', 80)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::table('delivery_zones')->insert(['name' => 'Retrait au Centre EVC, Palmeraie (Abidjan)', 'pickup' => true, 'fee' => 0, 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('resources', function (Blueprint $table) {
            $table->boolean('paper')->default(false)->after('price');              // « price » : version numérique ; NULL = pas vendue
            $table->unsignedInteger('paper_price')->nullable()->after('paper');    // prix étudiant du livre imprimé
            $table->unsignedInteger('stock')->nullable()->after('paper_price');    // NULL = sans limite
        });
        foreach (['resource_purchases', 'online_payments'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('support', 12)->default('numerique')->after('resource_id');   // numerique | papier
                $table->unsignedSmallInteger('quantity')->default(1)->after('support');
                $table->unsignedInteger('shipping')->default(0)->after('quantity');
                $table->json('delivery')->nullable()->after('shipping');                     // zone et adresse au moment de la commande
            });
        }
        Schema::table('resource_purchases', function (Blueprint $table) {
            $table->string('delivery_status', 20)->nullable()->after('delivery')->index();   // a_preparer | expedie | livre
            $table->timestamp('shipped_at')->nullable()->after('delivery_status');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');
            $table->index(['resource_id', 'student_id', 'support']);   // avant de retirer l'unicité : MySQL en a besoin pour la clé étrangère
        });
        // Un même étudiant peut acheter le fichier, puis commander des exemplaires imprimés.
        if (Schema::hasIndex('resource_purchases', ['resource_id', 'student_id'], 'unique')) {
            Schema::table('resource_purchases', fn (Blueprint $table) => $table->dropUnique(['resource_id', 'student_id']));
        }
    }

    /** L'unicité n'est pas rétablie : des commandes imprimées peuvent exister en plusieurs exemplaires. */
    public function down(): void
    {
        Schema::table('resource_purchases', function (Blueprint $table) {
            $table->index('resource_id');
            $table->dropIndex(['delivery_status']);
        });
        Schema::table('resource_purchases', fn (Blueprint $table) => $table->dropIndex(['resource_id', 'student_id', 'support']));
        Schema::table('resource_purchases', fn (Blueprint $table) => $table->dropColumn(['support', 'quantity', 'shipping', 'delivery', 'delivery_status', 'shipped_at', 'delivered_at']));
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn(['support', 'quantity', 'shipping', 'delivery']));
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn(['paper', 'paper_price', 'stock']));
        Schema::dropIfExists('delivery_zones');
    }
};
