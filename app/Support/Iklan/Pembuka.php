<?php

namespace App\Support\Iklan;

use App\Models\Iklan\{Kampanye, StatistikHarian};
use App\Support\Anggota\{Hak, Konversi};
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Iklan pembuka modul untuk pengguna Bronze (FSD §11.4, keputusan K-16):
 * setiap kali ia masuk ke modul yang BERBEDA dari modul terakhir yang
 * dibukanya, satu iklan layar penuh tampil di atas halaman modul.
 *
 * Diputuskan di server dan dikirim sebagai prop bersama `iklanPembuka`
 * (HandleInertiaRequests), sehingga berlaku untuk seluruh halaman Inertia
 * tanpa menyentuh satu controller pun.
 *
 * Statistik HANYA agregat harian per kampanye & modul — tanpa IP, agen
 * peramban, atau id pengguna (UU 27/2022). Token beacon bertanda HMAC
 * terikat ke akun dan kedaluwarsa 10 menit; tiap peristiwa dihitung
 * sekali per token.
 */
final class Pembuka
{
    public const PERISTIWA = ['tampil', 'selesai', 'lewati', 'klik', 'klik_upgrade'];

    public const SESI_MODUL = 'iklan.modul_terakhir';
    public const SESI_WAKTU = 'iklan.waktu_terakhir';

    /** Ditandai PastikanHak saat menggambar layar Terkunci (ajakannya sudah upgrade). */
    public const PENANDA_TERKUNCI = 'hak.terkunci';

    /** Alamat yang tidak pernah ditimpa iklan: uang, langganan, undangan, cetak/ekspor/unduh. */
    private const ALAMAT_KECUALI = [
        'harga', 'harga/*', 'bayar/*', 'langganan', 'langganan/*', 'workspace/*', 'undangan/*',
        // Di Cloud /pembelian bersampul Dashboard (Update 34) — tetap tanpa pembuka.
        'pembelian', 'pembelian/*',
        '*cetak*', '*ekspor*', '*unduh*', '*print*', 'profile', 'profile/*',
    ];

    private const MENIT_TOKEN = 10;

    public static function untuk(Request $r): ?array
    {
        if (! config('anggota.iklan.pembuka_modul') || ! Hak::cloud()) return null;

        $u = $r->user();
        if (! $u || ! Hak::boleh($u, 'iklan.pembuka_modul')) return null;

        if (! $r->isMethod('GET')) return null;
        if ($r->header('X-Inertia-Partial-Data') || $r->header('X-Inertia-Partial-Component')) return null;
        if ($r->header('X-Inertia-Prefetch')) return null;
        $tujuan = strtolower((string) ($r->header('Sec-Purpose') ?? $r->header('Purpose') ?? ''));
        if (str_contains($tujuan, 'prefetch') || str_contains($tujuan, 'prerender')) return null;
        if ($r->expectsJson() && ! $r->header('X-Inertia')) return null;
        if (! $r->hasSession()) return null;

        $modul = Menu::modulAktif();
        $sesi = $r->session();

        /* Langkah 4–9 FSD: modul dicatat walau iklan tidak tampil, supaya
           "kembali ke modul sebelumnya" tetap dihitung membuka modul.
           Selama pengenalan (tur sambutan) pengguna baru belum selesai,
           iklan ditunda — dua lapisan layar penuh sekaligus menutupi
           sambutan yang justru mengajarkan cara memakai aplikasinya. */
        if (in_array($modul, (array) config('anggota.iklan.kecuali_modul', []), true)
            || $r->is(...self::ALAMAT_KECUALI)
            || $r->attributes->get(self::PENANDA_TERKUNCI)
            || \App\Support\Tur::perlu($u)) {
            $sesi->put(self::SESI_MODUL, $modul);

            return null;
        }

        if ($sesi->get(self::SESI_MODUL) === $modul) return null;
        $sesi->put(self::SESI_MODUL, $modul);

        $jeda = (int) config('anggota.iklan.jeda_menit', 0);
        $lalu = (int) $sesi->get(self::SESI_WAKTU, 0);
        if ($jeda > 0 && $lalu > 0 && now()->timestamp - $lalu < $jeda * 60) return null;

        $k = self::pilih($modul, $u);
        if (! $k) return null;

        $waktu = now()->timestamp;
        $sesi->put(self::SESI_WAKTU, $waktu);
        $token = self::token($u->id, $k->id, $modul, $waktu);

        return [
            'token'      => $token,
            'modul'      => $modul,
            'labelModul' => Menu::modul($modul)['label'] ?? $modul,
            'kampanye'   => [
                'judul'     => $k->judul,
                'isi'       => $k->isi,
                'jenis'     => $k->jenis_materi,
                'gambar'    => $k->jenis_materi === 'gambar' ? \App\Support\Berkas::terbuka($k->materi) : null,
                'ajakan'    => $k->ajakan,
                'tautan'    => self::tautanAman($k->tautan),
                'pengiklan' => $k->pengiklan_id ? DB::table('iklan_pengiklan')->where('id', $k->pengiklan_id)->value('nama') : null,
                'durasi'    => max(1, (int) $k->durasi_detik),
                // "Minta penawaran" hanya untuk sponsor sungguhan — promosi sendiri tidak mengumpulkan kontak.
                'prospek'   => (bool) ($k->terima_prospek && $k->pengiklan_id),
            ],
            'lewatiSetelah' => (int) config('anggota.iklan.lewati_detik', 5),
            /* Ajakan menurut keadaan akun (Update 33): penawaran lanjut
               personal → uji coba Gold (yang benar-benar dapat dimulai) →
               Silver. Layar menjagokan yang pertama tersedia. */
            'ajakan' => [
                'silver'    => route('harga.checkout', 'silver'),
                'harga'     => route('harga'),
                'ujiCoba'   => Konversi::bisaUjiCoba($u) ? route('workspace.baru') : null,
                'penawaran' => Konversi::penawaran($u),
            ],
            'beacon' => route('iklan.pembuka.beacon', ['token' => $token, 'peristiwa' => 'PERISTIWA']),
            'prospekUrl' => route('iklan.pembuka.prospek', ['token' => $token]),
            'kontak' => ['nama' => $u->name, 'perusahaan' => $u->company && ! $u->company->demo ? $u->company->name : null],
        ];
    }

    /**
     * Kampanye untuk modul ini, menurut nilai uangnya:
     *  1. sponsor EKSKLUSIF yang menargetkan modul ini (dibayar per bulan —
     *     ia membeli seluruh tayangan modulnya);
     *  2. sponsor lain (eCPM / prospek) dalam tanggal & batas tayangnya;
     *  3. promosi EQOHSEE sendiri (cadangan) — mendorong upgrade.
     * Di tiap tingkat dipilih acak berbobot.
     */
    public static function pilih(string $modul, ?\App\Models\User $u = null): ?Kampanye
    {
        $hari = today()->toDateString();

        $aktif = Kampanye::query()->where('slot', 'pembuka_modul')->where('aktif', true)
            ->where(fn ($q) => $q->whereNull('mulai')->orWhereDate('mulai', '<=', $hari))
            ->where(fn ($q) => $q->whereNull('berakhir')->orWhereDate('berakhir', '>=', $hari))
            ->get()
            ->filter(fn (Kampanye $k) => empty($k->target_modul) || in_array($modul, (array) $k->target_modul, true));

        $sponsor = $aktif->where('cadangan', false)->filter(function (Kampanye $k) {
            if (! $k->maks_tayang) return true;

            return (int) StatistikHarian::query()->where('kampanye_id', $k->id)->sum('tayang') < $k->maks_tayang;
        });

        $eksklusif = $sponsor->where('model_harga', Kampanye::EKSKLUSIF);

        $pilihan = match (true) {
            $eksklusif->isNotEmpty() => $eksklusif,
            $sponsor->isNotEmpty() => $sponsor,
            default => self::cadanganUntuk($aktif->where('cadangan', true), $u),
        };

        if ($pilihan->isEmpty()) {
            $bawaan = self::cadanganBawaan();
            if (! $bawaan) return null;
            $pilihan = collect([$bawaan]);
        }

        return self::acakBerbobot($pilihan->values());
    }

    /**
     * Promosi sendiri menurut keadaan akun (Update 33). Yang masih dapat
     * memulai uji coba lebih sering melihat ajakan uji coba Gold — langkah
     * termurah menuju berbayar. Yang tidak lagi dapat tidak pernah melihat
     * promosi yang menjanjikan uji coba gratis yang tidak dapat ia ambil.
     *
     * @param \Illuminate\Support\Collection<int, Kampanye> $c
     * @return \Illuminate\Support\Collection<int, Kampanye>
     */
    private static function cadanganUntuk($c, ?\App\Models\User $u)
    {
        if (! $u || $c->isEmpty()) return $c;

        $janjiUji = fn (Kampanye $k) => $k->kode === 'PROMO-GOLD';

        if (Konversi::bisaUjiCoba($u)) {
            // Bobot dilipatkan di memori saja (tidak disimpan): uji coba tiga kali lebih sering.
            return $c->each(function (Kampanye $k) use ($janjiUji) {
                if ($janjiUji($k)) $k->bobot = max(1, (int) $k->bobot) * 3;
            });
        }

        $lain = $c->reject($janjiUji);

        return $lain->isNotEmpty() ? $lain : $c;
    }

    /** @param \Illuminate\Support\Collection<int, Kampanye> $pilihan */
    private static function acakBerbobot($pilihan): Kampanye
    {
        $jumlah = max(1, (int) $pilihan->sum(fn ($k) => max(1, (int) $k->bobot)));
        $titik = random_int(1, $jumlah);
        foreach ($pilihan as $k) {
            $titik -= max(1, (int) $k->bobot);
            if ($titik <= 0) return $k;
        }

        return $pilihan->first();
    }

    /**
     * Promosi EQOHSEE bawaan — dipakai sebelum `anggota:paket` menerbitkan
     * yang lengkap. Bila sudah ada tetapi dimatikan admin, tidak ada iklan:
     * kampanye yang dimatikan tidak pernah tampil.
     */
    private static function cadanganBawaan(): ?Kampanye
    {
        if (Kampanye::query()->where('kode', 'PROMO-SILVER')->exists()) return null;

        return Kampanye::create(['kode' => 'PROMO-SILVER'] + self::PROMOSI['PROMO-SILVER']);
    }

    /** Promosi cadangan yang diterbitkan `anggota:paket` (tidak ditimpa bila sudah ada). */
    public const PROMOSI = [
        'PROMO-SILVER' => [
            'slot' => 'pembuka_modul', 'judul' => 'Kerja HSE tanpa jeda iklan',
            'isi' => 'Silver mulai Rp149rb/bulan: modul audit pilihan, Hazard Report, ekspor PDF tanpa tanda air, dan 3 pengguna.',
            'jenis_materi' => 'promo', 'durasi_detik' => 5, 'ajakan' => 'Lihat paket', 'tautan' => '/harga',
            'bobot' => 3, 'cadangan' => true, 'aktif' => true,
        ],
        'PROMO-GOLD' => [
            'slot' => 'pembuka_modul', 'judul' => 'Satu workspace untuk IUP dan 3 IUJP',
            'isi' => 'Gold Rp399rb/bulan: semua modul terbuka, konsolidasi kontraktor, ekspor Excel, 10 pengguna. Mulai dari uji coba Silver 7 hari tanpa kartu.',
            'jenis_materi' => 'promo', 'durasi_detik' => 5, 'ajakan' => 'Coba Gold', 'tautan' => '/harga',
            'bobot' => 2, 'cadangan' => true, 'aktif' => true,
        ],
        'PROMO-ESG' => [
            'slot' => 'pembuka_modul', 'judul' => 'Paket Environment & ESG',
            'isi' => 'Lingkungan, air, konservasi, rehabilitasi DAS, energi, karbon, dan LCA — semuanya termasuk di paket Gold.',
            'jenis_materi' => 'promo', 'durasi_detik' => 5, 'ajakan' => 'Lihat add-on', 'tautan' => '/harga#tambahan',
            'bobot' => 1, 'cadangan' => true, 'aktif' => true,
        ],
    ];

    /* ───────────── token & statistik ───────────── */

    public static function token(int $userId, int $kampanyeId, string $modul, int $waktu): string
    {
        $isi = rtrim(strtr(base64_encode("{$kampanyeId}|{$modul}|{$waktu}"), '+/', '-_'), '=');

        return $isi.'.'.substr(hash_hmac('sha256', "{$userId}|{$kampanyeId}|{$modul}|{$waktu}", self::kunci()), 0, 40);
    }

    /**
     * @param  int  $menit  umur token; formulir prospek diberi waktu lebih panjang
     * @return array{kampanye:int, modul:string, waktu:int}|null
     */
    public static function baca(string $token, int $userId, int $menit = self::MENIT_TOKEN): ?array
    {
        [$isi, $tanda] = array_pad(explode('.', $token, 2), 2, '');
        $polos = base64_decode(strtr($isi, '-_', '+/'), true);
        if ($polos === false || substr_count($polos, '|') !== 2) return null;

        [$kampanye, $modul, $waktu] = explode('|', $polos);
        if (! ctype_digit($kampanye) || ! ctype_digit($waktu)) return null;

        $harus = substr(hash_hmac('sha256', "{$userId}|{$kampanye}|{$modul}|{$waktu}", self::kunci()), 0, 40);
        if (! hash_equals($harus, $tanda)) return null;
        if (abs(now()->timestamp - (int) $waktu) > $menit * 60) return null;

        return ['kampanye' => (int) $kampanye, 'modul' => $modul, 'waktu' => (int) $waktu];
    }

    /** Naikkan satu kolom statistik harian; tiap peristiwa sekali per token. */
    public static function catat(string $token, array $data, string $peristiwa): bool
    {
        if (! in_array($peristiwa, self::PERISTIWA, true)) return false;
        if (! Cache::add('iklan:'.hash('sha256', $token).':'.$peristiwa, 1, now()->addMinutes(self::MENIT_TOKEN + 1))) {
            return false;
        }
        if (! Kampanye::query()->whereKey($data['kampanye'])->exists()) return false;

        /* Pembangun kueri, bukan model: tanggal disimpan sebagai teks
           Y-m-d yang sama di semua mesin basis data, sehingga baris hari
           ini selalu ditemukan kembali (sama seperti kunjungan_harian). */
        $kunci = ['kampanye_id' => $data['kampanye'], 'tanggal' => today()->toDateString(),
            'modul' => substr($data['modul'], 0, 40)];

        if (! DB::table('iklan_statistik_harian')->where($kunci)->exists()) {
            try {
                DB::table('iklan_statistik_harian')->insert($kunci);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Beacon lain baru saja membuat baris yang sama — cukup naikkan.
            }
        }

        // Peristiwa beacon 'tampil' dicatat di kolom 'tayang'; selebihnya bernama sama.
        DB::table('iklan_statistik_harian')->where($kunci)->increment($peristiwa === 'tampil' ? 'tayang' : $peristiwa);

        return true;
    }

    /** Naikkan hitungan prospek hari ini (dipanggil sesudah prospek tersimpan). */
    public static function hitungProspek(int $kampanyeId, string $modul): void
    {
        $kunci = ['kampanye_id' => $kampanyeId, 'tanggal' => today()->toDateString(), 'modul' => substr($modul, 0, 40)];

        if (! DB::table('iklan_statistik_harian')->where($kunci)->exists()) {
            try {
                DB::table('iklan_statistik_harian')->insert($kunci);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            }
        }

        DB::table('iklan_statistik_harian')->where($kunci)->increment('prospek');
    }

    private static function kunci(): string
    {
        return (string) (config('anggota.iklan.hmac_kunci') ?: hash_hmac('sha256', 'iklan-pembuka', (string) config('app.key')));
    }

    /** Hanya tautan relatif situs ini atau https — bukan javascript:/data:. */
    private static function tautanAman(?string $t): ?string
    {
        if (! $t) return null;
        if (str_starts_with($t, '/') && ! str_starts_with($t, '//')) return $t;

        return preg_match('#^https://#i', $t) ? $t : null;
    }
}
