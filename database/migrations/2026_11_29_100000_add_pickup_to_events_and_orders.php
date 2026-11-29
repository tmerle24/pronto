<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('kind')->default('market')->after('slug');
            $table->string('pickup_address')->nullable();
            // ISO weekdays, 1 = Monday
            $table->json('pickup_weekdays')->nullable();
            $table->string('pickup_opens_at', 5)->nullable();
            $table->string('pickup_closes_at', 5)->nullable();
            $table->unsignedSmallInteger('pickup_slot_minutes')->default(15);
            // oven units (whole pizzas) per slot
            $table->unsignedSmallInteger('pickup_slot_capacity')->default(6);
            $table->unsignedSmallInteger('pickup_lead_minutes')->default(30);
            $table->unsignedSmallInteger('pickup_days_ahead')->default(6);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('pickup_at')->nullable()->after('queued_at');
            $table->index(['event_id', 'pickup_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['event_id', 'pickup_at']);
            $table->dropColumn('pickup_at');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'kind', 'pickup_address', 'pickup_weekdays', 'pickup_opens_at', 'pickup_closes_at',
                'pickup_slot_minutes', 'pickup_slot_capacity', 'pickup_lead_minutes', 'pickup_days_ahead',
            ]);
        });
    }
};
