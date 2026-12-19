<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('rate_type', 20);
            $table->decimal('shown_rate', 5, 2)->nullable();
            $table->decimal('reported_rate', 5, 2);
            $table->string('source_url', 500)->nullable();
            $table->string('status', 20)->default('new');
            $table->string('locale', 10)->default('en');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_reports');
    }
};
