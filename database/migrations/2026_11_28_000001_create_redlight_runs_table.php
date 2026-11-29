<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('redlight_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('owner', 64);
            $table->char('video_sha256', 64);
            $table->string('camera', 100);
            $table->unsignedInteger('max_frames');
            $table->string('filename');
            $table->string('status', 16);
            $table->string('error')->nullable();
            $table->json('report')->nullable();
            $table->timestamps();
            $table->unique(['owner', 'video_sha256', 'camera', 'max_frames'], 'redlight_input');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redlight_runs');
    }
};
