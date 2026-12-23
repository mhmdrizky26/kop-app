<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Masuk') · {{ config('app.name') }}</title>
    {{-- Pratinjau saat alamat aplikasi dibagikan (WhatsApp dan lainnya). Tautan halaman mana pun berakhir di halaman masuk. --}}
    @php $deskripsi = 'Aplikasi '.config('koperasi.nama').': anggota melihat buku tabungan, simpanan, dan pinjaman; pengurus mencatat tagihan dan laporan.'; @endphp
    <meta name="description" content="{{ $deskripsi }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ config('app.name') }}">
    <meta property="og:description" content="{{ $deskripsi }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta property="og:image:width" content="256">
    <meta property="og:image:height" content="256">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
    <div class="flex min-h-dvh flex-col lg:grid lg:grid-cols-2">
        {{-- Pengenal aplikasi: sisi kiri di layar lebar, kepala halaman di HP --}}
        <div class="relative overflow-hidden bg-linear-to-br from-blue-500 to-blue-700 px-6 pt-8 pb-16 text-white lg:flex lg:flex-col lg:justify-between lg:bg-blue-600 lg:bg-none lg:p-12">
            <div class="absolute -top-24 -right-24 size-64 rounded-full bg-white/10 lg:size-96"></div>
            <div class="absolute -bottom-32 -left-16 size-56 rounded-full bg-white/5 lg:size-80"></div>
            <x-logo terang class="absolute right-5 -bottom-6 size-36 rotate-6 opacity-15 shadow-none lg:hidden" />
            <div class="relative flex items-center gap-3">
                <x-logo terang class="size-10" />
                <span class="text-base font-semibold">{{ config('app.name') }}</span>
            </div>
            <div class="relative mt-8 lg:mt-0">
                <p class="text-xs font-semibold tracking-[0.2em] text-blue-100 uppercase">Koperasi simpan pinjam</p>
                <p class="mt-3 text-4xl leading-[0.95] font-black tracking-tighter lg:mt-4 lg:text-7xl lg:leading-[0.9] xl:text-8xl">Setiap rupiah,<br>tercatat.</p>
            </div>
            <div class="relative hidden items-center justify-between gap-4 border-t border-white/15 pt-6 text-sm text-blue-100 lg:flex">
                <span class="flex items-center gap-2"><x-icon name="lock" class="size-4" /> Setiap anggota hanya melihat datanya sendiri</span>
                <span class="text-blue-200">© {{ now()->year }}</span>
            </div>
        </div>

        {{-- Sisi kanan: form masuk --}}
        <div class="relative -mt-8 flex flex-1 items-start justify-center rounded-t-3xl bg-white px-6 pt-8 pb-10 shadow-[0_-8px_24px_rgb(15_23_42/0.12)] sm:px-8 lg:mt-0 lg:items-center lg:rounded-none lg:bg-transparent lg:py-10 lg:shadow-none">
            {{-- Card hanya di layar lebar; di HP lembar putih di atas sudah menjadi card. Gayanya sama dengan .card. --}}
            <div class="w-full max-w-sm lg:max-w-md lg:rounded-2xl lg:border lg:border-slate-200 lg:bg-white lg:p-8 lg:shadow-md lg:shadow-slate-300/40">
                {{-- Pilihan jenis akun --}}
                <nav class="mb-8 grid grid-cols-2 rounded-lg bg-slate-100 p-1 text-sm font-medium" aria-label="Jenis akun">
                    <a href="{{ route('login') }}" @class([
                        'rounded-md px-3 py-2 text-center transition',
                        'bg-white text-slate-900 shadow-sm' => request()->routeIs('login'),
                        'text-slate-500 hover:text-slate-800' => ! request()->routeIs('login'),
                    ]) @if (request()->routeIs('login')) aria-current="page" @endif>Anggota</a>
                    <a href="{{ route('login.pengurus') }}" @class([
                        'rounded-md px-3 py-2 text-center transition',
                        'bg-white text-slate-900 shadow-sm' => request()->routeIs('login.pengurus'),
                        'text-slate-500 hover:text-slate-800' => ! request()->routeIs('login.pengurus'),
                    ]) @if (request()->routeIs('login.pengurus')) aria-current="page" @endif>Pengurus</a>
                </nav>

                @yield('isi')
            </div>
        </div>
    </div>
</body>
</html>
