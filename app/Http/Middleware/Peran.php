<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Membatasi halaman untuk satu peran: admin, pengelola (admin dan editor), pengurus (termasuk akun lihat saja), staf (semua akun pengurus), atau anggota. */
class Peran
{
    public function handle(Request $request, Closure $next, string $peran): Response
    {
        $user = $request->user();

        // Sesi anggota yang sudah keluar diakhiri, termasuk yang masih "tetap masuk".
        if ($user?->role === 'anggota' && $user->anggota?->status !== 'aktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['nama_pengguna' => 'Keanggotaan sudah tidak aktif. Hubungi pengurus.']);
        }

        $cocok = match ($peran) {
            'pengurus' => $user?->isPengurus(),
            'admin' => $user?->isAdmin(),
            'pengelola' => $user && ($user->isAdmin() || $user->bisaMengubah()),
            'staf' => $user && array_key_exists($user->role, User::PERAN_PENGURUS),
            default => $user?->role === $peran,
        };

        if (! $cocok) {
            // Pengguna dengan peran lain dikembalikan ke halaman miliknya sendiri.
            return redirect()->route($user?->halamanAwal() ?? 'login');
        }

        return $next($request);
    }
}
