{{-- Tampil saat `php artisan down`. CSS ditulis di sini supaya halaman tetap rapi walau aset sedang dibangun ulang. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sedang Pemeliharaan · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; background: #f8fafc; color: #1e293b; font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; text-align: center; }
        main { width: 100%; max-width: 28rem; padding: 40px 28px; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 1px 3px rgb(15 23 42 / .06); }
        img { display: block; width: 64px; height: 64px; margin: 0 auto 20px; }
        .nama { font-size: 14px; font-weight: 600; color: #2563eb; }
        h1 { margin-top: 8px; font-size: 24px; line-height: 1.3; color: #0f172a; }
        .isi { margin-top: 12px; font-size: 15px; line-height: 1.6; color: #64748b; }
        a { display: inline-block; margin-top: 24px; padding: 10px 20px; border-radius: 8px; background: #2563eb; color: #fff; font-size: 14px; font-weight: 500; text-decoration: none; }
        a:hover { background: #1d4ed8; }
        a:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <img src="{{ asset('favicon.svg') }}" alt="">
        <p class="nama">{{ config('app.name') }}</p>
        <h1>Sedang dalam pemeliharaan</h1>
        <p class="isi">Aplikasi sementara tidak bisa dibuka karena sedang diperbaiki. Silakan coba lagi beberapa saat lagi.</p>
        <a href="">Muat ulang</a>
    </main>
</body>
</html>
