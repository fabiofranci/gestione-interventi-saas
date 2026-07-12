<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->uuid('client_event_uuid')->nullable()->unique();
            $table->string('origin', 16)->default('online')->index();
            $table->dateTime('client_recorded_at')->nullable();
            $table->dateTime('server_received_at')->nullable()->index();
            $table->string('client_timezone')->nullable();
            $table->integer('client_utc_offset_minutes')->nullable();
            $table->unsignedInteger('sync_delay_seconds')->nullable();
            $table->string('sync_status', 16)->nullable()->index();
            $table->date('offline_authorization_date')->nullable();
            $table->dateTime('offline_authorization_expires_at')->nullable();
            $table->unsignedBigInteger('local_sequence')->nullable();
            $table->dateTime('client_last_server_time')->nullable();
            $table->dateTime('client_last_sync_at')->nullable();
            $table->string('conflict_code')->nullable();
            $table->json('conflict_details')->nullable();
        });
        DB::connection('tenant')->table('attendance_records')->orderBy('id')->eachById(fn (object $record) => DB::connection('tenant')->table('attendance_records')->where('id', $record->id)->update(['public_id' => (string) Str::uuid(), 'sync_status' => 'immediate', 'server_received_at' => $record->recorded_at]));
        Schema::connection('tenant')->table('attendance_records', fn (Blueprint $table) => $table->uuid('public_id')->nullable(false)->unique()->change());
        Schema::connection('tenant')->table('attendance_points', function (Blueprint $table): void {
            $table->dateTime('revoked_at')->nullable();
            $table->dateTime('nfc_revoked_at')->nullable();
            $table->dateTime('qr_revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('attendance_points', fn (Blueprint $table) => $table->dropColumn(['revoked_at', 'nfc_revoked_at', 'qr_revoked_at']));
        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropUnique(['client_event_uuid']);
            $table->dropColumn(['public_id', 'client_event_uuid', 'origin', 'client_recorded_at', 'server_received_at', 'client_timezone', 'client_utc_offset_minutes', 'sync_delay_seconds', 'sync_status', 'offline_authorization_date', 'offline_authorization_expires_at', 'local_sequence', 'client_last_server_time', 'client_last_sync_at', 'conflict_code', 'conflict_details']);
        });
    }
};
