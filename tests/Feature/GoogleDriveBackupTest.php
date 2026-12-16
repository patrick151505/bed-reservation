<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Backup;
use App\Services\GoogleDrive;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleDriveBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Setting::flushCache();
        config(['backup.google.client_id' => 'client-123', 'backup.google.client_secret' => 'secret-456', 'backup.google.keep' => 2]);
        $this->app->instance(Backup::class, new class extends Backup {
            public function dumpDatabase(string $path): void
            {
                file_put_contents($path, '-- fake dump');
            }
        });
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
    }

    public function test_connect_flow_checks_state_and_stores_the_refresh_token_encrypted(): void
    {
        $this->fakeGoogle();

        $redirect = $this->actingAs($this->admin)->get('/backups/google/connect');
        $location = $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(GoogleDrive::SCOPE, $query['scope']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame(route('backups.google.callback'), $query['redirect_uri']);

        // Wrong state is refused (protects against someone else's link).
        $this->get('/backups/google/callback?code=abc&state=wrong')->assertRedirect('/backups')->assertSessionHas('error');
        $this->assertFalse(app(GoogleDrive::class)->isConnected());

        $this->get('/backups/google/connect');
        $state = session('google_drive_state');
        $this->get('/backups/google/callback?code=abc&state='.$state)->assertRedirect('/backups')->assertSessionHas('success');

        $drive = app(GoogleDrive::class);
        $this->assertTrue($drive->isConnected());
        $saved = Setting::find('backup.google')->value;
        $this->assertSame('boss@gmail.com', $saved['email']);
        $this->assertSame('folder-1', $saved['folder_id']);
        $this->assertNotSame('refresh-xyz', $saved['refresh_token']);
        $this->assertSame('refresh-xyz', Crypt::decryptString($saved['refresh_token']));

        $this->get('/backups')->assertOk()->assertSee('Connected to boss@gmail.com')->assertDontSee('refresh-xyz');
    }

    public function test_each_backup_is_uploaded_to_drive_and_old_drive_copies_are_pruned(): void
    {
        $this->fakeGoogle(driveFiles: 3);
        $this->connect();

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertTrue(Backup::last()['drive']['ok']);
        $this->assertSame('file-9', Backup::last()['drive']['id']);
        $this->assertSame(1, Backup::last()['drive']['pruned']); // 3 in Drive, keep 2
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable')
            && $r['parents'] === ['folder-1'] && str_starts_with($r['name'], 'ikf-backup-'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'https://upload.example/session' && $r->body() !== '');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/files/old-3'));
        $this->assertNull(Backup::warning());
    }

    public function test_drive_failure_keeps_the_local_backup_and_warns_admins(): void
    {
        $this->fakeGoogle(uploadFails: true);
        $this->connect();

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertCount(1, app(Backup::class)->list());
        $this->assertTrue(Backup::last()['ok']);
        $this->assertFalse(Backup::last()['drive']['ok']);
        $this->actingAs($this->admin)->get('/dashboard')->assertSee('copying it to Google Drive failed');
    }

    public function test_upload_existing_backup_and_disconnect(): void
    {
        $this->fakeGoogle();
        app(Backup::class)->run();
        $name = app(Backup::class)->list()->first()['name'];

        $this->actingAs($this->admin)->post(route('backups.drive', $name))->assertSessionHas('error'); // not connected yet
        $this->connect();
        $this->post(route('backups.drive', $name))->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'https://upload.example/session');

        $this->post('/backups/google/disconnect')->assertSessionHas('success');
        $this->assertFalse(app(GoogleDrive::class)->isConnected());
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://oauth2.googleapis.com/revoke'));
    }

    public function test_not_configured_and_non_admins(): void
    {
        config(['backup.google.client_id' => '']);
        $this->actingAs($this->admin)->get('/backups')->assertOk()->assertSee('How to set up Google Drive')->assertSee(route('backups.google.callback'));
        $this->get('/backups/google/connect')->assertSessionHas('error');

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'staff'])->save();
        $this->actingAs($staff)->get('/backups/google/connect')->assertForbidden();
        $this->get('/backups/google/callback?code=x&state=y')->assertForbidden();
        $this->post('/backups/google/disconnect')->assertForbidden();
    }

    private function connect(): void
    {
        $this->actingAs($this->admin)->get('/backups/google/connect');
        $this->get('/backups/google/callback?code=abc&state='.session('google_drive_state'))->assertSessionHas('success');
    }

    private function fakeGoogle(int $driveFiles = 1, bool $uploadFails = false): void
    {
        $files = collect(range(1, $driveFiles))->map(fn ($i) => ['id' => $i === 1 ? 'file-9' : "old-{$i}", 'name' => "ikf-backup-{$i}.zip"])->all();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-xyz', 'expires_in' => 3600, 'scope' => GoogleDrive::SCOPE]),
            'oauth2.googleapis.com/revoke*' => Http::response([]),
            'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'boss@gmail.com', 'displayName' => 'Boss']]),
            'www.googleapis.com/drive/v3/files/folder-1*' => Http::response(['id' => 'folder-1', 'trashed' => false]),
            'www.googleapis.com/drive/v3/files/old-*' => Http::response(null, 204),
            'www.googleapis.com/drive/v3/files?fields=id' => Http::response(['id' => 'folder-1']),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => $files]),
            'www.googleapis.com/upload/drive/v3/files*' => $uploadFails
                ? Http::response(['error' => ['message' => 'Storage quota exceeded']], 403)
                : Http::response('', 200, ['Location' => 'https://upload.example/session']),
            'upload.example/*' => Http::response(['id' => 'file-9']),
        ]);
    }
}
