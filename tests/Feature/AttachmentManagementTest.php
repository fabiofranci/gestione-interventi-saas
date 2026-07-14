<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AttachmentEvent;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttachmentService;
use App\Services\AttachmentStorageService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AttachmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Storage::fake(AttachmentStorageService::DISK);
    }

    protected function tearDown(): void
    {
        Event::forget('eloquent.creating: '.AttachmentEvent::class);
        app(TenantManager::class)->forget();
        foreach ($this->databases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }
        parent::tearDown();
    }

    public function test_site_and_operator_uploads_are_private_tenant_scoped_and_audited(): void
    {
        $data = $this->data('attachments-upload');
        $siteAttachment = $this->upload($data['site'], 'foto', 'Ingresso', UploadedFile::fake()->image('ingresso.jpg'), $data['admin'], ['is_operational' => true]);
        $operatorAttachment = $this->upload($data['operator'], 'contratto', 'Contratto', UploadedFile::fake()->createWithContent('contratto.pdf', '%PDF-1.4 test'), $data['admin']);

        $this->assertSame('site', $siteAttachment->attachable_type);
        $this->assertSame('operator', $operatorAttachment->attachable_type);
        $this->assertTrue($operatorAttachment->is_confidential);
        $this->assertTrue($siteAttachment->is_operational);
        $this->assertStringStartsWith("tenants/{$data['tenant']->uuid}/site/{$data['site']->public_id}/", $siteAttachment->path);
        $this->assertStringNotContainsString('ingresso.jpg', $siteAttachment->path);
        Storage::disk(AttachmentStorageService::DISK)->assertExists($siteAttachment->path);
        Storage::disk('public')->assertMissing($siteAttachment->path);
        $this->assertSame(2, AttachmentEvent::query()->where('action', 'upload')->count());
    }

    public function test_download_uses_public_uuid_hides_path_and_enforces_authorization(): void
    {
        $data = $this->data('attachments-download');
        $attachment = $this->upload($data['site'], 'documento_tecnico', 'Scheda', UploadedFile::fake()->createWithContent('scheda.pdf', '%PDF-1.4 private'), $data['admin'], ['is_operational' => true]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $url = "/t/{$data['tenant']->slug}/admin/attachments/{$attachment->public_id}/download";

        $this->get($url)->assertRedirect();
        $response = $this->actingAs($data['admin'], 'tenant_web')->get($url)->assertOk();
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('content-disposition'));
        $this->assertStringNotContainsString($attachment->path, (string) $response->headers);
        $this->assertStringNotContainsString("/attachments/{$attachment->id}/download", $url);
        $this->assertMatchesRegularExpression('~/attachments/[0-9a-f-]{36}/download$~', $url);
    }

    public function test_operator_sees_only_assigned_operational_site_attachments_and_never_hr_documents(): void
    {
        $data = $this->data('attachments-pwa');
        $data['site']->update(['operational_notes' => 'Locale al piano interrato', 'opening_hours' => '07:30-09:00', 'keys_required' => true, 'keys_instructions' => 'Chiedere al portiere']);
        $visible = $this->upload($data['site'], 'istruzioni_accesso', 'Accesso', UploadedFile::fake()->createWithContent('accesso.txt', 'Citofonare'), $data['admin'], ['is_operational' => true]);
        $hidden = $this->upload($data['site'], 'preventivo', 'Preventivo', UploadedFile::fake()->createWithContent('preventivo.pdf', '%PDF-1.4 costi'), $data['admin']);
        $hr = $this->upload($data['operator'], 'cedolino', 'Cedolino', UploadedFile::fake()->createWithContent('cedolino.pdf', '%PDF-1.4 stipendio'), $data['admin']);
        $this->intervention($data['site'], $data['operator']);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $response = $this->actingAs($data['operator_user'], 'tenant_web')->postJson("/t/{$data['tenant']->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('d', 64)])->assertOk();
        $response->assertJsonPath('sites.0.operational_notes', 'Locale al piano interrato')->assertJsonPath('sites.0.keys_instructions', 'Chiedere al portiere')->assertJsonCount(1, 'site_attachments')->assertJsonPath('site_attachments.0.public_id', $visible->public_id);
        $this->assertStringNotContainsString($hidden->public_id, $response->content());
        $this->assertStringNotContainsString($hr->public_id, $response->content());
        $this->assertStringNotContainsString($visible->path, $response->content());
        $this->actingAs($data['operator_user'], 'tenant_web')->get("/t/{$data['tenant']->slug}/admin/attachments/{$visible->public_id}/download")->assertOk();
        $this->get("/t/{$data['tenant']->slug}/admin/attachments/{$hr->public_id}/download")->assertForbidden();
    }

    public function test_mime_executable_and_size_validation_are_server_side(): void
    {
        $data = $this->data('attachments-validation');
        $service = app(AttachmentService::class);

        foreach ([
            UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;'),
            UploadedFile::fake()->create('archive.zip', 10, 'application/zip'),
            UploadedFile::fake()->create('immagine.svg', 10, 'image/svg+xml'),
        ] as $file) {
            try {
                $service->upload($data['site'], $file, ['category' => 'altro', 'title' => 'Non valido'], $data['admin']);
                $this->fail('Il file pericoloso doveva essere rifiutato.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }
        }

        $this->expectException(ValidationException::class);
        $service->upload($data['site'], UploadedFile::fake()->create('grande.mp4', 153601, 'video/mp4'), ['category' => 'video', 'title' => 'Troppo grande'], $data['admin']);
    }

    public function test_replace_soft_delete_restore_and_force_delete_preserve_expected_files_and_audit(): void
    {
        $data = $this->data('attachments-lifecycle');
        $attachment = $this->upload($data['site'], 'foto', 'Foto', UploadedFile::fake()->image('prima.jpg'), $data['admin']);
        $oldPath = $attachment->path;
        $attachment = app(AttachmentService::class)->replace($attachment, UploadedFile::fake()->image('seconda.png'), $data['admin']);

        Storage::disk(AttachmentStorageService::DISK)->assertMissing($oldPath);
        Storage::disk(AttachmentStorageService::DISK)->assertExists($attachment->path);
        app(AttachmentService::class)->delete($attachment, $data['admin']);
        $this->assertSoftDeleted('attachments', ['id' => $attachment->id], 'tenant');
        Storage::disk(AttachmentStorageService::DISK)->assertExists($attachment->path);
        app(AttachmentService::class)->restore($attachment, $data['admin']);
        $this->assertNotSoftDeleted('attachments', ['id' => $attachment->id], 'tenant');
        app(AttachmentService::class)->delete($attachment, $data['admin']);
        app(AttachmentService::class)->forceDelete($attachment, $data['admin']);
        Storage::disk(AttachmentStorageService::DISK)->assertMissing($attachment->path);
        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id], 'tenant');
        $this->assertEqualsCanonicalizing(['force_delete', 'replace', 'restore', 'soft_delete', 'soft_delete', 'upload'], AttachmentEvent::query()->pluck('action')->all());
    }

    public function test_file_is_rolled_back_when_database_audit_fails(): void
    {
        $data = $this->data('attachments-rollback');
        Event::listen('eloquent.creating: '.AttachmentEvent::class, fn () => throw new \RuntimeException('Audit non disponibile'));

        try {
            $this->upload($data['site'], 'foto', 'Foto', UploadedFile::fake()->image('rollback.jpg'), $data['admin']);
            $this->fail('La transazione doveva fallire.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit non disponibile', $exception->getMessage());
        }

        $this->assertSame([], Storage::disk(AttachmentStorageService::DISK)->allFiles());
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_tenant_isolation_rejects_public_id_from_another_tenant(): void
    {
        $first = $this->data('attachments-tenant-a');
        $attachment = $this->upload($first['site'], 'foto', 'Foto A', UploadedFile::fake()->image('a.jpg'), $first['admin']);
        app(TenantManager::class)->forget();
        $second = $this->data('attachments-tenant-b');

        try {
            $this->upload($first['site'], 'foto', 'Cross tenant', UploadedFile::fake()->image('cross.jpg'), $second['admin']);
            $this->fail('Un modello di un altro tenant doveva essere rifiutato.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }

        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $this->actingAs($second['admin'], 'tenant_web')->get("/t/{$second['tenant']->slug}/admin/attachments/{$attachment->public_id}/download")->assertNotFound();
    }

    public function test_expiry_and_confidential_download_are_audited(): void
    {
        $data = $this->data('attachments-expiry');
        $attachment = $this->upload($data['operator'], 'idoneita_sanitaria', 'Idoneità', UploadedFile::fake()->createWithContent('idoneita.pdf', '%PDF-1.4 idoneita'), $data['admin'], ['expires_at' => today()->subDay()]);
        $this->assertTrue($attachment->isExpired());
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($data['admin'], 'tenant_web')->get("/t/{$data['tenant']->slug}/admin/attachments/{$attachment->public_id}/download")->assertOk();
        app(TenantManager::class)->initialize($data['tenant']);
        $this->assertDatabaseHas('attachment_events', ['attachment_public_id' => $attachment->public_id, 'action' => 'confidential_download'], 'tenant');
    }

    public function test_filament_edit_pages_expose_operational_fields_and_relation_managers(): void
    {
        $data = $this->data('attachments-filament');
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $this->actingAs($data['admin'], 'tenant_web')
            ->get("/t/{$data['tenant']->slug}/admin/sites/{$data['site']->id}/edit")
            ->assertOk()
            ->assertSee('Informazioni operative')
            ->assertSee('Allegati');
        $this->get("/t/{$data['tenant']->slug}/admin/operators/{$data['operator']->id}/edit")
            ->assertOk()
            ->assertSee('Documenti');
        $this->get('/admin/attachments/example/download')->assertNotFound();
    }

    private function data(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'attachments-');
        $this->databases[] = $database;
        $tenant = Tenant::query()->create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::query()->create(['company_name' => 'Cliente']);
        $site = Site::query()->create(['client_id' => $client->id, 'name' => 'Cantiere', 'address' => 'Via Test', 'active' => true]);
        $admin = TenantUser::query()->create(['name' => 'Admin', 'email' => "admin-{$slug}@test.local", 'password' => 'password', 'is_admin' => true, 'active' => true]);
        $operatorUser = TenantUser::query()->create(['name' => 'Mario', 'email' => "mario-{$slug}@test.local", 'password' => 'password', 'active' => true]);
        $operator = Operator::query()->create(['tenant_user_id' => $operatorUser->id, 'name' => 'Mario', 'active' => true]);

        return ['tenant' => $tenant, 'client' => $client, 'site' => $site, 'admin' => $admin, 'operator_user' => $operatorUser, 'operator' => $operator];
    }

    private function upload(Site|Operator $attachable, string $category, string $title, UploadedFile $file, TenantUser $actor, array $metadata = []): Attachment
    {
        return app(AttachmentService::class)->upload($attachable, $file, ['category' => $category, 'title' => $title, ...$metadata], $actor);
    }

    private function intervention(Site $site, Operator $operator): Intervention
    {
        $intervention = Intervention::query()->create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => 'Intervento', 'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2), 'status' => 'scheduled']);
        $intervention->teamOperators()->attach($operator->id, ['role' => 'leader', 'is_leader' => true, 'assigned_at' => now()]);

        return $intervention;
    }
}
