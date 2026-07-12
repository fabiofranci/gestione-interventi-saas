<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private array $tables = ['operators', 'interventions', 'sites', 'attendance_points', 'operator_devices'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::connection('tenant')->table($table, fn (Blueprint $blueprint) => $blueprint->uuid('public_id')->nullable()->after('id'));
            DB::connection('tenant')->table($table)->orderBy('id')->eachById(fn (object $record) => DB::connection('tenant')->table($table)->where('id', $record->id)->update(['public_id' => (string) Str::uuid()]));
            Schema::connection('tenant')->table($table, fn (Blueprint $blueprint) => $blueprint->uuid('public_id')->nullable(false)->change());
            Schema::connection('tenant')->table($table, fn (Blueprint $blueprint) => $blueprint->unique('public_id'));
        }

        Schema::connection('tenant')->table('operator_devices', fn (Blueprint $table) => $table->dateTime('last_online_authenticated_at')->nullable()->after('last_seen_at'));
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('operator_devices', fn (Blueprint $table) => $table->dropColumn('last_online_authenticated_at'));
        foreach (array_reverse($this->tables) as $table) {
            Schema::connection('tenant')->table($table, function (Blueprint $blueprint): void {
                $blueprint->dropUnique(['public_id']);
                $blueprint->dropColumn('public_id');
            });
        }
    }
};
