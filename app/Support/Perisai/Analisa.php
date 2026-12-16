<?php

namespace App\Support\Perisai;

use App\Models\{ActivityLog, User};
use App\Support\{Keamanan, Superadmin};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perisai: analisa satu akun dan daftar akun yang patut ditinjau (Update 88).
 *
 * Menjawab tiga pertanyaan superadmin tentang akun yang tidak dikenal:
 *   1. Dari mana akun ini datang — dibuat administrator atau mendaftar
 *      sendiri — dan apakah ia administrator tanpa jejak pembuatan.
 *   2. Dari mana ia masuk — alamat IP, perkiraan negara dan kota,
 *      jaringan, perangkat — dari activity_logs (ip dan user_agent).
 *   3. Apa yang ia lakukan — modul dan aksi yang tercatat atas namanya.
 *
 * Tanda bahaya diberi bobot; jumlahnya menjadi skor risiko. Skor hanya
 * membantu memilah — keputusan karantina tetap di tangan superadmin.
 */
final class Analisa
{
    public const BOBOT = [
        'nama_spam'         => 3,
        'admin_tanpa_jejak' => 3,
        'surel_sekali'      => 2,
        'luar_negeri'       => 2,
        'pusat_data'        => 2,
        'perangkat_skrip'   => 2,
        'gagal_masuk'       => 1,
        'belum_verifikasi'  => 1,
    ];

    public const SUREL_SEKALI_PAKAI = [
        'euploading.com', 'mailinator.com', 'guerrillamail.com', 'sharklasers.com', 'yopmail.com',
        '10minutemail.com', 'tempmail.com', 'temp-mail.org', 'dropmail.me', 'maildrop.cc', 'getnada.com',
        'trashmail.com', 'emailondeck.com', 'fakeinbox.com', 'mohmal.com', 'tempail.com', 'mail.tm',
        'spambox.us', 'mintemail.com', 'throwawaymail.com',
    ];

    public static function namaSpam(?string $nama): bool
    {
        return (bool) preg_match('/\$|https?:|www\.|\.(com|ru|xyz|top|site|online|info|biz|io|net)\b|bonus|balans|casino|crypto|btc|usdt|hadiah|gratis|withdraw/i', (string) $nama);
    }

    public static function surelSekaliPakai(?string $email): bool
    {
        $ranah = mb_strtolower((string) substr((string) strrchr((string) $email, '@'), 1));

        return $ranah !== '' && in_array($ranah, self::SUREL_SEKALI_PAKAI, true);
    }

    public static function perangkatSkrip(?string $ua): bool
    {
        $ua = trim((string) $ua);

        return $ua === '' || (bool) preg_match('/curl|wget|python|go-http|java\/|okhttp|httpclient|libwww|postman|insomnia|headless|phantom|selenium|puppeteer|playwright|scrapy|axios|node-fetch|bot\b|spider|crawler/i', $ua);
    }

    /** @return array{0:string,1:string} [label, nada] */
    public static function tingkat(int $skor): array
    {
        if ($skor >= 5) return ['Tinggi', 'tinggi'];
        if ($skor >= 2) return ['Sedang', 'sedang'];

        return ['Rendah', 'rendah'];
    }

    /** Log "Buat pengguna" untuk akun ini, bila ada. */
    private static function jejakDibuat(User $u): ?ActivityLog
    {
        return ActivityLog::query()
            ->where('action', 'Buat pengguna')
            ->where('detail', 'like', '%('.$u->email.')%')
            ->latest('id')->first();
    }

    /** @return array<string,mixed> */
    public static function akun(User $akun): array
    {
        $email = mb_strtolower((string) $akun->email);
        $dibuat = self::jejakDibuat($akun);
        $sebelum = (array) ($akun->karantina_sebelum ?? []);
        $pernahAdmin = (bool) $akun->is_admin || (bool) ($sebelum['is_admin'] ?? false);

        $asal = $dibuat
            ? 'Dibuat administrator lewat Kelola Pengguna'.($dibuat->username ? ' oleh '.$dibuat->username : '').'.'
            : 'Mendaftar sendiri lewat halaman Daftar, atau dibuat sebelum jejak aktivitas berjalan.';

        /* Satu kueri untuk semua jejak atas nama akun ini, ditambah
           percobaan masuk gagal ke surelnya (user_id kosong bila surelnya
           salah ketik, jadi dicari juga lewat detail). */
        $log = ActivityLog::query()
            ->where(function ($q) use ($akun, $email) {
                $q->where('user_id', $akun->id)
                  ->orWhere(fn ($w) => $w->where('module', Keamanan::MODUL)
                      ->whereIn('action', Keamanan::PERISTIWA_GAGAL)
                      ->where('detail', $email));
            })
            ->latest('id')->limit(400)
            ->get(['id', 'module', 'action', 'detail', 'ip', 'user_agent', 'created_at']);

        $masuk = $log->where('module', Keamanan::MODUL)->values();
        $aksi  = $log->where('module', '!=', Keamanan::MODUL)->values();

        $ip = [];
        foreach ($log as $l) {
            if (! $l->ip) continue;
            $ip[$l->ip] ??= ['ip' => $l->ip, 'masuk' => 0, 'gagal' => 0, 'aksi' => 0, 'pertama' => $l->created_at, 'terakhir' => $l->created_at, 'perangkat' => []];
            $b = &$ip[$l->ip];
            if ($l->module === Keamanan::MODUL && $l->action === Keamanan::MASUK) $b['masuk']++;
            elseif (in_array($l->action, Keamanan::PERISTIWA_GAGAL, true)) $b['gagal']++;
            elseif ($l->module !== Keamanan::MODUL) $b['aksi']++;
            if ($l->user_agent) $b['perangkat'][Keamanan::ringkasPerangkat($l->user_agent)] = true;
            if ($l->created_at < $b['pertama'])  $b['pertama']  = $l->created_at;
            if ($l->created_at > $b['terakhir']) $b['terakhir'] = $l->created_at;
            unset($b);
        }

        $lokasi = LokasiIp::banyak(array_keys($ip));
        $baris = collect($ip)->map(fn ($b) => [
            'ip'        => $b['ip'],
            'lokal'     => LokasiIp::lokal($b['ip']),
            'lokasi'    => $lokasi[$b['ip']] ?? null,
            'masuk'     => $b['masuk'],
            'gagal'     => $b['gagal'],
            'aksi'      => $b['aksi'],
            'perangkat' => array_keys($b['perangkat']),
            'pertama'   => $b['pertama']?->toIso8601String(),
            'terakhir'  => $b['terakhir']?->toIso8601String(),
        ])->sortByDesc('terakhir')->values();

        $tanda = [];
        if (self::namaSpam($akun->name)) $tanda['nama_spam'] = 'Nama akun berbentuk iklan atau spam.';
        if ($pernahAdmin && ! $dibuat) $tanda['admin_tanpa_jejak'] = 'Berperan administrator tanpa jejak pembuatan oleh administrator lain.';
        if (self::surelSekaliPakai($email)) $tanda['surel_sekali'] = 'Memakai alamat surel sekali pakai.';
        $luar = $baris->pluck('lokasi')->filter(fn ($l) => $l && $l['negara'] && $l['negara'] !== 'ID');
        if ($luar->isNotEmpty()) {
            $tanda['luar_negeri'] = 'Masuk atau beraksi dari luar Indonesia: '.$luar->pluck('namaNegara')->unique()->implode(', ').'.';
        }
        if ($baris->pluck('lokasi')->filter()->contains(fn ($l) => $l['pusatData'])) {
            $tanda['pusat_data'] = 'Memakai jaringan pusat data, VPN, atau proksi.';
        }
        if ($masuk->contains(fn ($m) => $m->user_agent !== null && self::perangkatSkrip($m->user_agent))) {
            $tanda['perangkat_skrip'] = 'Masuk memakai skrip atau bot, bukan peramban.';
        }
        $gagal = $masuk->whereIn('action', Keamanan::PERISTIWA_GAGAL)->count();
        if ($gagal >= 5) $tanda['gagal_masuk'] = $gagal.' kali gagal masuk.';
        if (! $akun->hasVerifiedEmail()) $tanda['belum_verifikasi'] = 'Surel belum terverifikasi.';

        $skor = array_sum(array_map(fn ($k) => self::BOBOT[$k] ?? 1, array_keys($tanda)));

        return [
            'asal'        => $asal,
            'pernahAdmin' => $pernahAdmin,
            'ip'          => $baris->all(),
            'masuk'       => $masuk->take(150)->map(fn ($m) => [
                'waktu' => $m->created_at?->toIso8601String(), 'peristiwa' => $m->action, 'ip' => $m->ip,
                'perangkat' => Keamanan::ringkasPerangkat($m->user_agent),
            ])->values()->all(),
            'aksi'        => $aksi->take(150)->map(fn ($a) => [
                'waktu' => $a->created_at?->toIso8601String(), 'modul' => $a->module, 'aksi' => $a->action,
                'detail' => mb_substr((string) $a->detail, 0, 200), 'ip' => $a->ip,
            ])->values()->all(),
            'modul'       => $aksi->countBy('module')->sortDesc()->all(),
            'tanda'       => array_values($tanda),
            'skor'        => $skor,
            'tingkat'     => self::tingkat($skor),
            'lokasiNyala' => (bool) config('perisai.lokasi', true),
        ];
    }

    /**
     * Akun yang patut ditinjau, tanpa pencarian lokasi (cepat).
     * Superadmin tidak pernah masuk daftar ini.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public static function mencurigakan(int $batas = 150): Collection
    {
        $calon = User::query()
            ->whereNotIn(DB::raw('LOWER(email)'), Superadmin::daftar() ?: [''])
            ->whereNull('karantina_at')
            ->where(fn ($q) => $q->where('is_admin', true)
                ->orWhereNull('email_verified_at')
                ->orWhere('name', 'like', '%$%')->orWhere('name', 'like', '%http%')
                ->orWhere('name', 'like', '%.com%')->orWhere('name', 'like', '%www.%'))
            ->latest('id')->limit($batas)->get();

        if ($calon->isEmpty()) return collect();

        $dibuat = ActivityLog::query()->where('action', 'Buat pengguna')->pluck('detail')
            ->map(fn ($d) => preg_match('/\(([^)]+@[^)]+)\)\s*$/', (string) $d, $m) ? mb_strtolower($m[1]) : null)
            ->filter()->flip();

        $gagal = ActivityLog::query()->where('module', Keamanan::MODUL)
            ->whereIn('action', Keamanan::PERISTIWA_GAGAL)
            ->whereIn('detail', $calon->pluck('email')->map(fn ($e) => mb_strtolower($e)))
            ->selectRaw('detail, COUNT(*) as n')->groupBy('detail')->pluck('n', 'detail');

        return $calon->map(function (User $u) use ($dibuat, $gagal) {
            $e = mb_strtolower($u->email);
            $tanda = [];
            if (self::namaSpam($u->name)) $tanda['nama_spam'] = 'Nama spam';
            if ($u->is_admin && ! $dibuat->has($e)) $tanda['admin_tanpa_jejak'] = 'Admin tanpa jejak';
            if (self::surelSekaliPakai($e)) $tanda['surel_sekali'] = 'Surel sekali pakai';
            if (($gagal[$e] ?? 0) >= 5) $tanda['gagal_masuk'] = $gagal[$e].'x gagal masuk';
            if (! $u->hasVerifiedEmail()) $tanda['belum_verifikasi'] = 'Surel belum terverifikasi';

            $skor = array_sum(array_map(fn ($k) => self::BOBOT[$k] ?? 1, array_keys($tanda)));

            return [
                'id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'admin' => (bool) $u->is_admin,
                'dibuat' => $u->created_at?->toIso8601String(), 'tanda' => array_values($tanda),
                'skor' => $skor, 'tingkat' => self::tingkat($skor),
            ];
        })->filter(fn ($r) => $r['skor'] > 0)->sortByDesc('skor')->values();
    }
}
