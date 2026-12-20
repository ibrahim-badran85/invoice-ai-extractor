<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_runs', function (Blueprint $table) {
            $table->id();
            $table->string('document_hash', 64)->index();
            $table->string('original_filename', 200);
            $table->string('status', 20);
            $table->string('source', 20);
            $table->string('provider', 40);
            $table->string('model', 80);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            // Cost in micro-dollars, so nothing is ever stored as a float.
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->json('fields')->nullable();
            $table->json('validation_errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_runs');
    }
};
