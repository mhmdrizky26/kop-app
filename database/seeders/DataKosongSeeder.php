<?php

namespace Database\Seeders;

use App\Models\TahunBuku;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Awal memakai data asli: hanya tahun buku berjalan, tanpa akun dan data contoh.
 * Jalankan: php artisan db:seed --class=DataKosongSeeder, lalu php artisan admin:buat.
 * Akun bendahara dan lainnya dibuat admin dari halaman Akun.
 */
class DataKosongSeeder extends Seeder
{
    public function run(): void
    {
        if (TahunBuku::exists()) {
            return;
        }

        $mulai = Carbon::create(now()->month >= 4 ? now()->year : now()->year - 1, 4, 1);
        TahunBuku::create([
            'nama' => $mulai->year.'/'.($mulai->year + 1),
            'mulai' => $mulai->toDateString(),
            'selesai' => $mulai->copy()->addYear()->subDay()->toDateString(),
            'aktif' => true,
        ]);

    }
}
