<?php

namespace App\Models\Backup;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Satu jalan backup. Kolom `tahap` dan `persen` diperbarui selama proses
 * berjalan supaya dashboard bisa menampilkan progres langsung.
 */
class Jalan extends Model
{
    protected $table = 'backup_jalan';

    protected $guarded = ['id'];

    protected $casts = [
        'mulai_pada'       => 'datetime',
        'selesai_pada'     => 'datetime',
        'terenkripsi'      => 'boolean',
        'simpan_permanen'  => 'boolean',
        'log'              => 'array',
        'manifest_ringkas' => 'array',
        'persen'           => 'integer',
        'ukuran_byte'      => 'integer',
        'durasi_detik'     => 'integer',
    ];

    public const PROFIL = ['penuh' => 'Penuh', 'db' => 'Basis data saja', 'berkas' => 'Berkas saja'];

    public const SELESAI = ['sukses', 'sebagian', 'gagal', 'dibatalkan'];

    public function getRouteKeyName(): string
    {
        return 'kode';
    }

    public function salinan(): HasMany
    {
        return $this->hasMany(Salinan::class, 'jalan_id');
    }

    public function pemulai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dimulai_oleh');
    }

    public function berjalan(): bool
    {
        return in_array($this->status, ['antri', 'berjalan'], true);
    }

    /** Arsip lokal masih ada di disk dan boleh diunduh. */
    public function adaLokal(): bool
    {
        return $this->jalur_lokal !== null && is_file($this->jalur_lokal);
    }

    /** Tambahkan satu baris ke log tahap (disimpan langsung). */
    public function catat(string $pesan, ?int $persen = null): void
    {
        $log = $this->log ?? [];
        $log[] = ['w' => now()->toIso8601String(), 'p' => $pesan];
        $this->log = array_slice($log, -200);
        $this->tahap = mb_substr($pesan, 0, 120);
        if ($persen !== null) $this->persen = max(0, min(100, $persen));
        $this->save();
    }
}
