<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Buku Tabungan Saya') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased">
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/90 backdrop-blur print:static">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('portal') }}" class="flex min-w-0 flex-1 items-center gap-3">
                <x-logo />
                <span class="truncate text-sm font-semibold text-slate-900">{{ config('app.name') }}</span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-ghost btn-sm" aria-label="Keluar"><x-icon name="logout" class="size-3.5" /> <span class="hidden sm:inline">Keluar</span></button>
            </form>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
        @include('partials.pesan')
        @yield('isi')
    </main>
</body>
</html>
