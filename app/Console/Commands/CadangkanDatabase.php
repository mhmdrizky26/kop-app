<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

#[Signature('db:cadangkan')]
#[Description('Mencadangkan database MySQL ke storage/app/private/cadangan dan membuang cadangan lama')]
class CadangkanDatabase extends Command
{
    private const SIMPAN_HARI = 30;

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));

        if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            $this->error('Pencadangan hanya untuk MySQL atau MariaDB.');

            return self::FAILURE;
        }

        $folder = storage_path('app/private/cadangan');
        File::ensureDirectoryExists($folder, 0700);
        $file = $folder.'/'.$db['database'].'-'.now()->format('Y-m-d-His').'.sql';

        // Kata sandi lewat variabel lingkungan supaya tidak terlihat di daftar proses.
        $hasil = Process::timeout(600)->env(['MYSQL_PWD' => (string) $db['password']])->run([
            config('koperasi.mysqldump'), '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
            '--single-transaction', '--no-tablespaces', '--result-file='.$file, $db['database'],
        ]);

        if ($hasil->failed()) {
            File::delete($file);
            $this->error('Pencadangan gagal: '.$hasil->errorOutput());

            return self::FAILURE;
        }

        foreach (File::files($folder) as $lama) {
            if ($lama->getExtension() === 'sql' && $lama->getMTime() < now()->subDays(self::SIMPAN_HARI)->getTimestamp()) {
                File::delete($lama->getPathname());
            }
        }

        $this->info('Cadangan tersimpan: '.$file);

        return self::SUCCESS;
    }
}
