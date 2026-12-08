<?php

namespace App\Models\Mohis;

use App\Models\Concerns\BerpemilikPerusahaan;
use App\Models\Mohis\Concerns\TanggalMurni;
use App\Models\Scopes\MilikPerusahaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kasus Penyakit Akibat Kerja — tujuh langkah Perpres 7/2019 dan
 * Permenkes 11/2022. Diagnosis dan catatan langkah terenkripsi.
 */
#[ScopedBy(MilikPerusahaan::class)]
class Pak extends Model
{
    use BerpemilikPerusahaan, TanggalMurni;

    /** Kolom DATE yang dirapikan menjadi 'Y-m-d' sebelum disimpan. */
    public const TANGGAL = ['tanggal'];

    public const PAK = 'CONFIRMED_PAK';
    public const BUKAN = 'NON_PAK';
    public const RUJUK = 'REFERRED';

    public const KEPUTUSAN = [
        self::PAK => 'Ditetapkan PAK',
        self::BUKAN => 'Bukan PAK',
        self::RUJUK => 'Dirujuk ke spesialis okupasi',
    ];

    /** Padanan status kasus di OHSEC Statistik (FR PAK). */
    public const KE_STATISTIK = [self::PAK => 'ditetapkan', self::BUKAN => 'bukan_pak', self::RUJUK => 'dugaan'];

    public const KELOMPOK = [
        'I — Pajanan faktor dalam aktivitas pekerjaan',
        'II — Sistem target organ',
        'III — Kanker akibat kerja',
        'IV — Penyakit spesifik lainnya',
    ];

    public const LANGKAH = [
        1 => 'Diagnosis klinis',
        2 => 'Pajanan di tempat kerja',
        3 => 'Hubungan pajanan dengan diagnosis',
        4 => 'Besarnya pajanan',
        5 => 'Faktor individu',
        6 => 'Pajanan di luar pekerjaan',
        7 => 'Keputusan PAK / bukan PAK',
    ];

    protected $table = 'mohis_pak';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'ditetapkan_pada' => 'datetime', 'diagnosis' => 'encrypted',
            'langkah' => 'encrypted:array', 'pajanan' => 'array', 'langkah_selesai' => 'integer'];
    }

    public function pekerja(): BelongsTo
    {
        return $this->belongsTo(Pekerja::class, 'pekerja_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Jumlah langkah 1–6 yang sudah terisi; langkah 7 adalah penetapan. */
    public function hitungLangkah(): int
    {
        $l = $this->langkah ?? [];
        $n = 0;
        if (trim((string) $this->diagnosis) !== '') $n++;
        if (!empty($this->pajanan)) $n++;
        foreach ([3, 4, 5, 6] as $i) {
            if (trim((string) ($l[$i] ?? '')) !== '') $n++;
        }

        return $n + ($this->keputusan && $this->status === 'ditetapkan' ? 1 : 0);
    }
}
