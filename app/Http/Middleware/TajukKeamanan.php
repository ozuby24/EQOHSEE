<?php

namespace App\Http\Middleware;

use App\Support\Turnstile;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tajuk keamanan pada tanggapan.
 *
 * Sebagian tajuk ini juga dipasang nginx. Yang ada di sini tetap
 * diperlukan karena nginx bukan satu-satunya jalan menuju aplikasi:
 * `php artisan serve` saat menyiapkan data, penerusan porta lewat SSH
 * ketika memeriksa masalah, dan berkas konfigurasi nginx yang
 * tertimpa pembaruan paket — ketiganya menghasilkan aplikasi yang
 * berjalan tanpa satu pun tajuk itu, dan tak satu pun dari ketiganya
 * menimbulkan tanda bahwa perlindungannya hilang.
 *
 * KUNCI: tajuk yang sudah ada TIDAK ditimpa. `add_header` pada nginx
 * menambahkan, bukan mengganti; bila keduanya memasang nilai yang
 * berbeda, peramban menerima dua tajuk dengan nama sama dan sebagian
 * memilih menolak keduanya. Karena itu di sini dipakai `->has()` lebih
 * dulu, dan nginx tetap menjadi pemilik keputusan bila ia memang
 * memasangnya.
 *
 * HSTS sengaja tidak dinyalakan secara bawaan, meneruskan keputusan
 * yang sudah tertulis pada berkas nginx: pemasangan ini pernah
 * kehilangan blok 443-nya satu kali, dan HSTS membuat peramban menolak
 * kembali ke http selama masa berlakunya — situs yang kehilangan
 * https-nya menjadi tidak dapat dibuka sama sekali, bukan sekadar
 * tidak terenkripsi. Dinyalakan lewat KEAMANAN_HSTS=true setelah
 * beberapa deploy membuktikan https-nya bertahan.
 */
class TajukKeamanan
{
    /**
     * Tajuk yang selalu masuk akal, berapa pun bentuk tanggapannya.
     *
     * @var array<string,string>
     */
    private const TAJUK = [
        /* Peramban dilarang menebak jenis berkas. Tanpa ini, berkas
           unggahan yang isinya HTML dapat dijalankan sebagai halaman
           meski dikirim sebagai gambar. */
        'X-Content-Type-Options' => 'nosniff',

        /* Halaman tidak boleh dibingkai situs lain. Membingkai halaman
           persetujuan lalu menutupinya dengan tombol lain adalah cara
           paling murah membuat orang menyetujui sesuatu yang tidak
           dilihatnya. */
        'X-Frame-Options' => 'SAMEORIGIN',

        /* Alamat halaman tidak ikut keluar ke situs lain. Tautan dari
           halaman modul memuat nomor dokumen dan kadang nomor izin
           kerja pada alamatnya; tanpa ini, alamat itu terkirim ke tiap
           situs yang ditautkan. */
        'Referrer-Policy' => 'strict-origin-when-cross-origin',

        /* Perangkat keras dimatikan, kecuali lokasi untuk situs ini
           sendiri. Laporan bahaya dari mode lapangan mencatat titik GPS
           temuannya — pengawas yang menerima "tanggul tergerus" perlu
           tahu tanggul yang mana. `(self)`, bukan `*`: bingkai dari asal
           lain (pemutar video, verifikasi Turnstile) tetap tertutup, dan
           peramban tetap menanyakannya dulu kepada penggunanya.

           Kamera TIDAK perlu dibuka: foto diambil lewat <input
           type="file" capture>, yang diserahkan ke aplikasi kamera
           perangkat, bukan lewat getUserMedia. Menutup pintu yang tidak
           dipakai lebih murah daripada mengawasinya.

           Mikrofon dibuka untuk situs ini sendiri sejak Update 92: kotak
           Bantuan menerima pertanyaan yang didiktekan (Web Speech API).
           Alasannya sama dengan lokasi — `(self)`, jadi bingkai dari asal
           lain tetap tertutup, dan peramban tetap meminta izin dulu. */
        'Permissions-Policy' => 'camera=(), microphone=(self), geolocation=(self), payment=(), usb=(), interest-cohort=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /* Nonce dibuat SEBELUM tanggapannya digambar, bukan sesudah.

           `$next($request)` sudah menghasilkan HTML yang jadi, jadi
           nonce yang dibuat sesudahnya tidak akan pernah masuk ke
           dalam tag <script> mana pun — tajuknya terpasang, skripnya
           terblokir, dan halamannya kosong tanpa satu pun galat di sisi
           server. */
        $nonce = self::$nonce = Str::random(24);
        Vite::useCspNonce($nonce);

        $tanggapan = $next($request);

        foreach (self::TAJUK as $nama => $nilai) {
            if (!$tanggapan->headers->has($nama)) {
                $tanggapan->headers->set($nama, $nilai);
            }
        }

        /* Halaman aplikasi tidak boleh disimpan peramban maupun proksi
           di antaranya. Yang dilindungi bukan kerahasiaan biasa: pada
           komputer bersama di kantor site, tombol "kembali" sesudah
           orang keluar akan menampilkan kembali halaman terakhirnya
           dari simpanan peramban — lengkap dengan datanya — tanpa
           pernah menyentuh server.

           Satu-satunya tajuk di berkas ini yang DITIMPA, bukan
           dilewati bila sudah ada. Alasannya: yang sudah ada dipasang
           Laravel sendiri, `no-cache, private`, dan itu tidak cukup.
           `no-cache` berarti "tanyakan dulu sebelum dipakai" — berkasnya
           tetap boleh ditulis ke disk; `no-store` berarti "jangan
           ditulis sama sekali". Aturan "jangan menimpa" di berkas ini
           ada untuk menghindari tajuk kembar dengan nginx, dan
           Cache-Control bukan tajuk yang dipasang nginx.

           Lampiran sengaja dikecualikan: unduhan yang tidak boleh
           disimpan sementara gagal dibuka di sebagian peramban ponsel,
           dan berkas yang diunduh memang sudah mendarat di disk. */
        if ($request->user() && !$this->lampiran($tanggapan)) {
            $tanggapan->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        }

        if (config('keamanan.csp', true) && !$tanggapan->headers->has('Content-Security-Policy')) {
            /* Dokumen beriklan AdSense ATAU dokumen yang mencetak Multitag
               Monetag (Update 51): keduanya memuat skrip, bingkai, dan gambar
               dari host yang berganti-ganti, dan hanya dokumen itu yang
               dilonggarkan. */
            $tanggapan->headers->set('Content-Security-Policy', $this->csp(
                $nonce,
                $request->attributes->get(\App\Support\Iklan\Jaringan::DIMUAT) === true
                    || $request->attributes->get(\App\Support\Iklan\Jaringan::MULTITAG_DIMUAT) === true,
            ));
        }

        if ($this->hsts($request) && !$tanggapan->headers->has('Strict-Transport-Security')) {
            $tanggapan->headers->set(
                'Strict-Transport-Security',
                'max-age='.(int) config('keamanan.hsts_umur', 31536000).'; includeSubDomains',
            );
        }

        return $tanggapan;
    }

    /**
     * Susun Content-Security-Policy.
     *
     * Yang benar-benar dijaga di sini adalah `script-src`. Selama
     * halaman boleh menjalankan skrip apa pun yang muncul di dalam
     * HTML-nya, satu isian yang lolos penyaringan cukup untuk menjalankan
     * kode atas nama siapa pun yang membuka halaman itu — dan pada
     * aplikasi ini yang membukanya termasuk administrator.
     *
     * `style-src` terpaksa memuat 'unsafe-inline'. Vue menulis gaya
     * langsung pada elemen untuk tiap pengikatan `:style`, dan akar
     * halaman sendiri membawa `style="..."` berisi warna tema. Menutupnya
     * berarti membongkar cara aplikasi ini menggambar warnanya. Kelonggaran
     * pada gaya jauh lebih kecil akibatnya daripada pada skrip: gaya dapat
     * dipakai membocorkan bentuk halaman, tetapi tidak dapat memanggil
     * apa pun atas nama penggunanya.
     *
     * Huruf dari Google Fonts disebut satu per satu. Membiarkan
     * `default-src 'self'` menutupnya akan membuat seluruh halaman
     * tergambar dengan huruf cadangan — perubahan yang terlihat oleh
     * semua orang dan tidak terbaca sebagai masalah keamanan, sehingga
     * diperbaiki dengan melonggarkan CSP-nya, bukan dengan menyebut
     * hurufnya.
     */
    private function csp(string $nonce, bool $iklan = false): string
    {
        $skrip  = "'self' 'nonce-$nonce'";
        $pekerja = "'self'";
        $sambung = "'self'";

        /* Pemutar video materi pembelajaran — tepat dua asal yang
           dihasilkan Materi::semat(), bukan seluruh YouTube/Vimeo.
           Sebelumnya `'none'`, sehingga setiap video materi yang sudah
           diisi pengajar tergambar sebagai kotak kosong dan peserta
           tidak pernah dapat menontonnya. */
        $bingkai = 'https://www.youtube-nocookie.com https://player.vimeo.com';

        /* Pratinjau bukti audit SMKP tanpa mengunduh (port DBEST #43/#45):
           PDF dari asal sendiri ('self') dan halaman pratinjau Google Drive /
           Docs untuk bukti berupa tautan Drive. */
        $bingkai = "'self' https://drive.google.com https://docs.google.com ".$bingkai;

        /* Cloudflare Turnstile — hanya ketika kuncinya benar-benar
           terpasang. Kelonggaran yang tidak dipakai tetap kelonggaran.
         *
         * Ketiganya diperlukan bersama, dan yang paling mudah terlewat
         * adalah `frame-src`: widget-nya menggambar dirinya di dalam
         * iframe, sedangkan tanpa direktif itu ia jatuh ke
         * `default-src 'self'` yang memblokirnya. Yang terjadi kemudian
         * bukan pesan galat melainkan ruang kosong di halaman masuk —
         * dan karena tokennya tidak pernah terbit, SETIAP percobaan
         * masuk ditolak dengan alasan yang tidak menyebut CSP sama
         * sekali. */
        if (Turnstile::aktif()) {
            $asal = rtrim((string) config('turnstile.asal'), '/');

            $skrip   .= " $asal";
            $sambung .= " $asal";
            $bingkai .= " $asal";
        }

        /* Saat `npm run dev` berjalan, berkas dilayani dari server Vite
           pada porta lain — asal yang berbeda menurut CSP. Tanpa
           kelonggaran ini, pengembangan berhenti bekerja sama sekali,
           dan cara tercepat memperbaikinya adalah mematikan CSP-nya —
           lalu lupa menyalakannya lagi. */
        /* Peta satelit MERANTI — ubin citra, label, dan medan diambil
           peramban langsung dari penyedianya (lihat config/meranti.php).
           Hanya `img-src` dan `connect-src`, dan hanya host yang memang
           dikonfigurasi: tidak ada skrip luar, dan worker petanya
           disajikan dari asal sendiri. */
        $gambar = "'self' data: blob:";
        foreach (self::asalPeta() as $asal) {
            $gambar  .= " $asal";
            $sambung .= " $asal";
        }

        if (Vite::isRunningHot()) {
            $asal = rtrim((string) config('vite.dev_server_url', 'http://localhost:5173'), '/');
            $skrip   .= " $asal";
            $pekerja .= " $asal";
            $sambung .= " $asal ws://localhost:5173 ws://127.0.0.1:5173";
        }

        $gaya  = "'self' 'unsafe-inline'";
        $huruf = "'self' data:";
        $media = "'self'";

        /* Google AdSense — HANYA untuk dokumen beriklan
           (App\Support\Iklan\Jaringan::dokumenIklan, ditandai lewat
           muatAdsense, atau untukBlade): akun paket gratis di rute yang boleh
           beriklan, dan tulisan Panduan bagi pengunjung. Admin, paket berbayar, pembayaran, akun,
           formulir, dan halaman masuk tetap memakai kebijakan ketat di atas.

           Bentuknya mengikuti anjuran Google untuk iklan: 'strict-dynamic'
           — skrip yang dimuat skrip bernonce ikut dipercaya, karena iklan
           memuat skrip dari puluhan host yang berganti-ganti — dengan
           https: sebagai cadangan peramban lama, dan 'unsafe-eval' yang
           dipakai sebagian materi iklan. Skrip sebaris TANPA nonce tetap
           ditolak; itu yang dihadang CSP ini sejak awal.

           'strict-dynamic' mengabaikan 'self' untuk skrip, jadi:
           - seluruh tag <script> dan modulepreload kita sudah bernonce, dan
             pramuat dinamis Vite membaca nonce dari <meta property="csp-nonce">;
           - worker-src ditulis terpisah di bawah, supaya service worker mode
             lapangan dan worker peta tetap terdaftar dari asal sendiri. */
        if ($iklan) {
            $skrip   .= " 'strict-dynamic' 'unsafe-eval' https:";
            $bingkai .= ' https:';
            $gambar  .= ' https:';
            $sambung .= ' https:';
            $gaya    .= ' https:';
            $huruf   .= ' https:';
            // Iklan video AdSense memutar berkasnya dari CDN Google (Update 34).
            $media   .= ' https:';
        }

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "frame-src $bingkai",
            "form-action 'self'",
            "script-src $skrip",
            /* Ditulis sendiri, bukan jatuh ke script-src: tanpa ini,
               'strict-dynamic' pada halaman beriklan ikut menolak service
               worker mode lapangan dan worker peta. */
            "worker-src $pekerja",
            /* Tidak ada lagi asal luar. Huruf disajikan sendiri dari
               /fonts/ sejak ia dikeluarkan dari Google Fonts, jadi
               kelonggaran untuk fonts.googleapis.com dan fonts.gstatic.com
               tidak lagi diperlukan — dan kelonggaran yang tidak
               diperlukan tetap saja kelonggaran. (Kecuali dokumen beriklan
               di atas: materi iklan memuat gaya dan hurufnya sendiri.) */
            "style-src $gaya",
            "font-src $huruf",
            "img-src $gambar",
            "media-src $media",
            "connect-src $sambung",
        ]);
    }

    /** @return list<string> asal (skema + host) ubin peta satelit yang dikonfigurasi */
    private static function asalPeta(): array
    {
        if (!config('meranti.peta.aktif', false)) return [];

        $asal = [];
        foreach (['satelit', 'label', 'medan'] as $kunci) {
            $url = (string) config("meranti.peta.$kunci", '');
            $p = $url !== '' ? parse_url($url) : false;
            if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) continue;
            $asal[] = 'https://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        }

        return array_values(array_unique($asal));
    }

    /**
     * Nonce permintaan yang sedang berjalan.
     *
     * Dipakai app-inertia.blade.php. Diambil lewat Vite::cspNonce() bila
     * bisa; properti ini hanya cadangan supaya tampilan tidak pernah
     * menggambar tag tanpa nonce diam-diam — tag semacam itu tidak
     * memunculkan galat, hanya halaman yang tidak jalan.
     */
    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return Vite::cspNonce() ?? self::$nonce ?? '';
    }

    /** Tanggapan yang memang dimaksudkan untuk diunduh dan disimpan. */
    private function lampiran(Response $tanggapan): bool
    {
        return str_contains(
            (string) $tanggapan->headers->get('Content-Disposition'),
            'attachment',
        );
    }

    /**
     * HSTS hanya pada sambungan yang memang sudah https.
     *
     * Mengirimnya lewat http tidak berbahaya — peramban mengabaikan
     * HSTS yang datang tanpa TLS — tetapi juga tidak berguna, dan
     * memasang tajuk yang diabaikan membuat orang mengira
     * perlindungannya sudah berjalan.
     */
    private function hsts(Request $request): bool
    {
        return config('keamanan.hsts', false) && $request->isSecure();
    }
}
