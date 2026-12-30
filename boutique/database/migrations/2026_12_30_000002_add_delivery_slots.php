<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->json('delivery_slots')->nullable()->after('closed_outside_hours'); // {days, slots: [{from, to}], notice, required} | null = pas de choix
        });
        Schema::table('delivery_methods', function (Blueprint $table) {
            $table->boolean('allows_slot')->default(true)->after('allows_cash_on_delivery'); // ex. non pour Kankan, envoyé par le car
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->date('deliver_on')->nullable()->after('delivery_fee');
            $table->string('deliver_from', 5)->nullable()->after('deliver_on'); // « 09:00 »
            $table->string('deliver_to', 5)->nullable()->after('deliver_from'); // « 12:00 », « 24:00 » = minuit
            $table->index(['store_id', 'deliver_on']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'deliver_on']);
            $table->dropColumn(['deliver_on', 'deliver_from', 'deliver_to']);
        });
        Schema::table('delivery_methods', fn (Blueprint $table) => $table->dropColumn('allows_slot'));
        Schema::table('stores', fn (Blueprint $table) => $table->dropColumn('delivery_slots'));
    }
};
