<?php

namespace App\Http\Controllers;

use App\Services\DokumenLaporan;
use App\Services\EksporLaporan;
use App\Services\Keuangan;
use Illuminate\Http\Request;

/** Laporan di layar; dengan ?format=cetak|pdf|xlsx laporan yang sama dikirim dalam bentuk formal. */
class LaporanController extends Controller
{
    /** Rekap per anggota, satu bulan atau total setahun buku (?tampil=total): uang masuk, keluar, dan saldo akhirnya. */
    public function rekap(Request $request)
    {
        $periode = $this->periode($request);
        $tahun = $this->tahun();
        $total = $request->query('tampil') === 'total';
        [$dari, $sampai] = $total ? [$tahun->mulai, $tahun->selesai] : [$periode, $periode->copy()->endOfMonth()];
        if ($format = $this->format($request)) {
            return EksporLaporan::kirim(DokumenLaporan::rekap($dari, $sampai, $tahun, $total), $format);
        }

        return view('laporan.rekap', compact('periode', 'tahun', 'total') + Keuangan::rekap($dari, $sampai));
    }

    public function neraca(Request $request)
    {
        $tahun = $this->tahun();
        if ($format = $this->format($request)) {
            return EksporLaporan::kirim(DokumenLaporan::neraca($tahun), $format);
        }

        return view('laporan.neraca', ['tahun' => $tahun, 'neraca' => Keuangan::neraca($tahun)]);
    }

    public function shu(Request $request)
    {
        $tahun = $this->tahun();
        if ($format = $this->format($request)) {
            return EksporLaporan::kirim(DokumenLaporan::shu($tahun), $format);
        }

        return view('laporan.shu', [
            'tahun' => $tahun,
            'shu' => Keuangan::shu($tahun),
            'posisi' => Keuangan::ringkasan(),
            'kas' => Keuangan::kas(),
        ]);
    }

    private function format(Request $request): ?string
    {
        return in_array($request->query('format'), EksporLaporan::FORMAT, true) ? $request->query('format') : null;
    }
}
