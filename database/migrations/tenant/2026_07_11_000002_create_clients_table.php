<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name');
            $table->string('vat_number')->nullable()->index();
            $table->string('fiscal_code')->nullable()->index();
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('pec')->nullable();
            $table->string('sdi_code')->nullable();
            $table->longText('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('clients');
    }
};
