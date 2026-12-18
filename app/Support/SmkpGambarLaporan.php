<?php

namespace App\Support;

use App\Models\SmkpAudit;
use Illuminate\Support\Facades\Storage;

/**
 * Gambar Laporan Audit (port DBEST #55): bisnis proses, struktur organisasi,
 * struktur Komite Keselamatan Pertambangan, peta area, dokumentasi.
 *
 * Dicetak sebagai kalimat pengantar, "Gambar n. Judul", lalu gambar selebar
 * isi dengan perbandingan sisi asli. Nomor gambar urut kemunculannya di
 * laporan (letak, lalu urutan).
 *
 * Tersimpan di smkp_audits.ttd_formulir['gambar_laporan'] (seperti berkas
 * sah), bukan di isian laporan, supaya unggahan tidak bentrok dengan simpan
 * otomatis isian yang sedang terbuka:
 *   [{kunci, jalur, nama, mime, ukuran, lebar, tinggi, judul, pengantar, letak, waktu, oleh}]
 */
class SmkpGambarLaporan
{
    public const KUNCI = 'gambar_laporan';

    public const MAKS = 12;

    public const MAKS_KB = 10240;

    /** Word dan peramban sama-sama mendukung JPG dan PNG. */
    public const EKSTENSI = ['jpg', 'jpeg', 'png'];

    /** Letak gambar: sesudah isi bagian laporan ini. */
    public const LETAK = [
        'domisili'    => '2.1. Domisili dan Legalitas',
        'kegiatan'    => '2.2. Kegiatan Pertambangan',
        'lingkup'     => '3. Lingkup Audit',
        'pelaksanaan' => '4. Pelaksanaan Audit dan Tim Auditor',
    ];

    public const LETAK_BAWAAN = 'kegiatan';

    /** Contoh judul dan kalimat pengantar; {pt} = nama perusahaan. */
    public const CONTOH = [
        'bisnis'     => ['Bisnis Proses Kegiatan Pertambangan {pt}', 'Gambaran mengenai bisnis proses kegiatan pertambangan {pt} adalah sebagai berikut:'],
        'organisasi' => ['Struktur Organisasi {pt}', 'Gambaran mengenai organisasi {pt} dapat dilihat pada struktur organisasi sebagai berikut:'],
        'kkp'        => ['Struktur Organisasi Komite Keselamatan Pertambangan (KKP)', '{pt} memiliki struktur organisasi Komite Keselamatan Pertambangan (KKP) sebagai berikut:'],
    ];

    /** Sisi terpanjang berkas tersimpan: cukup tajam untuk bagan bertulisan kecil selebar isi A4. */
    public const SISI_MAKS = 2400;

    /** Gambar lebih besar dari ini tidak dibuka GD (memori); disimpan apa adanya. */
    public const PIKSEL_MAKS = 40000000;

    public static function folder(int|string $id): string
    {
        return 'smkp-gambar/'.(int) $id;
    }

    /** Jalur di folder gambar audit ini (bukan masukan dari audit lain). */
    public static function milik(SmkpAudit $a, mixed $jalur): bool
    {
        return is_string($jalur) && str_starts_with($jalur, self::folder($a->id).'/') && !str_contains($jalur, '..');
    }

    public static function letak(mixed $v): string
    {
        return is_string($v) && isset(self::LETAK[$v]) ? $v : self::LETAK_BAWAAN;
    }

    public static function kunciSah(mixed $kunci): bool
    {
        return is_string($kunci) && preg_match('/^[a-f0-9]{16}$/', $kunci) === 1;
    }

    /** Gambar tersimpan sesuai urutan; entri rusak atau berkas folder lain dilewati. */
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

    public static function cari(SmkpAudit $a, string $kunci): ?array
    {
        foreach (self::daftar($a) as $g) {
            if ($g['kunci'] === $kunci) return $g;
        }

        return null;
    }

    /** Judul dan kalimat pengantar satu baris (tanpa karakter kendali atau pengarah teks), letak dikenal. */
    public static function rapikan(array $in): array
    {
        $teks = function ($v, int $maks) {
            $v = preg_replace('/[\p{Cc}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\s]+/u', ' ', (string) $v);

            return mb_substr(trim((string) $v), 0, $maks);
        };

        return [
            'judul'     => $teks($in['judul'] ?? '', 200),
            'pengantar' => $teks($in['pengantar'] ?? '', 600),
            'letak'     => self::letak($in['letak'] ?? null),
        ];
    }

    /** Contoh judul dan pengantar dengan nama perusahaan. */
    public static function contoh(string $pt): array
    {
        $out = [];
        foreach (self::CONTOH as $k => $c) {
            $out[] = ['kunci' => $k, 'judul' => str_replace('{pt}', $pt, $c[0]), 'pengantar' => str_replace('{pt}', $pt, $c[1])];
        }

        return $out;
    }

    /** Untuk halaman Isian Laporan: tanpa jalur berkas. */
    public static function ringkas(SmkpAudit $a): array
    {
        return array_map(fn (array $g) => [
            'kunci'     => $g['kunci'],
            'nama'      => (string) ($g['nama'] ?? ''),
            'ukuran'    => (int) ($g['ukuran'] ?? 0),
            'lebar'     => (int) ($g['lebar'] ?? 0),
            'tinggi'    => (int) ($g['tinggi'] ?? 0),
            'judul'     => (string) ($g['judul'] ?? ''),
            'pengantar' => (string) ($g['pengantar'] ?? ''),
            'letak'     => $g['letak'],
            'waktu'     => (string) ($g['waktu'] ?? ''),
            'oleh'      => (string) ($g['oleh'] ?? ''),
            'src'       => route('smkp.laporan.gambar', [$a->id, $g['kunci']]),
        ], self::daftar($a));
    }

    /** Gambar per letak untuk lembar cetak dan Word; berkas yang hilang dilewati. */
    public static function untukLaporan(SmkpAudit $a): array
    {
        $out = array_fill_keys(array_keys(self::LETAK), []);
        $disk = Storage::disk('local');
        foreach (self::daftar($a) as $g) {
            if (!$disk->exists($g['jalur'])) continue;
            $lebar = (int) ($g['lebar'] ?? 0);
            $tinggi = (int) ($g['tinggi'] ?? 0);
            if ($lebar < 1 || $tinggi < 1) {
                $info = @getimagesize($disk->path($g['jalur']));
                if (!$info || $info[0] < 1 || $info[1] < 1) continue;
                [$lebar, $tinggi] = $info;
            }
            $out[$g['letak']][] = [
                'src'       => route('smkp.laporan.gambar', [$a->id, $g['kunci']]),
                'lebar'     => $lebar,
                'tinggi'    => $tinggi,
                'judul'     => (string) ($g['judul'] ?? ''),
                'pengantar' => (string) ($g['pengantar'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Rapikan berkas yang baru diunggah: putar sesuai orientasi EXIF foto,
     * perkecil bila sisi terpanjang > SISI_MAKS, dan simpan ulang tanpa
     * metadata (lokasi GPS kamera ikut terbuang). Tanpa GD, atau gambar
     * terlalu besar untuk dibuka, berkas disimpan apa adanya.
     *
     * @return array{lebar:int,tinggi:int,mime:string,ukuran:int}|null null bila bukan JPG/PNG yang terbaca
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
            $putar = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        }
        $skala = min(1, self::SISI_MAKS / max($w, $h));
        $baca = $jpeg ? 'imagecreatefromjpeg' : 'imagecreatefrompng';
        $tulis = $jpeg ? 'imagejpeg' : 'imagepng';
        // JPG selalu disimpan ulang (metadata kamera dibuang); PNG kecil disimpan apa adanya agar bagan tetap tajam.
        $olah = ($jpeg || $skala < 1) && function_exists($baca) && function_exists($tulis)
            && $w * $h <= self::PIKSEL_MAKS && self::memori(($w * $h * ($putar ? 2 : 1) + (int) ($w * $h * $skala * $skala)) * 6);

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
        $angka = (int) $batas;
        $satuan = strtolower(substr($batas, -1));
        $byte = $angka * match ($satuan) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        $butuh = memory_get_usage() + $perlu + 16777216;
        if ($byte >= $butuh) return true;

        return @ini_set('memory_limit', (string) (int) ceil($butuh / 1048576).'M') !== false;
    }
}
