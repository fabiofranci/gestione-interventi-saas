<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('intervention_operator', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('intervention_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->constrained()->restrictOnDelete();
            $table->string('role', 16)->default('member');
            $table->boolean('is_leader')->default(false)->index();
            $table->dateTime('assigned_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['intervention_id', 'operator_id']);
            $table->index('intervention_id');
            $table->index('operator_id');
        });

        DB::connection('tenant')->table('interventions')->whereNotNull('operator_id')->orderBy('id')->eachById(function (object $intervention): void {
            DB::connection('tenant')->table('intervention_operator')->updateOrInsert(
                ['intervention_id' => $intervention->id, 'operator_id' => $intervention->operator_id],
                ['role' => 'leader', 'is_leader' => true, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('intervention_operator');
    }
};
