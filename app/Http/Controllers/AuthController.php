<?php

namespace App\Http\Controllers;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const VERIFICATION_CODE_TTL_MINUTES = 10;

    private const MAX_VERIFICATION_ATTEMPTS = 5;

    public function loginForm()
    {
        return view('auth.login');
    }

    public function registerForm()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:8|confirmed']);
        $this->sendRegistrationVerificationCode($request, [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect()->route('verification.notice')
            ->with('status', 'We sent a verification code to your email address.');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Those credentials do not match our records.']);
        }

        $request->session()->regenerate();
        $user = Auth::user();

        if ($user && ! $user->email_verified_at) {
            Auth::logout();
            $request->session()->put('verification_user_id', $user->id);

            return redirect()->route('verification.notice')
                ->with('status', 'Verify your email address to continue.');
        }

        $request->session()->forget('verification_user_id');

        return redirect()->intended(route('dashboard'));
    }

    public function verificationNotice(Request $request)
    {
        $pendingRegistration = $this->pendingRegistration($request);
        $user = $pendingRegistration ? null : $this->pendingVerificationUser($request);

        if (! $pendingRegistration && ! $user) {
            return redirect()->route('register');
        }

        if ($user && $user->email_verified_at) {
            return redirect()->route('login');
        }

        $email = $pendingRegistration['email'] ?? $user->email;

        return view('auth.verify-email', compact('email'));
    }

    public function verifyEmail(Request $request)
    {
        $data = $request->validate([
            'verification_code' => 'required|digits:6',
        ]);

        $pendingRegistration = $this->pendingRegistration($request);

        if ($pendingRegistration) {
            return $this->verifyPendingRegistration($request, $data['verification_code'], $pendingRegistration);
        }

        $user = $this->pendingVerificationUser($request);

        if (! $user) {
            return redirect()->route('register');
        }

        if ($user->email_verified_at) {
            $request->session()->forget('verification_user_id');

            return redirect()->route('login');
        }

        if (! $user->email_verification_expires_at || now()->greaterThan($user->email_verification_expires_at)) {
            $user->forceFill([
                'email_verification_code_hash' => null,
                'email_verification_expires_at' => null,
                'email_verification_attempts' => 0,
            ])->save();

            throw ValidationException::withMessages([
                'verification_code' => 'This code has expired. Request a new code to continue.',
            ]);
        }

        if ($user->email_verification_attempts >= self::MAX_VERIFICATION_ATTEMPTS) {
            throw ValidationException::withMessages([
                'verification_code' => 'Too many incorrect attempts. Request a new code to continue.',
            ]);
        }

        $user->increment('email_verification_attempts');

        if (! $user->email_verification_code_hash || ! Hash::check($data['verification_code'], $user->email_verification_code_hash)) {
            if ($user->fresh()->email_verification_attempts >= self::MAX_VERIFICATION_ATTEMPTS) {
                $user->forceFill([
                    'email_verification_code_hash' => null,
                    'email_verification_expires_at' => null,
                ])->save();
            }

            throw ValidationException::withMessages([
                'verification_code' => 'The verification code is incorrect.',
            ]);
        }

        $user->forceFill([
            'email_verified_at' => now(),
            'email_verification_code_hash' => null,
            'email_verification_expires_at' => null,
            'email_verification_attempts' => 0,
        ])->save();

        $request->session()->forget('verification_user_id');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function resendVerificationCode(Request $request)
    {
        $pendingRegistration = $this->pendingRegistration($request);

        if ($pendingRegistration) {
            $this->sendRegistrationVerificationCode($request, $pendingRegistration);

            return redirect()->route('verification.notice')
                ->with('status', 'A new verification code has been sent.');
        }

        $user = $this->pendingVerificationUser($request);

        if (! $user) {
            return redirect()->route('register');
        }

        if ($user->email_verified_at) {
            return redirect()->route('login');
        }

        $this->sendVerificationCode($user);

        return redirect()->route('verification.notice')
            ->with('status', 'A new verification code has been sent.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function pendingVerificationUser(Request $request): ?User
    {
        $userId = $request->session()->get('verification_user_id');

        return $userId ? User::find($userId) : null;
    }

    private function pendingRegistration(Request $request): ?array
    {
        $pendingRegistration = $request->session()->get('pending_registration');

        return is_array($pendingRegistration) ? $pendingRegistration : null;
    }

    private function sendRegistrationVerificationCode(Request $request, array $registration): void
    {
        $code = (string) random_int(100000, 999999);

        $registration['verification_code_hash'] = Hash::make($code);
        $registration['verification_expires_at'] = now()->addMinutes(self::VERIFICATION_CODE_TTL_MINUTES)->timestamp;
        $registration['verification_attempts'] = 0;
        $request->session()->put('pending_registration', $registration);

        Mail::to($registration['email'])->send(new EmailVerificationCode($code));
    }

    private function verifyPendingRegistration(Request $request, string $code, array $registration)
    {
        if (
            empty($registration['verification_expires_at'])
            || now()->timestamp > $registration['verification_expires_at']
        ) {
            $registration['verification_code_hash'] = null;
            $registration['verification_expires_at'] = null;
            $registration['verification_attempts'] = 0;
            $request->session()->put('pending_registration', $registration);

            throw ValidationException::withMessages([
                'verification_code' => 'This code has expired. Request a new code to continue.',
            ]);
        }

        if ($registration['verification_attempts'] >= self::MAX_VERIFICATION_ATTEMPTS) {
            throw ValidationException::withMessages([
                'verification_code' => 'Too many incorrect attempts. Request a new code to continue.',
            ]);
        }

        $registration['verification_attempts']++;
        $request->session()->put('pending_registration', $registration);

        if (
            empty($registration['verification_code_hash'])
            || ! Hash::check($code, $registration['verification_code_hash'])
        ) {
            if ($registration['verification_attempts'] >= self::MAX_VERIFICATION_ATTEMPTS) {
                $registration['verification_code_hash'] = null;
                $registration['verification_expires_at'] = null;
                $request->session()->put('pending_registration', $registration);
            }

            throw ValidationException::withMessages([
                'verification_code' => 'The verification code is incorrect.',
            ]);
        }

        Validator::make($registration, [
            'email' => 'required|email|max:255|unique:users,email',
        ])->validate();

        $user = User::create([
            'name' => $registration['name'],
            'email' => $registration['email'],
            'password' => $registration['password'],
            'role' => 'teacher',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $request->session()->forget('pending_registration');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function sendVerificationCode(User $user): void
    {
        $code = (string) random_int(100000, 999999);

        $user->forceFill([
            'email_verification_code_hash' => Hash::make($code),
            'email_verification_expires_at' => now()->addMinutes(self::VERIFICATION_CODE_TTL_MINUTES),
            'email_verification_attempts' => 0,
        ])->save();

        Mail::to($user->email)->send(new EmailVerificationCode($code));
    }
}
