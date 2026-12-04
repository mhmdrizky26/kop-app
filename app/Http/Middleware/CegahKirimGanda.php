<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Menolak isian yang sama persis dari pengguna yang sama dalam beberapa detik, misalnya karena tombol diklik dua kali. */
class CegahKirimGanda
{
    private const JEDA_DETIK = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $kunci = 'kirim-ganda:'.sha1(json_encode([$request->user()?->id, $request->method(), $request->path(), $request->except('_token')]));

        if (! Cache::add($kunci, true, self::JEDA_DETIK)) {
            return back()->with('galat', 'Isian yang sama baru saja dikirim, jadi tidak diproses dua kali. Periksa datanya sebelum mengirim lagi.');
        }

        $response = $next($request);

        // Isian yang gagal boleh langsung dikirim ulang.
        if ($response->getStatusCode() >= 400 || array_intersect(['errors', 'galat'], $request->session()->get('_flash.new', []))) {
            Cache::forget($kunci);
        }

        return $response;
    }
}
