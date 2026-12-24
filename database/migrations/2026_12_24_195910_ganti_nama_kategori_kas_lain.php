<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Istilah "biaya/pendapatan" diganti "pengeluaran/pemasukan", termasuk kategori yang sudah tersimpan. */
    private const NAMA = [
        'Biaya lain-lain' => 'Pengeluaran lain-lain',
        'Pendapatan lain-lain' => 'Pemasukan lain-lain',
    ];

    public function up(): void
    {
        foreach (self::NAMA as $lama => $baru) {
            DB::table('kas_lain')->where('kategori', $lama)->update(['kategori' => $baru]);
        }
    }

    public function down(): void
    {
        foreach (self::NAMA as $lama => $baru) {
            DB::table('kas_lain')->where('kategori', $baru)->update(['kategori' => $lama]);
        }
    }
};
