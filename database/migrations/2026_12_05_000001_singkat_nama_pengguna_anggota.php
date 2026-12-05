<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nama pengguna anggota yang sudah ada dipendekkan menjadi dua nama awal. Akun yang juga pengurus tidak diubah. */
return new class extends Migration
{
    public function up(): void
    {
        $akun = DB::table('users')->join('anggota', 'anggota.id', '=', 'users.anggota_id')
            ->where('users.role', 'anggota')->orderBy('anggota.nomor')->get(['users.id', 'users.username', 'anggota.nama']);

        foreach ($akun as $a) {
            if (preg_match('/^'.preg_quote(User::namaPenggunaSingkat($a->nama), '/').'\d*$/', $a->username)) {
                continue;
            }
            DB::table('users')->where('id', $a->id)->update(['username' => User::namaPenggunaUnik($a->nama, $a->id)]);
        }
    }
};
