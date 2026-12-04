<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Transaksi;
use App\Services\ImporData;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DataLamaController extends Controller
{
    public function index(Request $request)
    {
        $periode = $this->periode($request);
        $anggota = Anggota::orderBy('nomor')->get();
        $impor = session('impor');

        if ($impor && $impor['bulan'] === $periode->format('Y-m')) {
            $baris = array_map(function (array $b) use ($anggota) {
                $cocok = ImporData::cocokkan($b['nama'], $anggota);

                return $b + ['anggota_id' => $cocok['id'], 'cocok' => $cocok['cocok']];
            }, $impor['baris']);
            $dariFile = true;
        } else {
            $baris = $anggota->map(fn (Anggota $a) => ['anggota_id' => $a->id, 'nama' => $a->nama, 'kode' => $a->kode])->all();
            $dariFile = false;
        }

        return view('data-lama.index', [
            'periode' => $periode,
            'anggota' => $anggota,
            'baris' => $baris,
            'dariFile' => $dariFile,
            'tercatat' => ImporData::sudahTercatat($periode),
            'saldoAwal' => ImporData::termasukSaldoAwal($periode),
            'bisaImporBuku' => ImporData::bisaImporBuku(),
        ]);
    }

    /** Membaca file potongan gaji, lalu menampilkannya sebagai isian yang diperiksa dulu sebelum disimpan. */
    public function potongan(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:2048']]);

        $isi = ImporData::bacaPotonganGaji($request->file('file')->getRealPath());
        if ($isi['periode']->gt(now())) {
            return back()->with('galat', 'File ini untuk '.$isi['periode']->translatedFormat('F Y').', bulannya belum tiba.');
        }
        $bulan = $isi['periode']->format('Y-m');
        session(['impor' => ['bulan' => $bulan, 'baris' => $isi['baris']]]);

        return redirect()->route('data-lama.index', ['bulan' => $bulan]);
    }

    public function simpan(Request $request)
    {
        $aturan = [
            'bulan' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
            'metode' => ['required', Rule::in(array_keys(Transaksi::METODE))],
            // Penanda di akhir form: jika hilang, PHP memotong isian karena melebihi max_input_vars.
            'selesai' => ['required'],
            'baris' => ['required', 'array'],
            'baris.*.anggota_id' => ['nullable', 'string', 'max:20'],
            'baris.*.nama' => ['nullable', 'string', 'max:100'],
        ];
        foreach (array_keys(ImporData::KOLOM) as $kolom) {
            $aturan['baris.*.'.$kolom] = ['nullable', 'integer', 'min:0', 'max:100000000000'];
        }
        $data = $request->validate($aturan, ['selesai.required' => 'Isian terlalu banyak untuk sekali kirim. Simpan sebagian dulu.']);

        $periode = $this->periode($request);
        $hasil = ImporData::simpanBulan($this->tahun(), $periode, $data['baris'], $data['metode'], $request->user()->id);

        if ($hasil['disimpan'] + $hasil['dilewati'] === 0) {
            return back()->withInput()->with('galat', 'Belum ada angka yang diisi.');
        }
        session()->forget('impor');

        return redirect()->route('data-lama.index', ['bulan' => $periode->format('Y-m')])->with('sukses',
            "Data {$periode->translatedFormat('F Y')} tersimpan untuk {$hasil['disimpan']} anggota."
            .($hasil['dilewati'] > 0 ? " {$hasil['dilewati']} anggota dilewati karena bulan itu sudah tercatat." : ''));
    }

    /** Impor sekali di awal: seluruh buku Excel KGB satu tahun. */
    public function buku(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:20480']]);
        set_time_limit(600);
        ini_set('memory_limit', '1024M');

        $hasil = ImporData::imporBuku($request->file('file')->getRealPath(), $request->user()->id);

        return redirect()->route('data-lama.index')->with('sukses',
            "Buku KGB {$hasil['tahun']} diimpor: {$hasil['anggota']} anggota. "
            .($hasil['selisih'] === [] ? 'Saldo akhir neraca sama dengan buku.' : 'Periksa selisih neraca: '.implode('; ', $hasil['selisih']).'.'));
    }
}
