@extends('layouts.app')

@section('judul', 'Pinjaman')
@section('keterangan', 'Cicilan dan jasa dicatat manual lewat Tagihan Bulanan.')

@section('aksi')
    @can('ubah-data')
        <a href="{{ route('pinjaman.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Pinjaman baru</a>
    @endcan
@endsection

@section('isi')
    <div class="grid gap-4 sm:grid-cols-2">
        <x-stat utama label="Pinjaman beredar" :nilai="rupiah_singkat($beredar)" ikon="banknote" :catatan="rupiah($beredar)" />
        <x-stat label="Pinjaman aktif" :nilai="$jumlahAktif" ikon="users" catatan="Belum lunas" />
    </div>

    <div class="card mt-6">
        <form method="GET" class="card-head">
            <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                <div class="flex w-full gap-1 rounded-xl bg-slate-100 p-1 *:flex-1 *:text-center sm:w-auto sm:*:flex-none">
                    @foreach (['aktif' => 'Aktif', 'lunas' => 'Lunas', 'semua' => 'Semua'] as $kunci => $label)
                        <a href="{{ route('pinjaman.index', ['status' => $kunci, 'cari' => request('cari')]) }}" @class(['tab', 'tab-on' => $status === $kunci])>{{ $label }}</a>
                    @endforeach
                </div>
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="relative w-full sm:w-auto">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="size-4" /></span>
                    <input type="search" name="cari" value="{{ request('cari') }}" class="input w-full pl-9 sm:w-60" placeholder="Nama atau ID anggota" aria-label="Cari anggota">
                </div>
            </div>
            <p class="text-sm text-slate-500">{{ $pinjaman->count() }} pinjaman</p>
        </form>
        <div class="overflow-x-auto">
            <table class="tbl tbl-stack">
                <thead>
                    <tr>
                        <th class="no">No</th>
                        <th>Anggota</th>
                        <th>Tanggal pinjam</th>
                        <th class="num">Pinjaman</th>
                        <th class="num">Sisa</th>
                        <th class="w-40">Terbayar</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pinjaman as $p)
                        <tr>
                            <td class="no">{{ $loop->iteration }}</td>
                            <td>
                                <a href="{{ route('pinjaman.show', $p) }}" class="block min-w-0">
                                    <span class="block truncate font-medium text-slate-900 hover:text-blue-700">{{ $p->anggota->nama }}</span>
                                    <span class="text-xs text-slate-500">{{ $p->anggota->kode }}{{ $p->anggota->jabatan ? ' · '.$p->anggota->jabatan : '' }}</span>
                                </a>
                            </td>
                            <td class="whitespace-nowrap text-slate-500" data-label="Tanggal pinjam">{{ $p->tanggal->translatedFormat('j M Y') }}</td>
                            <td class="num" data-label="Pinjaman">{{ rupiah($p->pokok, false) }}</td>
                            <td class="num font-semibold text-slate-900" data-label="Sisa">{{ $p->status === 'lunas' ? 'Lunas' : rupiah($p->sisa, false) }}</td>
                            <td data-label="Terbayar">
                                <div class="flex w-1/2 items-center gap-2 md:w-auto">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width: {{ $p->persen_lunas }}%"></div></div>
                                    <span class="w-9 text-right text-xs text-slate-500 tabular-nums">{{ $p->persen_lunas }}%</span>
                                </div>
                            </td>
                            <td class="text-right max-md:pt-2"><a href="{{ route('pinjaman.show', $p) }}" class="btn btn-sm btn-ghost max-md:w-full">Rincian</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12 text-center text-slate-500">Tidak ada pinjaman pada kelompok ini.</td></tr>
                    @endforelse
                </tbody>
                @if ($pinjaman->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="3">Jumlah</td>
                            <td class="num" data-label="Pinjaman">{{ rupiah($pinjaman->sum('pokok'), false) }}</td>
                            <td class="num" data-label="Sisa">{{ rupiah($pinjaman->sum('sisa'), false) }}</td>
                            <td colspan="2" class="max-md:hidden"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
