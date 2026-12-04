<?php

/*
 * Identitas koperasi untuk kop laporan cetak, PDF, dan Excel.
 */
return [
    'nama' => env('KOPERASI_NAMA', env('APP_NAME', 'Koperasi')),
    'alamat' => env('KOPERASI_ALAMAT', ''),
    'kota' => env('KOPERASI_KOTA', ''),

    // Program pencadang database untuk php artisan db:cadangkan; isi lokasi lengkapnya jika tidak ada di PATH.
    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),

];
