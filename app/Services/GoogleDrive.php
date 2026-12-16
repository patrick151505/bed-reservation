<?php

namespace App\Services;

use App\Models\Setting;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Copies backups to the admin's Google Drive with OAuth ("Connect Google Drive" once).
 * Scope drive.file: the app can only see and change files it created itself, nothing else in the Drive.
 * The refresh token is stored encrypted (APP_KEY) in the settings table.
 */
class GoogleDrive
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    /** Client ID and secret are set in .env. */
    public function isConfigured(): bool
    {
        return filled(config('backup.google.client_id')) && filled(config('backup.google.client_secret'));
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && filled($this->connection()['refresh_token'] ?? null);
    }

    /** Saved connection: account email, folder id, connected at (refresh token stays encrypted). */
    public function connection(): array
    {
        return Setting::get('backup.google', []) ?: [];
    }

    public function redirectUri(): string
    {
        return route('backups.google.callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('backup.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',            // always return a refresh token
            'include_granted_scopes' => 'false',
            'state' => $state,
        ]);
    }

    /** Finish "Connect": swap the one-time code for tokens and remember the account. */
    public function connect(string $code): array
    {
        $token = $this->tokenRequest([
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
        ]);
        if (empty($token['refresh_token'])) {
            throw new RuntimeException('Google did not return a refresh token. Remove the app at myaccount.google.com/permissions and connect again.');
        }
        if (! str_contains(' '.($token['scope'] ?? self::SCOPE).' ', ' '.self::SCOPE.' ')) {
            throw new RuntimeException('Google Drive access was not allowed. Connect again and tick the Google Drive permission.');
        }

        Cache::put($this->tokenCacheKey(), Crypt::encryptString($token['access_token']), now()->addSeconds(max(60, (int) ($token['expires_in'] ?? 3600) - 120)));
        $this->save(['refresh_token' => Crypt::encryptString($token['refresh_token']), 'connected_at' => now()->toIso8601String(), 'folder_id' => null]);

        $user = rescue(fn () => $this->api()->get(self::API.'/about', ['fields' => 'user(emailAddress,displayName)'])->throw()->json('user'), [], false);
        $this->save(['email' => $user['emailAddress'] ?? null, 'name' => $user['displayName'] ?? null]);
        $this->folderId(); // create the folder now, so problems show up while connecting

        return $this->connection();
    }

    public function disconnect(): void
    {
        $refresh = $this->refreshToken();
        if ($refresh) {
            rescue(fn () => Http::asForm()->timeout(15)->post(self::REVOKE_URL, ['token' => $refresh]), null, false);
        }
        Cache::forget($this->tokenCacheKey());
        Setting::put('backup.google', []);
    }

    /** Upload a local file into the backup folder. Returns the Drive file id. */
    public function upload(string $localPath, string $name): string
    {
        $size = filesize($localPath);
        $start = $this->api()
            ->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $size])
            ->post(self::UPLOAD.'?uploadType=resumable&fields=id', [
                'name' => $name,
                'parents' => [$this->folderId()],
                'mimeType' => 'application/zip',
                'description' => 'IKF Bed Reservation System backup',
            ])->throw();
        $session = $start->header('Location');
        if (! $session) {
            throw new RuntimeException('Google Drive did not start the upload.');
        }

        $stream = Utils::streamFor(fopen($localPath, 'rb'));
        $done = Http::withToken($this->accessToken())->timeout(3600)
            ->withBody($stream, 'application/zip')
            ->put($session)->throw();

        return (string) $done->json('id');
    }

    /** Keep the newest N backups in the Drive folder; returns how many were deleted. */
    public function prune(int $keep): int
    {
        $files = $this->api()->get(self::API.'/files', [
            'q' => sprintf("'%s' in parents and trashed = false and name contains 'ikf-backup-'", $this->folderId()),
            'orderBy' => 'createdTime desc',
            'fields' => 'files(id,name,createdTime)',
            'pageSize' => 200,
        ])->throw()->json('files', []);

        $old = array_slice($files, max(1, $keep));
        foreach ($old as $file) {
            $this->api()->delete(self::API.'/files/'.$file['id'])->throw();
        }

        return count($old);
    }

    public function folderUrl(): ?string
    {
        $id = $this->connection()['folder_id'] ?? null;

        return $id ? 'https://drive.google.com/drive/folders/'.$id : null;
    }

    /** The backup folder in Drive, created when missing (or when someone deleted it). */
    public function folderId(): string
    {
        $id = $this->connection()['folder_id'] ?? null;
        if ($id) {
            $folder = $this->api()->get(self::API.'/files/'.$id, ['fields' => 'id,trashed']);
            if ($folder->successful() && ! $folder->json('trashed')) {
                return $id;
            }
        }

        $id = (string) $this->api()->post(self::API.'/files?fields=id', [
            'name' => config('backup.google.folder_name', 'IKF Backups'),
            'mimeType' => 'application/vnd.google-apps.folder',
        ])->throw()->json('id');
        $this->save(['folder_id' => $id]);

        return $id;
    }

    private function api(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(60);
    }

    private function accessToken(): string
    {
        // Short-lived access token, cached encrypted for ~50 minutes.
        $cached = Cache::remember($this->tokenCacheKey(), 3000, function () {
            $refresh = $this->refreshToken() ?? throw new RuntimeException('Google Drive is not connected.');
            $token = $this->tokenRequest(['refresh_token' => $refresh, 'grant_type' => 'refresh_token']);

            return Crypt::encryptString($token['access_token']);
        });

        return Crypt::decryptString($cached);
    }

    private function tokenRequest(array $params): array
    {
        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_URL, $params + [
            'client_id' => config('backup.google.client_id'),
            'client_secret' => config('backup.google.client_secret'),
        ]);
        if ($response->failed() || ! $response->json('access_token')) {
            $error = $response->json('error_description') ?? $response->json('error') ?? 'HTTP '.$response->status();
            if ($response->json('error') === 'invalid_grant') {
                $error = 'Google access was removed or expired. Connect Google Drive again.';
            }
            throw new RuntimeException('Google sign-in failed: '.$error);
        }

        return $response->json();
    }

    private function refreshToken(): ?string
    {
        $encrypted = $this->connection()['refresh_token'] ?? null;

        return $encrypted ? rescue(fn () => Crypt::decryptString($encrypted), null, false) : null;
    }

    private function save(array $values): void
    {
        Setting::put('backup.google', array_merge($this->connection(), $values));
    }

    private function tokenCacheKey(): string
    {
        return 'google-drive-token|'.md5((string) config('backup.google.client_id'));
    }
}
