<?php

namespace App\Providers;

use App\Models\PengaturanAplikasi;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Hanya bendahara (editor) yang boleh mengisi, mengubah, dan menghapus data. Ketua dan pemeriksa hanya melihat.
        Gate::define('ubah-data', fn (User $user): bool => $user->bisaMengubah());

        // migrate:fresh, db:wipe, dan sejenisnya ditolak di server supaya data asli tidak terhapus.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Batas ketat per akun, dan lebih longgar per IP karena satu WiFi sekolah dipakai banyak orang.
        RateLimiter::for('masuk', function (Request $request): array {
            $isian = $request->input('username', $request->input('nama_pengguna'));

            return [
                Limit::perMinute(6)->by('akun:'.User::namaPenggunaDariNama(is_string($isian) ? $isian : '').'|'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        // Nama dan alamat koperasi diatur admin dari halaman Pengaturan, bukan dari file .env.
        // Dilewati saat menyusun cache konfigurasi supaya isi database tidak ikut membeku di cache.
        if (! $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            PengaturanAplikasi::terapkan();
        }
    }
}
