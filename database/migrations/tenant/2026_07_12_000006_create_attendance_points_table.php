<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('attendance_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('public_token_hash', 64)->unique();
            $table->string('token_prefix', 12)->nullable();
            $table->boolean('nfc_enabled')->default(true);
            $table->boolean('qr_enabled')->default(true);
            $table->boolean('require_gps')->default(true);
            $table->unsignedInteger('allowed_radius_meters')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('last_used_at')->nullable();
            $table->longText('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendance_points');
    }
};
