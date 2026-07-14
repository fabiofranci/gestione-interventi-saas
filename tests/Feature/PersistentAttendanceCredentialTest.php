<?php

namespace Tests\Feature;

use App\Models\AttendanceCredentialEvent;
use App\Models\Client;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PersistentAttendanceCredentialTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->forget();
        foreach ($this->databases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }
        parent::tearDown();
    }

    public function test_qr_is_encrypted_hashed_and_persistent_without_session(): void
    {
        [$tenant, $site, $admin] = $this->tenantData('persistent-qr');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point, 'qr_token' => $token, 'qr_payload' => $payload] = $service->createForSite($site);
        $rawEncrypted = DB::connection('tenant')->table('attendance_points')->where('id', $point->id)->value('qr_token_encrypted');

        $this->assertNotSame($token, $rawEncrypted);
        $this->assertStringNotContainsString($token, $rawEncrypted);
        $this->assertSame($token, Crypt::decryptString($rawEncrypted));
        $this->assertSame(hash('sha256', $token), $point->refresh()->qr_token_hash);
        $this->assertSame($payload, $service->qrPayload($point));
        $this->assertNotNull($point->qr_generated_at);

        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $url = "/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label";
        $response = $this->actingAs($admin, 'tenant_web')->withSession([])->get($url)->assertOk();
        $this->assertArrayNotHasKey("attendance_plain_qr.{$point->id}", session()->all());
        $response->assertSee('Gestione Interventi');
    }

    public function test_label_can_be_reprinted_after_logout_login_and_from_a_new_session_without_regeneration(): void
    {
        [$tenant, $site, $admin] = $this->tenantData('persistent-reprint');
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        $point->refresh();
        $url = "/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label";
        $hash = $point->qr_token_hash;
        $generatedAt = $point->qr_generated_at;
        $events = AttendanceCredentialEvent::query()->where('attendance_point_id', $point->id)->count();

        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')->get($url)->assertOk();
        $this->flushSession();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')->withSession([])->get($url)->assertOk();

        app(TenantManager::class)->initialize($tenant);
        $point->refresh();
        $this->assertSame($hash, $point->qr_token_hash);
        $this->assertTrue($generatedAt->equalTo($point->qr_generated_at));
        $this->assertSame($events, AttendanceCredentialEvent::query()->where('attendance_point_id', $point->id)->count());
    }

    public function test_regeneration_invalidates_previous_qr_and_records_token_free_audit(): void
    {
        [, $site] = $this->tenantData('persistent-regeneration');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point, 'qr_token' => $old] = $service->createForSite($site);
        $new = $service->regenerateQr($point);

        $this->assertNotSame($old, $new);
        $this->assertNull($service->resolveQrToken($old));
        $this->assertTrue($service->resolveQrToken($new)->is($point));
        $this->assertNull($point->refresh()->qr_revoked_at);
        $event = AttendanceCredentialEvent::query()->where('attendance_point_id', $point->id)->where('credential_type', 'qr')->latest('id')->firstOrFail();
        $this->assertSame('regenerated', $event->action);
        $this->assertNull($event->metadata);
        $this->assertStringNotContainsString($old, $event->toJson());
        $this->assertStringNotContainsString($new, $event->toJson());
    }

    public function test_nfc_is_persistent_encrypted_and_reusable_until_revoked(): void
    {
        [, $site] = $this->tenantData('persistent-nfc');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point, 'nfc_token' => $token, 'nfc_payload' => $payload] = $service->createForSite($site);
        $rawEncrypted = DB::connection('tenant')->table('attendance_points')->where('id', $point->id)->value('nfc_token_encrypted');

        $this->assertSame($payload, $service->nfcPayload($point->refresh()));
        $this->assertSame(hash('sha256', $token), $point->nfc_token_hash);
        $this->assertNotSame($token, $rawEncrypted);
        $service->revokeNfc($point);
        $this->assertNull($service->resolveNfcToken($token));
        $this->assertSame($payload, $service->nfcPayload($point->refresh()));
        $this->assertNotNull($point->nfc_revoked_at);
    }

    public function test_legacy_hash_only_point_requires_explicit_regeneration(): void
    {
        [$tenant, $site, $admin] = $this->tenantData('persistent-legacy');
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        DB::connection('tenant')->table('attendance_points')->where('id', $point->id)->update(['qr_token_encrypted' => null, 'qr_generated_at' => null]);
        $point->refresh();

        $this->assertSame('regenerate', $point->credentialStatus('qr'));
        $this->assertNull(app(AttendancePointTokenService::class)->qrPayload($point));
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')
            ->get("/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label")
            ->assertStatus(409)
            ->assertSee('Credenziale QR da rigenerare')
            ->assertSee('non può essere ricostruito');
    }

    public function test_inactive_point_rejects_but_preserves_credentials_for_reactivation(): void
    {
        [, $site] = $this->tenantData('persistent-inactive');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point, 'qr_token' => $token, 'qr_payload' => $payload] = $service->createForSite($site);
        $point->update(['active' => false]);

        $this->assertNull($service->resolveQrToken($token));
        $this->assertSame('inactive', $point->refresh()->credentialStatus('qr'));
        $this->assertSame($payload, $service->qrPayload($point));
        $point->update(['active' => true, 'revoked_at' => null]);
        $this->assertTrue($service->resolveQrToken($token)->is($point));
    }

    public function test_credentials_are_isolated_by_tenant(): void
    {
        [$firstTenant, $firstSite] = $this->tenantData('persistent-first');
        ['qr_token' => $firstToken] = app(AttendancePointTokenService::class)->createForSite($firstSite);
        app(TenantManager::class)->forget();
        [$secondTenant] = $this->tenantData('persistent-second');

        $this->assertNull(app(AttendancePointTokenService::class)->resolveQrToken($firstToken));
        app(TenantManager::class)->forget();
        app(TenantManager::class)->initialize($firstTenant);
        $this->assertNotNull(app(AttendancePointTokenService::class)->resolveQrToken($firstToken));
        $this->assertNotSame($firstTenant->database_name, $secondTenant->database_name);
    }

    public function test_tokens_are_hidden_from_model_json_and_never_logged_by_generation(): void
    {
        [, $site] = $this->tenantData('persistent-security');
        Log::spy();
        ['point' => $point, 'qr_token' => $qr, 'nfc_token' => $nfc] = app(AttendancePointTokenService::class)->createForSite($site);
        $json = $point->fresh()->toJson();

        $this->assertStringNotContainsString($qr, $json);
        $this->assertStringNotContainsString($nfc, $json);
        $this->assertStringNotContainsString('token_encrypted', $json);
        $this->assertStringNotContainsString('token_hash', $json);
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    private function tenantData(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'persistent-credential-');
        $this->databases[] = $database;
        $tenant = Tenant::query()->create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::query()->create(['company_name' => 'Cliente']);
        $site = Site::query()->create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'active' => true]);
        $admin = TenantUser::query()->create(['name' => 'Amministratore', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'is_admin' => true, 'active' => true]);

        return [$tenant, $site, $admin];
    }
}
