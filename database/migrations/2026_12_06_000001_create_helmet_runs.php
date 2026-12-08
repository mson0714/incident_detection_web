<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('helmet_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('owner', 64);
            $table->char('image_sha256', 64);
            $table->char('weights_sha256', 64);
            $table->string('profile', 100);
            $table->string('camera', 100);
            $table->string('filename');
            $table->string('source_kind', 12);
            $table->string('status', 16);
            $table->string('error')->nullable();
            $table->json('report')->nullable();
            $table->timestamps();
            $table->unique(['owner', 'image_sha256', 'weights_sha256', 'profile', 'camera'], 'helmet_input');
        });
        Schema::table('traffic_events', function (Blueprint $table) {
            $table->foreignUuid('run_id')->nullable()->change();
            $table->foreignUuid('helmet_run_id')->nullable()->after('run_id')
                ->constrained('helmet_runs')->restrictOnDelete();
            $table->index(['event_type', 'created_at']);
        });
    }

    public function down(): void
    {
        $ids = DB::table('traffic_events')->where('event_type', 'no_helmet')->pluck('id');
        DB::table('traffic_event_actions')->whereIn('event_id', $ids)->delete();
        DB::table('traffic_events')->whereIn('id', $ids)->delete();
        Schema::table('traffic_events', function (Blueprint $table) {
            $table->dropIndex(['event_type', 'created_at']);
            $table->dropConstrainedForeignId('helmet_run_id');
            $table->foreignUuid('run_id')->nullable(false)->change();
        });
        Schema::dropIfExists('helmet_runs');
    }
};
