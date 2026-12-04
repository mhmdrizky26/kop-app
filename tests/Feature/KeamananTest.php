<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\KasLain;
use App\Models\TahunBuku;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DataKosongSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class KeamananTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function pengguna(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    public function test_halaman_dikirim_dengan_header_keamanan(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_ip_dari_header_palsu_tidak_dipercaya_tanpa_proxy_terdaftar(): void
    {
        config(['trustedproxy.proxies' => null]);

        $this->get('/login', ['X-Forwarded-For' => '203.0.113.9']);

        $this->assertSame('127.0.0.1', request()->ip());
    }

    public function test_percobaan_login_dibatasi_per_akun(): void
    {
        $data = ['username' => 'bendahara', 'password' => 'salah'];
        foreach (range(1, 6) as $_) {
            $this->post('/login/pengurus', $data)->assertSessionHasErrors('username');
        }

        $this->post('/login/pengurus', $data)->assertTooManyRequests();
        // Akun lain dari IP yang sama tidak ikut terblokir.
        $this->post('/login/pengurus', ['username' => 'admin', 'password' => 'password'])->assertRedirect('/pengaturan');
    }

    public function test_anggota_yang_keluar_tidak_bisa_masuk_dan_sesinya_diakhiri(): void
    {
        $anggota = Anggota::where('nomor', 3)->firstOrFail();
        $this->actingAs($anggota->user)->get('/saya')->assertOk();

        $anggota->update(['status' => 'keluar']);

        $this->actingAs($anggota->user->fresh())->get('/saya')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['nama_pengguna' => $anggota->user->username])->assertSessionHasErrors('nama_pengguna');
        $this->assertGuest();
    }

    public function test_kata_sandi_yang_diganti_mengakhiri_sesi_lama(): void
    {
        $this->post('/login/pengurus', ['username' => 'bendahara', 'password' => 'password']);
        $this->get('/beranda')->assertOk();

        User::where('username', 'bendahara')->update(['password' => Hash::make('sandi-baru-123')]);
        $this->app['auth']->forgetGuards();

        $this->get('/beranda')->assertRedirect('/login');
    }

    public function test_admin_yang_mengganti_sandinya_sendiri_tetap_masuk(): void
    {
        $admin = $this->pengguna('admin');
        $this->post('/login/pengurus', ['username' => 'admin', 'password' => 'password']);
        $this->get('/akun')->assertOk();

        $this->put('/akun/'.$admin->id, ['role' => 'admin', 'password' => 'sandi-baru-123'])->assertSessionHas('sukses');
        $this->app['auth']->forgetGuards();

        $this->get('/akun')->assertOk();
    }

    public function test_isian_yang_sama_tidak_tercatat_dua_kali(): void
    {
        $this->actingAs($this->pengguna('bendahara'));
        $data = ['tipe' => 'biaya', 'kategori' => 'Konsumsi rapat', 'tanggal' => now()->toDateString(), 'jumlah' => 12345];

        $this->post('/kas', $data)->assertSessionHas('sukses');
        $this->post('/kas', $data)->assertSessionHas('galat');
        $this->assertSame(1, KasLain::where('jumlah', 12345)->count());

        $this->travel(6)->seconds();
        $this->post('/kas', $data)->assertSessionHas('sukses');
        $this->assertSame(2, KasLain::where('jumlah', 12345)->count());
    }

    public function test_isian_yang_gagal_boleh_langsung_dikirim_ulang(): void
    {
        $this->actingAs($this->pengguna('bendahara'));
        $data = ['tipe' => 'biaya', 'kategori' => 'Konsumsi rapat', 'tanggal' => now()->toDateString(), 'jumlah' => 0];

        $this->post('/kas', $data)->assertSessionHasErrors('jumlah');
        $this->post('/kas', $data)->assertSessionHasErrors('jumlah');
    }

    public function test_perintah_admin_buat_membuat_akun_admin(): void
    {
        $this->artisan('admin:buat', ['username' => 'kepala'])
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'rahasia-sekali')
            ->expectsQuestion('Ulangi kata sandi', 'rahasia-sekali')
            ->assertSuccessful();

        $akun = $this->pengguna('kepala');
        $this->assertTrue($akun->isAdmin());
        $this->assertTrue(Hash::check('rahasia-sekali', $akun->password));
    }

    public function test_perintah_admin_buat_menolak_sandi_lemah_dan_akun_bukan_admin(): void
    {
        $this->artisan('admin:buat', ['username' => 'kepala'])
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'password')
            ->expectsQuestion('Ulangi kata sandi', 'password')
            ->assertFailed();
        $this->artisan('admin:buat', ['username' => 'bendahara'])->assertFailed();

        $this->assertDatabaseMissing('users', ['username' => 'kepala']);
        $this->assertSame('pengurus', $this->pengguna('bendahara')->role);
    }

    public function test_data_kosong_hanya_membuat_tahun_buku_tanpa_akun(): void
    {
        User::query()->delete();
        TahunBuku::query()->delete();

        $this->seed(DataKosongSeeder::class);
        $this->seed(DataKosongSeeder::class);

        $this->assertSame(1, TahunBuku::count());
        $this->assertSame(0, User::count());
    }

    public function test_data_contoh_ditolak_di_server(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new DatabaseSeeder)->run();
    }

    public function test_cadangan_database_membuang_file_lama(): void
    {
        $folderUji = sys_get_temp_dir().'/kop-uji-'.uniqid();
        $this->app->useStoragePath($folderUji);
        File::ensureDirectoryExists($folder = $folderUji.'/app/private/cadangan');
        File::put($folder.'/lama.sql', 'x');
        touch($folder.'/lama.sql', now()->subDays(31)->getTimestamp());
        File::put($folder.'/baru.sql', 'x');
        Process::fake();
        config(['database.default' => 'mysql']);

        $this->artisan('db:cadangkan')->assertSuccessful();

        config(['database.default' => 'sqlite']);
        Process::assertRan(fn ($proses) => in_array('--single-transaction', $proses->command, true));
        $this->assertFileDoesNotExist($folder.'/lama.sql');
        $this->assertFileExists($folder.'/baru.sql');

        File::deleteDirectory($folderUji);
    }
}
