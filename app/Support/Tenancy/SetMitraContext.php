<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengisi MitraContext dari user login untuk route portal mitra (dijalankan SETELAH auth & role),
 * dan membersihkannya di finally agar tidak bocor.
 */
final class SetMitraContext
{
    public function __construct(private readonly MitraContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->aktifkanUntuk($request->user());

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}