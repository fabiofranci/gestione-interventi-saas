<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('sites', function (Blueprint $table): void {
            $table->longText('operational_notes')->nullable();
            $table->string('access_contact_name')->nullable();
            $table->string('access_contact_phone')->nullable();
            $table->longText('opening_hours')->nullable();
            $table->boolean('keys_required')->default(false);
            $table->longText('keys_instructions')->nullable();
            $table->longText('hazards_notes')->nullable();
        });

        Schema::connection('tenant')->create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('attachable_type', 32);
            $table->unsignedBigInteger('attachable_id');
            $table->string('category', 48)->index();
            $table->string('title');
            $table->longText('description')->nullable();
            $table->string('disk', 48);
            $table->string('path', 1024);
            $table->string('original_name');
            $table->string('mime_type', 128)->nullable();
            $table->string('extension', 16)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->date('document_date')->nullable();
            $table->date('expires_at')->nullable()->index();
            $table->boolean('is_confidential')->default(false)->index();
            $table->boolean('is_operational')->default(false)->index();
            $table->dateTime('captured_at')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('uploaded_by_type', 32)->nullable();
            $table->unsignedBigInteger('uploaded_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['attachable_type', 'attachable_id'], 'attachments_attachable_idx');
            $table->index(['uploaded_by_type', 'uploaded_by_id'], 'attachments_uploader_idx');
        });

        Schema::connection('tenant')->create('attachment_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('attachment_public_id');
            $table->string('action', 32);
            $table->string('category', 48);
            $table->string('attachable_type', 32);
            $table->unsignedBigInteger('attachable_id');
            $table->foreignId('tenant_user_id')->nullable();
            $table->foreign('tenant_user_id', 'attachment_events_user_fk')->references('id')->on('users')->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['attachment_public_id', 'occurred_at'], 'attachment_events_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attachment_events');
        Schema::connection('tenant')->dropIfExists('attachments');

        Schema::connection('tenant')->table('sites', function (Blueprint $table): void {
            $table->dropColumn([
                'operational_notes',
                'access_contact_name',
                'access_contact_phone',
                'opening_hours',
                'keys_required',
                'keys_instructions',
                'hazards_notes',
            ]);
        });
    }
};
