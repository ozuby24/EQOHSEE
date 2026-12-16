<?php

namespace App\Models\Backup;

use App\Support\Backup\Tujuan\{AppsScript, GoogleDrive, Kontrak, Lokal, S3, Sftp};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tempat salinan arsip dikirim. Kredensial (refresh token Drive, kunci
 * S3, kunci SSH tujuan SFTP) disimpan dengan cast `encrypted:array` dan tidak pernah dikirim ke
 * peramban.
 */
class Tujuan extends Model
{
    protected $table = 'backup_tujuan';

    protected $guarded = ['id'];

    protected $hidden = ['kredensial'];

    protected $casts = [
        'aktif'      => 'boolean',
        'kredensial' => 'encrypted:array',
        'retensi'    => 'array',
        'diuji_pada' => 'datetime',
    ];

    public const JENIS = ['lokal' => 'Lokal VPS', 'gdrive' => 'Google Drive', 'gas' => 'Google Drive (Apps Script)', 's3' => 'S3 / Cloudflare R2', 'sftp' => 'Server lain (SFTP)'];

    /** Retensi bawaan per jenis (FSD: harian / mingguan / bulanan). */
    public const RETENSI_BAWAAN = [
        'lokal'  => ['harian' => 3,  'mingguan' => 0, 'bulanan' => 0],
        'gdrive' => ['harian' => 7,  'mingguan' => 4, 'bulanan' => 6],
        'gas'    => ['harian' => 7,  'mingguan' => 4, 'bulanan' => 6],
        's3'     => ['harian' => 14, 'mingguan' => 8, 'bulanan' => 12],
        'sftp'   => ['harian' => 14, 'mingguan' => 8, 'bulanan' => 12],
    ];

    public function salinan(): HasMany
    {
        return $this->hasMany(Salinan::class, 'tujuan_id');
    }

    public function penggerak(): Kontrak
    {
        return match ($this->jenis) {
            'gdrive' => new GoogleDrive($this),
            's3'     => new S3($this),
            'sftp'   => new Sftp($this),
            'gas'    => new AppsScript($this),
            default  => new Lokal($this),
        };
    }

    /** @return array{harian:int,mingguan:int,bulanan:int} */
    public function aturanRetensi(): array
    {
        $bawaan = self::RETENSI_BAWAAN[$this->jenis] ?? self::RETENSI_BAWAAN['lokal'];
        $r = is_array($this->retensi) ? $this->retensi : [];

        return [
            'harian'   => max(0, (int) ($r['harian'] ?? $bawaan['harian'])),
            'mingguan' => max(0, (int) ($r['mingguan'] ?? $bawaan['mingguan'])),
            'bulanan'  => max(0, (int) ($r['bulanan'] ?? $bawaan['bulanan'])),
        ];
    }
}
