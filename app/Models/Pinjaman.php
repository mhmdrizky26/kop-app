<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pinjaman extends Model
{
    protected $table = 'pinjaman';

    protected $fillable = [
        'anggota_id', 'tanggal', 'pokok', 'tenor', 'angsuran_pokok',
        'jasa_persen', 'jasa_metode', 'provisi', 'status', 'keterangan',
    ];

    /** Kolom rencana angsuran tidak lagi diisi dari form: cicilan dan jasa dicatat manual saat membayar. */
    protected $attributes = [
        'tenor' => 0, 'angsuran_pokok' => 0, 'jasa_persen' => 0, 'jasa_metode' => 'tetap',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jasa_persen' => 'float'];
    }

    /**
     * Mencairkan pinjaman. Anggota yang masih punya pinjaman berjalan tidak mendapat pinjaman kedua:
     * jumlah dan provisinya ditambahkan ke pinjaman itu, tanggal awalnya tetap.
     *
     * @param  array{anggota_id: int|string, tanggal: string, pokok: int, provisi?: int}  $data
     */
    public static function cairkan(array $data): self
    {
        $berjalan = static::where('anggota_id', $data['anggota_id'])->where('status', 'aktif')
            ->orderBy('tanggal')->orderBy('id')->first();

        if (! $berjalan) {
            return static::create($data);
        }

        $berjalan->increment('pokok', $data['pokok'], ['provisi' => $berjalan->provisi + ($data['provisi'] ?? 0)]);

        return $berjalan;
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class);
    }

    /** Memuat total angsuran pokok yang sudah dibayar sebagai kolom "terbayar". */
    public function scopeDenganTerbayar($query)
    {
        return $query->withSum(['transaksi as terbayar' => fn ($q) => $q->where('jenis', 'angsuran')], 'jumlah');
    }

    public function getTerbayarAttribute($nilai): int
    {
        if (array_key_exists('terbayar', $this->attributes)) {
            return (int) $nilai;
        }

        return (int) $this->transaksi()->where('jenis', 'angsuran')->sum('jumlah');
    }

    public function getSisaAttribute(): int
    {
        return max(0, (int) $this->pokok - $this->terbayar);
    }

    public function getPersenLunasAttribute(): int
    {
        return $this->pokok > 0 ? (int) min(100, round($this->terbayar / $this->pokok * 100)) : 0;
    }

    /** Menyesuaikan status aktif/lunas setelah ada pembayaran atau pembatalan. */
    public function segarkanStatus(): void
    {
        unset($this->attributes['terbayar']);
        $status = $this->sisa <= 0 ? 'lunas' : 'aktif';
        if ($status !== $this->status) {
            $this->update(['status' => $status]);
        }
    }
}
