<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('traffic_events', function (Blueprint $table) {
            // Accident events come from a video model, not a stop line or a head box: keep its raw details here.
            $table->json('detail')->nullable();
            // Popup alerts stay on screen until an operator marks them seen.
            $table->timestamp('acknowledged_at')->nullable();
            $table->index(['event_type', 'acknowledged_at']);
        });
    }

    public function down(): void
    {
        $ids = DB::table('traffic_events')->where('event_type', 'traffic_accident')->pluck('id');
        DB::table('traffic_event_actions')->whereIn('event_id', $ids)->delete();
        DB::table('traffic_events')->whereIn('id', $ids)->delete();
        Schema::table('traffic_events', function (Blueprint $table) {
            $table->dropIndex(['event_type', 'acknowledged_at']);
            $table->dropColumn(['detail', 'acknowledged_at']);
        });
    }
};
