@extends('layouts.app')

@section('judul', 'Pinjaman Baru')
@section('keterangan', 'Anggota yang masih punya sisa pinjaman: jumlahnya otomatis ditambahkan ke pinjaman itu.')

@section('isi')
    <div class="grid gap-6 lg:grid-cols-3" x-data="{ pokok: @js((int) old('pokok', 0)), provisi: @js((int) old('provisi', 0)) }">
        <form method="POST" action="{{ route('pinjaman.store') }}" class="card lg:col-span-2">
            @csrf
            <div class="space-y-6 p-5 sm:p-6">
                <div>
                    <label class="label">Anggota peminjam</label>
                    <x-pilih-anggota :anggota="$anggota" :selected="$terpilih" />
                    @error('anggota_id') <p class="galat">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <label class="label">Jumlah pinjaman</label>
                        <x-rupiah name="pokok" required @nilai="pokok = $event.detail" />
                        @error('pokok') <p class="galat">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label">Provisi <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                        <x-rupiah name="provisi" @nilai="provisi = $event.detail" />
                        @error('provisi') <p class="galat">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tanggal" class="label">Tanggal pinjam</label>
                        <input id="tanggal" type="date" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
                        @error('tanggal') <p class="galat">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-5 py-4 sm:px-6">
                <a href="{{ route('pinjaman.index') }}" class="btn btn-ghost">Batal</a>
                <button class="btn btn-primary">Simpan pinjaman</button>
            </div>
        </form>

        {{-- Ringkasan pencairan --}}
        <div class="card h-fit overflow-hidden">
            <div class="bg-blue-600 p-5 text-white">
                <p class="text-sm text-blue-100">Uang diterima anggota</p>
                <p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums" x-text="rupiah(pokok - provisi)"></p>
            </div>
            <dl class="space-y-3 p-5 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Jumlah pinjaman</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(pokok)"></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Provisi (sekali, saat cair)</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(provisi)"></dd></div>
            </dl>
        </div>
    </div>
@endsection
