<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu orang bisa punya satu akun untuk pengurus sekaligus anggota. Jika masuk lewat form anggota (tanpa kata sandi),
 * selama sesi itu akun diperlakukan hanya sebagai anggota di semua pemeriksaan hak akses.
 */
class ModeAnggota
{
    public const SESI = 'masuk_sebagai_anggota';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(self::SESI)) {
            // Disamakan dengan nilai asli supaya peran pengurus di database tidak ikut tertimpa saat akun disimpan.
            $request->user()?->setAttribute('role', 'anggota')->syncOriginalAttribute('role');
        }

        return $next($request);
    }
}
