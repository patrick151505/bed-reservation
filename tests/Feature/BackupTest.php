<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Backup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        \App\Models\Setting::flushCache();
        $this->fakeDump();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
    }

    public function test_backup_command_zips_the_database_and_uploaded_files_and_keeps_the_newest(): void
    {
        Storage::disk('local')->put('quotations/5/po.pdf', 'PDF');
        Storage::disk('local')->put('avatars/1.png', 'PNG');
        Storage::disk('local')->put('other/secret.txt', 'not included');
        config(['backup.keep' => 2]);

        $this->artisan('backup:run')->assertSuccessful();
        $name = app(Backup::class)->list()->first()['name'];
        $this->assertMatchesRegularExpression(Backup::NAME_PATTERN, $name);

        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path('backups/'.$name));
        $this->assertSame('-- fake dump', $zip->getFromName('database.sql'));
        $this->assertSame('PDF', $zip->getFromName('files/quotations/5/po.pdf'));
        $this->assertSame('PNG', $zip->getFromName('files/avatars/1.png'));
        $this->assertFalse($zip->getFromName('files/other/secret.txt'));
        $this->assertNotFalse($zip->getFromName('README.txt'));
        $zip->close();

        $this->assertTrue(Backup::last()['ok']);
        $this->assertSame(2, Backup::last()['files']);
        $this->assertNull(Backup::warning());

        // Only the newest 2 are kept.
        foreach ([1, 2] as $i) {
            $this->travel(1)->minutes();
            $this->artisan('backup:run')->assertSuccessful();
        }
        $this->assertCount(2, app(Backup::class)->list());
        $this->assertFalse(Storage::disk('local')->exists('backups/'.$name));
    }

    public function test_failed_backup_is_recorded_and_admins_are_warned(): void
    {
        $this->app->instance(Backup::class, new class extends Backup {
            public function dumpDatabase(string $path): void
            {
                throw new RuntimeException('mysqldump failed: access denied');
            }
        });

        $this->artisan('backup:run')->assertFailed();
        $this->assertFalse(Backup::last()['ok']);
        $this->assertCount(0, app(Backup::class)->list());

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('The last backup failed');
        $this->get('/backups')->assertOk()->assertSee('access denied');

        // Staff do not see the warning.
        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'staff'])->save();
        $this->actingAs($staff)->get('/dashboard')->assertOk()->assertDontSee('The last backup failed');
    }

    public function test_no_backup_yet_and_old_backup_warnings(): void
    {
        $this->assertSame('No backup has been made yet.', Backup::warning());
        app(Backup::class)->run();
        $this->travel(9)->days();
        $this->assertStringContainsString('Check that the scheduler is running', Backup::warning());
    }

    public function test_admin_can_back_up_now_download_and_delete(): void
    {
        $this->actingAs($this->admin)->get('/backups')->assertOk()->assertSee('No backups yet');

        $this->post('/backups')->assertRedirect()->assertSessionHas('success');
        $name = app(Backup::class)->list()->first()['name'];
        $this->get('/backups')->assertOk()->assertSee($name);

        $download = $this->get(route('backups.download', $name));
        $download->assertOk();
        $this->assertStringContainsString($name, $download->headers->get('content-disposition'));

        $this->delete(route('backups.destroy', $name))->assertRedirect();
        $this->assertCount(0, app(Backup::class)->list());
        $this->get(route('backups.download', $name))->assertNotFound();

        // Only backup files can be reached; anything else is not a route at all.
        $this->get('/backups/..%2F.env')->assertNotFound();
        $this->get('/backups/ikf-backup-1.zip')->assertNotFound();
    }

    public function test_only_admins_can_reach_backups(): void
    {
        app(Backup::class)->run();
        $name = app(Backup::class)->list()->first()['name'];

        foreach (['staff', 'warehouse'] as $role) {
            $user = User::factory()->create();
            $user->forceFill(['role' => $role])->save();
            $this->actingAs($user)->get('/backups')->assertForbidden();
            $this->post('/backups')->assertForbidden();
            $this->get(route('backups.download', $name))->assertForbidden();
            $this->delete(route('backups.destroy', $name))->assertForbidden();
        }
        $this->assertCount(1, app(Backup::class)->list());
    }

    public function test_weekly_schedule_is_friday_2am_philippine_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'backup:run'));
        $this->assertNotNull($event);
        $this->assertSame('0 2 * * 5', $event->expression);
        $this->assertSame('Asia/Manila', $event->timezone);

        $next = Backup::nextRun();
        $this->assertSame(5, $next->dayOfWeek);
        $this->assertSame('02:00', $next->format('H:i'));
    }

    private function fakeDump(): void
    {
        $this->app->instance(Backup::class, new class extends Backup {
            public function dumpDatabase(string $path): void
            {
                file_put_contents($path, '-- fake dump');
            }
        });
    }
}
