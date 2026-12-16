<?php

namespace App\Http\Controllers;

use App\Models\LoginLog;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Sign-in history for admins: who signed in, failed attempts, lockouts, from which address and device. */
class LoginLogController extends Controller
{
    public function index(Request $request): View|Response
    {
        $event = array_key_exists($request->input('event'), LoginLog::EVENTS) ? $request->input('event') : null;
        $problems = $request->input('event') === 'problems';
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $userId = $request->integer('user') ?: null;
        $from = $this->date($request->input('from'));
        $to = $this->date($request->input('to'));

        $query = LoginLog::query()
            ->when($event, fn ($q) => $q->where('event', $event))
            ->when($problems, fn ($q) => $q->whereIn('event', array_keys(array_filter(LoginLog::EVENTS, fn ($e) => $e[2]))))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('email', 'like', "%{$search}%")->orWhere('ip', 'like', "{$search}%")))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('created_at', '<', $to->copy()->addDay()->toDateString()))
            ->orderByDesc('created_at')->orderByDesc('id');

        if ($request->input('export') === 'csv') {
            Log::channel('security')->info('report.export', ['report' => 'login_logs', 'user_id' => $request->user()->id, 'ip' => $request->ip()]);

            return Csv::download('login_logs_'.now()->format('Y-m-d').'.csv', ['Time', 'Event', 'User', 'Email', 'IP address', 'Device', 'User agent'],
                (function () use ($query) {
                    foreach ($query->clone()->with('user:id,name')->lazyById(1000) as $log) {
                        yield [$log->created_at->format('Y-m-d H:i:s'), $log->label(), $log->user?->name, $log->email, $log->ip, $log->device(), $log->user_agent];
                    }
                })());
        }

        // Last 24 hours at a glance, and the addresses with the most failed attempts.
        $since = now()->subDay();
        $day = LoginLog::where('created_at', '>=', $since)->selectRaw('event, COUNT(*) AS n')->groupBy('event')->pluck('n', 'event');
        $summary = [
            'signins' => (int) (($day['success'] ?? 0) + ($day['remember'] ?? 0)),
            'failed' => (int) (($day['failed'] ?? 0) + ($day['inactive'] ?? 0)),
            'locked' => (int) ($day['locked'] ?? 0),
            'throttled' => (int) ($day['throttled'] ?? 0),
            'ips' => LoginLog::where('created_at', '>=', $since)->distinct()->count('ip'),
        ];
        $suspicious = LoginLog::where('created_at', '>=', $since)->whereIn('event', ['failed', 'locked', 'inactive', 'throttled'])
            ->selectRaw('ip, COUNT(*) AS n, COUNT(DISTINCT email) AS emails, MAX(created_at) AS last_at')
            ->groupBy('ip')->havingRaw('COUNT(*) >= 3')->orderByDesc('n')->limit(5)->toBase()->get();

        return view('login-logs.index', [
            'logs' => $query->with('user:id,name,avatar_path,email')->fastPaginate(),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'summary' => $summary,
            'suspicious' => $suspicious,
            'filters' => ['event' => $problems ? 'problems' : $event, 'search' => $search, 'user' => $userId,
                'from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'limits' => config('security'),
        ]);
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
