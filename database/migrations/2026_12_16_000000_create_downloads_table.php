<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('downloads', function (Blueprint $table) {
            $table->ulid('id')->primary();

            // Source
            $table->string('video_id', 11)->index();
            $table->string('source_url');
            $table->string('title');
            $table->string('channel')->nullable();
            $table->string('thumbnail_url')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();

            // Options demandées
            $table->string('format', 8);
            $table->string('quality', 8)->nullable();
            $table->unsignedInteger('clip_start')->nullable();
            $table->unsignedInteger('clip_end')->nullable();

            // Avancement
            $table->string('status', 16)->index();
            $table->float('progress')->nullable();
            $table->unsignedBigInteger('speed')->nullable()->comment('octets par seconde');
            $table->unsignedInteger('eta_seconds')->nullable();

            // Résultat
            $table->string('file_path')->nullable()->comment('relatif au disque de téléchargement');
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('error_code', 32)->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('downloads');
    }
};
