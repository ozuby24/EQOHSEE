<?php

namespace App\Support;

use App\Models\SmkpAudit;
use Illuminate\Support\Facades\Storage;

/**
 * Gambar Laporan Audit SMKP (port DBEST App\Services\Smkp\GambarLaporan):
 * bisnis proses, struktur organisasi, struktur Komite Keselamatan
 * Pertambangan, peta area, dokumentasi.
 *
 * Tata Laporan KaIT 2025 (bab 2.2): kalimat pengantar, "Gambar n. Judul",
 * lalu gambar selebar isi dengan perbandingan sisi asli. Nomor gambar urut
 * kemunculannya di laporan (letak, lalu urutan unggahan).
 *
 * Tersimpan di smkp_audits.ttd_formulir (seperti berkas sah) — bukan di
 * isian laporan, supaya unggahan tidak bentrok dengan simpan otomatis isian
 * yang sedang terbuka:
 *   {"gambar_laporan": [{"kunci": "a1b2c3d4e5f60718", "jalur": "smkp-gambar/7/acak.png",
 *     "nama": "Struktur Organisasi.png", "mime": "image/png", "ukuran": 123456,
 *     "lebar": 1600, "tinggi": 1100, "judul": "…", "pengantar": "…",
 *     "letak": "kegiatan", "waktu": "2026-12-07 10:00", "oleh": "…"}]}
 */
final class SmkpGambarLaporan
{
    public const KUNCI = 'gambar_laporan';

    public const MAKS = 12;

    /** Word dan peramban sama-sama mendukung JPG & PNG. */
    public const JENIS = ['jpg', 'jpeg', 'png'];

    /** Batas ukuran satu berkas unggahan (KB); berkas tersimpan diperkecil ke SISI_MAKS. */
    public const MAKS_KB = 10240;

    /** Letak gambar: sesudah isi bagian laporan ini, urut kemunculan di laporan. */
    public const LETAK = [
        'domisili'    => '2.1. Domisili dan Legalitas',
        'kegiatan'    => '2.2. Kegiatan (sesudah tabel pekerja)',
        'lingkup'     => '3. Lingkup Audit (sesudah area)',
        'pelaksanaan' => '4. Pelaksanaan Audit & Tim Auditor',
    ];

    public const LETAK_BAWAAN = 'kegiatan';

    /**
     * Contoh judul & kalimat pengantar (kalimat Laporan KaIT 2025); {pt} =
     * nama perusahaan. Hanya mengisi kolom yang masih kosong di formulir.
     */
    public const CONTOH = [
        'bisnis'     => ['Bisnis Proses', 'Bisnis Proses Kegiatan Pertambangan {pt}', 'Gambaran mengenai bisnis proses kegiatan pertambangan {pt} adalah sebagai berikut :'],
        'organisasi' => ['Struktur Organisasi', 'Struktur Organisasi {pt}', 'Gambaran mengenai organisasi {pt} dapat dilihat pada struktur organisasi sebagai berikut :'],
        'kkp'        => ['Struktur KKP', 'Struktur Organisasi Komite Keselamatan Pertambangan (KKP)', '{pt} memiliki struktur organisasi Komite Keselamatan Pertambangan (KKP) sebagai berikut :'],
    ];

    /** Sisi terpanjang berkas tersimpan: ± 380 dpi selebar isi A4, cukup tajam untuk bagan bertulisan kecil. */
    public const SISI_MAKS = 2400;

    /** Di bawah lebar ini gambar tampak buram bila dicetak selebar isi (± 130 dpi). */
    public const LEBAR_TAJAM = 800;

    /** Gambar yang lebih besar tidak dibuka GD (memori); disimpan apa adanya. */
    public const PIKSEL_MAKS = 40000000;

    public static function folder(int $id): string
    {
        return 'smkp-gambar/'.$id;
    }

    /** Jalur milik folder gambar audit ini (bukan masukan pengguna lain). */
    public static function milik(SmkpAudit $a, mixed $jalur): bool
    {
        return is_string($jalur) && str_starts_with($jalur, self::folder((int) $a->id).'/') && !str_contains($jalur, '..');
    }

    /** Letak yang dikenal; selain itu letak bawaan. */
    public static function letak(mixed $v): string
    {
        return is_string($v) && isset(self::LETAK[$v]) ? $v : self::LETAK_BAWAAN;
    }

    public static function kunciSah(mixed $kunci): bool
    {
        return is_string($kunci) && preg_match('/^[a-f0-9]{16}$/', $kunci) === 1;
    }

    /**
     * Gambar tersimpan sesuai urutan; entri rusak atau berkas folder lain dilewati.
     *
     * @return list<array<string, mixed>>
     */
    public static function daftar(SmkpAudit $a): array
    {
        $out = [];
        foreach ((array) (((array) ($a->ttd_formulir ?? []))[self::KUNCI] ?? []) as $g) {
            if (is_array($g) && self::kunciSah($g['kunci'] ?? null) && self::milik($a, $g['jalur'] ?? null)) {
                $g['letak'] = self::letak($g['letak'] ?? null);
                $out[] = $g;
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function cari(SmkpAudit $a, string $kunci): ?array
    {
        foreach (self::daftar($a) as $g) {
            if ($g['kunci'] === $kunci) return $g;
        }

        return null;
    }

    /**
     * Judul & kalimat pengantar satu baris (tanpa karakter kendali/pengarah
     * teks), letak dikenal.
     *
     * @return array{judul: string, pengantar: string, letak: string}
     */
    public static function rapikan(array $in): array
    {
        $teks = static function (mixed $v, int $maks): string {
            $v = preg_replace('/[\p{Cc}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\s]+/u', ' ', is_scalar($v) ? (string) $v : '') ?? '';

            return mb_substr(trim($v), 0, $maks);
        };

        return [
            'judul'     => $teks($in['judul'] ?? '', 200),
            'pengantar' => $teks($in['pengantar'] ?? '', 600),
            'letak'     => self::letak($in['letak'] ?? null),
        ];
    }

    /**
     * Contoh judul & pengantar dengan nama perusahaan, untuk formulir unggah.
     *
     * @return array<string, array{label: string, judul: string, pengantar: string}>
     */
    public static function contoh(string $pt): array
    {
        $out = [];
        foreach (self::CONTOH as $k => [$label, $judul, $pengantar]) {
            $out[$k] = ['label' => $label, 'judul' => str_replace('{pt}', $pt, $judul), 'pengantar' => str_replace('{pt}', $pt, $pengantar)];
        }

        return $out;
    }

    /** Lebar & tinggi tersimpan, atau dibaca dari berkasnya. @return array{0: int, 1: int}|null */
    private static function ukuran(array $g): ?array
    {
        $lebar = (int) ($g['lebar'] ?? 0);
        $tinggi = (int) ($g['tinggi'] ?? 0);
        if ($lebar > 0 && $tinggi > 0) return [$lebar, $tinggi];
        $info = @getimagesize(Storage::disk('local')->path($g['jalur']));

        return $info && $info[0] > 0 && $info[1] > 0 ? [(int) $info[0], (int) $info[1]] : null;
    }

    /**
     * Gambar per letak untuk Laporan Audit (lembar cetak & dokumen Word):
     * alamat tampil dan ukuran asli (tata letak proporsional).
     *
     * @return array<string, list<array{src: string, lebar: int, tinggi: int, judul: string, pengantar: string}>>
     */
    public static function untukLaporan(SmkpAudit $a): array
    {
        $out = array_fill_keys(array_keys(self::LETAK), []);
        $disk = Storage::disk('local');
        foreach (self::daftar($a) as $g) {
            if (!$disk->exists($g['jalur']) || !($u = self::ukuran($g))) continue;
            $out[$g['letak']][] = [
                'src'       => route('smkp.gambar.lihat', [$a, $g['kunci']]),
                'lebar'     => $u[0],
                'tinggi'    => $u[1],
                'judul'     => (string) ($g['judul'] ?? ''),
                'pengantar' => (string) ($g['pengantar'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Gambar untuk halaman isian laporan, urut letak lalu urutan unggahan
     * (= urutan nomornya di laporan), bernomor.
     *
     * @return list<array<string, mixed>>
     */
    public static function untukHalaman(SmkpAudit $a): array
    {
        $out = [];
        $n = 0;
        foreach (array_keys(self::LETAK) as $letak) {
            foreach (self::daftar($a) as $g) {
                if ($g['letak'] !== $letak) continue;
                $u = self::ukuran($g) ?? [0, 0];
                $out[] = [
                    'kunci'     => $g['kunci'],
                    'nomor'     => ++$n,
                    'nama'      => (string) ($g['nama'] ?? ''),
                    'judul'     => (string) ($g['judul'] ?? ''),
                    'pengantar' => (string) ($g['pengantar'] ?? ''),
                    'letak'     => $letak,
                    'lebar'     => $u[0],
                    'tinggi'    => $u[1],
                    'ukuran'    => (int) ($g['ukuran'] ?? 0),
                    'waktu'     => (string) ($g['waktu'] ?? ''),
                    'oleh'      => (string) ($g['oleh'] ?? ''),
                    'buram'     => $u[0] > 0 && $u[0] < self::LEBAR_TAJAM,
                    'url'       => route('smkp.gambar.lihat', [$a, $g['kunci']]),
                ];
            }
        }

        return $out;
    }

    /**
     * Rapikan berkas yang baru diunggah: putar sesuai orientasi EXIF foto,
     * perkecil bila sisi terpanjang > SISI_MAKS, dan simpan ulang tanpa
     * metadata (lokasi GPS kamera ikut terbuang). Tanpa GD, atau gambar
     * terlalu besar untuk dibuka, berkas disimpan apa adanya.
     *
     * @return array{lebar: int, tinggi: int, mime: string, ukuran: int}|null null bila bukan gambar JPG/PNG yang terbaca.
     */
    public static function rapikanBerkas(string $jalur): ?array
    {
        $path = Storage::disk('local')->path($jalur);
        $info = @getimagesize($path);
        if (!$info || $info[0] < 1 || $info[1] < 1 || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) return null;
        $jpeg = $info[2] === IMAGETYPE_JPEG;
        [$w, $h] = $info;
        $putar = 0;
        if ($jpeg && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $putar = [3 => 180, 6 => -90, 8 => 90][(int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)] ?? 0;
        }
        $skala = min(1, self::SISI_MAKS / max($w, $h));
        $baca = $jpeg ? 'imagecreatefromjpeg' : 'imagecreatefrompng';
        // PNG kecil tanpa perlu diputar disimpan apa adanya (bagan tetap tajam, tanpa metadata kamera).
        $olah = ($jpeg || $skala < 1) && function_exists($baca) && function_exists('imagecreatetruecolor')
            && $w * $h <= self::PIKSEL_MAKS && self::memori((int) (($w * $h * ($putar ? 2 : 1) + $w * $h * $skala * $skala) * 6));
        if ($olah && ($img = @$baca($path))) {
            if ($putar && function_exists('imagerotate') && ($p = imagerotate($img, $putar, 0))) {
                imagedestroy($img);
                $img = $p;
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $nw = max(1, (int) round($w * $skala));
            $nh = max(1, (int) round($h * $skala));
            $out = imagecreatetruecolor($nw, $nh);
            if ($jpeg) {
                imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            } else {
                imagealphablending($out, false);
                imagesavealpha($out, true);
                imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
            }
            imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $sementara = $path.'.baru';
            $ok = $jpeg ? @imagejpeg($out, $sementara, 88) : @imagepng($out, $sementara, 6);
            imagedestroy($out);
            if ($ok && @filesize($sementara) > 0 && @rename($sementara, $path)) {
                clearstatcache(true, $path);
                $w = $nw;
                $h = $nh;
            } else {
                @unlink($sementara);
                [$w, $h] = $info;
            }
        }

        return ['lebar' => (int) $w, 'tinggi' => (int) $h, 'mime' => $jpeg ? 'image/jpeg' : 'image/png', 'ukuran' => (int) @filesize($path)];
    }

    /** Pastikan batas memori PHP cukup untuk $perlu byte tambahan (dinaikkan bila boleh). */
    private static function memori(int $perlu): bool
    {
        $batas = trim((string) ini_get('memory_limit'));
        if ($batas === '' || $batas === '-1') return true;
        $satuan = strtolower(substr($batas, -1));
        $byte = (int) $batas * match ($satuan) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        $butuh = memory_get_usage() + $perlu + 16777216;
        if ($byte >= $butuh) return true;

        return @ini_set('memory_limit', (string) (int) ceil($butuh / 1048576).'M') !== false;
    }
}
