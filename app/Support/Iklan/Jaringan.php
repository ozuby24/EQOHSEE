<?php

namespace App\Support\Iklan;

use App\Models\Pengaturan;
use App\Models\User;
use App\Support\Anggota\{DaftarHarga, Hak, Konversi, Workspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Jaringan iklan pihak ketiga: Google AdSense dan Monetag (PASANG Update 29).
 *
 * SIAPA yang melihat iklan — satu aturan untuk keduanya:
 *  - tidak pernah admin;
 *  - mode cloud: paket yang memuat hak `iklan.tampil` (Bronze). Uji coba dan
 *    paket berbayar tidak pernah (Hak::petakan) — itu salah satu yang dibeli;
 *  - mode dedicated: akun di perusahaan demo, yaitu pendaftar mandiri yang
 *    belum diizinkan admin (Update 26). Akun perusahaan pelanggan tidak pernah;
 *  - pengunjung yang belum masuk: tulisan Panduan saja (halaman Blade yang
 *    berisi bacaan penerbit), bila admin mengizinkan. Bukan halaman depan:
 *    halaman pemasaran produk sendiri bukan isi penerbit, dan unit iklan di
 *    sana menurunkan nilai situs di mata peninjau AdSense (PASANG Update 48).
 *
 * DI MANA tidak pernah: masuk/daftar/sandi, harga/katalog/pembayaran/
 * langganan/workspace, admin, profil & keamanan akun, halaman hukum, tautan
 * bertoken (kuesioner, ujian, verifikasi kartu), mode lapangan, cetak/ekspor,
 * formulir isian, dan layar Terkunci. Formulir dikecualikan karena iklan di
 * dekat tombol simpan mengundang klik tidak sengaja — pelanggaran kebijakan
 * AdSense yang paling sering membuat akun penerbit ditangguhkan.
 *
 * Keputusan diambil sekali per permintaan di server: Blade memakainya untuk
 * memasang skrip di <head>, TajukKeamanan untuk melonggarkan CSP dokumen
 * yang sama, dan prop bersama `iklanJaringan` untuk banner di halaman Vue.
 *
 * Multitag Monetag (PASANG Update 51) punya gerbang sendiri, lebih sempit dan
 * mati secara bawaan: lihat bagian "Monetag Multitag" di bawah.
 */
final class Jaringan
{
    /**
     * Penanda pada permintaan: dokumen ini DOKUMEN BERIKLAN — CSP-nya
     * dilonggarkan untuk iklan (TajukKeamanan). Sejak Update 34 ditandai
     * menurut akun dan rute (dokumenIklan), tidak lagi hanya bila skripnya
     * ikut tercetak, supaya unit di halaman berikutnya dapat memuat
     * skripnya sendiri tanpa memuat ulang dokumen.
     */
    public const DIMUAT = 'iklan.adsense.dimuat';

    /** Akhiran versi Inertia untuk dokumen beriklan (HandleInertiaRequests::version). */
    public const VERSI = '+iklan';

    /**
     * Kunci sesi pratinjau iklan admin (Update 35). Admin tidak pernah melihat
     * iklan — sehingga pemilik yang memeriksa situsnya sendiri selalu menyimpulkan
     * "iklan tidak muncul". Dengan pratinjau, admin melihat unit iklan UJI
     * (data-adtest="on", tidak dihitung & tidak dibayar Google) beserta keadaannya.
     */
    public const PRATINJAU = 'iklan.pratinjau_admin';

    private const MEMO = 'iklan.jaringan.pengaturan';

    /**
     * Rute Blade terbuka yang memuat bacaan penerbit — satu-satunya yang
     * boleh memasang unit AdSense bagi pengunjung yang belum masuk.
     * Indeks Panduan dan halaman kepercayaan (Tentang, Hubungi kami,
     * Kebijakan redaksi, Syarat layanan) hanya daftar dan tautan, dan
     * kebijakan AdSense melarang iklan pada layar tanpa isi penerbit.
     */
    public const RUTE_PUBLIK_BERIKLAN = ['panduan.artikel'];

    /** Prefiks nama rute yang tidak pernah beriklan. */
    private const RUTE_TANPA_IKLAN = [
        'login', 'register', 'password', 'verification', 'dua-faktor', 'masuk', 'daftar', 'verifikasi',
        'harga', 'katalog', 'pembelian', 'bayar', 'langganan', 'workspace', 'sponsor',
        'admin', 'profile', 'keamanan', 'hukum', 'tur', 'publik', 'panduan.indeks',
        'kuesioner', 'pengujian', 'undangan', 'certificates.verify', 'perancah.verifikasi', 'audit-lingkungan.verifikasi', 'izin-publik', 'lereng-publik', 'jalan-publik',
        // Mengerjakan kuis: jawaban dan tombol kirim — iklan di sana mengundang klik tidak sengaja (Update 33).
        'quizzes.show',
        'lapangan', 'storage',
        // Halaman unduhan aplikasi (Update 54): hanya gerbang Monetag, tidak pernah AdSense.
        'aplikasi',
    ];

    /** Segmen nama rute untuk cetak, ekspor, unduhan, dan formulir isian. */
    private const SEGMEN_TANPA_IKLAN = [
        'cetak', 'cetak-kartu', 'ekspor', 'export', 'csv', 'pdf', 'excel', 'unduh', 'download', 'surat', 'lembar',
        'create', 'edit', 'baru', 'ubah', 'tambah', 'isi', 'isian', 'formulir', 'input', 'lapor', 'impor', 'unggah',
    ];

    /** Kueri pencarian teks bebas: dapat memuat nama orang yang dicari. */
    private const KUERI_PENCARIAN = ['cari', 'q', 'search'];

    /** Komponen Inertia yang tidak pernah beriklan (prefiks). */
    public const KOMPONEN_TANPA_IKLAN = [
        'Print/', 'Auth/', 'Hak/', 'Harga/', 'Pembelian/', 'Langganan/', 'Workspace/', 'Admin/', 'Error',
    ];

    /**
     * Jenis unit AdSense (Update 32) dan unit bawaannya — dibuat di akun
     * AdSense eqohsee.id. Nomor unit bukan rahasia: ia tercetak di setiap
     * halaman yang menayangkannya.
     */
    public const UNIT = [
        'tampilan'   => 'Display responsif — banner di bawah isi halaman modul',
        'multipleks' => 'Multipleks — rekomendasi di akhir bacaan & dasbor',
        'infeed'     => 'In-feed — di sela daftar pengumuman & kursus',
        'artikel'    => 'In-article — di tengah isi pengumuman',
    ];

    public const UNIT_BAWAAN = [
        'tampilan'   => '8453523209',
        'multipleks' => '4259127321',
        'infeed'     => '1023744849',
        'artikel'    => '5827359862',
    ];

    public const LAYOUT_INFEED_BAWAAN = '-hu+d-3-4b+7w';

    /** Kunci pengaturan nomor unit (yang tampilan memakai kunci lama Update 29). */
    private const KUNCI_SLOT = [
        'tampilan' => 'slot', 'multipleks' => 'slot_multipleks', 'infeed' => 'slot_infeed', 'artikel' => 'slot_artikel',
    ];

    /** Tempat item bersponsor Monetag. */
    public const TEMPAT_MONETAG = [
        'pembuka' => 'Iklan pembuka modul (bila tidak ada sponsor langsung)',
        'dasbor'  => 'Dasbor',
        'kursus'  => 'Daftar kursus',
    ];

    /**
     * Letak Multitag Monetag yang dapat dipilih admin (PASANG Update 51).
     * Tidak ada yang terpilih = Multitag tidak dipasang di mana pun, dan itu
     * bawaannya: satu tag ini membawa pop-under dan pesan iklan dalam halaman,
     * yang tidak boleh sampai ke peninjau AdSense tanpa disengaja.
     */
    public const TEMPAT_MULTITAG = [
        'publik'   => 'Halaman terbuka: halaman depan, daftar Panduan, dan tulisan Panduan yang tidak memuat unit AdSense',
        'aplikasi' => 'Di dalam aplikasi: akun paket gratis, di halaman yang boleh beriklan',
    ];

    /**
     * Tag Multitag eqohsee.id di Monetag (zona 323027). Seperti nomor unit
     * AdSense, nomor ini bukan rahasia: ia tercetak di setiap halaman yang
     * memasangnya. Admin dapat menggantinya bila Monetag menerbitkan tag baru.
     */
    public const MULTITAG_BAWAAN = ['skrip' => 'https://quge5.com/88/tag.min.js', 'zona' => '323027'];

    /** Rute terbuka yang boleh memasang Multitag (letak "publik"). Halaman masuk, harga, hukum, dan kepercayaan tidak. */
    private const RUTE_MULTITAG_PUBLIK = ['beranda', 'panduan.indeks', 'panduan.artikel'];

    /** Penanda pada permintaan: dokumen ini benar-benar mencetak Multitag, jadi CSP-nya dilonggarkan (TajukKeamanan). */
    public const MULTITAG_DIMUAT = 'iklan.multitag.dimuat';

    /** Akhiran versi Inertia untuk dokumen ber-Multitag (HandleInertiaRequests::version). */
    public const VERSI_MULTITAG = '+mt';

    /* ──────────────────────── Pengaturan ──────────────────────── */

    /**
     * Pengaturan yang berlaku: isian admin → .env → bawaan.
     *
     * @return array{adsense: array{aktif:bool, client:string, slot:string, domain:list<string>,
     *   unit: array<string, array{aktif:bool, slot:string, layout?:string}>,
     *   publik:bool, npa:bool, adsTxt:string}, monetag: array{aktif:bool, tautan:string,
     *   tempat:list<string>, judul:string, uraian:string,
     *   multitag: array{tempat:list<string>, skrip:string, zona:string}}}
     */
    public static function pengaturan(): array
    {
        $r = request();
        if ($r->attributes->has(self::MEMO)) return $r->attributes->get(self::MEMO);

        $s = array_filter(Pengaturan::semua(), fn ($k) => str_starts_with((string) $k, 'iklan.'), ARRAY_FILTER_USE_KEY);
        $c = config('anggota.iklan');

        $bool = fn (string $kunci, $bawaan) => array_key_exists($kunci, $s) ? $s[$kunci] === '1' : (bool) $bawaan;
        $teks = fn (string $kunci, $bawaan) => array_key_exists($kunci, $s) ? trim((string) $s[$kunci]) : trim((string) $bawaan);
        /* Nomor unit: isian admin → .env → unit bawaan. Isian KOSONG berarti
           "pakai bawaan", bukan "tanpa unit" — form lama (Update 29) menyimpan
           nomor unit kosong, dan unit dimatikan lewat sakelarnya sendiri. */
        $pilih = fn (string $kunci, $env, string $bawaan) => ($t = trim((string) ($s[$kunci] ?? ''))) !== ''
            ? $t : (trim((string) $env) ?: $bawaan);

        $unit = [];
        foreach (self::UNIT_BAWAAN as $jenis => $bawaan) {
            $k = self::KUNCI_SLOT[$jenis];
            $unit[$jenis] = [
                'aktif' => $bool("iklan.adsense.unit.$jenis", true),
                'slot'  => $pilih("iklan.adsense.$k", $c['adsense'][$k] ?? null, $bawaan),
            ];
        }
        $unit['infeed']['layout'] = $pilih('iklan.adsense.infeed_layout', $c['adsense']['infeed_layout'] ?? null, self::LAYOUT_INFEED_BAWAAN);

        $hasil = [
            'adsense' => [
                'aktif'  => $bool('iklan.adsense.aktif', $c['adsense']['aktif'] ?? true),
                'client' => $teks('iklan.adsense.client', $c['adsense']['client'] ?? ''),
                'slot'   => $unit['tampilan']['slot'],
                'unit'   => $unit,
                'domain' => self::daftarDomain($teks('iklan.adsense.domain', $c['adsense']['domain'] ?? '')),
                'publik' => $bool('iklan.adsense.publik', $c['adsense']['publik'] ?? true),
                'npa'    => $bool('iklan.adsense.npa', $c['adsense']['npa'] ?? false),
                'adsTxt' => $teks('iklan.adsense.ads_txt', ''),
            ],
            'monetag' => [
                'aktif'  => $bool('iklan.monetag.aktif', $c['monetag']['aktif'] ?? true),
                'tautan' => $teks('iklan.monetag.tautan', $c['monetag']['tautan'] ?? ''),
                'tempat' => array_values(array_intersect(
                    array_keys(self::TEMPAT_MONETAG),
                    array_map('trim', explode(',', $teks('iklan.monetag.tempat', implode(',', array_keys(self::TEMPAT_MONETAG))))),
                )),
                'judul'  => $teks('iklan.monetag.judul', '') ?: 'Penawaran dari sponsor',
                'uraian' => $teks('iklan.monetag.uraian', '')
                    ?: 'Iklan ini membantu EQOHSEE tetap gratis untuk paket Bronze. Dibuka di tab baru.',
                /* Multitag (Update 51): tanpa letak terpilih = mati. Alamat skrip
                   dan zona kosong berarti "pakai tag eqohsee.id bawaan". */
                'multitag' => [
                    'tempat' => array_values(array_intersect(
                        array_keys(self::TEMPAT_MULTITAG),
                        array_map('trim', explode(',', $teks('iklan.monetag.multitag_tempat', ''))),
                    )),
                    'skrip' => $teks('iklan.monetag.multitag_skrip', '') ?: self::MULTITAG_BAWAAN['skrip'],
                    'zona'  => $teks('iklan.monetag.multitag_zona', '') ?: self::MULTITAG_BAWAAN['zona'],
                ],
            ],
        ];

        $r->attributes->set(self::MEMO, $hasil);

        return $hasil;
    }

    /** Lupakan pengaturan yang sudah dibaca permintaan ini (sesudah admin menyimpan). */
    public static function lupakan(): void
    {
        request()->attributes->remove(self::MEMO);
    }

    /** "eqohsee.id, www.eqohsee.id" → ['eqohsee.id', 'www.eqohsee.id']. */
    public static function daftarDomain(string $teks): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($d) => strtolower(trim(preg_replace('#^https?://#i', '', trim($d)), " /.")),
            preg_split('/[\s,;]+/', $teks) ?: [],
        ))));
    }

    /** Kode penerbit yang sah: ca-pub- diikuti 10–20 angka. */
    public static function clientSah(?string $client): bool
    {
        return is_string($client) && preg_match('/^ca-pub-\d{10,20}$/', $client) === 1;
    }

    /** Angka unit iklan yang sah (data-ad-slot). */
    public static function slotSah(?string $slot): bool
    {
        return is_string($slot) && preg_match('/^\d{6,20}$/', $slot) === 1;
    }

    /** data-ad-layout-key unit in-feed, mis. "-hu+d-3-4b+7w". */
    public static function layoutSah(?string $kunci): bool
    {
        return is_string($kunci) && preg_match('/^[-+a-zA-Z0-9]{4,40}$/', $kunci) === 1;
    }

    /** Tautan Direct Link yang sah: https dengan host. */
    public static function tautanSah(?string $url): bool
    {
        if (! is_string($url) || $url === '' || strlen($url) > 1000) return false;
        $p = parse_url($url);

        return is_array($p) && strtolower($p['scheme'] ?? '') === 'https' && ! empty($p['host'])
            && ! isset($p['user']) && ! isset($p['pass']);
    }

    /** Host permintaan termasuk daftar domain AdSense (atau daftarnya berisi '*'). */
    public static function hostDiizinkan(?Request $r = null): bool
    {
        $host = strtolower((string) ($r ?? request())->getHost());
        foreach (self::pengaturan()['adsense']['domain'] as $d) {
            if ($d === '*' || $host === $d || str_ends_with($host, '.'.$d)) return true;
        }

        return false;
    }

    /** AdSense siap di server ini: dinyalakan, kodenya sah, dan domainnya cocok. */
    public static function adsenseSiap(?Request $r = null): bool
    {
        $a = self::pengaturan()['adsense'];

        return $a['aktif'] && self::clientSah($a['client']) && self::hostDiizinkan($r);
    }

    /** "ca-pub-123" → "pub-123" (bentuk yang dipakai ads.txt). */
    public static function penerbit(): ?string
    {
        $c = self::pengaturan()['adsense']['client'];

        return self::clientSah($c) ? substr($c, 3) : null;
    }

    /* ──────────────────────── Siapa & di mana ──────────────────────── */

    /** Admin yang menyalakan pratinjau iklan uji di sesinya. */
    public static function pratinjauAdmin(?User $u): bool
    {
        return $u !== null && $u->isAdmin() && request()->hasSession()
            && request()->session()->get(self::PRATINJAU) === true;
    }

    /** Akun ini boleh diperlihatkan iklan pihak ketiga? */
    public static function bolehMelihat(?User $u): bool
    {
        if (! $u) return false;
        if ($u->isAdmin()) return self::pratinjauAdmin($u);

        if (Hak::cloud()) return Hak::boleh($u, 'iklan.tampil');

        return (bool) $u->company?->demo;
    }

    /** Komponen Inertia ini boleh memuat unit iklan? */
    public static function komponenBoleh(?string $komponen): bool
    {
        if ($komponen === null) return true;

        foreach (self::KOMPONEN_TANPA_IKLAN as $k) {
            if (str_starts_with($komponen, $k)) return false;
        }

        return true;
    }

    /** Rute dan komponen ini boleh beriklan? Tamu hanya di tulisan Panduan. */
    public static function halamanBoleh(Request $r, ?string $komponen = null): bool
    {
        if (! $r->isMethod('GET')) return false;

        if (! self::komponenBoleh($komponen)) return false;

        $nama = (string) $r->route()?->getName();
        if ($nama === '') return false;

        /* Hasil pencarian teks bebas tidak beriklan. Skrip iklan melaporkan
           alamat halaman ke Google, dan kata pencarian di daftar pekerja
           adalah nama orang — data pribadi yang dilarang kebijakan AdSense
           ikut terkirim. Banner di halaman lain melaporkan alamat tanpa
           kueri sama sekali (Components/IklanAdsense.vue). */
        foreach (self::KUERI_PENCARIAN as $k) {
            if (filled($r->query($k))) return false;
        }

        if (! $r->user()) {
            return in_array($nama, self::RUTE_PUBLIK_BERIKLAN, true) && self::pengaturan()['adsense']['publik'];
        }

        foreach (self::RUTE_TANPA_IKLAN as $p) {
            if ($nama === $p || str_starts_with($nama, $p.'.')) return false;
        }

        $segmen = array_slice(explode('.', $nama), 1);

        return array_intersect($segmen, self::SEGMEN_TANPA_IKLAN) === [];
    }

    /**
     * Permintaan ini menghasilkan DOKUMEN BERIKLAN? (PASANG Update 34)
     *
     * Ditentukan dari akun dan RUTE saja — bukan komponennya — supaya dua
     * tempat yang membacanya selalu sepakat: CSP dokumen penuh (lewat
     * muatAdsense → TajukKeamanan) dan versi Inertia
     * (HandleInertiaRequests::version), yang menukar dokumen tanpa iklan
     * dengan dokumen beriklan begitu pengguna yang boleh melihat iklan
     * pertama kali membuka halaman yang boleh beriklan.
     *
     * Halaman uang, akun, formulir, pencarian, dan seluruh akun tanpa
     * iklan tetap "tidak" — CSP ketatnya tidak berubah.
     */
    public static function dokumenIklan(Request $r): bool
    {
        if (! self::adsenseSiap($r) || ! self::halamanBoleh($r)) return false;

        return $r->user() === null || self::bolehMelihat($r->user());
    }

    /**
     * Dokumen penuh ini memuat skrip AdSense? Dipanggil Blade saat menyusun
     * <head>. Dokumen beriklan ditandai pada permintaan supaya TajukKeamanan
     * melonggarkan CSP untuk dokumen yang sama, dan hanya untuk itu; skripnya
     * sendiri hanya tercetak bila komponennya juga boleh beriklan (layar
     * Terkunci di alamat modul tidak) — unit di halaman berikutnya memuatnya
     * sendiri (resources/js/iklan.ts).
     */
    public static function muatAdsense(Request $r, ?string $komponen = null): bool
    {
        if (! self::dokumenIklan($r)) return false;

        $r->attributes->set(self::DIMUAT, true);

        return self::komponenBoleh($komponen);
    }

    /**
     * Unit AdSense untuk halaman Blade (tulisan Panduan), atau null bila
     * halaman ini tidak beriklan bagi pengunjung ini.
     *
     * Sama seperti muatAdsense() untuk dokumen Inertia: keputusan jatuh
     * sekali per permintaan, dan memanggilnya menandai dokumen sebagai
     * dokumen beriklan supaya TajukKeamanan melonggarkan CSP-nya. Hanya
     * halaman yang benar-benar memasang unit boleh memanggilnya; halaman
     * Blade lain tetap memakai CSP ketat.
     *
     * @return array{client:string, unit:array<string,array<string,string>>, npa:bool, uji:bool}|null
     */
    public static function untukBlade(Request $r): ?array
    {
        if (! self::dokumenIklan($r)) return null;

        $p = self::pengaturan()['adsense'];

        $unit = [];
        foreach ($p['unit'] as $jenis => $isi) {
            if (! $isi['aktif'] || ! self::slotSah($isi['slot'])) continue;
            if ($jenis === 'infeed') continue; // tidak ada daftar butir di halaman bacaan
            $unit[$jenis] = ['slot' => $isi['slot']];
        }

        if ($unit === []) return null;

        /* Ditandai SETELAH ada unit yang benar-benar dipasang: dokumen tanpa
           unit tidak punya alasan memakai CSP yang dilonggarkan. */
        $r->attributes->set(self::DIMUAT, true);

        return [
            'client' => $p['client'],
            'unit'   => $unit,
            'npa'    => $p['npa'],
            'uji'    => self::pratinjauAdmin($r->user()),
        ];
    }

    /** Skrip pemuat AdSense persis seperti yang diberikan AdSense, ditambah nonce. */
    public static function skripAdsense(): string
    {
        return 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client='
            .rawurlencode(self::pengaturan()['adsense']['client']);
    }

    /**
     * Prop bersama `iklanJaringan` untuk halaman Vue (banner AdSense di bawah
     * isi halaman, item bersponsor Monetag). null = tidak ada iklan sama
     * sekali untuk akun dan halaman ini.
     *
     * @return array<string,mixed>|null
     */
    public static function untuk(Request $r): ?array
    {
        $u = $r->user();
        if (! self::bolehMelihat($u)) return null;

        $p = self::pengaturan();
        $halaman = self::halamanBoleh($r);

        $adsense = null;
        if (self::adsenseSiap($r) && $halaman) {
            $unit = [];
            foreach ($p['adsense']['unit'] as $jenis => $isi) {
                $sah = $isi['aktif'] && self::slotSah($isi['slot'])
                    && ($jenis !== 'infeed' || self::layoutSah($isi['layout'] ?? null));
                $unit[$jenis] = $sah ? array_filter(['slot' => $isi['slot'], 'layout' => $isi['layout'] ?? null]) : null;
            }
            $adsense = [
                'client' => $p['adsense']['client'],
                // Unit display — kunci lama Update 29, dipertahankan.
                'slot'   => $unit['tampilan']['slot'] ?? null,
                'unit'   => $unit,
                'npa'    => $p['adsense']['npa'],
                // Pratinjau admin: iklan uji (data-adtest) + keadaan unit terlihat.
                'uji'    => self::pratinjauAdmin($u),
            ];
        }

        $monetag = self::monetagSiap() ? [
            'tempat' => $p['monetag']['tempat'],
            'judul'  => $p['monetag']['judul'],
            'uraian' => $p['monetag']['uraian'],
            /* Tautan keluar lewat server: dihitung per tempat, lalu dialihkan.
               Tautan Monetag-nya sendiri tidak pernah dikirim ke peramban
               sebagai prop — perubahan oleh admin berlaku seketika. */
            'tautan' => collect($p['monetag']['tempat'])
                ->mapWithKeys(fn ($t) => [$t => route('sponsor.klik', $t)])->all(),
        ] : null;

        if (! $adsense && ! $monetag) return null;

        return [
            'adsense' => $adsense,
            'monetag' => $monetag,
            /* "Hilangkan iklan" — hanya di Cloud, tempat iklan memang dapat
               dihilangkan dengan berlangganan. Akun demo di server dedicated
               tidak punya halaman harga untuk dituju. */
            'hilangkan' => Hak::cloud() ? route('harga') : null,
            /* Promosi EQOHSEE untuk tempat yang tidak diisi Google (Update 35). */
            'cadangan' => $adsense ? self::cadangan($u) : null,
        ];
    }

    /**
     * Promosi EQOHSEE untuk tempat iklan yang tidak diisi Google (Update 35).
     *
     * Unit AdSense kosong bila situs belum disetujui (AdSense → Situs belum
     * "Siap"), nomor unitnya belum diisi di Monetisasi → Pengaturan, atau
     * peramban memblokir iklan. Tanpa cadangan, tempatnya menghilang dan
     * akun Bronze tidak melihat iklan apa pun — padahal tempat itu dapat
     * dipakai mengajak naik paket. Isinya mengikuti keadaan akun: belum
     * pernah uji coba → uji coba; uji coba usai dengan kupon lanjut →
     * lanjutkan dengan kupon itu; selebihnya → hilangkan iklan.
     *
     * @return array{judul:string, uraian:string, ajakan:string, tautan:string}|null
     */
    public static function cadangan(?User $u): ?array
    {
        if (! $u || ! Hak::cloud()) return null;

        $uji = Workspace::ujiCoba();

        if ($uji['hari'] > 0 && Konversi::bisaUjiCoba($u)) {
            return [
                'judul'  => "Coba {$uji['nama']} gratis {$uji['hari']} hari",
                'uraian' => 'Buat workspace untuk satu IUJP: isi Tahap I audit SMKP dan cetak Berita Acara Tahap I, tanpa iklan.',
                'ajakan' => 'Mulai uji coba',
                'tautan' => route('workspace.baru'),
            ];
        }

        if ($p = Konversi::penawaran($u)) {
            return [
                'judul'  => "Lanjutkan {$p['paket']} — potongan {$p['label']}",
                'uraian' => 'Data uji coba Anda tetap utuh. Berlangganan membuka seluruh tahap audit, cetak laporan, dan menghilangkan iklan.',
                'ajakan' => "Lanjutkan {$p['paket']}",
                'tautan' => $p['tautan'],
            ];
        }

        $harga = collect(DaftarHarga::paket())->firstWhere('kode', $uji['paket'])['bulanan'] ?? null;

        return [
            'judul'  => 'Hilangkan iklan',
            'uraian' => $uji['nama'].($harga ? ' mulai Rp'.number_format((int) $harga, 0, ',', '.').'/bulan' : '')
                .': seluruh tahap audit SMKP dan cetak laporan, tanpa iklan.',
            'ajakan' => 'Lihat paket',
            'tautan' => route('harga'),
        ];
    }

    /* ──────────────────── Diagnosis unit AdSense ──────────────────── */

    /** Keadaan unit yang dilaporkan peramban (resources/js/iklan.ts). */
    public const STATUS_UNIT = ['terisi', 'kosong', 'diblokir'];

    /** Tambah satu laporan keadaan unit untuk hari ini (agregat, tanpa data pribadi). */
    public static function catatUnit(string $jenis, string $status): void
    {
        $kunci = ['tanggal' => now()->toDateString(), 'jenis' => $jenis, 'status' => $status];

        if (! DB::table('iklan_adsense_harian')->where($kunci)->exists()) {
            try {
                DB::table('iklan_adsense_harian')->insert($kunci + ['jumlah' => 0, 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Baris yang sama baru saja dibuat permintaan lain — cukup tambahkan.
            }
        }

        DB::table('iklan_adsense_harian')->where($kunci)->increment('jumlah', 1, ['updated_at' => now()]);
    }

    /**
     * Rekap keadaan unit untuk Monetization Center, berikut kalimat yang
     * menerangkan sebab yang paling mungkin bila iklan tidak tampil.
     *
     * @return array{hari:int, diminta:int, terisi:int, kosong:int, diblokir:int,
     *   perJenis: array<string, array{terisi:int, kosong:int, diblokir:int}>, nada:string, diagnosis:string}
     */
    public static function rekapUnit(int $hari = 7): array
    {
        $mulai = now()->subDays($hari - 1)->toDateString();
        $baris = DB::table('iklan_adsense_harian')->where('tanggal', '>=', $mulai)->get();

        $jumlah = array_fill_keys(self::STATUS_UNIT, 0);
        $perJenis = [];
        foreach ($baris as $b) {
            if (! isset($jumlah[$b->status])) continue;
            $jumlah[$b->status] += (int) $b->jumlah;
            $perJenis[$b->jenis] ??= array_fill_keys(self::STATUS_UNIT, 0);
            $perJenis[$b->jenis][$b->status] += (int) $b->jumlah;
        }
        $diminta = array_sum($jumlah);

        /* Hak iklan paket Bronze di basis data (dapat diubah admin): bila
           dimatikan, tidak ada satu akun pun yang diperlihatkan iklan. */
        $bronze = \App\Models\Anggota\Paket::kode(\App\Models\Anggota\Paket::BRONZE);
        $hakBronze = $bronze ? \App\Models\Anggota\Fitur::query()->where('paket_id', $bronze->id)
            ->where('kunci', 'iklan.tampil')->value('nilai') : null;

        [$nada, $diagnosis] = match (true) {
            ! self::adsenseSiap() => ['gawat', 'AdSense tidak aktif untuk domain ini — periksa sakelar, kode penerbit, dan daftar domain di Monetisasi → Pengaturan.'],
            Hak::cloud() && $hakBronze === '0' => ['gawat', 'Hak "iklan.tampil" paket Bronze dimatikan — tidak ada akun gratis yang diperlihatkan iklan. Nyalakan lagi di pengaturan paket (Monetization Center).'],
            $diminta === 0 => ['ingat', 'Belum ada unit yang diminta. Unit hanya tampil bagi akun Bronze di halaman modul, Dashboard, pengumuman, dan kursus — tidak di halaman harga, tagihan, langganan, formulir, atau bagi admin dan paket berbayar.'],
            $jumlah['terisi'] === 0 && $jumlah['kosong'] > 0 => ['gawat', 'Unit diminta tetapi Google belum mengisinya. Hampir selalu karena situs belum disetujui: buka AdSense → Situs, status eqohsee.id harus "Siap". Unit yang baru dibuat juga perlu ±1 jam sebelum tayang.'],
            $jumlah['diblokir'] > $jumlah['terisi'] + $jumlah['kosong'] => ['ingat', 'Sebagian besar unit tidak pernah diproses skrip AdSense — pemblokir iklan di peramban atau jaringan kantor/site yang menutup domain Google.'],
            default => ['baik', round($jumlah['terisi'] / max(1, $diminta) * 100).'% unit terisi iklan. Pendapatan resmi tetap dibaca di dasbor AdSense.'],
        };

        return ['hari' => $hari, 'diminta' => $diminta] + $jumlah + [
            'perJenis' => $perJenis, 'nada' => $nada, 'diagnosis' => $diagnosis,
        ];
    }

    /* ──────────────────────── Monetag ──────────────────────── */

    public static function monetagSiap(): bool
    {
        $m = self::pengaturan()['monetag'];

        return $m['aktif'] && self::tautanSah($m['tautan']) && $m['tempat'] !== [];
    }

    /** Tautan keluar untuk tempat ini, atau null bila akun/tempatnya tidak berhak. */
    public static function tautanMonetag(?User $u, string $tempat): ?string
    {
        if (! self::bolehMelihat($u) || ! self::monetagSiap()) return null;
        if (! in_array($tempat, self::pengaturan()['monetag']['tempat'], true)) return null;

        return self::pengaturan()['monetag']['tautan'];
    }

    /* ──────────────────────── Monetag Multitag (Update 51) ────────────────────────
     *
     * Satu skrip Monetag untuk beberapa format: OnClick (pop-under), In-Page
     * Push, dan notifikasi push lewat /sw.js. Tidak seperti item bersponsor di
     * atas, yang baru terbuka bila pengguna mengkliknya, skrip ini berjalan di
     * halaman dan memunculkan iklannya sendiri. Karena itu bawaannya MATI, dan
     * yang memasangnya hanya admin, per letak.
     *
     * Dipasang HANYA di:
     *  - 'publik': halaman depan, daftar Panduan, dan tulisan Panduan yang
     *    tidak memuat unit AdSense. Tidak pernah berbagi halaman dengan AdSense;
     *  - 'aplikasi': akun paket gratis, di halaman yang boleh beriklan.
     * Tidak pernah di halaman masuk, daftar, harga, pembayaran, formulir, cetak,
     * hukum, kepercayaan (Tentang, Hubungi kami, Kebijakan redaksi, Syarat
     * layanan), hasil pencarian, dan tidak pernah bagi admin atau paket berbayar.
     */

    /**
     * Alamat skrip Multitag yang sah: https, nama host biasa (tanpa akun, porta,
     * kueri, atau serpihan), dan jalur /tag.min.js atau /{angka}/tag.min.js
     * seperti yang diberikan Monetag. Skrip ini berjalan dengan hak penuh di
     * halaman kita, jadi isian ini tidak boleh menjadi jalan memasang skrip
     * sembarang.
     */
    public static function skripMultitagSah(?string $url): bool
    {
        if (! is_string($url) || $url === '' || strlen($url) > 200) return false;

        $p = parse_url($url);
        if (! is_array($p) || strtolower($p['scheme'] ?? '') !== 'https') return false;
        if (array_intersect_key($p, array_flip(['user', 'pass', 'port', 'query', 'fragment'])) !== []) return false;

        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/iD', (string) ($p['host'] ?? '')) === 1
            && preg_match('#^/(?:\d{1,4}/)?tag\.min\.js$#D', (string) ($p['path'] ?? '')) === 1;
    }

    /** Nomor zona Monetag (data-zone): angka saja. */
    public static function zonaMultitagSah(?string $zona): bool
    {
        return is_string($zona) && preg_match('/^\d{4,12}$/D', $zona) === 1;
    }

    /** Multitag siap di server ini: ada letak terpilih, tag-nya sah, dan domainnya cocok. */
    public static function multitagSiap(?Request $r = null): bool
    {
        $m = self::pengaturan()['monetag']['multitag'];

        return $m['tempat'] !== [] && self::skripMultitagSah($m['skrip']) && self::zonaMultitagSah($m['zona'])
            && self::hostDiizinkan($r);
    }

    /** Multitag dipasang di letak ini? Kebijakan privasi memakainya, supaya hanya menyebut yang benar-benar terjadi. */
    public static function multitagDi(string $letak, ?Request $r = null): bool
    {
        return self::multitagSiap($r) && in_array($letak, self::pengaturan()['monetag']['multitag']['tempat'], true);
    }

    /**
     * Letak dokumen ini bagi Multitag: 'publik', 'aplikasi', 'unduh', atau null.
     *
     * Ditentukan dari pengaturan, akun, dan RUTE saja, bukan komponennya,
     * seperti dokumenIklan: versi Inertia, penukaran dokumen, dan CSP harus
     * membaca keputusan yang sama.
     */
    public static function letakMultitag(Request $r): ?string
    {
        /* Halaman unduhan aplikasi (Update 54) punya sakelarnya sendiri di
           Administrasi › Unduh Aplikasi, terlepas dari letak Multitag di atas:
           tag yang sama, hanya bila gerbang iklannya menyala dan pengunjungnya
           memang melihat iklan (Unduhan::perluIklan). */
        if ($r->isMethod('GET') && $r->route()?->getName() === \App\Support\Aplikasi\Unduhan::RUTE) {
            $m = self::pengaturan()['monetag']['multitag'];

            return \App\Support\Aplikasi\Unduhan::perluIklan($r)
                && \App\Support\Aplikasi\Unduhan::rilis()['sumber'] !== null
                && self::skripMultitagSah($m['skrip']) && self::zonaMultitagSah($m['zona'])
                ? 'unduh' : null;
        }

        if (! $r->isMethod('GET') || ! self::multitagSiap($r)) return null;

        /* Skrip pihak ketiga ikut melaporkan alamat halaman. Kata pencarian di
           daftar pekerja adalah nama orang (lihat halamanBoleh). */
        foreach (self::KUERI_PENCARIAN as $k) {
            if (filled($r->query($k))) return null;
        }

        $nama = (string) $r->route()?->getName();
        if ($nama === '') return null;

        $u = $r->user();
        $letak = in_array($nama, self::RUTE_MULTITAG_PUBLIK, true) ? 'publik'
            : ($u !== null && self::halamanBoleh($r) ? 'aplikasi' : null);

        if ($letak === null || ! in_array($letak, self::pengaturan()['monetag']['multitag']['tempat'], true)) return null;

        /* Pengunjung boleh. Akun harus yang memang diperlihatkan iklan. Admin
           tidak pernah, juga di pratinjau: iklan Monetag tidak punya mode uji,
           dan klik pemilik pada iklannya sendiri dihitung klik palsu. */
        if ($u !== null && ($u->isAdmin() || ! self::bolehMelihat($u))) return null;

        return $letak;
    }

    /** Permintaan ini menghasilkan DOKUMEN ber-Multitag? (versi Inertia dan penukaran dokumen) */
    public static function dokumenMultitag(Request $r): bool
    {
        return self::letakMultitag($r) !== null;
    }

    /**
     * Multitag untuk dokumen penuh ini, atau null. Dipanggil Blade saat menyusun
     * <head>, dan menandai permintaan supaya TajukKeamanan melonggarkan CSP
     * dokumen yang sama: skrip ini memuat skrip, bingkai, dan gambar lain dari
     * host Monetag yang berganti-ganti.
     *
     * @param bool $adsenseDiHalaman halaman ini memasang unit AdSense. Di letak
     *   "publik" Multitag tidak pernah berbagi halaman dengan unit AdSense.
     * @return array{skrip:string, zona:string}|null
     */
    public static function muatMultitag(Request $r, ?string $komponen = null, bool $adsenseDiHalaman = false): ?array
    {
        $letak = self::letakMultitag($r);

        if ($letak === null || ! self::komponenBoleh($komponen)) return null;
        if ($letak === 'publik' && $adsenseDiHalaman) return null;

        $r->attributes->set(self::MULTITAG_DIMUAT, true);
        $m = self::pengaturan()['monetag']['multitag'];

        return ['skrip' => $m['skrip'], 'zona' => $m['zona']];
    }

    /**
     * Catat satu klik. Klik berulang dari akun yang sama di tempat yang sama
     * dalam satu menit dihitung sekali — tombol yang ditekan dua kali karena
     * tab barunya lambat terbuka bukan dua minat.
     */
    public static function catatKlik(int $userId, string $tempat): void
    {
        if (! Cache::add('sponsor:klik:'.$userId.':'.$tempat, 1, now()->addMinute())) return;

        $kunci = ['tanggal' => now()->toDateString(), 'jaringan' => 'monetag', 'tempat' => $tempat];

        if (! DB::table('iklan_klik_harian')->where($kunci)->exists()) {
            try {
                DB::table('iklan_klik_harian')->insert($kunci + ['klik' => 0, 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Baris yang sama baru saja dibuat permintaan lain — cukup tambahkan.
            }
        }

        DB::table('iklan_klik_harian')->where($kunci)->increment('klik', 1, ['updated_at' => now()]);
    }

    /**
     * Rekap klik 30 hari untuk Monetization Center.
     *
     * @return array{total:int, perTempat: array<string,int>, harian: list<array{tanggal:string, klik:int}>}
     */
    public static function rekapKlik(int $hari = 30): array
    {
        $mulai = now()->subDays($hari - 1)->toDateString();
        $baris = DB::table('iklan_klik_harian')->where('jaringan', 'monetag')->where('tanggal', '>=', $mulai)->get();

        $perTempat = [];
        $harian = [];
        foreach ($baris as $b) {
            $perTempat[$b->tempat] = ($perTempat[$b->tempat] ?? 0) + (int) $b->klik;
            $tgl = substr((string) $b->tanggal, 0, 10);
            $harian[$tgl] = ($harian[$tgl] ?? 0) + (int) $b->klik;
        }
        ksort($harian);

        return [
            'total' => array_sum($perTempat),
            'perTempat' => $perTempat,
            'harian' => array_map(fn ($t, $k) => ['tanggal' => $t, 'klik' => $k], array_keys($harian), $harian),
        ];
    }

    /** Isi /ads.txt: baris Google dari kode penerbit, ditambah baris tambahan dari admin. */
    public static function adsTxt(): ?string
    {
        if (! self::hostDiizinkan()) return null;

        $baris = [];
        if ($pub = self::penerbit()) $baris[] = "google.com, $pub, DIRECT, f08c47fec0942fa0";

        foreach (preg_split('/\R/', self::pengaturan()['adsense']['adsTxt']) ?: [] as $b) {
            $b = trim($b);
            if ($b !== '' && ! in_array($b, $baris, true)) $baris[] = $b;
        }

        return $baris === [] ? null : implode("\n", $baris)."\n";
    }
}
