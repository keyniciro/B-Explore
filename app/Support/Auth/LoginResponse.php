<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false]);
        }

        /** @var User $user */
        $user = $request->user();
        $portal = $request->input('portal');

        // Jika role admin, langsung arahkan ke dashboard admin
        if ($user->role === User::ROLE_ADMIN) {
            $request->session()->forget('url.intended');

            return redirect()->route('admin.dashboard');
        }

        $intended = (string) $request->session()->get('url.intended', '');
        $path = ltrim((string) parse_url($intended, PHP_URL_PATH), '/');
        $isMitraUrl = $path === 'mitra' || str_starts_with($path, 'mitra/');
        $isAdminUrl = $path === 'admin' || str_starts_with($path, 'admin/');
        $isInvalidIntended = in_array($path, ['logout', 'login', 'register', 'email/verify'], true);

        $dipakai = ! $isInvalidIntended && match ($portal) {
            'mitra' => $isMitraUrl,
            'admin' => $isAdminUrl,
            default => ! $isAdminUrl && (! $isMitraUrl || $user->hasRole(User::ROLE_MITRA)),
        };

        if (! $dipakai) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(match ($portal) {
            'mitra' => route('mitra.dashboard'),
            'admin' => route('admin.dashboard'),
            default => $user->homeUrl(),
        });
    }
}