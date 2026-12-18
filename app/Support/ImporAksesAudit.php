<?php

namespace App\Support;

/**
 * Impor akun massal untuk Aturan Akses Audit (port DBEST #24, logika murni,
 * diuji tanpa basis data).
 *
 * Administrator menempelkan daftar seperti:
 *
 *   PT Contoh Tambang
 *   - Auditor : auditor@contoh.co.id
 *   - Auditee : a@contoh.co.id, b@contoh.co.id
 *
 * Baris tanpa e-mail dan tanpa kata peran adalah nama perusahaan (kelompok
 * baru). "Auditor" atau "Auditee" (Auditi, Pengunggah) di awal baris adalah
 * peran, boleh diikuti ":" dan e-mail, atau e-mailnya di baris berikutnya.
 * Dari setiap baris hanya alamat e-mail yang diambil; teks lain (mis.
 * "/ kata sandi") diabaikan dan tidak pernah disimpan. Nama perusahaan
 * dicocokkan ke kode, nama, atau singkatan nama perusahaan terdaftar.
 */
class ImporAksesAudit
{
    public const MAKS_BARIS = 500;
    public const MAKS_ENTRI = 200;
    public const MAKS_TEKS  = 50000;

    public const POLA_SUREL = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/';

    /** Kata peran di awal baris, diikuti ":" / " - " / spasi / akhir baris (bukan "auditor.nama@..."). */
    public const POLA_PERAN = '/^(auditor|auditee|auditi|pengunggah(?:\s+data)?|uploader)(?:\s*[:：=]\s*|\s+-\s*|\s+|$)/iu';

    /** Kata pada nama perusahaan yang diabaikan saat mencocokkan. */
    public const KATA_UMUM = ['PT', 'CV', 'TBK', 'PERSERO', 'PERSEROAN', 'TERBATAS', 'DEMO'];

    /**
     * Teks bebas menjadi entri [label, peran ('auditor'|'pengunggah'|null),
     * email, galat (null bila lengkap)], tanpa duplikat (label, peran, e-mail).
     *
     * @return list<array{label:string, peran:?string, email:string, galat:?string}>
     */
    public static function urai(string $teks): array
    {
        $hasil = [];
        $lihat = [];
        $label = '';
        $peran = null;
        $baris = preg_split('/\R/u', mb_substr($teks, 0, self::MAKS_TEKS)) ?: [];
        foreach (array_slice($baris, 0, self::MAKS_BARIS) as $b) {
            $b = trim((string) preg_replace('/^[\s\-\*\x{2022}\x{00B7}\x{2013}\x{2014}>]+/u', '', (string) $b));
            if ($b === '') continue;

            $adaPeran = (bool) preg_match(self::POLA_PERAN, $b, $m);
            if ($adaPeran) {
                $peran = mb_strtolower($m[1]) === 'auditor' ? 'auditor' : 'pengunggah';
                $b = (string) mb_substr($b, mb_strlen($m[0]));
            }
            preg_match_all(self::POLA_SUREL, $b, $s);
            if (!$s[0]) {
                // Baris tanpa e-mail: nama perusahaan baru, kecuali baris peran ("Auditor" saja).
                if (!$adaPeran) {
                    $label = self::label($b);
                    $peran = null;
                }
                continue;
            }
            foreach ($s[0] as $e) {
                $e = mb_strtolower(rtrim($e, '.'));
                // "GSB" dan "PT GSB" satu perusahaan: duplikat dikenali dari nama yang dinormalkan.
                $k = (self::normal($label) ?: mb_strtoupper($label)).'|'.$peran.'|'.$e;
                if (isset($lihat[$k])) continue;
                $lihat[$k] = true;
                $galat = $label === '' ? 'Nama perusahaan belum disebut sebelum e-mail ini.'
                    : ($peran === null ? 'Peran (Auditor/Auditee) belum disebut sebelum e-mail ini.' : null);
                $hasil[] = ['label' => $label, 'peran' => $peran, 'email' => $e, 'galat' => $galat];
                if (count($hasil) >= self::MAKS_ENTRI) return $hasil;
            }
        }

        return $hasil;
    }

    /** Label kelompok: tanpa titik dua dan tanda baca di ujung, maks. 120 karakter. */
    public static function label(string $b): string
    {
        return mb_substr(trim((string) preg_replace('/[\s:;,.]+$/u', '', $b)), 0, 120);
    }

    /** "PT. Contoh (Persero)" menjadi "CONTOH"; "PT GSB" menjadi "GSB". */
    public static function normal(?string $s): string
    {
        $s = (string) preg_replace('/[^A-Z0-9]+/u', ' ', mb_strtoupper((string) $s));
        $kata = array_filter(explode(' ', $s), fn ($k) => $k !== '' && !in_array($k, self::KATA_UMUM, true));

        return implode(' ', $kata);
    }

    /** Singkatan nama: "PT Gemilang Sinergi Baru" menjadi "GSB". */
    public static function singkatan(?string $nama): string
    {
        $n = self::normal($nama);
        if ($n === '') return '';
        $h = '';
        foreach (explode(' ', $n) as $k) $h .= mb_substr($k, 0, 1);

        return mb_strlen($h) >= 2 ? $h : '';
    }

    /**
     * Cocokkan label ke perusahaan terdaftar. $daftar: [['kunci', 'nama', 'kode'], ...].
     * Mengembalikan kunci perusahaan pada tingkat kecocokan terbaik:
     * 1) sama dengan kode atau nama, 2) sama dengan singkatan nama,
     * 3) label (>= 3 huruf) termuat utuh sebagai kata di nama,
     * 4) singkatan longgar: huruf awal tiap kata ditambah huruf dari dalam
     *    katanya, mis. "DMP" = D(wi)M(akmur) P(rimatamas).
     *
     * @param list<array{kunci:int, nama:string, kode:?string}> $daftar
     * @return list<int>
     */
    public static function cocokkan(string $label, array $daftar): array
    {
        $l = self::normal($label);
        if ($l === '') return [];
        $tingkat = [1 => [], 2 => [], 3 => [], 4 => []];
        foreach ($daftar as $p) {
            $nama = self::normal($p['nama'] ?? '');
            $kode = self::normal($p['kode'] ?? '');
            if (($kode !== '' && $l === $kode) || ($nama !== '' && $l === $nama)) {
                $tingkat[1][] = $p['kunci'];
            } elseif ($l === self::singkatan($p['nama'] ?? '')) {
                $tingkat[2][] = $p['kunci'];
            } elseif (mb_strlen($l) >= 3 && $nama !== '' && str_contains(' '.$nama.' ', ' '.$l.' ')) {
                $tingkat[3][] = $p['kunci'];
            } elseif (self::singkatanLonggar($l, $nama)) {
                $tingkat[4][] = $p['kunci'];
            }
        }
        foreach ($tingkat as $t) {
            if ($t) return array_values(array_unique($t));
        }

        return [];
    }

    /**
     * Label (sudah dinormalkan, 2-6 huruf tanpa spasi) adalah singkatan longgar
     * nama: tiap kata menyumbang huruf pertamanya dan boleh beberapa huruf lain
     * dari dalam kata itu, berurutan.
     */
    public static function singkatanLonggar(string $label, string $nama): bool
    {
        $kata = array_values(array_filter(explode(' ', $nama), 'strlen'));
        $n = strlen($label);
        if ($n < 2 || $n > 6 || !ctype_alpha($label) || !$kata || count($kata) > $n) return false;

        return self::urutSingkatan($label, 0, $kata, 0, 0);
    }

    /** Huruf ke-$i label dicari mulai posisi $pos kata ke-$k ($pos 0 berarti wajib huruf awal kata). */
    private static function urutSingkatan(string $l, int $i, array $kata, int $k, int $pos): bool
    {
        if ($pos === 0) {
            if ($k === count($kata)) return $i === strlen($l);
            if ($i >= strlen($l) || $l[$i] !== $kata[$k][0]) return false;

            return self::urutSingkatan($l, $i + 1, $kata, $k, 1);
        }
        // Lanjut ke kata berikutnya, atau ambil huruf berikutnya dari dalam kata ini.
        if (self::urutSingkatan($l, $i, $kata, $k + 1, 0)) return true;
        $w = $kata[$k];
        for ($p = $pos; $i < strlen($l) && $p < strlen($w); $p++) {
            if ($w[$p] === $l[$i] && self::urutSingkatan($l, $i + 1, $kata, $k, $p + 1)) return true;
        }

        return false;
    }

    /** Kunci kelompok label, untuk pilihan perusahaan pada pratinjau. */
    public static function kunciLabel(string $label): string
    {
        $n = self::normal($label);

        return substr(md5($n !== '' ? $n : mb_strtoupper(trim($label))), 0, 12);
    }

    /** Nama akun baru dari e-mail: "budi.santoso@..." menjadi "Budi Santoso". */
    public static function namaDariEmail(string $email): string
    {
        $lokal = (string) strstr($email, '@', true);
        $n = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z]+/', ' ', $lokal)));
        $n = $n !== '' ? ucwords(mb_strtolower($n)) : $lokal;

        return mb_substr($n !== '' ? $n : $email, 0, 120);
    }
}
