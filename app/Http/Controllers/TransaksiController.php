<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Transaksi;
use App\Services\Keuangan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransaksiController extends Controller
{
    /**
     * Jenis yang bisa dicatat dari form: hanya penarikan simpanan.
     * Semua setoran dicatat lewat tagihan bulanan supaya tidak ada setoran ganda.
     */
    private const SIMPANAN = ['pokok' => 'Simpanan pokok', 'wajib' => 'Simpanan wajib', 'manasuka' => 'Simpanan manasuka'];

    public function index(Request $request)
    {
        $transaksi = Transaksi::with('anggota')
            ->when($request->filled('bulan'), fn ($q) => $q->whereDate('periode', $this->periode($request)))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis))
            ->when($request->filled('cari'), fn ($q) => $q->whereHas('anggota', fn ($a) => $a
                ->where('nama', 'like', '%'.$request->cari.'%')->orWhere('nomor', Anggota::nomorDariKode($request->cari))))
            ->latest('tanggal')->latest('id')
            ->paginate(20)->withQueryString();

        return view('transaksi.index', ['transaksi' => $transaksi]);
    }

    public function create(Request $request)
    {
        return view('transaksi.create', [
            'anggota' => Anggota::aktif()->orderBy('nomor')->get(),
            'saldo' => Keuangan::saldo(),
            'simpanan' => self::SIMPANAN,
            'terpilih' => $request->integer('anggota') ?: null,
        ]);
    }

    /** Satu kiriman bisa menarik beberapa simpanan sekaligus: tarik[pokok|wajib|manasuka] = jumlahnya. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'anggota_id' => ['required', 'exists:anggota,id'],
            'tarik' => ['required', 'array:'.implode(',', array_keys(self::SIMPANAN))],
            'tarik.*' => ['required', 'integer', 'min:1'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], ['tarik.required' => 'Centang simpanan yang ditarik.', 'tarik.*' => 'Isi jumlah simpanan yang dicentang.']);

        DB::transaction(function () use ($data, $request) {
            Anggota::kunci((int) $data['anggota_id']);

            // Penarikan tidak boleh melebihi saldo simpanan yang ditarik.
            $saldo = Keuangan::saldoAnggota((int) $data['anggota_id']);
            $tanggal = Carbon::parse($data['tanggal']);
            foreach ($data['tarik'] as $kunci => $jumlah) {
                if ($jumlah > $saldo[$kunci]) {
                    throw ValidationException::withMessages([
                        'tarik' => 'Penarikan melebihi saldo. Saldo simpanan '.$kunci.' saat ini '.rupiah($saldo[$kunci]).'.',
                    ]);
                }

                Transaksi::create([
                    'anggota_id' => $data['anggota_id'], 'jenis' => 'tarik_'.$kunci, 'jumlah' => $jumlah,
                    'tanggal' => $tanggal->toDateString(), 'periode' => $tanggal->copy()->startOfMonth()->toDateString(),
                    'keterangan' => $data['keterangan'] ?? null, 'sumber' => 'manual', 'user_id' => $request->user()->id,
                ]);
            }
        });

        return redirect()->route('transaksi.index')->with('sukses', 'Penarikan sudah dicatat.');
    }

    public function destroy(Transaksi $transaksi)
    {
        abort_unless($transaksi->bisa_dihapus, 403);

        $pinjaman = $transaksi->pinjaman;
        $transaksi->delete();
        $pinjaman?->segarkanStatus();

        return back()->with('sukses', 'Transaksi dihapus.');
    }
}
