<?php

namespace App\Support\Aplikasi;

use Illuminate\Validation\Rule;

/**
 * Katalog modul sebuah aplikasi yang dipindahkan ke EQOHSEE.
 *
 * Bentuknya sama dengan App\Support\Meranti\Katalog: satu daftar modul
 * beserta kolomnya, lalu satu tabel dan satu formulir generik yang
 * membacanya. Bedanya, ini kelas induk — PROPERTIA dan Crocolie memakai
 * mesin yang sama, dan yang berbeda hanya isi susun()-nya. MERANTI
 * sengaja dibiarkan dengan katalognya sendiri: memindahkannya ke sini
 * tidak mengubah apa pun yang dilihat penggunanya.
 *
 * Setiap modul punya TABELNYA SENDIRI dengan kolom bertipe dan
 * company_id. Katalog ini satu-satunya tempat yang menyebut kolom sebuah
 * modul untuk formulir, validasi, cast model, dan ekspor CSV.
 *
 * Tipe kolom: teks, panjang (area teks), angka, tanggal, waktu (tanggal
 * dan jam), pilih, tautan, hitung (diisi server, tidak dapat diketik;
 * `tipe` menyebut bentuk nilainya bila bukan angka atau teks).
 *
 * Kunci kolom lain: wajib, opsi, des (desimal), satuan ('Rp' untuk
 * rupiah), lencana, petunjuk, saran (daftar isian dari data lain),
 * daftar (tampil di tabel; bawaan ya), panjang, min, maks, unik (unik
 * per perusahaan), besar (huruf kapital), bawaan (isian awal formulir).
 */
abstract class Katalog
{
    /** Kunci aplikasi: awalan rute, nama gerbang, dan modul log aktivitas. */
    public const APLIKASI = '';

    /** Nama tampil aplikasi. */
    public const NAMA = '';

    /** Urutan kelompok menu di dalam aplikasi. */
    public const GRUP = [];

    /**
     * Halaman khusus (bukan daftar katalog) yang ikut tampil sebagai tab
     * kelompoknya — site plan di Properti, antrean di Penjualan.
     *
     * @var array<string, list<array{kunci: string, judul: string, slug: string, ikon: string}>>
     */
    public const HALAMAN = [];

    /** Nada lencana per nilai pilihan: hijau, emas, merah, biru, ungu, toska, mawar, abu. */
    public const LENCANA = [];

    /**
     * Hak tiap peran aplikasi (kolom users.{APLIKASI}_role).
     * Peran kosong = bawaan: lihat dan tambah, seperti isian lapangan di
     * modul lain — mencabutnya diam-diam akan menghentikan input pada
     * hari deploy.
     *
     * @var array<string, list<string>>
     */
    public const HAK_PERAN = [];

    public const HAK_BAWAAN = ['tambah'];

    /** Hak yang dikenal aplikasi — masing-masing menjadi gerbang {APLIKASI}.{hak}. */
    public const HAK = ['tambah', 'ubah', 'hapus', 'master'];

    /** @var array<class-string, array<string, array<string, mixed>>> */
    private static array $cache = [];

    /** @return array<string, array<string, mixed>> */
    abstract protected static function susun(): array;

    /** @return array<string, array<string, mixed>> */
    public static function semua(): array
    {
        return self::$cache[static::class] ??= static::susun();
    }

    /** @return array<string, mixed>|null */
    public static function modul(string $kunci): ?array
    {
        return static::semua()[$kunci] ?? null;
    }

    /** @return list<string> */
    public static function kunci(): array
    {
        return array_keys(static::semua());
    }

    /** Hak sebuah peran; null = peran bawaan. */
    public static function hak(?string $peran): array
    {
        if ($peran === null || $peran === '') return static::HAK_BAWAAN;

        return static::HAK_PERAN[$peran] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public static function kolomIsian(string $kunci): array
    {
        return array_values(array_filter(static::modul($kunci)['kolom'] ?? [], fn ($k) => $k['t'] !== 'hitung' && empty($k['sembunyi'])));
    }

    /**
     * Kolom yang boleh sampai ke halaman dan CSV. Kolom `sembunyi` diisi
     * aplikasinya sendiri (jalur berkas foto, geometri GeoJSON): tidak
     * tampil di tabel, tidak ada di formulir, tidak divalidasi, sehingga
     * menyimpan formulir Ubah tidak pernah mengosongkannya.
     *
     * @return list<array<string, mixed>>
     */
    public static function kolomTampil(string $kunci): array
    {
        return array_values(array_filter(static::modul($kunci)['kolom'] ?? [], fn ($k) => empty($k['sembunyi'])));
    }

    /** @return array<string, mixed>|null */
    public static function kolom(string $kunci, string $nama): ?array
    {
        foreach (static::modul($kunci)['kolom'] ?? [] as $k) {
            if ($k['k'] === $nama) return $k;
        }

        return null;
    }

    /**
     * Aturan validasi formulir sebuah modul. Kolom `unik` diperiksa
     * terhadap baris perusahaan yang sama saja — kode kavling "A-01" di
     * dua perusahaan bukan bentrokan.
     *
     * @return array<string, mixed>
     */
    public static function aturan(string $kunci, ?int $perusahaan = null, ?int $abaikan = null): array
    {
        $m = static::modul($kunci);
        $tabel = (new $m['kelas'])->getTable();
        $aturan = [];

        foreach (static::kolomIsian($kunci) as $k) {
            $r = [$k['wajib'] ?? false ? 'required' : 'nullable'];

            switch ($k['t']) {
                case 'angka':
                    $r[] = 'numeric';
                    $r[] = 'min:'.($k['min'] ?? 0);
                    if (isset($k['maks'])) $r[] = 'max:'.$k['maks'];
                    break;
                case 'tanggal':
                case 'waktu':
                    $r[] = 'date';
                    break;
                case 'pilih':
                    $r[] = Rule::in($k['opsi']);
                    break;
                case 'tautan':
                    $r[] = 'url:https,http';
                    $r[] = 'max:500';
                    break;
                case 'panjang':
                    $r[] = 'string';
                    $r[] = 'max:'.($k['panjang'] ?? 5000);
                    break;
                default:
                    $r[] = 'string';
                    $r[] = 'max:'.($k['panjang'] ?? 190);
            }

            if ($k['unik'] ?? false) {
                $r[] = Rule::unique($tabel, $k['k'])
                    ->where(fn ($q) => $perusahaan ? $q->where('company_id', $perusahaan) : $q->whereNull('company_id'))
                    ->ignore($abaikan);
            }

            $aturan[$k['k']] = $r;
        }

        return $aturan;
    }

    /** Ringkas katalog untuk halaman: tanpa nama kelas model. */
    public static function untukHalaman(string $kunci): array
    {
        $m = static::modul($kunci);

        return [
            'kunci' => $kunci, 'judul' => $m['judul'], 'grup' => $m['grup'], 'ket' => $m['ket'], 'tambah' => $m['tambah'],
            'ikon' => $m['ikon'], 'slug' => $m['slug'], 'master' => $m['master'] ?? false, 'filter' => $m['filter'] ?? [],
            'jumlah' => $m['jumlah'] ?? [], 'tambahDi' => $m['tambahDi'] ?? null,
            'kolom' => array_map(fn ($k) => [
                'k' => $k['k'], 'l' => $k['l'], 't' => $k['t'], 'wajib' => $k['wajib'] ?? false, 'opsi' => $k['opsi'] ?? null,
                'des' => $k['des'] ?? null, 'rapat' => $k['rapat'] ?? false, 'satuan' => $k['satuan'] ?? null, 'lencana' => $k['lencana'] ?? false,
                'petunjuk' => $k['petunjuk'] ?? null, 'saran' => $k['saran'] ?? null, 'daftar' => $k['daftar'] ?? true,
                'panjang' => $k['panjang'] ?? null, 'min' => $k['min'] ?? null, 'maks' => $k['maks'] ?? null, 'besar' => $k['besar'] ?? false,
                'bawaan' => $k['bawaan'] ?? null, 'tipe' => $k['tipe'] ?? null,
            ], static::kolomTampil($kunci)),
        ];
    }

    /** Daftar modul per kelompok untuk navigasi di dalam halaman. */
    public static function nav(): array
    {
        $grup = array_fill_keys(static::GRUP, []);
        foreach (static::semua() as $k => $m) {
            $grup[$m['grup']][] = ['kunci' => $k, 'judul' => $m['judul'], 'slug' => $m['slug'], 'ikon' => $m['ikon']];
        }

        return array_filter($grup);
    }
}
