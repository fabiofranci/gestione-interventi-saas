<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('attendance_points', function (Blueprint $table): void {
            $table->string('nfc_token_hash', 64)->nullable()->unique();
            $table->string('nfc_token_prefix', 12)->nullable();
            $table->string('qr_token_hash', 64)->nullable()->unique();
            $table->string('qr_token_prefix', 12)->nullable();
            $table->dateTime('nfc_last_used_at')->nullable();
            $table->dateTime('qr_last_used_at')->nullable();
        });

        Schema::connection('tenant')->create('attendance_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_point_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('intervention_id')->nullable()->constrained()->nullOnDelete();
            $table->string('credential_type', 8);
            $table->dateTime('scanned_at');
            $table->boolean('authenticated')->default(false);
            $table->boolean('resulted_in_attendance')->default(false);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->decimal('distance_from_site', 12, 2)->nullable();
            $table->string('device_token_hash', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('status', 24)->default('opened');
            $table->json('anomaly_reasons')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['scanned_at', 'credential_type', 'status']);
        });

        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->foreignId('attendance_scan_id')->nullable()->constrained('attendance_scans')->nullOnDelete();
            $table->json('anomaly_codes')->nullable();
            $table->json('anomaly_details')->nullable();
            $table->dateTime('corrected_at')->nullable();
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('correction_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('attendance_scan_id');
            $table->dropConstrainedForeignId('corrected_by');
            $table->dropColumn(['anomaly_codes', 'anomaly_details', 'corrected_at', 'correction_reason']);
        });
        Schema::connection('tenant')->dropIfExists('attendance_scans');
        Schema::connection('tenant')->table('attendance_points', function (Blueprint $table): void {
            $table->dropColumn(['nfc_token_hash', 'nfc_token_prefix', 'qr_token_hash', 'qr_token_prefix', 'nfc_last_used_at', 'qr_last_used_at']);
        });
    }
};
