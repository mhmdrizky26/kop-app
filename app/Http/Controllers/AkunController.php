<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DokumenLaporan;
use App\Services\EksporLaporan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Akun pengurus, diatur oleh admin: admin, bendahara sebagai editor,
 * serta ketua dan badan pemeriksa sebagai akun lihat saja.
 */
class AkunController extends Controller
{
    public function index()
    {
        return view('akun.index', ['akun' => $this->daftar(), 'calon' => $this->calon()->orderBy('name')->get()]);
    }

    /** File Excel berisi nama pengguna dan kata sandi awal pengurus. Tidak mengubah akun apa pun. */
    public function ekspor()
    {
        $baris = $this->daftar()
            ->map(fn (User $a): array => [$a->name, $a->username, $a->sandi_awal ?? '(tidak tercatat)', $a->label_peran])
            ->all();

        return EksporLaporan::kirim(DokumenLaporan::akunPengurus($baris, $this->tahun()), 'xlsx');
    }

    private function daftar(): Collection
    {
        return User::whereIn('role', array_keys(User::PERAN_PENGURUS))
            ->orderByRaw("CASE role WHEN 'admin' THEN 0 WHEN 'pengurus' THEN 1 ELSE 2 END")->orderBy('name')->get();
    }

    /** Akun anggota aktif yang bisa diberi peran pengurus. */
    private function calon(): Builder
    {
        return User::where('role', 'anggota')->whereRelation('anggota', 'status', 'aktif');
    }

    /** Membuat akun pengurus baru, atau memberi peran pengurus pada akun anggota supaya orangnya tetap punya satu akun. */
    public function store(Request $request)
    {
        $akunBaru = ! $request->filled('anggota_id');

        $data = $request->validate([
            'anggota_id' => ['nullable', Rule::in($this->calon()->pluck('anggota_id'))],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(array_keys(User::PERAN_PENGURUS))],
        ] + ($akunBaru ? [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
        ] : []));

        $isian = ['role' => $data['role'], 'password' => $data['password'], 'sandi_awal' => $data['password']];

        if ($akunBaru) {
            $akun = User::create($isian + ['name' => $data['name'], 'username' => $data['username']]);
        } else {
            $akun = $this->calon()->where('anggota_id', $data['anggota_id'])->firstOrFail();
            // Token baru mematikan "tetap masuk" lama yang dibuat tanpa kata sandi.
            $akun->fill($isian)->setRememberToken(Str::random(60));
            $akun->save();
        }

        return back()->with('sukses', "Akun pengurus {$akun->name} siap. Masuk lewat halaman login pengurus dengan nama pengguna {$akun->username}.");
    }

    /** Mengganti peran dan/atau kata sandi. */
    public function update(Request $request, User $akun)
    {
        abort_unless(array_key_exists($akun->role, User::PERAN_PENGURUS), 404);

        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::PERAN_PENGURUS))],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if ($data['role'] !== $akun->role) {
            $this->pastikanMasihAdaAdmin($akun, 'Peran tidak bisa diubah');
        }

        $isian = ['role' => $data['role']];
        if (filled($data['password'] ?? null)) {
            // Sandi yang diberikan admin ke orang lain dicatat sebagai sandi awal; sandi sendiri tidak.
            $isian += ['password' => $data['password'], 'sandi_awal' => $akun->is($request->user()) ? null : $data['password']];
        }
        $akun->update($isian);
        // Jika admin mengganti kata sandinya sendiri, sesi yang sedang dipakai tetap masuk.
        if ($akun->is($request->user())) {
            $request->user()->refresh();
        }

        return back()->with('sukses', "Akun {$akun->name} diperbarui.");
    }

    public function destroy(Request $request, User $akun)
    {
        abort_unless(array_key_exists($akun->role, User::PERAN_PENGURUS), 404);

        if ($akun->is($request->user())) {
            throw ValidationException::withMessages(['akun' => 'Akun yang sedang dipakai tidak bisa dihapus.']);
        }
        $this->pastikanMasihAdaAdmin($akun, 'Akun tidak bisa dihapus');

        // Akun yang juga milik anggota tidak dihapus, hanya hak pengurusnya yang dicabut.
        if ($akun->anggota_id) {
            $akun->fill(['role' => 'anggota', 'password' => Str::random(40), 'sandi_awal' => null])->setRememberToken(Str::random(60));
            $akun->save();

            return back()->with('sukses', "Hak pengurus {$akun->name} dicabut. Akun anggotanya tetap ada.");
        }

        $akun->delete();

        return back()->with('sukses', "Akun {$akun->name} dihapus.");
    }

    /** Harus selalu ada minimal satu admin, supaya akun dan pengaturan tetap bisa diurus. */
    private function pastikanMasihAdaAdmin(User $akun, string $pesan): void
    {
        if ($akun->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            throw ValidationException::withMessages(['akun' => $pesan.': harus ada minimal satu akun admin.']);
        }
    }
}
