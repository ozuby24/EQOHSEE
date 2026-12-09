<?php

namespace App\Support\Energi;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\DB;

/**
 * Segel keutuhan snapshot laporan energi/GRK.
 *
 * Hash lama dihitung dari json_encode() pada urutan kunci TEPAT seperti yang
 * ditulis penyusunnya. Di SQLite, PostgreSQL (tipe json), dan MariaDB (yang
 * menyimpan JSON sebagai teks) tulisan itu ikut tersimpan apa adanya. Di
 * MySQL 8 tidak. Kolom bertipe JSON dinormalisasi waktu disimpan, dan itu
 * mengubah dua hal sekaligus:
 *
 *  1. kunci objek diurutkan ulang menurut panjangnya lalu isinya, dan
 *  2. bilangan desimal panjang ditulis ulang, sehingga beberapa digit
 *     terakhirnya berubah (diukur: sekitar 15% dari bilangan dengan presisi
 *     penuh, dan masih 2-3% walau dibulatkan ke 14-15 digit).
 *
 * Snapshot yang sama persis isinya terbaca dengan tulisan lain, hash-nya
 * berbeda, dan lembar laporan menampilkan "TIDAK COCOK" untuk laporan yang
 * tidak diubah siapa pun.
 *
 * Perbaikannya dua lapis. Kolom `energi_laporan.snapshot` di MySQL dijadikan
 * LONGTEXT (lihat migrasi 2026_12_09_000001), jadi tulisannya tersimpan
 * apa adanya, sama seperti di mesin lain. Lalu hash dihitung dari susunan
 * kanonik: kunci objek diurutkan rekursif, urutan daftar dibiarkan (urutan
 * baris memang bermakna), sehingga urutan kunci tidak lagi menentukan.
 * Pembulatan bilangan di dalam hash sengaja tidak dipakai: bilangan yang
 * jatuh di batas pembulatan tetap bisa melompat ke sisi lain.
 *
 * Auditor yang ingin mengulang hitungannya dari berkas JSON hasil ekspor
 * cukup mengurutkan kunci objek, lalu SHA-256 atas json_encode dengan
 * JSON_UNESCAPED_UNICODE dan JSON_PRESERVE_ZERO_FRACTION.
 */
final class SegelSnapshot
{
    private const BENDERA = JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /** Statusnya sudah terbit, jadi hash-nya sudah dijanjikan kepada pembaca. */
    private const TERSEGEL = ['terbit', 'perlu_revisi', 'diganti'];

    public const METODE = 'SHA-256 atas JSON snapshot dengan kunci objek diurutkan (rekursif)';

    /** Susunan kanonik: kunci objek terurut, urutan daftar dipertahankan. */
    public static function kanonik(mixed $nilai): mixed
    {
        if (!is_array($nilai)) {
            return $nilai;
        }

        $isi = array_map([self::class, 'kanonik'], $nilai);

        if (!array_is_list($isi)) {
            ksort($isi, SORT_STRING);
        }

        return $isi;
    }

    public static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode(self::kanonik($snapshot), self::BENDERA));
    }

    /**
     * Hash cara lama, urutan kunci apa adanya. Hanya untuk memeriksa laporan
     * yang disegel sebelum hash kanonik ada dan tersimpan pada mesin yang
     * menjaga urutan kuncinya.
     */
    public static function hashLama(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, self::BENDERA));
    }

    public static function cocok(?string $hash, ?array $snapshot): bool
    {
        if ($hash === null || $hash === '' || $snapshot === null) {
            return false;
        }

        return hash_equals($hash, self::hash($snapshot))
            || hash_equals($hash, self::hashLama($snapshot));
    }

    /**
     * Mesin yang menulis ulang isi kolom JSON waktu menyimpan: MySQL sungguhan.
     *
     * MariaDB menyimpan JSON sebagai teks, begitu pula SQLite dan PostgreSQL
     * (tipe json). Di sana hash yang tidak cocok berarti isinya benar-benar
     * berubah, dan tidak boleh "dimaafkan" dengan menyegel ulang.
     */
    public static function mesinMenormalkanJson(): bool
    {
        $koneksi = DB::connection();

        return $koneksi->getDriverName() === 'mysql' && !$koneksi->isMaria();
    }

    /**
     * Laporan terbit beserta snapshot-nya, bergulir per 100 baris.
     *
     * Bergulir dengan kunci id, bukan offset, supaya aman dipakai sambil
     * mengubah hash_snapshot barisnya.
     *
     * @return \Generator<int, array{0:object,1:?array}> baris mentah dan snapshot yang sudah didekode
     */
    private static function tersegel(): \Generator
    {
        $terakhir = 0;

        while (true) {
            $baris = DB::table('energi_laporan')
                ->whereIn('status', self::TERSEGEL)
                ->whereNotNull('hash_snapshot')
                ->whereNotNull('snapshot')
                ->where('id', '>', $terakhir)
                ->orderBy('id')
                ->limit(100)
                ->get();

            if ($baris->isEmpty()) {
                return;
            }

            foreach ($baris as $b) {
                $snap = is_array($b->snapshot) ? $b->snapshot : json_decode((string) $b->snapshot, true);

                yield [$b, is_array($snap) ? $snap : null];

                $terakhir = (int) $b->id;
            }
        }
    }

    /**
     * Laporan terbit yang segelnya tidak cocok dengan snapshot-nya.
     *
     * Dipakai pemeriksaan mandiri di Pusat Kendali. Snapshot yang tidak dapat
     * didekode ikut terhitung: laporan terbit yang isinya tidak terbaca sama
     * rusaknya dengan yang berubah.
     *
     * @return list<array{id:int,company_id:?int,judul:string,versi:int}>
     */
    public static function tidakCocok(): array
    {
        $hasil = [];

        foreach (self::tersegel() as [$b, $snap]) {
            if ($snap === null || !self::cocok($b->hash_snapshot, $snap)) {
                $hasil[] = [
                    'id' => (int) $b->id, 'company_id' => $b->company_id !== null ? (int) $b->company_id : null,
                    'judul' => (string) $b->judul, 'versi' => (int) $b->versi,
                ];
            }
        }

        return $hasil;
    }

    /**
     * Segel ulang laporan terbit yang hash-nya tidak lagi cocok.
     *
     * HANYA untuk MySQL yang kolom snapshot-nya baru lepas dari tipe JSON
     * (migrasi 2026_12_09_000001). Di sana urutan kunci dan digit terakhir
     * bilangan aslinya sudah berubah di dalam basis data, jadi hash lamanya
     * tidak mungkin dicocokkan lagi, apa pun yang dilakukan. Di mesin lain
     * ketidakcocokan berarti isi snapshot benar-benar berubah, dan fungsi ini
     * tidak boleh dipakai untuk menutupinya.
     *
     * Isi snapshot dibaca apa adanya dan disegel dengan hash kanonik. Tiap
     * penyegelan ulang dicatat di jejak aktivitas perusahaannya, sebab sejak
     * saat itu pembuktian keutuhannya dihitung dari tanggal ini, bukan dari
     * tanggal terbit. Keterbatasannya sengaja dinyatakan: perubahan isi yang
     * terjadi SEBELUM penyegelan ulang tidak dapat dibedakan dari penulisan
     * ulang oleh MySQL, jadi tidak terdeteksi.
     *
     * Laporan yang masih cocok (cara lama maupun kanonik) tidak disentuh.
     *
     * @return list<int> id laporan yang disegel ulang
     */
    public static function segelUlang(): array
    {
        $disegel = [];

        foreach (self::tersegel() as [$b, $snap]) {
            if ($snap === null || self::cocok($b->hash_snapshot, $snap)) {
                continue;
            }

            DB::table('energi_laporan')->where('id', $b->id)->update([
                'hash_snapshot' => self::hash($snap),
            ]);

            ActivityLog::create([
                'company_id' => $b->company_id,
                'username'   => 'sistem',
                'module'     => 'energi',
                'action'     => 'Segel ulang hash laporan energi',
                'detail'     => $b->judul.' v'.$b->versi.': hash lama tidak dapat dicocokkan karena '
                    .'MySQL menulis ulang kunci dan bilangan desimal kolom JSON. Isi snapshot tidak diubah; '
                    .'hash kanonik baru '.substr(self::hash($snap), 0, 12).'… berlaku sejak penyegelan ulang ini.',
            ]);

            $disegel[] = (int) $b->id;
        }

        return $disegel;
    }
}
