<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admins invite people with a link they copy and send themselves (no email is sent).
 * The person opens the link, picks a password and their account is created with the chosen role.
 */
class UserInvitationController extends Controller
{
    public const DAYS = [1 => '1 day', 3 => '3 days', 7 => '7 days', 14 => '14 days'];

    public function create(): View
    {
        return view('users.invitations.create', ['days' => (int) config('security.invite_days', 7)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'days' => ['required', Rule::in(array_keys(self::DAYS))],
        ], [
            'email.unique' => 'Someone already has an account with this email.',
        ]);

        // One open invite per email: an older pending link for the same person stops working.
        $replaced = UserInvitation::pending()->where('email', $data['email'])->delete();

        $invite = new UserInvitation([
            'email' => $data['email'],
            'name' => ($data['name'] ?? null) ?: null,
            'role' => $data['role'],
            'invited_by' => $request->user()->id,
        ]);
        $invite->issueToken((int) $data['days'])->save();

        $this->log($request, 'Invite created', $invite, ['role' => $invite->role, 'replaced' => $replaced]);

        return redirect()->route('invitations.show', $invite)
            ->with('success', 'Invite link ready. Copy it and send it to '.($invite->name ?: $invite->email).'.'
                .($replaced ? ' Their older invite link no longer works.' : ''));
    }

    public function show(UserInvitation $invitation): View
    {
        return view('users.invitations.show', ['invite' => $invitation->load('inviter', 'user')]);
    }

    /** New secret link and a fresh expiry. The previous link stops working. */
    public function renew(Request $request, UserInvitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);
        if (User::where('email', $invitation->email)->exists()) {
            return back()->with('error', 'Someone already has an account with this email. Remove this invite.');
        }

        $invitation->issueToken()->save();
        $this->log($request, 'Invite renewed', $invitation, []);

        return redirect()->route('invitations.show', $invitation)
            ->with('success', 'New link created. The old link no longer works; send this one instead.');
    }

    public function destroy(Request $request, UserInvitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);
        $invitation->delete();
        $this->log($request, 'Invite cancelled', $invitation, []);

        return redirect()->route('users.index')->with('success', "Invite for {$invitation->email} cancelled. The link no longer works.");
    }

    private function log(Request $request, string $event, UserInvitation $invite, array $extra): void
    {
        Log::channel('security')->info($event, [
            'invitation_id' => $invite->id,
            'email' => $invite->email,
            'by' => $request->user()->id,
            'ip' => $request->ip(),
        ] + $extra);
    }
}
