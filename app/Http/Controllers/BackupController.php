<?php

namespace App\Http\Controllers;

use App\Services\Backup;
use App\Services\GoogleDrive;
use Illuminate\Support\Str;
use App\Support\Pagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admins: list, make, download and delete backups. Restoring is done by hand (see README in each zip). */
class BackupController extends Controller
{
    public function __construct(private Backup $backup, private GoogleDrive $drive) {}

    public function index(): View
    {
        $backups = Pagination::collection($this->backup->list(), Pagination::perPage(10));

        return view('backups.index', [
            'backups' => $backups,
            'last' => Backup::last(),
            'next' => Backup::nextRun(),
            'warning' => Backup::warning(),
            'keep' => (int) config('backup.keep'),
            'drive' => $this->drive,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // One backup at a time, even if the button is pressed twice or the weekly one is running.
        $lock = Cache::lock('backup-running', 1800);
        if (! $lock->get()) {
            return back()->with('error', 'A backup is already running. Try again in a minute.');
        }
        try {
            @set_time_limit(1800);
            $name = $this->backup->run('manual by user #'.$request->user()->id);
        } catch (\Throwable $e) {
            return back()->with('error', 'Backup failed: '.mb_substr($e->getMessage(), 0, 200));
        } finally {
            $lock->release();
        }

        return back()->with('success', "Backup saved: {$name}");
    }

    public function download(Request $request, string $name): StreamedResponse
    {
        abort_unless($this->backup->exists($name), 404);
        Log::channel('security')->info('Backup downloaded', ['file' => $name, 'by' => $request->user()->id, 'ip' => $request->ip()]);

        return $this->backup->disk()->download($this->backup->path($name), $name);
    }

    public function destroy(Request $request, string $name): RedirectResponse
    {
        abort_unless($this->backup->exists($name), 404);
        $this->backup->disk()->delete($this->backup->path($name));
        Log::channel('security')->warning('Backup deleted', ['file' => $name, 'by' => $request->user()->id, 'ip' => $request->ip()]);

        return back()->with('success', "Deleted {$name}.");
    }

    // ---- Google Drive ----

    public function googleConnect(Request $request): RedirectResponse
    {
        if (! $this->drive->isConfigured()) {
            return back()->with('error', 'Add the Google Client ID and secret to the .env file first (see the steps on this page).');
        }
        $state = Str::random(40);
        $request->session()->put('google_drive_state', $state);

        return redirect()->away($this->drive->authUrl($state));
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('google_drive_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('backups.index')->with('error', 'Google Drive connection expired or was not started here. Press Connect again.');
        }
        if ($request->filled('error')) {
            return redirect()->route('backups.index')->with('error', 'Google Drive was not connected ('.Str::limit((string) $request->query('error'), 60).').');
        }

        try {
            $connection = $this->drive->connect((string) $request->query('code'));
        } catch (\Throwable $e) {
            Log::channel('security')->warning('Google Drive connect failed', ['by' => $request->user()->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return redirect()->route('backups.index')->with('error', mb_substr($e->getMessage(), 0, 250));
        }

        Log::channel('security')->info('Google Drive connected', ['by' => $request->user()->id, 'account' => $connection['email'] ?? null, 'ip' => $request->ip()]);

        return redirect()->route('backups.index')->with('success', 'Google Drive connected'.(($connection['email'] ?? null) ? ' ('.$connection['email'].')' : '').'. Every backup will now also be copied there.');
    }

    public function googleDisconnect(Request $request): RedirectResponse
    {
        $this->drive->disconnect();
        Log::channel('security')->warning('Google Drive disconnected', ['by' => $request->user()->id, 'ip' => $request->ip()]);

        return back()->with('success', 'Google Drive disconnected. Backups already in Google Drive stay there.');
    }

    public function uploadToDrive(Request $request, string $name): RedirectResponse
    {
        abort_unless($this->backup->exists($name), 404);
        if (! $this->drive->isConnected()) {
            return back()->with('error', 'Connect Google Drive first.');
        }
        try {
            @set_time_limit(1800);
            $this->backup->uploadExisting($name);
        } catch (\Throwable $e) {
            return back()->with('error', 'Upload to Google Drive failed: '.mb_substr($e->getMessage(), 0, 200));
        }
        Log::channel('security')->info('Backup copied to Google Drive', ['file' => $name, 'by' => $request->user()->id]);

        return back()->with('success', "{$name} copied to Google Drive.");
    }
}
