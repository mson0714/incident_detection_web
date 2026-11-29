<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 24)->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::table('redlight_runs', function (Blueprint $table) {
            // Null belongs to an older, private session; do not publish those reports.
            $table->string('source_kind', 12)->nullable();
        });
        Schema::create('traffic_events', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->string('event_type', 40);
            $table->string('worker_event_id', 200);
            $table->string('camera', 200);
            $table->string('approach', 200);
            $table->string('source_kind', 12);
            $table->unsignedBigInteger('video_time_ms');
            $table->string('vehicle_class', 80);
            $table->decimal('vehicle_confidence', 6, 5);
            $table->foreignUuid('run_id')->constrained('redlight_runs')->restrictOnDelete();
            $table->unsignedInteger('evidence_index');
            $table->string('status', 20)->default('suspected');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        Schema::create('traffic_event_actions', function (Blueprint $table) {
            $table->id();
            $table->char('event_id', 64);
            $table->foreign('event_id')->references('id')->on('traffic_events')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['event_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traffic_event_actions');
        Schema::dropIfExists('traffic_events');
        Schema::table('redlight_runs', fn (Blueprint $table) => $table->dropColumn('source_kind'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'is_active']));
    }
};
