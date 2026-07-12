<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('offline_attendance_attempts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->uuid('client_event_uuid')->unique();
            $table->foreignId('operator_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('device_public_id')->nullable();
            $table->uuid('attendance_record_public_id')->nullable();
            $table->string('status', 16)->index();
            $table->string('conflict_code')->nullable()->index();
            $table->json('anomaly_codes')->nullable();
            $table->json('normalized_event');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('server_received_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('offline_attendance_attempts');
    }
};
