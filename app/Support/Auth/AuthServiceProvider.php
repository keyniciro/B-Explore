<?php

namespace App\Support\Auth;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\Mitra;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): User {
            $lockout = app(LoginLockout::class);
            $email = (string) $request->input(Fortify::username());

            if ($lockout->isLocked($email)) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi dalam '.$lockout->minutesRemaining($email).' menit.',
                ]);
            }

            $user = User::query()->where('email', $email)->first();

            if ($user !== null && $user->isActive() && Hash::check((string) $request->input('password'), $user->password)) {
                $portalInput = $request->input('portal');

                if ($portalInput === 'mitra') {
                    if (! $user->hasRole(User::ROLE_MITRA)) {
                        throw ValidationException::withMessages([
                            Fortify::username() => $user->mitra?->status === Mitra::STATUS_PENDING
                                ? 'Pengajuan mitra Anda masih menunggu persetujuan admin. Sementara itu Anda bisa masuk sebagai wisatawan.'
                                : 'Akun ini tidak punya akses mitra. Masuk sebagai wisatawan, lalu pilih Daftar Mitra di dashboard (atau hubungi admin bila mitra Anda dinonaktifkan).',
                        ]);
                    }
                } else {
                    // Halaman /login umum menerima wisatawan, mitra, dan admin
                    if (! $user->hasRole(User::ROLE_WISATAWAN, User::ROLE_ADMIN)) {
                        throw ValidationException::withMessages([
                            Fortify::username() => 'Akun ini tidak dapat masuk lewat halaman ini.',
                        ]);
                    }
                }

                $lockout->clear($email);

                return $user;
            }

            $lockout->recordFailure($email);

            throw ValidationException::withMessages([
                Fortify::username() => 'Surel atau kata sandi tidak sesuai.',
            ]);
        });
    }

    private function configureViews(): void
    {
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('pages::auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('pages::auth.confirm-password'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip() ?? 'unknown');
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}