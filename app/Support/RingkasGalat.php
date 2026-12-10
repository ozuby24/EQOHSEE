<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Galat pemuat data contoh yang layak dibaca orang.
 *
 * Memuat data contoh menyentuh puluhan tabel dalam satu transaksi. Bila satu
 * gagal, pesan bawaan Laravel memuat SQL lengkap beserta isi kolom yang
 * dikirim: panjang, berisi data, dan tidak menjawab satu-satunya pertanyaan
 * orang yang membacanya, yaitu "bagian mana yang gagal". Ringkasan ini hanya
 * menjawab itu: tahap, tabel, dan alasan dari mesin basis datanya. Rincian
 * aslinya tetap ke log lewat report() di pemanggilnya.
 *
 * Tahapnya dibaca dari jejak panggilan, bukan dicatat di tiap modul: daftar
 * modul di DataContoh::isi() panjang dan terus bertambah, dan setiap modul
 * baru tidak perlu ingat untuk melapor.
 */
final class RingkasGalat
{
    /** Batas panjang pesan mesin basis data yang ditampilkan. */
    private const MAKS = 300;

    /**
     * @return string kalimat tanpa titik di ujung, mis.
     *                "saat mengisi modul energi tata kelola: kesalahan basis data pada tabel energi_laporan
     *                (SQLSTATE 22001, kode 1406): Data too long for column 'judul' at row 1"
     */
    public static function dari(\Throwable $e): string
    {
        $tahap = self::tahap($e);
        $isi   = $e instanceof \PDOException ? self::basisData($e) : self::umum($e);

        return ($tahap ? $tahap.': ' : '').$isi;
    }

    private static function basisData(\PDOException $e): string
    {
        $pdo   = $e instanceof QueryException ? ($e->getPrevious() ?? $e) : $e;
        $info  = $pdo instanceof \PDOException ? ($pdo->errorInfo ?? []) : [];
        $tabel = $e instanceof QueryException ? self::tabel($e->getSql()) : null;

        $sqlstate = $info[0] ?? null;
        $kode     = $info[1] ?? null;

        // errorInfo[2] adalah pesan mesin basis data saja, tanpa SQL. Bila tidak ada,
        // pesan PDO dipakai dan awalan "SQLSTATE[...]:" yang sudah tercatat dipangkas.
        $alasan = $info[2] ?? preg_replace('/^SQLSTATE\[[^\]]*\][^:]*:\s*/', '', $pdo->getMessage());

        $kodeTeks = implode(', ', array_filter([
            $sqlstate ? 'SQLSTATE '.$sqlstate : null,
            $kode ? 'kode '.$kode : null,
        ]));

        return 'kesalahan basis data'
            .($tabel ? ' pada tabel '.$tabel : '')
            .($kodeTeks !== '' ? ' ('.$kodeTeks.')' : '')
            .': '.self::pangkas($alasan);
    }

    private static function umum(\Throwable $e): string
    {
        $berkas = $e->getFile();
        $dasar  = base_path().DIRECTORY_SEPARATOR;
        if (str_starts_with($berkas, $dasar)) {
            $berkas = substr($berkas, strlen($dasar));
        }

        return class_basename($e).': '.self::pangkas($e->getMessage())
            .' ('.$berkas.':'.$e->getLine().')';
    }

    /** Nama tabel pertama yang disebut pernyataan SQL, atau null. */
    private static function tabel(string $sql): ?string
    {
        if (preg_match('/\b(?:insert\s+into|update|delete\s+from|from|into)\s+[`"\[]?([A-Za-z0-9_]+)/i', $sql, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Tahap pemuatan tempat galat terjadi, dibaca dari jejak panggilan.
     *
     * Jejak berurutan dari panggilan terdalam. Bingkai `isi` adalah panggilan
     * ke isi(), jadi bingkai tepat sebelumnya adalah modul yang dipanggilnya.
     */
    private static function tahap(\Throwable $e): ?string
    {
        $jejak = $e->getTrace();

        foreach ($jejak as $i => $f) {
            if (($f['class'] ?? null) !== DataContoh::class) {
                continue;
            }

            $fn = (string) ($f['function'] ?? '');

            if (in_array($fn, ['bersihkan', 'bersihkanMohis'], true)) {
                return 'saat membuang data lama';
            }
            if ($fn === 'periksaKesiapan') {
                return 'saat memeriksa kesiapan';
            }
            if (in_array($fn, ['mohisMendahuluiKunci', 'mohisSesudahKunci'], true)) {
                return 'saat mengisi modul MOHIS';
            }
            if ($fn === 'isi' && $i > 0 && ($jejak[$i - 1]['class'] ?? null) === DataContoh::class) {
                return 'saat mengisi modul '.self::kataKata((string) $jejak[$i - 1]['function']);
            }
        }

        return null;
    }

    /** energiTataKelola → "energi tata kelola" */
    private static function kataKata(string $namaFungsi): string
    {
        return mb_strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $namaFungsi));
    }

    private static function pangkas(string $teks): string
    {
        $teks = trim((string) preg_replace('/\s+/', ' ', $teks));

        return mb_strlen($teks) > self::MAKS ? mb_substr($teks, 0, self::MAKS - 1).'…' : $teks;
    }
}
