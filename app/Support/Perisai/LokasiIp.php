<?php

namespace App\Support\Perisai;

use Illuminate\Support\Facades\{DB, Http, Log, Schema};

/**
 * Perisai: dari mana sebuah alamat IP berasal (Update 88).
 *
 * Negara, wilayah, kota, dan penyedia jaringan dari ipinfo.io, ditembolok
 * di tabel perisai_lokasi_ip. Lokasi dari IP adalah PERKIRAAN: tepat
 * untuk negara, sering meleset untuk kota, dan menunjuk lokasi server
 * bila orangnya memakai VPN. Karena itu jaringan milik pusat data juga
 * ditandai — tanda kuat bahwa pemakainya menyembunyikan asal sebenarnya.
 */
final class LokasiIp
{
    /** Kata kunci nama jaringan milik pusat data, awan, atau VPN. */
    public const PUSAT_DATA = [
        'amazon', 'aws', 'google cloud', 'google llc', 'microsoft', 'azure', 'digitalocean', 'linode', 'akamai',
        'vultr', 'choopa', 'ovh', 'hetzner', 'contabo', 'oracle', 'alibaba', 'tencent', 'huawei cloud',
        'cloudflare', 'm247', 'leaseweb', 'datacamp', 'hostinger', 'ionos', 'scaleway', 'colocrossing',
        'hostwinds', 'psychz', 'nforce', 'zenlayer', 'cdn77', 'g-core', 'gcore', 'servers.com', 'tzulo',
        'quadranet', 'frantech', 'buyvm', 'vpn', 'proxy', 'tor ', 'data center', 'datacenter', 'hosting',
    ];

    public const NEGARA = [
        'ID' => 'Indonesia', 'SG' => 'Singapura', 'MY' => 'Malaysia', 'US' => 'Amerika Serikat',
        'NL' => 'Belanda', 'DE' => 'Jerman', 'GB' => 'Inggris', 'FR' => 'Prancis', 'RU' => 'Rusia',
        'CN' => 'Tiongkok', 'HK' => 'Hong Kong', 'JP' => 'Jepang', 'KR' => 'Korea Selatan',
        'IN' => 'India', 'VN' => 'Vietnam', 'TH' => 'Thailand', 'PH' => 'Filipina', 'AU' => 'Australia',
        'UA' => 'Ukraina', 'BR' => 'Brasil', 'CA' => 'Kanada', 'TR' => 'Turki', 'PK' => 'Pakistan',
        'BD' => 'Bangladesh', 'NG' => 'Nigeria', 'RO' => 'Rumania', 'PL' => 'Polandia', 'TW' => 'Taiwan',
    ];

    public static function lokal(?string $ip): bool
    {
        return ! filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    public static function pusatData(?string $jaringan): bool
    {
        $j = mb_strtolower((string) $jaringan);
        if ($j === '') return false;

        foreach (self::PUSAT_DATA as $kata) {
            if (str_contains($j, $kata)) return true;
        }

        return false;
    }

    public static function namaNegara(?string $kode): ?string
    {
        $kode = strtoupper((string) $kode);

        return self::NEGARA[$kode] ?? ($kode !== '' ? $kode : null);
    }

    /**
     * Lokasi untuk banyak IP: dari tembolok bila masih segar, sisanya dicari
     * ke ipinfo.io sampai batas maks_cari supaya halaman tidak menunggu lama.
     *
     * @param  list<string>  $daftarIp
     * @return array<string, array<string,mixed>|null>
     */
    public static function banyak(array $daftarIp): array
    {
        $daftarIp = array_values(array_unique(array_filter($daftarIp)));
        $hasil = array_fill_keys($daftarIp, null);

        if (! $daftarIp || ! Schema::hasTable('perisai_lokasi_ip')) return $hasil;

        $segar = now()->subDays(max(1, (int) config('perisai.simpan_hari', 30)));
        foreach (DB::table('perisai_lokasi_ip')->whereIn('ip', $daftarIp)->where('updated_at', '>=', $segar)->get() as $b) {
            $hasil[$b->ip] = self::bentuk((array) $b);
        }

        if (! config('perisai.lokasi', true)) return $hasil;

        $sisa = max(0, (int) config('perisai.maks_cari', 15));
        foreach ($hasil as $ip => $lokasi) {
            if ($lokasi !== null || self::lokal($ip) || $sisa <= 0) continue;
            $sisa--;
            $hasil[$ip] = self::cari($ip);
        }

        return $hasil;
    }

    /** @return array<string,mixed>|null */
    public static function cari(string $ip): ?array
    {
        try {
            $jawab = Http::acceptJson()
                ->timeout(max(1, (int) config('perisai.jeda_detik', 4)))
                ->get('https://ipinfo.io/'.rawurlencode($ip).'/json', array_filter([
                    'token' => trim((string) config('perisai.ipinfo_token')) ?: null,
                ]));
        } catch (\Throwable $e) {
            Log::warning('Perisai: layanan lokasi IP tidak dapat dihubungi', ['galat' => $e->getMessage()]);

            return null;
        }

        $d = $jawab->successful() ? $jawab->json() : null;
        if (! is_array($d) || ! empty($d['bogon']) || isset($d['error'])) return null;

        [$lintang, $bujur] = [null, null];
        if (! empty($d['loc']) && str_contains((string) $d['loc'], ',')) {
            [$lintang, $bujur] = array_map('floatval', explode(',', (string) $d['loc'], 2));
        }

        $baris = [
            'negara'     => isset($d['country']) ? substr((string) $d['country'], 0, 2) : null,
            'wilayah'    => self::potong($d['region'] ?? null, 120),
            'kota'       => self::potong($d['city'] ?? null, 120),
            'jaringan'   => self::potong($d['org'] ?? null, 191),
            'nama_host'  => self::potong($d['hostname'] ?? null, 191),
            'lintang'    => $lintang,
            'bujur'      => $bujur,
            'pusat_data' => self::pusatData(($d['org'] ?? '').' '.($d['hostname'] ?? '')),
            'sumber'     => 'ipinfo.io',
        ];

        try {
            DB::table('perisai_lokasi_ip')->updateOrInsert(['ip' => $ip], $baris + ['created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Perisai: lokasi IP tidak tersimpan', ['ip' => $ip, 'galat' => $e->getMessage()]);
        }

        return self::bentuk($baris + ['ip' => $ip]);
    }

    /** @param array<string,mixed> $b @return array<string,mixed> */
    private static function bentuk(array $b): array
    {
        return [
            'negara'     => $b['negara'] ?? null,
            'namaNegara' => self::namaNegara($b['negara'] ?? null),
            'wilayah'    => $b['wilayah'] ?? null,
            'kota'       => $b['kota'] ?? null,
            'jaringan'   => $b['jaringan'] ?? null,
            'lintang'    => isset($b['lintang']) ? (float) $b['lintang'] : null,
            'bujur'      => isset($b['bujur']) ? (float) $b['bujur'] : null,
            'pusatData'  => (bool) ($b['pusat_data'] ?? false),
        ];
    }

    private static function potong(mixed $teks, int $panjang): ?string
    {
        $teks = trim((string) $teks);

        return $teks === '' ? null : mb_substr($teks, 0, $panjang);
    }
}
