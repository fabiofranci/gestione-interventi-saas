<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('interventions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->string('title');
            $table->longText('description')->nullable();
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end');
            $table->dateTime('actual_start')->nullable();
            $table->dateTime('actual_end')->nullable();
            $table->string('status')->default('scheduled')->index();
            $table->string('priority')->default('normal')->index();
            $table->longText('notes')->nullable();
            $table->longText('completion_notes')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->longText('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['scheduled_start', 'scheduled_end']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('interventions');
    }
};
