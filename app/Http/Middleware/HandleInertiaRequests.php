<?php

namespace App\Http\Middleware;

use App\Support\{IkonNav, KondisiSitus, Lencana, Menu, RingkasPlatform, RuteInertia, SampulModul, Tema, Tur};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Gate, Schema};
use Inertia\Middleware;
use App\Support\Berkas;
use App\Support\Perusahaan;

/**
 * Data yang dibagikan ke seluruh halaman Inertia.
 *
 * Isinya sengaja dibentuk sama dengan yang dipakai bilah samping Blade,
 * dan keduanya membaca App\Support\Menu yang sama. Menyusun menu sendiri
 * di sini berarti dua daftar yang harus diubah bersama setiap kali ada
 * halaman baru — dan yang tertinggal tidak menimbulkan galat, hanya menu
 * yang diam-diam berbeda antara halaman Blade dan halaman Vue.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app-inertia';

    /**
     * Versi aset, ditambah penanda DOKUMEN BERIKLAN (PASANG Update 34).
     *
     * Dokumen penuh beriklan (Jaringan::dokumenIklan) membawa akhiran
     * Jaringan::VERSI; kunjungan Inertia mempertahankan keadaan dokumennya
     * apa adanya, jadi akhiran ini sendiri tidak pernah memicu muat ulang —
     * perpindahan ke dokumen beriklan diputuskan handle() di bawah, sebelum
     * controller berjalan. Versi asetnya tetap bekerja seperti biasa.
     */
    public function version(Request $request): ?string
    {
        $aset = parent::version($request);
        $iklan = \App\Support\Iklan\Jaringan::VERSI;
        $multitag = \App\Support\Iklan\Jaringan::VERSI_MULTITAG;

        if ($request->inertia()) {
            $klien = (string) $request->header(\Inertia\Support\Header::VERSION, '');
            $penanda = (str_contains($klien, $iklan) ? $iklan : '').(str_contains($klien, $multitag) ? $multitag : '');
        } else {
            $penanda = (\App\Support\Iklan\Jaringan::dokumenIklan($request) ? $iklan : '')
                .(\App\Support\Iklan\Jaringan::dokumenMultitag($request) ? $multitag : '');
        }

        return $penanda === '' ? $aset : $aset.$penanda;
    }

    /**
     * Tukar dokumen tanpa iklan dengan dokumen beriklan (PASANG Update 34).
     *
     * Kunjungan Inertia mengganti halaman tanpa memuat ulang dokumennya, dan
     * CSP ketat dokumen tanpa iklan ikut terbawa ke seluruh sesi. Sesi Bronze
     * yang dibuka dari halaman tanpa iklan — tautan surel ke Harga, Tagihan,
     * atau sebuah formulir — dulu tidak pernah memuat AdSense sampai halaman
     * dimuat ulang tangan, dan tidak satu iklan pun tayang sepanjang sesi itu.
     *
     * Kini kunjungan pertama dari dokumen semacam itu ke rute beriklan dijawab
     * 409 + X-Inertia-Location: halaman itu dimuat PENUH, sekali per sesi,
     * SEBELUM controllernya berjalan — tidak ada pembuka modul, hitungan, atau
     * pesan kilat yang terpakai oleh tanggapan yang dibuang. Akun tanpa iklan,
     * halaman uang, akun, formulir, dan pencarian tidak pernah memicunya, jadi
     * CSP ketat mereka tetap.
     *
     * Multitag Monetag (Update 51) memakai penanda sendiri dan berlaku dua
     * arah: skripnya hidup selama dokumen hidup, jadi masuk ke halaman
     * ber-Multitag DAN keluar darinya sama-sama memuat dokumen baru. Tanpa
     * yang kedua, pop-under dan pesan iklannya ikut terbawa dari halaman depan
     * ke halaman masuk, atau dari dasbor ke halaman pembayaran.
     */
    public function handle(Request $request, \Closure $next)
    {
        if ($request->inertia() && $request->isMethod('GET') && ! $request->prefetch()) {
            $klien = (string) $request->header(\Inertia\Support\Header::VERSION, '');
            $masukIklan = ! str_contains($klien, \App\Support\Iklan\Jaringan::VERSI)
                && \App\Support\Iklan\Jaringan::dokumenIklan($request);
            $gantiMultitag = str_contains($klien, \App\Support\Iklan\Jaringan::VERSI_MULTITAG)
                !== \App\Support\Iklan\Jaringan::dokumenMultitag($request);

            if ($masukIklan || $gantiMultitag) {
                if ($request->hasSession()) $request->session()->reflash();

                return \Inertia\Inertia::location($request->fullUrl());
            }
        }

        return parent::handle($request, $next);
    }

    public function share(Request $request): array
    {
        $u = $request->user();

        /* Penanda menu dihitung SEKALI per permintaan dan dipakai dua
           tempat: lencana butir menu dan `peringatan` (temuan SMKP lewat
           target) di bilah atas. Dua closure yang masing-masing menghitung
           sendiri berarti kueri yang sama dua kali pada tiap halaman. */
        $lencana = null;
        $ambilLencana = function () use ($u, &$lencana): array {
            return $lencana ??= Lencana::semua($u);
        };

        return array_merge(parent::share($request), [
            'pengguna' => $u ? [
                'id'     => $u->id,
                'nama'   => $u->name,
                /* Tanpa jabatan, pemilik workspace Cloud dan auditornya
                   disebut menurut perannya — bukan "Peserta" (Update 31). */
                'peran'  => $u->position ?: match (true) {
                    $u->isAdmin() => 'Administrator',
                    \App\Support\Anggota\PeranWorkspace::pemilik($u) => 'Pemilik workspace',
                    $u->audit_role === \App\Models\User::ROLE_AUDITOR => 'Auditor',
                    default => ucfirst($u->lms_role ?: 'Peserta'),
                },
                'admin'  => $u->isAdmin(),
                'avatar' => $u->avatar ? Berkas::terbuka($u->avatar) : null,

                /* Peran audit SMKP (porting Aurorasys): auditor/administrator
                   mengisi audit, auditi membaca dan menyampaikan tindak lanjut. */
                'auditor' => $u->bisaAudit(),
                'auditi'  => $u->isAuditi(),

                /* Akun non-admin tanpa perusahaan tidak menjangkau audit
                   SMKP mana pun (User::jangkauan); kerangka menuliskan
                   sebabnya di halaman modul audit alih-alih daftar kosong
                   yang terbaca sebagai galat (perilaku Aurorasys). */
                'ditempatkan' => $u->isAdmin() || (bool) $u->company_id,

                /* Nama perusahaannya ikut dikirim karena kepala halaman
                   menyebutkannya. Pengguna yang tidak terikat perusahaan
                   mana pun — admin lintas perusahaan — memulangkan null,
                   dan kepala halamannya menuliskan "Semua perusahaan"
                   alih-alih kotak kosong yang terbaca sebagai galat. */
                /* Bagi administrator, null berarti "semua perusahaan"
                   dan harus tetap null — jatuh ke nama perusahaannya
                   sendiri membuat "seluruhnya" tidak dapat dibedakan
                   dari "perusahaan saya", dan pilihan yang tidak dapat
                   dibedakan dari pilihan lain adalah pilihan yang
                   tidak pernah terlihat berpindah. */
                'perusahaan' => $u->isAdmin()
                    ? Perusahaan::namaTerpilih($u)
                    : $u->company?->name,

                /* Daftar KOSONG bagi pengguna biasa, dan bilah atasnya
                   menggambar label biasa alih-alih pemilih. Pemilih
                   yang dapat dibuka tetapi tidak dapat mengubah apa pun
                   lebih membingungkan daripada tulisan. */
                'perusahaanPilihan'  => Perusahaan::dapatDipilih($u),
                'perusahaanDilihat'  => Perusahaan::terpilih($u),

                /* Akun demo (Update 52): chip "Akun demo · berakhir …" di
                   bilah atas, di mode Cloud maupun dedicated. */
                'demoBerakhir' => \App\Support\Demo\AkunDemo::aktif($u) ? $u->demo_berakhir_at->toIso8601String() : null,
            ] : null,

            'menu' => fn () => $this->menu($u, $ambilLencana()),

            /* Membership Cloud: paket, status, lencana, iklan. null di mode
               dedicated. Hanya untuk tampilan — keputusan di PastikanHak. */
            'hak' => fn () => \App\Support\Anggota\Hak::ringkas($u),

            /* Iklan pembuka modul untuk Bronze (FSD §11.4). Closure: hanya
               dihitung saat halaman disusun, sehingga kunjungan sebagian
               (partial reload) tidak pernah memicu iklan. Pembuka sendiri
               menolak prefetch dan mencatat modul terakhir di sesi. */
            'iklanPembuka' => fn () => \App\Support\Iklan\Pembuka::untuk($request),

            /* Google AdSense & Monetag untuk akun paket gratis (Update 29):
               banner di bawah isi halaman modul dan item bersponsor. null
               bagi admin, paket berbayar, dan halaman tanpa iklan. */
            'iklanJaringan' => fn () => \App\Support\Iklan\Jaringan::untuk($request),

            /* Ditutup dalam closure supaya dibaca saat halaman disusun,
               bukan saat middleware dipasang — pesan kilat baru ada
               setelah pengalihan terjadi. */
            'kilat' => fn () => [
                'sukses' => $request->session()->get('sukses') ?? $request->session()->get('ok'),
                'galat'  => $request->session()->get('galat'),

                /* Jawaban asisten AI dibawa terpisah dari 'sukses'.
                   Jawabannya berparagraf, sementara bilah 'sukses'
                   dirancang untuk satu kalimat — dan yang paling perlu
                   dibaca justru akan terpotong di situ. */
                'aiJawaban' => $request->session()->get('aiJawaban'),
            ],

            'status' => fn () => $request->session()->get('status'),

            /* Asisten AI audit SMKP — hanya status dan nama model; kunci API
               tetap di server. HANYA di halaman modul audit SMKP, yang
               panel asistennya menyebut modelnya (perilaku Aurorasys);
               halaman lain EQOHSEE sengaja tidak pernah menerima nama
               penyedia maupun model (lihat RangkumPeraturanTest). */
            'asisten' => fn () => $u && $request->routeIs('smkp.*') ? [
                'aktif' => \App\Services\Asisten\LayananAsisten::aktif(),
                'model' => \App\Services\Asisten\KonfigurasiAsisten::model(),
            ] : null,

            /* Halaman audit SMKP (porting Aurorasys) menggambar kepalanya
               sendiri — KepalaHalaman / KepalaAudit: jejak, judul, tombol
               aksi, dan tab audit — sehingga kop kerangka ditolak dengan
               `kop: false` (lihat AppLayout). Tanpa ini judul halamannya
               tercetak dua kali. Halaman yang mengirim `kop` sendiri tetap
               menang: prop halaman menimpa prop bersama. Selalu dikirim
               (null di luar SMKP): prop bersama yang hanya ada pada
               sebagian permintaan tertinggal di ResponseFactory untuk
               permintaan berikutnya dalam proses yang sama. */
            'kop' => fn () => $request->routeIs('smkp.*') ? false : null,

            /* Temuan audit SMKP lewat target yang belum ditutup, dalam
               jangkauan pengguna — lonceng bilah atas modul audit dan
               lencana butir "Tindak Lanjut Temuan" (Lencana::semua). */
            'peringatan' => fn () => (int) ($ambilLencana()[Lencana::TEMUAN_SMKP] ?? 0),

            /* Sambutan otomatis dibawa UTUH di sini, bukan diambil
             * kemudian lewat jaringan.
             *
             * Semula hanya penandanya yang dikirim, dan isinya diambil
             * dengan fetch('/tur') saat pop-out terbuka. Rancangan itu
             * salah, dan salahnya terbukti di produksi: begitu permintaan
             * itu gagal — sebab apa pun — yang dilihat pengguna barunya
             * adalah kotak "Pengenalan gagal dimuat" yang muncul LAGI
             * pada setiap kali halaman disegarkan. Sambutan berubah
             * menjadi penghalang yang tidak bisa ia singkirkan.
             *
             * Dibawa sebagai prop, tidak ada yang tersisa untuk gagal:
             * isinya sudah ada bersama halaman yang menggambarnya.
             *
             * Biayanya nol bagi hampir semua orang. Closure-nya baru
             * menyusun apa pun ketika Tur::perlu() benar — yaitu hanya
             * bagi akun yang belum pernah menyelesaikannya, dan hanya
             * sampai ia menutupnya sekali. Bagi seluruh pengguna lain
             * yang terkirim cuma `null`. */
            'tur' => fn () => Tur::perlu($u) ? Tur::langkah($u) : null,

            /* Lonceng tugas persetujuan Miners — TugasSaya Safe Track.
               Hanya modul yang memang ada isinya; kosong berarti tidak
               ada yang menunggu orang ini. */
            'tugasMiners' => fn () => \App\Support\Miners\TugasMiners::daftar($u),

            'pengumuman' => fn () => Schema::hasTable('news')
                ? \App\Models\News::where('created_at', '>=', now()->subDays(30))->count()
                : 0,

            /* Sampul halaman awal modul: foto, geo tag, dan kondisi
               cuaca. Ditutup dalam closure supaya kueri cuacanya tidak
               berjalan pada kunjungan sebagian yang tidak memintanya. */
            'sampul' => fn () => $this->sampul($u),

            'tema'  => Tema::pilihan($u),
            'warna' => [
                'aksen' => Tema::aksen($u),
                'dasar' => Tema::dasar($u),
            ],

            /* Angka di panel halaman tamu (masuk, daftar, lupa sandi):
               modul per pilar, aspek, pengguna, dan pengunjung situs —
               semuanya dihitung dari data, bukan ditulis di tampilan,
               supaya halaman pertama yang dilihat calon pengguna tidak
               pernah menyebut angka yang sudah tidak benar. Hanya untuk
               tamu; pengguna yang sudah masuk tidak melihat panel itu. */
            'ringkasPlatform' => fn () => $u ? null : RingkasPlatform::untukTamu(),
        ]);
    }

    /**
     * Menu disusun menjadi bentuk yang siap digambar.
     *
     * Nama rute diubah jadi URL di sini, bukan di sisi Vue: helper rute
     * Laravel tidak ada di peramban, dan menyalin daftar rutenya ke sana
     * hanya memindahkan masalah yang sama ke tempat yang lebih sulit
     * diperiksa.
     */
    /**
     * Sampul modul — fotonya di SELURUH halaman modul, bilah keadaan
     * situs hanya di halaman awalnya.
     *
     * Dua hal yang dulu satu, dan memisahkannya yang membuat keduanya
     * benar:
     *
     * FOTONYA identitas modul. Sebelumnya subhalaman kembali ke satu
     * foto merek yang sama untuk seluruh aplikasi, sehingga dua puluh
     * modul yang berbeda terlihat sama persis begitu orangnya menekan
     * butir menu kedua — dan satu-satunya pembeda tinggal judul kecil
     * di pojok. Sekarang tiap halaman membawa foto modulnya sendiri.
     *
     * BILAH KEADAAN — lokasi, jam, curah hujan, cuaca — tetap hanya di
     * halaman awal. Ia menjawab "saya ada di modul apa, di situs mana,
     * dan hari ini bagaimana", dan pertanyaan itu ditanyakan sekali saat
     * masuk modulnya, bukan pada tiap formulir yang dibuka sesudahnya.
     *
     * Itu pula yang menjaga keberatan aslinya tetap dihormati: yang dulu
     * mengganggu bukan fotonya melainkan TINGGINYA. Kop bersitus 212px;
     * tanpa `kondisi` KopHalaman menggambar kop pendek 150px — lihat
     * kelas `kop-bersitus` di sana — jadi subhalaman tidak bertambah
     * tinggi satu piksel pun dibanding sebelumnya.
     */
    private function sampul($u): ?array
    {
        $kunci = Menu::modulAktif();
        $modul = Menu::modul($kunci);

        $gambar = SampulModul::untuk($kunci);

        if ($gambar === null) return null;

        $ruteAwal = Menu::ruteAwal($modul);
        $diAwal   = $ruteAwal !== null && request()->route()?->getName() === $ruteAwal;

        return $gambar + [
            'label'   => $modul['label'] ?? null,

            /* Null di subhalaman, dan itu yang menentukan tinggi kopnya.
               Dihitung pula HANYA di halaman awal: KondisiSitus menyentuh
               basis data dan layanan cuaca, dan membayarnya pada tiap
               permintaan demi bilah yang tidak digambar adalah biaya yang
               tidak dibelanjakan untuk apa pun. */
            'kondisi' => $diAwal ? KondisiSitus::untuk($u) : null,
        ];
    }

    /**
     * Panjang pola terpanjang yang cocok dengan alamat sekarang (0 bila
     * tidak ada). Pola boleh satu teks atau daftar teks.
     *
     * @param string|list<string> $pola
     */
    private static function panjangCocok(string|array $pola): int
    {
        $panjang = 0;
        foreach ((array) $pola as $p) {
            if (request()->is($p)) $panjang = max($panjang, strlen($p));
        }

        return $panjang;
    }

    private function menu($u, ?array $lencana = null): array
    {
        $kunci = Menu::modulAktif();
        $aktif = Menu::modul($kunci);

        // Sekali per permintaan, bukan sekali per butir — lihat App\Support\Lencana.
        $lencana ??= Lencana::semua($u);

        $modul = [];
        foreach (Menu::untuk($u) as $k => $m) {
            $rute = Menu::ruteAwal($m);

            /* Modul di luar paket tetap TAMPIL (dengan gembok): yang
               terkunci adalah ajakan upgrade, bukan menu yang hilang. */
            $terkunci = $u && \App\Support\Anggota\Hak::aktif() && ! \App\Support\Anggota\Hak::bolehModul($u, $k);

            $modul[] = [
                'kunci'   => $k,
                'label'   => $m['label'],
                'ikon'    => $m['icon'],
                'url'     => $rute ? route($rute) : '#',
                'aktif'   => $k === $kunci,
                'lencana' => $terkunci ? null : Lencana::modul($m, $lencana),
                'terkunci' => $terkunci,

                /* Menentukan <Link> atau <a> di sisi Vue. Salah menandai
                   di sini bukan sekadar membuat perpindahan lebih lambat —
                   <Link> ke halaman Blade tidak berpindah sama sekali. */
                'inertia' => RuteInertia::ada($rute),
            ];
        }

        $grup = [];
        $cocokTerpanjang = 0;
        foreach ($aktif['groups'] as $nama => $butir) {
            $isi = [];
            foreach ($butir as $b) {
                [$label, $rute, $cocok] = $b;

                // Butir khusus administrator (unsur keempat `true`), khusus
                // pengelola Miners ('kelolaMiners' = admin atau HSE perusahaan
                // IUP, "admin" Safe Track), atau khusus pemegang gerbang
                // tertentu (unsur keempat berupa nama gerbang, mis. 'audit'),
                // tidak ditampilkan kepada yang pasti ditolak halamannya.
                $syarat = $b[3] ?? false;
                if ($syarat === true && !$u?->isAdmin()) continue;
                if ($syarat === 'kelolaMiners') {
                    if (!\App\Support\Miners\AksesMiners::kelola($u)) continue;
                } elseif ($syarat === 'medisMiners') {
                    if (!\App\Support\Miners\AksesMiners::medis($u)) continue;
                } elseif (is_string($syarat) && !($u && Gate::forUser($u)->allows($syarat))) {
                    continue;
                }

                $url = route($rute);

                /* Butir yang membawa ke MODUL LAIN (Update 53) — Miners →
                   Hazard Report, SMKP → Aturan Akses Audit, dan sejenisnya.
                   Tautannya sengaja ada, tetapi bilah samping di tujuannya
                   berganti; tanda kecil di butirnya memberi tahu lebih dulu
                   ke modul mana ia pergi. */
                $tujuan = Menu::modulUntukJalur((string) (parse_url($url, PHP_URL_PATH) ?: '/'));
                $modulLain = $tujuan !== null && $tujuan !== $kunci ? (Menu::all()[$tujuan]['label'] ?? null) : null;

                $isi[] = [
                    'label'   => $label,
                    'url'     => $url,
                    'modulLain' => $modulLain,
                    'aktif'   => $panjang = self::panjangCocok($cocok),
                    'ikon'    => IkonNav::JALUR[IkonNav::nama($label)],
                    'inertia' => RuteInertia::ada($rute),
                    'lencana' => $lencana[$rute] ?? null,
                ];
                $cocokTerpanjang = max($cocokTerpanjang, $panjang);
            }
            /* Grup bernama yang seluruh butirnya tersaring tidak digambar:
               judul tanpa isi terbaca sebagai menu yang rusak (mis. "Akun &
               langganan" di bilah admin, Update 34). */
            if ($isi === [] && (string) $nama !== '') continue;

            $grup[] = ['nama' => (string) $nama, 'butir' => $isi];
        }

        /* POLA PALING KHUSUS YANG MENANG. Satu butir boleh berpola lebar
           (Daftar Audit: `smkp/*`, menyala di seluruh halaman satu audit)
           selama butir lain yang polanya lebih panjang (`smkp/buat`)
           tetap menang di alamatnya sendiri — dua butir menyala bersama
           terbaca sebagai dua halaman yang sedang dibuka. Butir yang
           polanya sama panjang tetap menyala bersama, seperti sebelumnya. */
        foreach ($grup as &$g) {
            foreach ($g['butir'] as &$b) {
                $b['aktif'] = $b['aktif'] > 0 && $b['aktif'] === $cocokTerpanjang;
            }
        }
        unset($g, $b);

        return [
            'modul' => $modul,
            'kunci' => $kunci,
            'label' => $aktif['label'],
            'grup'  => $grup,

            /* Tema modul, bila ia menyatakan satu. Dikirim sebagai NAMA,
               bukan sebagai daftar warna: yang menentukan rupa sebuah
               tema adalah lembar gayanya, dan mengirim warnanya lewat
               prop berarti dua tempat yang harus sama selamanya. */
            'tema'  => $aktif['tema'] ?? null,

            /* Semboyan modul, untuk kop halaman. Ditulis sekali di
               tempat modulnya didefinisikan, bukan diulang di tiap
               halaman — diulang, ia akan berselisih antar halaman pada
               modul yang sama, dan selisih itu terbaca sebagai halaman
               yang dikerjakan orang berbeda. */
            'semboyan' => $aktif['semboyan'] ?? null,

            /* Kutipan penutup halaman, juga sekali per modul. */
            'kutipan' => $aktif['kutipan'] ?? null,

            /* Alamat akar modul, untuk remah roti di kop. */
            'akar' => ($r = Menu::ruteAwal($aktif)) ? route($r) : null,

            /* Sedang di halaman awal modul: butir pertama menyala menurut
               pola PERTAMANYA. Butir berpola ganda (Daftar Audit SMKP:
               `smkp` lalu `smkp/*`) menyala di seluruh halaman audit,
               tetapi hanya pola pertamanya yang beranda — bilah pindah
               cepat tidak ikut tergambar di tiap halaman audit. */
            'beranda' => $this->diBeranda($aktif, $grup),
        ];
    }

    /** @param list<array{nama:string,butir:list<array<string,mixed>>}> $grup */
    private function diBeranda(array $aktif, array $grup): bool
    {
        $pertama = $grup[0]['butir'][0] ?? null;
        $pola = null;
        foreach ($aktif['groups'] as $butir) {
            foreach ($butir as $b) { $pola = ((array) $b[2])[0]; break 2; }
        }

        return $pertama && $pertama['aktif'] && $pola !== null && request()->is($pola);
    }
}
