<?php

namespace App\Http\Controllers\Api;

use App\Services\AccountChangeVerifier;
use App\Support\SignupChecks;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Account endpoints for authenticated API callers. Login/registration are
 * handled by the web flow (WebAuthController); the API only serves sessions
 * or tokens that already exist.
 */
class AuthController extends Controller
{
    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request)
    {
        $user = $request->user()->loadCount('bookings', 'reviews');

        return response()->json(array_merge($user->toArray(), [
            'avatar_url' => $user->avatar ? url('storage/'.$user->avatar) : null,
        ]));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name'   => ['sometimes', ...SignupChecks::nameRules(true, $user->name)],
            'email'  => ['sometimes', 'bail', 'string', 'email', 'max:255', User::uniqueActiveColumn('email', $user->id), SignupChecks::emailCheck($user->email)],
            'phone'  => ['nullable', 'string', 'max:20', SignupChecks::ifChanged($user->phone, new \App\Rules\PhoneNumber)],
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $contact = array_intersect_key($data, array_flip(['email', 'phone']));
        unset($data['avatar'], $data['email'], $data['phone']);

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update($data);

        $verifier = app(AccountChangeVerifier::class);
        $pending = $verifier->startContact($user, $contact);

        return response()->json([
            'user'         => $this->profilePayload($user),
            'verification' => $pending ? $verifier->describe($user, 'contact') : null,
            'message'      => $pending
                ? 'Profile saved. To finish changing your '.$verifier->what('contact', $pending->payload).', enter the 6-digit code we emailed to '.AccountChangeVerifier::mask($pending->sent_to).'.'
                : 'Profile updated successfully.',
        ]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => ['required', 'string', 'confirmed', SignupChecks::password()],
        ]);

        if (!Hash::check($request->current_password, $request->user()->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $verifier = app(AccountChangeVerifier::class);
        $pending = $verifier->startPassword($request->user(), $request->password);

        return response()->json([
            'verification' => $verifier->describe($request->user(), 'password'),
            'message'      => 'To finish changing your password, enter the 6-digit code we emailed to '.AccountChangeVerifier::mask($pending->sent_to).'.',
        ]);
    }

    public function verifyChange(Request $request)
    {
        $data = $request->validate([
            'purpose' => 'required|in:'.implode(',', AccountChangeVerifier::PURPOSES),
            'code'    => 'required|string|max:12',
        ], ['code.required' => 'Enter the 6-digit code from the email.']);

        $what = app(AccountChangeVerifier::class)->confirm($request->user(), $data['purpose'], $data['code']);

        return response()->json([
            'user'    => $this->profilePayload($request->user()),
            'message' => 'Your '.$what.' '.(str_contains($what, ' and ') ? 'were' : 'was').' changed.',
        ]);
    }

    public function resendCode(Request $request)
    {
        $data = $request->validate(['purpose' => 'required|in:'.implode(',', AccountChangeVerifier::PURPOSES)]);
        $verifier = app(AccountChangeVerifier::class);
        $row = $verifier->resend($request->user(), $data['purpose']);

        return response()->json([
            'verification' => $verifier->describe($request->user(), $data['purpose']),
            'message'      => 'A new code was sent to '.AccountChangeVerifier::mask($row->sent_to).'.',
        ]);
    }

    public function cancelChange(Request $request)
    {
        $data = $request->validate(['purpose' => 'required|in:'.implode(',', AccountChangeVerifier::PURPOSES)]);
        app(AccountChangeVerifier::class)->cancel($request->user(), $data['purpose']);

        return response()->json(['message' => 'The change was cancelled.']);
    }

    private function profilePayload(User $user): array
    {
        $fresh = $user->fresh();

        return array_merge($fresh->toArray(), [
            'avatar_url' => $fresh->avatar ? url('storage/'.$fresh->avatar) : null,
        ]);
    }
}
