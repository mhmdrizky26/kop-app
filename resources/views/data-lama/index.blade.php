@extends('layouts.app')

@section('judul', 'Data Bulan Lama')
@section('keterangan', 'Masukkan catatan bulan-bulan yang sudah lewat, diketik sendiri atau diimpor dari Excel.')

@section('aksi')
    @include('partials.pilih-bulan', ['rute' => 'data-lama.index'])
@endsection

@section('isi')
    @php
        $kolom = \App\Services\ImporData::KOLOM;
        // Setelah gagal simpan, isian terakhir yang dipakai, bukan isi file lagi.
        $sudahDikirim = old('selesai') !== null;
    @endphp

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('data-lama.potongan') }}" enctype="multipart/form-data" class="card p-5">
            @csrf
            <h2 class="card-title">Impor potongan gaji (satu bulan)</h2>
            <p class="hint">File "Potongan Gaji …xlsx". Bulan dibaca dari isi file, lalu hasilnya diperiksa dulu di tabel bawah.</p>
            <label for="file-potongan" class="label mt-4">File Excel</label>
            <input id="file-potongan" type="file" name="file" accept=".xlsx" class="input" required>
            <button class="btn btn-primary mt-4">Baca file</button>
        </form>

        <form method="POST" action="{{ route('data-lama.buku') }}" enctype="multipart/form-data" class="card p-5" x-data="{ kirim: false }" @submit="kirim = true">
            @csrf
            <h2 class="card-title">Impor buku KGB (satu tahun)</h2>
            @if ($bisaImporBuku)
                <p class="hint">File "#KGB …xlsx": anggota, saldo awal, transaksi April sampai Maret, kas, dan saldo awal neraca. Dilakukan sekali, sebelum impor potongan gaji.</p>
                <label for="file-buku" class="label mt-4">File Excel</label>
                <input id="file-buku" type="file" name="file" accept=".xlsx" class="input" required>
                <button class="btn btn-primary mt-4" :disabled="kirim" x-text="kirim ? 'Sedang mengimpor, tunggu…' : 'Impor buku'">Impor buku</button>
            @else
                <p class="hint">Hanya bisa dilakukan saat data anggota, transaksi, dan kas masih kosong. Aplikasi ini sudah berisi data.</p>
            @endif
        </form>
    </div>

    @if ($saldoAwal)
        <div class="card mt-6 p-5 text-sm text-slate-600">{{ $periode->translatedFormat('F Y') }} sudah termasuk dalam saldo awal, jadi tidak bisa diisi lagi. Pilih bulan sesudahnya.</div>
    @elseif ($baris === [])
        <div class="card mt-6 p-5 text-sm text-slate-600">Belum ada anggota. Impor buku KGB atau file potongan gaji lebih dulu.</div>
    @else
        <form method="POST" action="{{ route('data-lama.simpan') }}" class="card mt-6"
            @submit="$el.querySelectorAll('input[type=hidden][name^=baris]').forEach((i) => i.disabled = i.value === '')">
            @csrf
            <input type="hidden" name="bulan" value="{{ $periode->format('Y-m') }}">
            <div class="card-head">
                <div>
                    <h2 class="card-title">{{ $dariFile ? 'Periksa isi file' : 'Isian' }} {{ $periode->translatedFormat('F Y') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Kosongkan yang tidak ada. Anggota yang sudah punya catatan bulan ini tidak diisi lagi; batalkan dulu lewat Tagihan atau Setor &amp; Tarik.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <label for="metode" class="text-sm text-slate-600">Cara bayar</label>
                    <select id="metode" name="metode" class="input w-auto">
                        @foreach (\App\Models\Transaksi::METODE as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('metode', 'potong_gaji') === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary">Simpan {{ $periode->translatedFormat('F Y') }}</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="tbl tbl-freeze">
                    <thead>
                        <tr>
                            <th class="no">No</th>
                            <th>Anggota</th>
                            @foreach ($kolom as $label)
                                <th class="num">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $i => $b)
                            @php
                                $pilihan = (string) old("baris.$i.anggota_id", $b['anggota_id']);
                                $total = $tercatat[(int) $pilihan] ?? null;
                            @endphp
                            @continue($dariFile && collect($b)->only(array_keys($kolom))->sum() === 0)
                            <tr>
                                <td class="no">{{ $loop->iteration }}</td>
                                <td class="min-w-56">
                                    <input type="hidden" name="baris[{{ $i }}][nama]" value="{{ $b['nama'] }}">
                                    <span class="block font-medium text-slate-900">{{ $b['nama'] }}</span>
                                    @if ($dariFile)
                                        <select name="baris[{{ $i }}][anggota_id]" class="input mt-1" aria-label="Anggota untuk {{ $b['nama'] }}">
                                            <option value="">Pilih anggota…</option>
                                            <option value="baru" @selected($pilihan === 'baru')>+ Anggota baru</option>
                                            <option value="lewati" @selected($pilihan === 'lewati')>Lewati baris ini</option>
                                            @foreach ($anggota as $a)
                                                <option value="{{ $a->id }}" @selected($pilihan === (string) $a->id)>{{ $a->kode }} · {{ $a->nama }}</option>
                                            @endforeach
                                        </select>
                                        @if ($b['cocok'] === 'mirip') <span class="badge badge-amber mt-1">Nama hanya mirip, periksa</span> @endif
                                        @if ($b['cocok'] === 'tidak') <span class="badge badge-rose mt-1">Nama tidak ditemukan</span> @endif
                                    @else
                                        <input type="hidden" name="baris[{{ $i }}][anggota_id]" value="{{ $b['anggota_id'] }}">
                                        <span class="block text-xs text-slate-500">{{ $b['kode'] }}</span>
                                    @endif
                                    @if ($total) <span class="badge badge-green mt-1">Sudah tercatat {{ rupiah($total) }}</span> @endif
                                </td>
                                @foreach ($kolom as $kunci => $label)
                                    <td class="num">
                                        @if ($total && ! $dariFile)
                                            <span class="text-slate-300">—</span>
                                        @else
                                            <x-rupiah name="baris[{{ $i }}][{{ $kunci }}]" :value="$sudahDikirim ? null : (($b[$kunci] ?? 0) ?: null)" ringkas class="min-w-32" role="group" aria-label="{{ $label }} {{ $b['nama'] }}" />
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <input type="hidden" name="selesai" value="1">
        </form>
    @endif
@endsection
