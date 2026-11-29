<?php

use App\Enums\EventKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('notify_team_by_email')->default(false)->after('cash_allowed');
        });

        // pickup orders come in while nobody watches the tablet
        DB::table('events')->where('kind', EventKind::Pickup->value)->update(['notify_team_by_email' => true]);
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('notify_team_by_email');
        });
    }
};
