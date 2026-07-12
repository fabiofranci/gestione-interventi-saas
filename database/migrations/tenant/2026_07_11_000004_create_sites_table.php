<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('name');
            $table->string('address');
            $table->string('city')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('province', 5)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('allowed_radius_meters')->default(150);
            $table->boolean('require_gps')->default(true);
            $table->boolean('allow_nfc')->default(true);
            $table->boolean('allow_qr')->default(true);
            $table->boolean('active')->default(true);
            $table->string('contact_name')->nullable();
            $table->string('contact_phone')->nullable();
            $table->longText('access_instructions')->nullable();
            $table->longText('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('sites');
    }
};
