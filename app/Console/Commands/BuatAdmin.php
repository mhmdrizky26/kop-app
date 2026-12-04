<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Signature('admin:buat {username=admin : Nama pengguna admin} {--nama= : Nama lengkap}')]
#[Description('Membuat akun admin, atau mengganti kata sandi admin yang sudah ada')]
class BuatAdmin extends Command
{
    public function handle(): int
    {
        $username = trim($this->argument('username'));
        $akun = User::where('username', $username)->first();

        if ($akun && ! $akun->isAdmin()) {
            $this->error("Nama pengguna {$username} sudah dipakai akun lain yang bukan admin.");

            return self::FAILURE;
        }

        $validator = Validator::make([
            'username' => $username,
            'password' => $this->secret('Kata sandi (minimal 8 karakter)'),
            'password_confirmation' => $this->secret('Ulangi kata sandi'),
        ], [
            'username' => ['required', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed', Rule::notIn(['password'])],
        ], ['password.not_in' => 'Kata sandi "password" terlalu mudah ditebak.']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $galat) {
                $this->error($galat);
            }

            return self::FAILURE;
        }

        User::updateOrCreate(['username' => $username], [
            'name' => $this->option('nama') ?: ($akun->name ?? 'Admin'),
            'password' => $validator->validated()['password'],
            'role' => 'admin',
        ]);

        $this->info($akun ? "Kata sandi admin {$username} diganti." : "Akun admin {$username} dibuat.");

        return self::SUCCESS;
    }
}
