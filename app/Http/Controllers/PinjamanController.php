<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Pinjaman;
use App\Models\Transaksi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PinjamanController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->status, ['aktif', 'lunas', 'semua']) ? $request->status : 'aktif';

        $pinjaman = Pinjaman::with('anggota')->denganTerbayar()
            ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
            ->when($request->filled('cari'), fn ($q) => $q->whereHas('anggota', fn ($w) => $w
                ->where('nama', 'like', '%'.$request->cari.'%')->orWhere('nomor', Anggota::nomorDariKode($request->cari))))
            ->get()
            // Urutan sama seperti daftar anggota: menurut ID anggota.
            ->sortBy([['anggota.nomor', 'asc'], ['tanggal', 'asc'], ['id', 'asc']])->values();

        // Kartu ringkasan selalu menghitung semua pinjaman aktif, tidak ikut hasil pencarian.
        $aktif = Pinjaman::where('status', 'aktif')->denganTerbayar()->get();

        return view('pinjaman.index', [
            'pinjaman' => $pinjaman,
            'status' => $status,
            'beredar' => $aktif->sum('sisa'),
            'jumlahAktif' => $aktif->count(),
        ]);
    }

    public function create(Request $request)
    {
        return view('pinjaman.create', [
            'anggota' => Anggota::aktif()->orderBy('nomor')->get(),
            'terpilih' => $request->integer('anggota') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'anggota_id' => ['required', 'exists:anggota,id'],
            'pokok' => ['required', 'integer', 'min:100000'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'provisi' => ['nullable', 'integer', 'min:0', 'lte:pokok'],
        ], ['provisi.lte' => 'Provisi tidak boleh melebihi jumlah pinjaman.']);

        $tanggal = Carbon::parse($data['tanggal']);
        $provisi = (int) ($data['provisi'] ?? 0);

        $pinjaman = DB::transaction(function () use ($data, $tanggal, $provisi, $request) {
            Anggota::kunci((int) $data['anggota_id']);
            $pinjaman = Pinjaman::cairkan([
                'anggota_id' => $data['anggota_id'], 'tanggal' => $tanggal->toDateString(),
                'pokok' => $data['pokok'], 'provisi' => $provisi,
            ]);

            $dasar = [
                'anggota_id' => $pinjaman->anggota_id, 'pinjaman_id' => $pinjaman->id,
                'tanggal' => $tanggal->toDateString(), 'periode' => $tanggal->copy()->startOfMonth()->toDateString(),
                'sumber' => 'manual', 'user_id' => $request->user()->id,
            ];
            Transaksi::create($dasar + ['jenis' => 'pinjaman', 'jumlah' => $data['pokok']]);
            if ($provisi > 0) {
                Transaksi::create($dasar + ['jenis' => 'provisi', 'jumlah' => $provisi, 'metode' => 'setor']);
            }

            return $pinjaman;
        });

        return redirect()->route('pinjaman.show', $pinjaman)->with('sukses', $pinjaman->wasRecentlyCreated
            ? 'Pinjaman baru sudah dicatat.'
            : 'Ditambahkan ke pinjaman yang masih berjalan. Sisa sekarang '.rupiah($pinjaman->sisa).'.');
    }

    public function show(Pinjaman $pinjaman)
    {
        $pinjaman->load('anggota');

        return view('pinjaman.show', [
            'pinjaman' => $pinjaman,
            'riwayat' => $pinjaman->transaksi()->latest('tanggal')->latest('id')->get(),
            'jasaDibayar' => (int) $pinjaman->transaksi()->where('jenis', 'jasa')->sum('jumlah'),
        ]);
    }

    /** Pembayaran di luar tagihan bulanan, misalnya pelunasan dipercepat. */
    public function bayar(Request $request, Pinjaman $pinjaman)
    {
        $data = $request->validate([
            'angsuran' => ['required', 'integer', 'min:0', 'max:'.$pinjaman->sisa],
            'jasa' => ['nullable', 'integer', 'min:0'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'metode' => ['required', Rule::in(array_keys(Transaksi::METODE))],
        ], ['angsuran.max' => 'Angsuran melebihi sisa pinjaman ('.rupiah($pinjaman->sisa).').']);

        $jasa = (int) ($data['jasa'] ?? 0);
        if ($data['angsuran'] + $jasa <= 0) {
            return back()->with('galat', 'Isi jumlah angsuran atau jasa yang dibayar.');
        }

        $tanggal = Carbon::parse($data['tanggal']);
        $dasar = [
            'anggota_id' => $pinjaman->anggota_id, 'pinjaman_id' => $pinjaman->id,
            'tanggal' => $tanggal->toDateString(), 'periode' => $tanggal->copy()->startOfMonth()->toDateString(),
            'metode' => $data['metode'], 'sumber' => 'manual', 'user_id' => $request->user()->id,
            'keterangan' => 'Pembayaran di luar tagihan',
        ];

        DB::transaction(function () use ($data, $jasa, $dasar, $pinjaman) {
            Anggota::kunci($pinjaman->anggota_id);
            // Sisa dibaca ulang setelah terkunci: pembayaran lain bisa masuk setelah validasi di atas.
            $sisa = $pinjaman->fresh()->sisa;
            if ($data['angsuran'] > $sisa) {
                throw ValidationException::withMessages(['angsuran' => 'Angsuran melebihi sisa pinjaman ('.rupiah($sisa).').']);
            }

            if ($data['angsuran'] > 0) {
                Transaksi::create($dasar + ['jenis' => 'angsuran', 'jumlah' => $data['angsuran']]);
            }
            if ($jasa > 0) {
                Transaksi::create($dasar + ['jenis' => 'jasa', 'jumlah' => $jasa]);
            }
            $pinjaman->segarkanStatus();
        });

        return back()->with('sukses', 'Pembayaran pinjaman sudah dicatat.');
    }

    /** Provisi yang baru diketahui setelah pinjaman dicatat. */
    public function provisi(Request $request, Pinjaman $pinjaman)
    {
        $data = $request->validate([
            'provisi' => ['required', 'integer', 'min:1'],
            'tanggal_provisi' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $tanggal = Carbon::parse($data['tanggal_provisi']);

        DB::transaction(function () use ($data, $tanggal, $pinjaman, $request) {
            Anggota::kunci($pinjaman->anggota_id);
            $pinjaman->refresh();
            if ($pinjaman->provisi + $data['provisi'] > $pinjaman->pokok) {
                throw ValidationException::withMessages(['provisi' => 'Total provisi tidak boleh melebihi jumlah pinjaman.']);
            }

            Transaksi::create([
                'anggota_id' => $pinjaman->anggota_id, 'pinjaman_id' => $pinjaman->id, 'jenis' => 'provisi',
                'jumlah' => $data['provisi'], 'tanggal' => $tanggal->toDateString(),
                'periode' => $tanggal->copy()->startOfMonth()->toDateString(),
                'metode' => 'setor', 'sumber' => 'manual', 'user_id' => $request->user()->id,
            ]);
            $pinjaman->increment('provisi', $data['provisi']);
        });

        return back()->with('sukses', 'Provisi sudah ditambahkan.');
    }

    /**
     * Menghapus satu catatan salah input dari riwayat pinjaman dan mengoreksi total pinjaman atau provisinya.
     * Jumlah pinjaman tidak boleh menjadi lebih kecil dari yang sudah dicicil.
     */
    public function hapusTransaksi(Pinjaman $pinjaman, Transaksi $transaksi)
    {
        abort_unless($transaksi->pinjaman_id === $pinjaman->id, 404);

        return DB::transaction(function () use ($pinjaman, $transaksi) {
            Anggota::kunci($pinjaman->anggota_id);
            $pinjaman->refresh();

            if ($transaksi->jenis === 'pinjaman') {
                $pokok = $pinjaman->pokok - $transaksi->jumlah;
                $adaBayaran = $pinjaman->transaksi()->whereIn('jenis', ['angsuran', 'jasa'])->exists();
                if ($pokok < $pinjaman->terbayar || ($pokok <= 0 && $adaBayaran)) {
                    return back()->with('galat', 'Cicilan atau jasa yang tercatat melebihi sisa pinjaman ini. Hapus dulu cicilannya.');
                }
                if ($pokok <= 0) {
                    $pinjaman->delete();

                    return redirect()->route('pinjaman.index')->with('sukses', 'Pinjaman dihapus.');
                }
                $pinjaman->update(['pokok' => $pokok]);
            }
            if ($transaksi->jenis === 'provisi') {
                $pinjaman->update(['provisi' => max(0, $pinjaman->provisi - $transaksi->jumlah)]);
            }

            $transaksi->delete();
            $pinjaman->segarkanStatus();

            return back()->with('sukses', 'Catatan dihapus.');
        });
    }

    /** Pinjaman yang salah input boleh dihapus selama belum ada angsuran. */
    public function destroy(Pinjaman $pinjaman)
    {
        if ($pinjaman->transaksi()->whereIn('jenis', ['angsuran', 'jasa'])->exists()) {
            return back()->with('galat', 'Pinjaman yang sudah diangsur tidak bisa dihapus.');
        }

        $pinjaman->delete();

        return redirect()->route('pinjaman.index')->with('sukses', 'Pinjaman dihapus.');
    }
}
