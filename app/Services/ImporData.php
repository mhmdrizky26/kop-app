<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\KasLain;
use App\Models\Pinjaman;
use App\Models\TahunBuku;
use App\Models\Transaksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/** Memasukkan data bulan-bulan lama: isian manual, file "Potongan Gaji" bulanan, dan buku Excel KGB satu tahun. */
class ImporData
{
    /** Kolom isian satu baris pada halaman Data Bulan Lama: kunci => judul. */
    public const KOLOM = [
        'wajib' => 'Simp. wajib', 'manasuka' => 'Simp. manasuka', 'angsuran' => 'Angsuran', 'jasa' => 'Jasa',
        'tarik_wajib' => 'Tarik wajib', 'tarik_manasuka' => 'Tarik manasuka', 'pinjaman_baru' => 'Pinjaman baru', 'provisi' => 'Provisi',
    ];

    private const BULAN = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    // ------------------------------------------------------------------ File potongan gaji

    /**
     * Membaca file "Potongan Gaji <Bulan> <Tahun>": No, Nama, Wajib, Manasuka, Angsuran, Jasa.
     * Kolom Dasos Guru dan PGRI bukan uang koperasi, jadi tidak dibaca.
     *
     * @return array{periode: Carbon, baris: array<int, array<string, mixed>>}
     */
    public static function bacaPotonganGaji(string $path): array
    {
        $sheet = self::buka($path)->getSheet(0);
        $periode = null;
        $baris = [];
        $adaJudul = false;

        for ($r = 1; $r <= min(300, $sheet->getHighestDataRow()); $r++) {
            $a = trim((string) self::sel($sheet, 'A'.$r));
            $b = trim((string) self::sel($sheet, 'B'.$r));
            if (! $periode && preg_match('/bulan\s+([a-z]+)\s+(\d{4})/i', $a.' '.$b, $cocok) && isset(self::BULAN[strtolower($cocok[1])])) {
                $periode = Carbon::create((int) $cocok[2], self::BULAN[strtolower($cocok[1])], 1);
            }
            $adaJudul = $adaJudul || strcasecmp($b, 'nama') === 0;
            if ($adaJudul && is_numeric($a) && $b !== '' && strcasecmp($b, 'nama') !== 0) {
                $baris[] = [
                    'nama' => $b, 'wajib' => self::angka($sheet, 'C'.$r), 'manasuka' => self::angka($sheet, 'D'.$r),
                    'angsuran' => self::angka($sheet, 'E'.$r), 'jasa' => self::angka($sheet, 'F'.$r),
                ];
            }
        }

        if (! $periode || $baris === []) {
            self::gagal('File tidak dikenali. Pakai file "Potongan Gaji" dengan tulisan "Bulan <nama bulan> <tahun>" dan kolom Nama.');
        }

        return compact('periode', 'baris');
    }

    /**
     * Mencocokkan nama di file dengan anggota: sama persis (tanpa gelar dan tanda baca), lalu awalan atau
     * ejaan yang mirip. Hasil yang tidak persis ditandai "mirip" supaya diperiksa dulu sebelum disimpan.
     *
     * @param  Collection<int, Anggota>  $anggota
     * @return array{id: ?int, cocok: string}
     */
    public static function cocokkan(string $nama, Collection $anggota): array
    {
        $kunci = fn (string $n): string => str_replace('.', '', preg_replace('/^(hj|h|drs|dra)\./', '', User::namaPenggunaDariNama($n)));
        $dicari = $kunci($nama);
        $daftar = $anggota->mapWithKeys(fn (Anggota $a) => [$a->id => $kunci($a->nama)])->filter();

        $persis = $daftar->filter(fn (string $k) => $k === $dicari);
        if ($persis->count() === 1) {
            return ['id' => $persis->keys()->first(), 'cocok' => 'persis'];
        }

        $awalan = $daftar->filter(fn (string $k) => $dicari !== '' && (str_starts_with($k, $dicari) || str_starts_with($dicari, $k)));
        if ($awalan->count() === 1) {
            return ['id' => $awalan->keys()->first(), 'cocok' => 'mirip'];
        }

        $nilai = $daftar->map(function (string $k) use ($dicari) {
            similar_text($dicari, $k, $persen);

            return $persen;
        })->sortDesc();

        return $nilai->first() >= 85
            ? ['id' => $nilai->keys()->first(), 'cocok' => 'mirip']
            : ['id' => null, 'cocok' => 'tidak'];
    }

    // ------------------------------------------------------------------ Menyimpan satu bulan

    /** Bulan yang sudah tercakup dalam saldo awal tidak boleh diisi lagi supaya tidak terhitung dua kali. */
    public static function termasukSaldoAwal(Carbon $periode): bool
    {
        $batas = Transaksi::where('sumber', 'saldo_awal')->max('tanggal');

        return $batas !== null && $periode->lte(Carbon::parse($batas));
    }

    /** Anggota yang sudah punya catatan pada bulan itu: [anggota_id => total]. */
    public static function sudahTercatat(Carbon $periode): Collection
    {
        return Transaksi::where('sumber', '!=', 'saldo_awal')->whereDate('periode', $periode)
            ->selectRaw('anggota_id, SUM(jumlah) as total')->groupBy('anggota_id')->pluck('total', 'anggota_id');
    }

    /**
     * Menyimpan isian satu bulan. Semua baris disimpan, atau tidak sama sekali. Anggota yang sudah punya
     * catatan pada bulan itu dilewati, jadi file yang sama aman diimpor ulang.
     *
     * @param  array<int, array<string, mixed>>  $baris  anggota_id (id, "baru", atau "lewati"), nama, dan kolom KOLOM
     * @return array{disimpan: int, dilewati: int}
     */
    public static function simpanBulan(TahunBuku $tahun, Carbon $periode, array $baris, string $metode, ?int $userId): array
    {
        if (self::termasukSaldoAwal($periode)) {
            self::gagal($periode->translatedFormat('F Y').' sudah termasuk dalam saldo awal, jadi tidak bisa diisi lagi.');
        }

        return DB::transaction(function () use ($tahun, $periode, $baris, $metode, $userId) {
            $tercatat = self::sudahTercatat($periode);
            $tanggal = $periode->copy()->endOfMonth()->startOfDay()->min(today());
            $galat = [];
            $dipakai = [];
            $hasil = ['disimpan' => 0, 'dilewati' => 0];

            foreach ($baris as $b) {
                $isi = [];
                foreach (array_keys(self::KOLOM) as $kolom) {
                    $isi[$kolom] = (int) ($b[$kolom] ?? 0);
                }
                $pilihan = (string) ($b['anggota_id'] ?? '');
                if (array_sum($isi) === 0 || $pilihan === 'lewati') {
                    continue;
                }

                $nama = trim((string) ($b['nama'] ?? ''));
                if ($pilihan === 'baru' && $nama !== '') {
                    $anggota = Anggota::daftarkan([
                        'nama' => $nama, 'status' => 'aktif', 'tanggal_masuk' => $periode->toDateString(),
                        'bayar_wajib' => $metode, 'bayar_manasuka' => $metode, 'bayar_pinjaman' => $metode,
                    ]);
                } elseif (! ($anggota = Anggota::find((int) $pilihan))) {
                    $galat[] = ($nama ?: 'Satu baris').': pilih anggotanya, "anggota baru", atau "lewati".';

                    continue;
                }

                if (isset($dipakai[$anggota->id])) {
                    $galat[] = $anggota->nama.' dipilih di dua baris.';

                    continue;
                }
                $dipakai[$anggota->id] = true;

                if (isset($tercatat[$anggota->id])) {
                    $hasil['dilewati']++;

                    continue;
                }

                $saldo = Keuangan::saldoAnggota($anggota->id);
                foreach (['wajib', 'manasuka'] as $pos) {
                    if ($isi['tarik_'.$pos] > 0 && $isi['tarik_'.$pos] > $saldo[$pos] + $isi[$pos]) {
                        $galat[] = $anggota->nama.': tarik simpanan '.$pos.' melebihi saldo.';
                    }
                }

                $dasar = [
                    'anggota_id' => $anggota->id, 'tanggal' => $tanggal->toDateString(),
                    'periode' => $periode->toDateString(), 'user_id' => $userId,
                ];
                $setoran = $dasar + ['sumber' => 'tagihan', 'metode' => $metode];
                $lain = $dasar + ['sumber' => 'manual'];

                self::catat($setoran, 'simpanan_wajib', $isi['wajib']);
                self::catat($setoran, 'simpanan_manasuka', $isi['manasuka']);
                self::catat($lain, 'tarik_wajib', $isi['tarik_wajib']);
                self::catat($lain, 'tarik_manasuka', $isi['tarik_manasuka']);
                $pinjamanBaru = $isi['pinjaman_baru'] > 0
                    ? self::buatPinjaman($anggota->id, $tanggal, $isi['pinjaman_baru'], 0, $tahun)
                    : null;
                self::catat($lain + ['pinjaman_id' => $pinjamanBaru?->id], 'pinjaman', $isi['pinjaman_baru']);
                self::catat($lain + ['pinjaman_id' => $pinjamanBaru?->id, 'metode' => 'setor'], 'provisi', $isi['provisi']);

                [$pinjamanId, $sisa] = self::bayarPinjaman($setoran, $isi['angsuran']);
                if ($sisa > 0) {
                    $galat[] = $anggota->nama.': angsuran lebih besar '.rupiah($sisa).' dari sisa pinjaman yang tercatat. Isi "Pinjaman baru" di baris ini, atau catat pinjamannya lebih dulu.';
                }
                self::catat($setoran + ['pinjaman_id' => $pinjamanId], 'jasa', $isi['jasa']);

                $hasil['disimpan']++;
            }

            if ($galat !== []) {
                self::gagal(...$galat);
            }

            return $hasil;
        });
    }

    /**
     * Membagi angsuran ke pinjaman aktif anggota, yang paling lama lebih dulu.
     *
     * @return array{0: ?int, 1: int} pinjaman pertama yang masih aktif, dan angsuran yang tidak punya pinjaman
     */
    private static function bayarPinjaman(array $dasar, int $jumlah): array
    {
        $aktif = Pinjaman::where('anggota_id', $dasar['anggota_id'])->where('status', 'aktif')
            ->denganTerbayar()->orderBy('tanggal')->orderBy('id')->get();
        $pertama = $aktif->first()?->id;

        foreach ($aktif as $pinjaman) {
            $bayar = min($jumlah, $pinjaman->sisa);
            if ($bayar > 0) {
                self::catat($dasar + ['pinjaman_id' => $pinjaman->id], 'angsuran', $bayar);
                $pinjaman->segarkanStatus();
                $jumlah -= $bayar;
            }
        }

        return [$pertama, $jumlah];
    }

    private static function buatPinjaman(int $anggotaId, Carbon $tanggal, int $pokok, int $angsuran, TahunBuku $tahun): Pinjaman
    {
        // shortcut: data lama tidak mencatat tenor; jika angsurannya belum diketahui dianggap 10 bulan.
        $angsuran = $angsuran > 0 ? $angsuran : (int) ceil($pokok / 10);

        return Pinjaman::cairkan([
            'anggota_id' => $anggotaId, 'tanggal' => $tanggal->toDateString(), 'pokok' => $pokok,
            'tenor' => max(1, min(120, (int) ceil($pokok / $angsuran))), 'angsuran_pokok' => $angsuran,
            'jasa_persen' => $tahun->jasa_persen, 'jasa_metode' => $tahun->jasa_metode,
        ]);
    }

    private static function catat(array $dasar, string $jenis, int $jumlah): void
    {
        if ($jumlah > 0) {
            Transaksi::create($dasar + ['jenis' => $jenis, 'jumlah' => $jumlah]);
        }
    }

    // ------------------------------------------------------------------ Buku Excel KGB satu tahun

    /** Buku KGB hanya bisa diimpor ke data yang masih kosong, supaya tidak bercampur atau terhitung dua kali. */
    public static function bisaImporBuku(): bool
    {
        return ! Anggota::exists() && ! Transaksi::exists() && ! KasLain::exists();
    }

    /**
     * Mengimpor buku Excel KGB satu tahun (sheet INPUT, REKAP, NERACA, BOP): anggota, saldo awal, transaksi
     * 12 bulan, kas lain-lain, saldo awal neraca, lalu menyiapkan tahun buku berikutnya.
     *
     * @return array{anggota: int, tahun: string, selisih: array<int, string>} selisih: pos yang tidak sama dengan sheet NERACA
     */
    public static function imporBuku(string $path, ?int $userId): array
    {
        if (! self::bisaImporBuku()) {
            self::gagal('Buku KGB hanya bisa diimpor saat data anggota, transaksi, dan kas masih kosong.');
        }

        $buku = self::buka($path, ['INPUT', 'REKAP', 'NERACA', 'BOP ']);
        [$input, $rekap, $neraca, $bop] = array_map(
            fn (string $nama) => $buku->getSheetByName($nama) ?? self::gagal('Sheet "'.trim($nama).'" tidak ada di file ini.'),
            ['INPUT', 'REKAP', 'NERACA', 'BOP ']
        );

        $tahunAwal = (int) self::sel($neraca, 'D3');
        if (trim((string) self::sel($input, 'C10')) !== 'Nama' || $tahunAwal < 2000) {
            self::gagal('Susunan file tidak sama dengan buku KGB.');
        }
        $pos = [];
        for ($r = 5; $r <= 22; $r++) {
            $pos[trim((string) self::sel($neraca, 'B'.$r))] = array_map(
                fn (string $k) => self::angka($neraca, $k.$r),
                ['awal' => 'C', 'masuk' => 'D', 'keluar' => 'E', 'akhir' => 'F']
            );
        }
        foreach (['Dana Sosial', 'Cadangan', 'Modal Warung KGB', 'Pinjaman di Luar Anggota', 'Pinjaman Paket Munggahan'] as $nama) {
            if (! isset($pos[$nama])) {
                self::gagal('Baris "'.$nama.'" tidak ada di sheet NERACA.');
            }
        }

        return DB::transaction(function () use ($input, $rekap, $bop, $neraca, $pos, $tahunAwal, $userId) {
            $mulai = Carbon::create($tahunAwal, 4, 1);
            $contoh = TahunBuku::where('aktif', true)->latest('mulai')->first();
            $tahun = TahunBuku::whereDate('mulai', $mulai)->first()
                ?? ($contoh ? $contoh->replicate(['aktif']) : new TahunBuku);
            $tahun->fill([
                'nama' => $tahunAwal.'/'.($tahunAwal + 1),
                'mulai' => $mulai->toDateString(), 'selesai' => $mulai->copy()->addYear()->subDay()->toDateString(),
                // Tambahan dana sosial dan cadangan tahun itu berasal dari SHU tahun sebelumnya yang tidak ada di aplikasi.
                'awal_dana_sosial' => $pos['Dana Sosial']['awal'] + $pos['Dana Sosial']['masuk'],
                'awal_cadangan' => $pos['Cadangan']['awal'] + $pos['Cadangan']['masuk'],
                'awal_modal_warung' => $pos['Modal Warung KGB']['awal'],
                'awal_pinjaman_luar' => $pos['Pinjaman di Luar Anggota']['awal'],
                'awal_paket_munggahan' => $pos['Pinjaman Paket Munggahan']['awal'],
            ])->save();
            $tahun->refresh();

            $jumlahAnggota = self::imporAnggota($input, $rekap, $tahun, $userId);
            self::imporKas($bop, $neraca, $pos, $tahun);

            $berikut = $mulai->copy()->addYear();
            TahunBuku::query()->update(['aktif' => false]);
            $baru = TahunBuku::whereDate('mulai', $berikut)->first() ?? $tahun->replicate(['aktif']);
            $baru->fill([
                'nama' => $berikut->year.'/'.($berikut->year + 1),
                'mulai' => $berikut->toDateString(), 'selesai' => $berikut->copy()->addYear()->subDay()->toDateString(),
                'aktif' => true,
            ] + Keuangan::saldoAwalBerikutnya($tahun))->save();

            $hitung = Keuangan::neraca($tahun);
            $baris = $hitung['sumber'] + $hitung['posisi'];
            $selisih = [];
            foreach (['Simpanan Pokok', 'Simpanan Wajib', 'Simpanan Manasuka', 'Dana Sosial', 'Cadangan', 'Pinjaman Modal Anggota', 'Modal Warung KGB', 'Pinjaman di Luar Anggota', 'Pinjaman Paket Munggahan'] as $nama) {
                if (isset($pos[$nama]) && abs($baris[$nama]['akhir'] - $pos[$nama]['akhir']) > 1) {
                    $selisih[] = $nama.': di buku '.rupiah($pos[$nama]['akhir']).', di aplikasi '.rupiah($baris[$nama]['akhir']);
                }
            }

            return ['anggota' => $jumlahAnggota, 'tahun' => $tahun->nama, 'selisih' => $selisih];
        });
    }

    /** Sheet INPUT berisi 12 blok bulan (April sampai Maret), masing-masing 110 baris; nomor anggota di kolom B. */
    private static function imporAnggota(Worksheet $input, Worksheet $rekap, TahunBuku $tahun, ?int $userId): int
    {
        $bulan = $tahun->bulan();
        $awal = $tahun->mulai->copy()->subDay();
        $jumlah = 0;

        for ($i = 0; $i < 100; $i++) {
            $baris = 11 + $i;
            $nomor = (int) self::sel($input, 'B'.$baris);
            $nama = trim((string) self::sel($input, 'C'.$baris));
            if ($nomor < 1 || $nama === '') {
                continue;
            }

            $data = [];
            foreach (array_keys($bulan) as $n) {
                $r = $baris + 110 * $n;
                if ((int) self::sel($input, 'B'.$r) !== $nomor) {
                    self::gagal('Susunan sheet INPUT berubah di baris '.$r.' (nomor anggota tidak cocok).');
                }
                foreach (['F', 'G', 'H', 'J', 'L', 'M', 'N', 'P', 'R', 'S', 'T', 'V', 'X', 'Y', 'AA'] as $k) {
                    $data[$n][$k] = self::angka($input, $k.$r, true);
                }
            }
            $pokok = ['awal' => self::angka($rekap, 'C'.$baris), 'masuk' => self::angka($rekap, 'D'.$baris), 'keluar' => self::angka($rekap, 'E'.$baris)];
            if (array_filter($pokok) === [] && array_filter($data, fn (array $d) => array_filter($d) !== []) === []) {
                continue;
            }

            $akhir = $data[11];
            $caraBayar = fn (string $kolomGaji): string => $akhir[$kolomGaji] > 0 ? 'potong_gaji' : 'setor';
            // Anggota tanpa simpanan pokok awal baru masuk di tengah tahun, pada bulan pertama yang berisi angka.
            $pertama = array_key_first(array_filter($data, fn (array $d) => array_filter($d) !== [])) ?? 0;
            $anggota = Anggota::daftarkan([
                'nomor' => $nomor, 'nama' => $nama, 'status' => 'aktif',
                'tanggal_masuk' => ($pokok['awal'] > 0 ? $awal : $bulan[$pertama])->toDateString(),
                'setoran_manasuka' => max(0, $akhir['M'] + $akhir['N']),
                'bayar_wajib' => $caraBayar('G'), 'bayar_manasuka' => $caraBayar('M'), 'bayar_pinjaman' => $caraBayar('S'),
            ]);
            $jumlah++;

            $dasarAwal = ['anggota_id' => $anggota->id, 'tanggal' => $awal->toDateString(), 'periode' => $awal->copy()->startOfMonth()->toDateString(), 'sumber' => 'saldo_awal', 'keterangan' => 'Saldo awal dari buku KGB', 'user_id' => $userId];
            // Saldo di buku ada yang minus; dicatat sebagai penarikan supaya totalnya tetap sama.
            foreach (['pokok' => $pokok['awal'], 'wajib' => $data[0]['F'], 'manasuka' => $data[0]['L']] as $jenis => $nilai) {
                self::catat($dasarAwal, ($nilai < 0 ? 'tarik_' : 'simpanan_').$jenis, abs($nilai));
            }
            $angsuranRutin = (int) (collect($data)->map(fn (array $d) => $d['S'] + $d['T'])->filter(fn (int $v) => $v > 0)->last() ?? 0);
            $saldoPinjaman = $data[0]['R'];
            if ($saldoPinjaman > 0) {
                $pinjaman = self::buatPinjaman($anggota->id, $awal, $saldoPinjaman, $angsuranRutin, $tahun);
                self::catat($dasarAwal + ['pinjaman_id' => $pinjaman->id], 'pinjaman', $saldoPinjaman);
            } else {
                self::catat($dasarAwal, 'angsuran', abs($saldoPinjaman));
            }

            foreach ($bulan as $n => $b) {
                $d = $data[$n];
                $tanggal = $b->copy()->endOfMonth()->startOfDay();
                $dasar = ['anggota_id' => $anggota->id, 'tanggal' => $tanggal->toDateString(), 'periode' => $b->toDateString(), 'user_id' => $userId];
                $lain = $dasar + ['sumber' => 'manual'];
                if ($n === 0) {
                    self::catat($lain, 'simpanan_pokok', $pokok['masuk']);
                }
                if ($n === 11) {
                    self::catat($lain, 'tarik_pokok', $pokok['keluar']);
                }
                self::catat($lain, 'tarik_wajib', $d['J']);
                self::catat($lain, 'tarik_manasuka', $d['P']);
                if ($d['V'] > 0) {
                    $pinjaman = self::buatPinjaman($anggota->id, $tanggal, $d['V'], $angsuranRutin, $tahun);
                    self::catat($lain + ['pinjaman_id' => $pinjaman->id], 'pinjaman', $d['V']);
                }
                self::catat($lain + ['metode' => 'setor'], 'provisi', $d['AA']);

                foreach (['potong_gaji' => ['G', 'M', 'S', 'X'], 'setor' => ['H', 'N', 'T', 'Y']] as $metode => [$wajib, $manasuka, $angsuran, $jasa]) {
                    $setoran = $dasar + ['sumber' => 'tagihan', 'metode' => $metode];
                    self::catat($setoran, 'simpanan_wajib', $d[$wajib]);
                    self::catat($setoran, 'simpanan_manasuka', $d[$manasuka]);
                    [$pinjamanId, $sisa] = self::bayarPinjaman($setoran, $d[$angsuran]);
                    // Angsuran yang melebihi pinjaman tercatat tetap disimpan supaya totalnya sama dengan buku.
                    self::catat($setoran, 'angsuran', $sisa);
                    self::catat($setoran + ['pinjaman_id' => $pinjamanId], 'jasa', $d[$jasa]);
                }
            }

            $tutup = Keuangan::saldoAnggota($anggota->id);
            if ($tutup['simpanan'] <= 0 && $tutup['pinjaman'] <= 0) {
                $anggota->update(['status' => 'keluar']);
            }
        }

        return $jumlah;
    }

    /** Biaya usaha dari sheet BOP; laba warung, modal, dan dana lain dari total setahun di sheet NERACA. */
    private static function imporKas(Worksheet $bop, Worksheet $neraca, array $pos, TahunBuku $tahun): void
    {
        $kas = function (Carbon $tanggal, string $tipe, string $kategori, string $keterangan, int $jumlah): void {
            if ($jumlah > 0) {
                KasLain::create(['tanggal' => $tanggal->toDateString()] + compact('tipe', 'kategori', 'keterangan', 'jumlah'));
            }
        };

        $bulan = $tahun->mulai->copy();
        for ($r = 4; $r <= 28; $r++) {
            $nama = trim((string) self::sel($bop, 'E'.$r));
            $nomorBulan = self::BULAN[strtolower(trim((string) self::sel($bop, 'C'.$r)))] ?? null;
            // Baris pertama buku tertulis "Maret" sebelum Juli: itu awal tahun buku, bukan Maret tahun depannya.
            if ($nomorBulan && $r > 4) {
                $bulan = Carbon::create($nomorBulan >= 4 ? $tahun->mulai->year : $tahun->mulai->year + 1, $nomorBulan, 1);
            }
            if ($nama === '') {
                continue;
            }
            $kategori = match (true) {
                str_contains(strtolower($nama), 'konsumsi') => 'Konsumsi rapat',
                str_contains(strtolower($nama), 'transport') => 'Transportasi',
                str_contains(strtolower($nama), 'servis') => 'Servis dan perawatan inventaris',
                str_contains(strtolower($nama), 'rekap') => 'Rekap buku kas',
                str_contains(strtolower($nama), 'charger') => 'Perlengkapan kantor',
                default => 'Pengeluaran lain-lain',
            };
            $hari = max(1, min((int) self::sel($bop, 'D'.$r), $bulan->daysInMonth));
            $kas($bulan->copy()->day($hari), 'biaya', $kategori, $nama, self::angka($bop, 'F'.$r));
        }

        $tutup = $tahun->selesai;
        $ket = 'Total setahun dari sheet NERACA';
        $kas($tutup, 'pendapatan', 'Laba warung KGB', $ket, self::angka($neraca, 'C27'));
        $kas($tutup, 'pendapatan', 'Pengembalian modal warung KGB', $ket, $pos['Modal Warung KGB']['masuk']);
        $kas($tutup, 'biaya', 'Modal warung KGB', $ket, $pos['Modal Warung KGB']['keluar']);
        $kas($tutup, 'pendapatan', 'Pengembalian pinjaman di luar anggota', $ket, $pos['Pinjaman di Luar Anggota']['masuk']);
        $kas($tutup, 'biaya', 'Pinjaman di luar anggota', $ket, $pos['Pinjaman di Luar Anggota']['keluar']);
        $kas($tutup, 'biaya', 'Pinjaman paket munggahan', $ket, $pos['Pinjaman Paket Munggahan']['keluar']);
        $kas($tutup, 'biaya', 'Dana sosial', $ket, $pos['Dana Sosial']['keluar']);
    }

    // ------------------------------------------------------------------ Pembaca Excel

    private static function buka(string $path, ?array $sheet = null): Spreadsheet
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            if ($sheet) {
                $reader->setLoadSheetsOnly($sheet);
            }

            return $reader->load($path);
        } catch (Throwable $e) {
            report($e);
            self::gagal('File Excel tidak bisa dibaca. Pastikan formatnya .xlsx.');
        }
    }

    /** Nilai sel; untuk rumus dipakai hasil hitung yang tersimpan di file. */
    private static function sel(Worksheet $sheet, string $alamat): mixed
    {
        if (! $sheet->cellExists($alamat)) {
            return null;
        }
        $sel = $sheet->getCell($alamat);

        return $sel->isFormula() ? $sel->getOldCalculatedValue() : $sel->getValue();
    }

    /** Rupiah dari sel; teks atau kosong dianggap 0. Nilai minus hanya dipertahankan jika diminta. */
    private static function angka(Worksheet $sheet, string $alamat, bool $bolehMinus = false): int
    {
        $nilai = self::sel($sheet, $alamat);
        $nilai = is_numeric($nilai) ? (int) round((float) $nilai) : 0;

        return $bolehMinus ? $nilai : max(0, $nilai);
    }

    private static function gagal(string ...$pesan): never
    {
        throw ValidationException::withMessages(['impor' => $pesan]);
    }
}
