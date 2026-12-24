@extends('layouts.app')

@section('judul', 'Catat Penarikan')
@section('keterangan', 'Untuk anggota yang mengambil simpanannya. Semua setoran dicatat lewat Tagihan bulanan.')

@section('isi')
    @php
        $saldoJs = $saldo->map(fn ($s) => ['pokok' => $s['pokok'], 'wajib' => $s['wajib'], 'manasuka' => $s['manasuka'], 'pinjaman' => $s['pinjaman']]);
    @endphp
    <div class="grid gap-6 lg:grid-cols-3" x-data="{
            saldo: @js($saldoJs), anggota: @js(old('anggota_id', $terpilih)),
            kunci: @js(array_keys($simpanan)), tarik: @js((object) old('tarik', [])),
            get milik() { return this.saldo[this.anggota] ?? null },
            ada(k) { return !! this.milik && this.milik[k] > 0 },
            dipilih(k) { return k in this.tarik },
            pilih(k, ya) { if (ya) { this.tarik[k] = '' } else { delete this.tarik[k] } },
            isi(k, teks) { const angka = teks.replace(/\D/g, ''); this.tarik[k] = angka === '' ? '' : Number(angka) },
            tulis(n) { return n === '' || n === undefined ? '' : new Intl.NumberFormat('id-ID').format(n) },
            get semua() { const bisa = this.kunci.filter((k) => this.ada(k)); return bisa.length > 0 && bisa.every((k) => this.dipilih(k)) },
            pilihSemua(ya) { this.kunci.filter((k) => this.ada(k)).forEach((k) => { if (ya) { this.tarik[k] = this.milik[k] } else { delete this.tarik[k] } }) },
            get total() { return Object.values(this.tarik).reduce((t, n) => t + (Number(n) || 0), 0) },
            lebihBaris(k) { return !! this.milik && this.tarik[k] > this.milik[k] },
            get lebih() { return this.kunci.some((k) => this.lebihBaris(k)) },
            get habis() { return this.semua && this.kunci.every((k) => ! this.ada(k) || this.tarik[k] === this.milik[k]) },
        }">
        <form method="POST" action="{{ route('transaksi.store') }}" class="card lg:col-span-2"
            :data-konfirmasi="habis ? 'Tarik seluruh simpanan ' + rupiah(total) + '? Saldo simpanan anggota ini menjadi nol.' : null">
            @csrf
            <div class="space-y-6 p-5 sm:p-6">
                <div>
                    <label class="label">Anggota</label>
                    <x-pilih-anggota :anggota="$anggota" :selected="$terpilih" @anggota="if (anggota != $event.detail) { tarik = {} } anggota = $event.detail" />
                    @error('anggota_id') <p class="galat">{{ $message }}</p> @enderror
                </div>

                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="label">Simpanan yang ditarik</span>
                        <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" class="size-4 accent-blue-600" :checked="habis" :disabled="! milik" @change="pilihSemua($event.target.checked)">
                            Ambil semua
                        </label>
                    </div>
                    <div class="mt-2 space-y-2">
                        @foreach ($simpanan as $k => $label)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2" :class="dipilih('{{ $k }}') && 'border-blue-500 bg-blue-50'">
                                <label class="flex cursor-pointer items-center gap-2.5 text-sm">
                                    <input type="checkbox" class="size-4 accent-blue-600" :checked="dipilih('{{ $k }}')" :disabled="! ada('{{ $k }}')" @change="pilih('{{ $k }}', $event.target.checked)">
                                    <span>{{ $label }}</span>
                                </label>
                                <template x-if="dipilih('{{ $k }}')">
                                    <div class="flex w-full flex-wrap items-center justify-end gap-3 sm:w-auto">
                                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" class="size-4 accent-blue-600" :checked="tarik.{{ $k }} === milik?.{{ $k }}"
                                            @change="tarik.{{ $k }} = $event.target.checked ? milik.{{ $k }} : ''">
                                        Ambil semua
                                    </label>
                                    <div class="relative w-full sm:w-48">
                                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-400">Rp</span>
                                        <input type="text" inputmode="numeric" autocomplete="off" required aria-label="Jumlah {{ mb_strtolower($label) }}" class="input pl-9 text-right tabular-nums" placeholder="0"
                                            :value="tulis(tarik.{{ $k }})" @input="isi('{{ $k }}', $event.target.value); $event.target.value = tulis(tarik.{{ $k }})">
                                        <input type="hidden" name="tarik[{{ $k }}]" :value="tarik.{{ $k }}">
                                    </div>
                                    </div>
                                </template>
                                <p class="galat w-full" x-show="lebihBaris('{{ $k }}')" x-cloak>Melebihi saldo yang bisa ditarik.</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 flex items-baseline justify-between gap-3">
                        <span class="text-sm text-slate-500">Jumlah ditarik</span>
                        <span class="text-lg font-semibold text-slate-900 tabular-nums" x-text="rupiah(total)"></span>
                    </div>
                    <p class="hint">Simpanan pokok dan wajib biasanya hanya ditarik saat anggota keluar.</p>
                    <p class="galat" x-show="habis && milik?.pinjaman > 0" x-cloak>Anggota ini masih punya sisa pinjaman <span x-text="rupiah(milik?.pinjaman ?? 0)"></span>.</p>
                    @error('tarik') <p class="galat">{{ $message }}</p> @enderror
                    @error('tarik.*') <p class="galat">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="tanggal" class="label">Tanggal</label>
                        <input id="tanggal" type="date" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
                        @error('tanggal') <p class="galat">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="keterangan" class="label">Catatan <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                        <input id="keterangan" name="keterangan" value="{{ old('keterangan') }}" class="input" maxlength="255" placeholder="Contoh: untuk biaya sekolah anak">
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-5 py-4 sm:px-6">
                <a href="{{ route('transaksi.index') }}" class="btn btn-ghost">Batal</a>
                <button class="btn btn-primary" :disabled="lebih || total === 0">Simpan penarikan</button>
            </div>
        </form>

        {{-- Saldo anggota terpilih, supaya pengurus tidak perlu membuka halaman lain --}}
        <div class="card h-fit p-5">
            <h2 class="card-title">Saldo anggota</h2>
            <template x-if="!milik">
                <p class="mt-3 text-sm text-slate-500">Pilih anggota untuk melihat saldonya di sini.</p>
            </template>
            <template x-if="milik">
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Simpanan pokok</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(milik.pokok)"></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Simpanan wajib</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(milik.wajib)"></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Simpanan manasuka</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(milik.manasuka)"></dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-3"><dt class="text-slate-500">Sisa pinjaman</dt><dd class="font-medium text-slate-900 tabular-nums" x-text="rupiah(milik.pinjaman)"></dd></div>
                    <div class="rounded-lg bg-blue-50 px-3 py-2.5 text-blue-900" x-show="total > 0 && !lebih">
                        <span class="text-xs text-blue-700">Sisa simpanan setelah penarikan</span>
                        <p class="font-semibold tabular-nums" x-text="rupiah(milik.pokok + milik.wajib + milik.manasuka - total)"></p>
                    </div>
                </dl>
            </template>
        </div>
    </div>
@endsection
