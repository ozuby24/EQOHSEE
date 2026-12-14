<?php

namespace App\Support;

use App\Models\GeoBacaan;
use App\Models\GeoKejadian;
use App\Models\GeoLereng;
use App\Models\GeoTarp;

/**
 * TARP lereng (Update 72): dari tingkat kewaspadaan menjadi tindakan.
 *
 * Tindakan bawaan disusun dari praktik umum pemantauan lereng tambang
 * terbuka. Perusahaan menggantinya dengan TARP yang disahkan kajian
 * geotekniknya sendiri; yang bawaan hanya dipakai selama perusahaan
 * belum menetapkan miliknya.
 */
final class Tarp
{
    public const URUTAN = ['waspada' => 1, 'siaga' => 2, 'awas' => 3];

    public const LABEL = ['waspada' => 'Waspada', 'siaga' => 'Siaga', 'awas' => 'Awas'];

    public const PEMICU = [
        'laju' => 'Laju perpindahan',
        'gejala' => 'Gejala lapangan',
        'hujan' => 'Curah hujan',
        'manual' => 'Dinaikkan manual',
    ];

    /** Curah hujan harian yang memicu tingkat waspada, mm. */
    public const HUJAN_WASPADA_MM = 50.0;

    public const BAWAAN = [
        'waspada' => [
            'respons' => 240,
            'tindakan' => [
                'Geoteknik memeriksa lereng secara visual hari ini',
                'Frekuensi pembacaan alat dinaikkan menjadi harian',
                'Pengawas produksi dan operator di bawah lereng diberi tahu',
                'Drainase dan rembesan di sekitar lereng diperiksa',
            ],
        ],
        'siaga' => [
            'respons' => 60,
            'tindakan' => [
                'Akses ke bawah lereng dibatasi; hanya kegiatan yang disetujui',
                'Pembacaan alat dinaikkan menjadi tiap jam atau radar terus-menerus',
                'Garis batas dan rambu dipasang di zona bahaya',
                'KTT dan geoteknik senior diberi tahu',
                'Rencana evakuasi area diperiksa dan disiapkan',
            ],
        ],
        'awas' => [
            'respons' => 15,
            'tindakan' => [
                'Semua orang dan alat dikeluarkan dari zona bahaya',
                'Zona ditutup dengan penjagaan dan barikade',
                'KTT, ERT, dan manajemen diberi tahu segera',
                'Pemantauan terus-menerus dari jarak aman',
                'Penilaian ulang geoteknik sebelum zona dibuka kembali',
            ],
        ],
    ];

    /** @return array{tindakan:list<string>,respons:int,penanggungJawab:?string,khusus:bool} */
    public static function rencana(string $tingkat, ?int $companyId = null): array
    {
        $t = GeoTarp::withoutGlobalScopes()->where('company_id', $companyId)->where('tingkat', $tingkat)->first();

        return $t
            ? ['tindakan' => array_values($t->tindakan ?: []), 'respons' => $t->respons_menit, 'penanggungJawab' => $t->penanggung_jawab, 'khusus' => true]
            : ['tindakan' => self::BAWAAN[$tingkat]['tindakan'], 'respons' => self::BAWAAN[$tingkat]['respons'], 'penanggungJawab' => null, 'khusus' => false];
    }

    /** Tingkat dari satu pembacaan: gejala dan hujan tidak menunggu tinjauan. */
    public static function dariBacaan(GeoBacaan $b): ?array
    {
        if ($b->ada_gejala) return ['waspada', 'gejala', mb_strimwidth((string) ($b->gejala ?: 'Gejala ditandai'), 0, 180, '…')];
        if ($b->curah_hujan_mm !== null && (float) $b->curah_hujan_mm >= self::HUJAN_WASPADA_MM) {
            return ['waspada', 'hujan', rtrim(rtrim(number_format((float) $b->curah_hujan_mm, 1, ',', ''), '0'), ',').' mm/hari'];
        }

        return null;
    }

    /** Tingkat dari laju perpindahan terhitung lereng. */
    public static function dariLaju(GeoLereng $l): ?array
    {
        $g = $l->gerakan(GeoBacaan::withoutGlobalScopes()->where('geo_lereng_id', $l->id)->get());

        return isset(self::URUTAN[$g['tingkat']])
            ? [$g['tingkat'], 'laju', number_format((float) $g['laju'], 2, ',', '').' mm/hari']
            : null;
    }

    /**
     * Buka kejadian baru atau naikkan yang terbuka. Tidak pernah menurunkan:
     * penurunan hanya lewat penutupan oleh orang berwenang.
     */
    public static function picu(GeoLereng $l, string $tingkat, string $pemicu, ?string $nilai): ?GeoKejadian
    {
        $kini = now();
        $buka = GeoKejadian::withoutGlobalScopes()->where('geo_lereng_id', $l->id)->where('status', 'terbuka')->first();
        $rencana = self::rencana($tingkat, $l->company_id);
        $baru = array_map(fn ($t) => ['teks' => $t, 'tingkat' => $tingkat, 'selesai' => null, 'oleh' => null], $rencana['tindakan']);

        if ($buka) {
            if (self::URUTAN[$buka->tingkat] >= self::URUTAN[$tingkat]) return null;

            $riwayat = $buka->riwayat ?: [];
            $riwayat[] = ['waktu' => $kini->format('d M H:i'), 'teks' => 'Naik dari '.self::LABEL[$buka->tingkat].' ke '.self::LABEL[$tingkat].' ('.self::PEMICU[$pemicu].($nilai ? ": {$nilai}" : '').')'];
            $buka->update([
                'tingkat' => $tingkat, 'pemicu' => $pemicu, 'nilai' => $nilai, 'mulai' => $kini,
                'respons_menit' => $rencana['respons'], 'diakui_oleh' => null, 'diakui_pada' => null,
                'tindakan' => array_merge($buka->tindakan ?: [], $baru), 'riwayat' => $riwayat,
            ]);

            return $buka;
        }

        return GeoKejadian::create([
            'company_id' => $l->company_id, 'geo_lereng_id' => $l->id, 'tingkat' => $tingkat, 'pemicu' => $pemicu, 'nilai' => $nilai,
            'mulai' => $kini, 'respons_menit' => $rencana['respons'], 'tindakan' => $baru,
            'riwayat' => [['waktu' => $kini->format('d M H:i'), 'teks' => 'Dibuka pada tingkat '.self::LABEL[$tingkat].' ('.self::PEMICU[$pemicu].($nilai ? ": {$nilai}" : '').')']],
            'status' => 'terbuka',
        ]);
    }
}
