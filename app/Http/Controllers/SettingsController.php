<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Notifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.edit', [
            'notifications' => Notifications::settings(),
            'autoLockMinutes' => \App\Http\Controllers\Auth\LockController::minutes(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        $messages = [];
        foreach (Notifications::TYPES as $key => [$label, , , $days, , $single]) {
            if ($days !== null) {
                $rules["notifications.$key.days"] = $single
                    ? ['required_if_accepted:notifications.'.$key.'.enabled', 'nullable', 'integer', 'min:1', 'max:60']
                    : ['required_if_accepted:notifications.'.$key.'.enabled', 'nullable', 'string', 'max:50', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'];
                $messages["notifications.$key.days.regex"] = "{$label}: enter days as numbers separated by commas, e.g. 3, 0.";
                $messages["notifications.$key.days.required_if_accepted"] = "{$label}: enter the days, or switch it off.";
                foreach (['integer', 'min', 'max'] as $rule) {
                    $messages["notifications.$key.days.$rule"] = "{$label}: enter a number of days from 1 to 60.";
                }
            }
        }
        $rules['auto_lock_minutes'] = ['nullable', 'integer', 'min:0', 'max:240'];
        $messages['auto_lock_minutes.*'] = 'Auto-lock: enter minutes from 1 to 240, or 0 to turn it off.';
        $request->validate($rules, $messages);

        if ($request->filled('auto_lock_minutes')) {
            Setting::put('auto_lock_minutes', (int) $request->input('auto_lock_minutes'));
        }

        $saved = [];
        foreach (Notifications::TYPES as $key => [, , , $days, , $single]) {
            $input = $request->input("notifications.$key", []);
            $saved[$key] = ['enabled' => filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)];
            if ($days !== null) {
                $parsed = $single ? [min(60, max(1, (int) ($input['days'] ?? $days[0])))] : Notifications::parseDays($input['days'] ?? '');
                $saved[$key]['days'] = $parsed ?: $days;
            }
        }
        Setting::put('notifications', $saved);

        return back()->with('success', 'Settings saved.');
    }
}
