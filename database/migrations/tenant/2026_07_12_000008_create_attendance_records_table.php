<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('intervention_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->foreignId('attendance_point_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->string('method', 16);
            $table->dateTime('recorded_at');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->decimal('distance_from_site', 12, 2)->nullable();
            $table->string('device_token_hash', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('status', 16)->default('valid');
            $table->longText('anomaly_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['intervention_id', 'operator_id', 'recorded_at', 'status'], 'attendance_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendance_records');
    }
};
