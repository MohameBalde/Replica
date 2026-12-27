<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fiche course : lien privé envoyé au livreur, valable quelques jours. Relance : une seule fois par commande.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('whatsapp_sent_at');
            $table->string('courier_token', 32)->nullable()->unique()->after('reminded_at');
            $table->timestamp('courier_link_at')->nullable()->after('courier_token');
            $table->timestamp('delivered_at')->nullable()->after('courier_link_at');
            $table->string('courier_issue', 20)->nullable()->after('delivered_at');
            $table->timestamp('courier_issue_at')->nullable()->after('courier_issue');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['courier_token']);
            $table->dropColumn(['reminded_at', 'courier_token', 'courier_link_at', 'delivered_at', 'courier_issue', 'courier_issue_at']);
        });
    }
};
