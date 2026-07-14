<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('tenant')->hasTable('recurring_intervention_series')) {
            Schema::connection('tenant')->create('recurring_intervention_series', function (Blueprint $table): void {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->foreignId('client_id');
                $table->foreign('client_id', 'ris_client_fk')->references('id')->on('clients')->restrictOnDelete();
                $table->foreignId('site_id');
                $table->foreign('site_id', 'ris_site_fk')->references('id')->on('sites')->restrictOnDelete();
                $table->string('title');
                $table->longText('description')->nullable();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->time('starts_at_time');
                $table->time('ends_at_time');
                $table->string('frequency', 24)->default('weekly');
                $table->unsignedInteger('interval')->default(1);
                $table->json('weekdays');
                $table->foreignId('default_leader_operator_id')->nullable();
                $table->foreign('default_leader_operator_id', 'ris_leader_fk')->references('id')->on('operators')->nullOnDelete();
                $table->string('status', 16)->default('active')->index();
                $table->unsignedInteger('generation_horizon_days')->default(90);
                $table->date('last_generated_until')->nullable();
                $table->longText('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['status', 'start_date', 'end_date']);
            });
        }

        if (! Schema::connection('tenant')->hasTable('recurring_intervention_operator')) {
            Schema::connection('tenant')->create('recurring_intervention_operator', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('recurring_intervention_series_id');
                $table->foreign('recurring_intervention_series_id', 'rio_series_fk')->references('id')->on('recurring_intervention_series')->cascadeOnDelete();
                $table->foreignId('operator_id');
                $table->foreign('operator_id', 'rio_operator_fk')->references('id')->on('operators')->restrictOnDelete();
                $table->string('role', 16)->default('member');
                $table->boolean('is_leader')->default(false)->index();
                $table->timestamps();
                $table->unique(['recurring_intervention_series_id', 'operator_id'], 'recurring_series_operator_unique');
            });
        } else {
            $this->completeInterruptedPivotMigration();
        }

        $this->addMissingInterventionColumns();
        $this->addMissingInterventionConstraints();
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interventions', function (Blueprint $table): void {
            $table->dropUnique('interventions_series_date_unique');
            $table->dropUnique(['recurrence_key']);
            $table->dropForeign('interventions_recurring_series_fk');
            $table->dropColumn('recurring_series_id');
            $table->dropColumn(['recurrence_date', 'recurrence_key', 'is_recurrence_exception', 'recurrence_exception_reason', 'recurrence_generated_at']);
        });
        Schema::connection('tenant')->dropIfExists('recurring_intervention_operator');
        Schema::connection('tenant')->dropIfExists('recurring_intervention_series');
    }

    private function completeInterruptedPivotMigration(): void
    {
        if (! $this->hasForeignKey('recurring_intervention_operator', ['recurring_intervention_series_id'])) {
            Schema::connection('tenant')->table('recurring_intervention_operator', function (Blueprint $table): void {
                $table->foreign('recurring_intervention_series_id', 'rio_series_fk')->references('id')->on('recurring_intervention_series')->cascadeOnDelete();
            });
        }

        if (! $this->hasForeignKey('recurring_intervention_operator', ['operator_id'])) {
            Schema::connection('tenant')->table('recurring_intervention_operator', function (Blueprint $table): void {
                $table->foreign('operator_id', 'rio_operator_fk')->references('id')->on('operators')->restrictOnDelete();
            });
        }

        if (! $this->hasIndex('recurring_intervention_operator', 'recurring_intervention_operator_is_leader_index')) {
            Schema::connection('tenant')->table('recurring_intervention_operator', fn (Blueprint $table) => $table->index('is_leader'));
        }

        if (! $this->hasIndex('recurring_intervention_operator', 'recurring_series_operator_unique')) {
            Schema::connection('tenant')->table('recurring_intervention_operator', fn (Blueprint $table) => $table->unique(['recurring_intervention_series_id', 'operator_id'], 'recurring_series_operator_unique'));
        }
    }

    private function addMissingInterventionColumns(): void
    {
        $schema = Schema::connection('tenant');

        if (! $schema->hasColumn('interventions', 'recurring_series_id')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->foreignId('recurring_series_id')->nullable());
        }

        if (! $schema->hasColumn('interventions', 'recurrence_date')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->date('recurrence_date')->nullable());
        }

        if (! $schema->hasColumn('interventions', 'recurrence_key')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->string('recurrence_key')->nullable());
        }

        if (! $schema->hasColumn('interventions', 'is_recurrence_exception')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->boolean('is_recurrence_exception')->default(false));
        }

        if (! $schema->hasColumn('interventions', 'recurrence_exception_reason')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->string('recurrence_exception_reason')->nullable());
        }

        if (! $schema->hasColumn('interventions', 'recurrence_generated_at')) {
            $schema->table('interventions', fn (Blueprint $table) => $table->dateTime('recurrence_generated_at')->nullable());
        }
    }

    private function addMissingInterventionConstraints(): void
    {
        if (! $this->hasForeignKey('interventions', ['recurring_series_id'])) {
            Schema::connection('tenant')->table('interventions', function (Blueprint $table): void {
                $table->foreign('recurring_series_id', 'interventions_recurring_series_fk')->references('id')->on('recurring_intervention_series')->nullOnDelete();
            });
        }

        if (! $this->hasIndex('interventions', 'interventions_recurrence_key_unique')) {
            Schema::connection('tenant')->table('interventions', fn (Blueprint $table) => $table->unique('recurrence_key'));
        }

        if (! $this->hasIndex('interventions', 'interventions_is_recurrence_exception_index')) {
            Schema::connection('tenant')->table('interventions', fn (Blueprint $table) => $table->index('is_recurrence_exception'));
        }

        if (! $this->hasIndex('interventions', 'interventions_series_date_unique')) {
            Schema::connection('tenant')->table('interventions', fn (Blueprint $table) => $table->unique(['recurring_series_id', 'recurrence_date'], 'interventions_series_date_unique'));
        }
    }

    private function hasForeignKey(string $table, array $columns): bool
    {
        return collect(Schema::connection('tenant')->getForeignKeys($table))
            ->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === $columns);
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::connection('tenant')->getIndexes($table))
            ->contains(fn (array $index): bool => $index['name'] === $name);
    }
};
