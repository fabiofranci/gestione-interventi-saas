<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('attendance_points', function (Blueprint $table): void {
            $table->text('nfc_token_encrypted')->nullable();
            $table->text('qr_token_encrypted')->nullable();
            $table->dateTime('nfc_generated_at')->nullable();
            $table->dateTime('qr_generated_at')->nullable();
        });

        Schema::connection('tenant')->create('attendance_credential_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('credential_type', 8);
            $table->string('action', 24);
            $table->dateTime('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['attendance_point_id', 'credential_type', 'occurred_at'], 'attendance_credential_events_lookup');
        });

        foreach (['nfc', 'qr'] as $type) {
            DB::connection('tenant')->table('attendance_points')
                ->where($type.'_enabled', true)
                ->whereNotNull($type.'_revoked_at')
                ->orderBy('id')
                ->each(function (object $point) use ($type): void {
                    DB::connection('tenant')->table('attendance_credential_events')->insert([
                        'attendance_point_id' => $point->id,
                        'tenant_user_id' => null,
                        'credential_type' => $type,
                        'action' => 'legacy_rotation',
                        'occurred_at' => $point->{$type.'_revoked_at'},
                        'metadata' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

            DB::connection('tenant')->table('attendance_points')
                ->where($type.'_enabled', true)
                ->whereNotNull($type.'_revoked_at')
                ->update([$type.'_revoked_at' => null]);
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendance_credential_events');

        Schema::connection('tenant')->table('attendance_points', function (Blueprint $table): void {
            $table->dropColumn([
                'nfc_token_encrypted',
                'qr_token_encrypted',
                'nfc_generated_at',
                'qr_generated_at',
            ]);
        });
    }
};
