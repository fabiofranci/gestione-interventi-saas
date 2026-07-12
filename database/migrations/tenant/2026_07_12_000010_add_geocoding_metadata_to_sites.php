<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('sites', function (Blueprint $table): void {
            $table->dateTime('geocoded_at')->nullable();
            $table->string('geocoding_provider')->nullable();
            $table->text('geocoding_display_name')->nullable();
            $table->string('coordinates_source')->nullable();
            $table->dateTime('coordinates_verified_at')->nullable();
            $table->foreignId('coordinates_verified_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('sites', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coordinates_verified_by');
            $table->dropColumn(['geocoded_at', 'geocoding_provider', 'geocoding_display_name', 'coordinates_source', 'coordinates_verified_at']);
        });
    }
};
