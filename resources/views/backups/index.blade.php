@php
    $tz = config('backup.timezone');
    $lastAt = $last ? \Illuminate\Support\Carbon::parse($last['at'])->timezone($tz) : null;
    $human = fn ($bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : number_format(max(1, $bytes / 1024)).' KB';
@endphp
<x-layouts.app title="Backups" breadcrumb="Backups">
    <x-page-header title="Backups" subtitle="The database and uploaded files, saved automatically every week">
        <x-slot:actions>
            <form method="POST" action="{{ route('backups.store') }}" data-backup-now>
                @csrf
                <button type="submit" class="btn-primary"><x-icon name="download" class="size-4" /> <span>Back up now</span></button>
            </form>
        </x-slot:actions>
    </x-page-header>

    @if ($warning)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-coral/20 bg-coral/10 px-5 py-4 text-sm text-coral">
            <x-icon name="warning" class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-semibold">{{ $warning }}</p>
                @if ($last && ! $last['ok'])
                    <p class="mt-1 text-xs opacity-90">{{ $last['error'] }}</p>
                @endif
            </div>
        </div>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat label="Last backup" :value="$lastAt ? $lastAt->format('M j, g:i A') : 'Never'"
                :hint="$lastAt ? $lastAt->diffForHumans().' · '.(($last['ok'] ?? false) ? 'OK' : 'FAILED') : 'Press Back up now'"
                :tone="$last && ! ($last['ok'] ?? false) ? 'text-coral' : 'text-ink'" />
        <x-stat label="Next automatic" :value="$next->format('D M j, g:i A')" :hint="'Every '.$next->format('l').' '.$next->format('g:i A').' (PH time)'" />
        <x-stat label="Saved backups" :value="number_format($backups->total())" :hint="'Newest '.$keep.' are kept'" />
        <x-stat label="Last size" :value="($last['ok'] ?? false) ? $human($last['size']) : '—'"
                :hint="($last['ok'] ?? false) ? number_format($last['files']).' uploaded files · '.$last['seconds'].'s' : ''" />
    </div>

    {{-- Google Drive copy --}}
    @php
        $gd = $drive->connection();
        $lastDrive = $last['drive'] ?? null;
    @endphp
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <span @class(['grid size-11 shrink-0 place-items-center rounded-2xl',
                              'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300' => $drive->isConnected(),
                              'bg-panel text-muted' => ! $drive->isConnected()])>
                    <x-icon name="download" class="size-5 rotate-180" />
                </span>
                <div>
                    <h2 class="font-semibold">Google Drive copy</h2>
                    @if ($drive->isConnected())
                        <p class="text-sm text-muted">
                            Connected{{ ($gd['email'] ?? null) ? ' to '.$gd['email'] : '' }} · every backup is also uploaded to the
                            <b class="text-ink">{{ config('backup.google.folder_name') }}</b> folder · newest {{ config('backup.google.keep') }} kept there.
                        </p>
                        @if ($lastDrive)
                            <p @class(['mt-1 text-xs', 'text-emerald-600 dark:text-emerald-300' => $lastDrive['ok'], 'text-coral' => ! $lastDrive['ok']])>
                                Last backup: {{ $lastDrive['ok'] ? 'uploaded to Google Drive ✓' : 'upload failed: '.$lastDrive['error'] }}
                            </p>
                        @endif
                    @elseif ($drive->isConfigured())
                        <p class="text-sm text-muted">Ready to connect. Press <b class="text-ink">Connect Google Drive</b> and sign in with the Google account that should keep the backups.</p>
                    @else
                        <p class="text-sm text-muted">Not set up. Backups are only on this PC. Follow the steps below once, then press Connect.</p>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($drive->isConnected())
                    @if ($drive->folderUrl())
                        <a href="{{ $drive->folderUrl() }}" target="_blank" rel="noopener noreferrer" class="btn-secondary !px-4 !py-2 text-xs">Open folder</a>
                    @endif
                    <form method="POST" action="{{ route('backups.google.disconnect') }}" onsubmit="return confirm('Disconnect Google Drive? New backups will only be saved on this PC.')">
                        @csrf
                        <button type="submit" class="btn-danger !px-4 !py-2 text-xs">Disconnect</button>
                    </form>
                @elseif ($drive->isConfigured())
                    <a href="{{ route('backups.google.connect') }}" class="btn-primary">Connect Google Drive</a>
                @endif
            </div>
        </div>

        @unless ($drive->isConnected())
            <details class="mt-5 rounded-xl bg-panel px-4 py-3 text-sm" @if (! $drive->isConfigured()) open @endif>
                <summary class="cursor-pointer font-medium">How to set up Google Drive (one time, about 10 minutes)</summary>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-muted">
                    <li>Open <b class="text-ink">console.cloud.google.com</b> with the Google account that will keep the backups, and create a project (e.g. "IKF Backups").</li>
                    <li><b class="text-ink">APIs &amp; Services → Library</b>: search <b class="text-ink">Google Drive API</b> and press Enable.</li>
                    <li><b class="text-ink">OAuth consent screen</b>: choose External, app name "IKF Backups", your email. Then press <b class="text-ink">Publish app</b> (In production). In "Testing" mode Google stops the connection after 7 days.</li>
                    <li><b class="text-ink">Credentials → Create credentials → OAuth client ID</b>, type <b class="text-ink">Web application</b>. Under Authorized redirect URIs add exactly:
                        <span class="mt-1 flex flex-col gap-2 sm:flex-row">
                            <input id="google-redirect" type="text" readonly value="{{ $drive->redirectUri() }}" class="input min-w-0 flex-1 font-mono !py-2 !text-xs" onclick="this.select()">
                            <button type="button" data-copy="#google-redirect" class="btn-secondary shrink-0 !px-3 !py-2 text-xs"><span data-copy-label>Copy</span></button>
                        </span>
                    </li>
                    <li>Copy the <b class="text-ink">Client ID</b> and <b class="text-ink">Client secret</b> into the <code>.env</code> file as <code>GOOGLE_DRIVE_CLIENT_ID=…</code> and <code>GOOGLE_DRIVE_CLIENT_SECRET=…</code>, then run <code>php artisan config:clear</code> (or ask your developer).</li>
                    <li>Reload this page and press <b class="text-ink">Connect Google Drive</b>. Google warns that the app is unverified: choose Advanced → Go to IKF Backups. Allow the Drive permission.</li>
                </ol>
                <p class="mt-3 text-xs text-muted">The system can only see the files it uploads itself, nothing else in that Google Drive. Open this page from the same address as the redirect URI above (Google allows plain http only for this PC: 127.0.0.1 / localhost; a server needs https).</p>
            </details>
        @endunless
    </div>

    <div class="grid items-start gap-6 2xl:grid-cols-[1fr_22rem]">
        <div class="card">
            <h2 class="mb-4 font-semibold">Saved backups</h2>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>File</th>
                            <th>Made</th>
                            <th class="text-right">Size</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($backups as $b)
                            <tr>
                                <td class="font-mono text-xs">{{ $b['name'] }}</td>
                                <td class="whitespace-nowrap">
                                    {{ $b['date']->timezone($tz)->format('M j, Y g:i A') }}
                                    <span class="block text-xs text-muted">{{ $b['date']->diffForHumans() }}</span>
                                </td>
                                <td class="text-right tabular-nums">{{ $human($b['size']) }}</td>
                                <td>
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('backups.download', $b['name']) }}"
                                           class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                            <x-icon name="download" class="size-4" /> Download
                                        </a>
                                        @if ($drive->isConnected())
                                            <form method="POST" action="{{ route('backups.drive', $b['name']) }}">
                                                @csrf
                                                <button type="submit" title="Copy to Google Drive" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted transition hover:bg-panel hover:text-ink">
                                                    <x-icon name="download" class="size-4 rotate-180" /> Drive
                                                </button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('backups.destroy', $b['name']) }}"
                                              onsubmit="return confirm('Delete this backup? This cannot be undone.')">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Delete" class="grid size-8 place-items-center rounded-lg text-muted transition hover:bg-coral/10 hover:text-coral">
                                                <x-icon name="trash" class="size-4" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-12 text-center text-muted">No backups yet. Press <b>Back up now</b> to make the first one.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$backups" label="backups" />
        </div>

        <aside class="card space-y-4 text-sm">
            <h2 class="font-semibold">Good to know</h2>
            <p class="text-muted"><b class="text-ink">What's inside:</b> the whole database (bookings, clients, payments, users) and uploaded files (P.O./S.O. documents, photos), in one .zip.</p>
            <p class="text-muted"><b class="text-ink">Keep a copy elsewhere:</b> backups are saved on this server. Connect Google Drive above so each one is also copied there, in case this PC breaks.</p>
            <p class="text-muted"><b class="text-ink">Private:</b> a backup contains client details and password hashes. Only admins can download it, and every download is logged.</p>
            <p class="text-muted"><b class="text-ink">Restoring:</b> done by your developer from a downloaded backup (instructions are in README.txt inside the zip), so live data is never overwritten by accident.</p>
        </aside>
    </div>
</x-layouts.app>
