<?php

namespace App\Http\Controllers;

use App\Support\Iklan\Jaringan;
use App\Support\{Ekspor, Panduan, Seo, Tema};
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

/**
 * Halaman terbuka berisi bacaan: Panduan dan halaman kepercayaan.
 *
 * Semuanya Blade biasa, bukan Inertia. Halaman yang dimaksudkan untuk
 * dibaca perayap, pratinjau tautan, dan pembaca di jaringan site tambang
 * harus utuh dari satu permintaan HTTP: tanpa bundel JavaScript yang
 * harus dimuat dulu, tanpa halaman kosong yang baru terisi sesudahnya.
 * Itu pula alasan halaman hukum (hukum/*) dibangun seperti ini.
 *
 * Tak satu pun halaman di sini membaca data perusahaan atau pengguna;
 * satu-satunya yang ditanyakan ke sesi adalah "sudah masuk atau belum",
 * untuk tombol di kepala halaman.
 */
class PublikController extends Controller
{
    public function panduan(Request $r): View
    {
        $dasar = rtrim((string) config('app.url'), '/');
        $kelompok = Panduan::perKategori();

        $butir = [];
        foreach (Panduan::semua() as $i => $a) {
            $butir[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $a['judul'], 'url' => Panduan::alamat($a)];
        }

        $seo = Seo::halaman(
            'Panduan keselamatan, kesehatan kerja, dan lingkungan tambang',
            'Tulisan praktik untuk pengawas, petugas K3, dan KTT: pengendalian risiko, izin kerja, '
            .'investigasi, SMKP, reklamasi, dan energi. Gratis dibaca, tanpa akun.',
            'panduan',
            ['jsonld' => [
                Panduan::remahRoti([['Beranda', $dasar.'/'], ['Panduan', route('panduan.indeks')]]),
                ['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $butir],
            ]],
        );

        $semua = Panduan::semua();

        return view('publik.panduan', $this->dengan($seo, [
            'kelompok' => $kelompok,
            'unggulan' => $semua[0] ?? null,
            'jumlah'   => count($semua),
            'aktif'    => 'panduan',
        ]));
    }

    public function artikel(Request $r, string $slug): View
    {
        $a = Panduan::cari($slug) ?? abort(404);

        $seo = Seo::halaman($a['judul'], $a['ringkas'], 'panduan/'.$a['slug'], [
            'tipe'       => 'article',
            'terbit'     => $a['terbit']->toDateString(),
            'diperbarui' => $a['diperbarui']->toDateString(),
            'jsonld'     => Panduan::dataTerstruktur($a),
        ]);

        return view('publik.artikel', $this->dengan($seo, [
            'a'       => $a,
            'isi'     => Panduan::render($a),
            'terkait' => Panduan::terkait($a),
            'iklan'   => Jaringan::untukBlade($r),
            'aktif'   => 'panduan',
        ]));
    }

    public function tentang(Request $r): View
    {
        $dasar = rtrim((string) config('app.url'), '/');

        $seo = Seo::halaman(
            'Tentang EQOHSEE',
            'EQOHSEE adalah platform terpadu keselamatan pertambangan: pembelajaran K3, inspeksi, '
            .'izin kerja, audit SMKP, energi, dan lingkungan dalam satu sistem. Kenali pembuat dan cara kerja redaksinya.',
            'tentang',
            ['jsonld' => [
                ['@context' => 'https://schema.org', '@type' => 'AboutPage', 'name' => 'Tentang EQOHSEE',
                 'url' => $dasar.'/tentang', 'inLanguage' => 'id-ID',
                 'about' => ['@type' => 'Organization', 'name' => Seo::NAMA, 'url' => $dasar,
                             'logo' => $dasar.'/brand/eqohsee-icon-512.png']],
                Panduan::remahRoti([['Beranda', $dasar.'/'], ['Tentang', $dasar.'/tentang']]),
            ]],
        );

        return view('publik.tentang', $this->dengan($seo, [
            'kontak'   => $this->kontak(),
            'jumlah'   => count(Panduan::semua()),
            'aktif'    => 'tentang',
        ]));
    }

    public function hubungi(Request $r): View
    {
        $dasar = rtrim((string) config('app.url'), '/');

        $seo = Seo::halaman(
            'Hubungi kami',
            'Cara menghubungi EQOHSEE: pertanyaan harga dan demo, dukungan penggunaan, koreksi tulisan, '
            .'dan permintaan terkait data pribadi.',
            'hubungi-kami',
            ['jsonld' => [
                ['@context' => 'https://schema.org', '@type' => 'ContactPage', 'name' => 'Hubungi EQOHSEE',
                 'url' => $dasar.'/hubungi-kami', 'inLanguage' => 'id-ID'],
                Panduan::remahRoti([['Beranda', $dasar.'/'], ['Hubungi kami', $dasar.'/hubungi-kami']]),
            ]],
        );

        return view('publik.kontak', $this->dengan($seo, ['kontak' => $this->kontak(), 'aktif' => 'kontak']));
    }

    public function redaksi(Request $r): View
    {
        $dasar = rtrim((string) config('app.url'), '/');

        $seo = Seo::halaman(
            'Kebijakan redaksi',
            'Cara EQOHSEE menyusun, memperbarui, dan mengoreksi tulisan di halaman Panduan, '
            .'batas yang ditegaskan, dan bagaimana iklan dipisahkan dari isi.',
            'kebijakan-redaksi',
            ['jsonld' => [Panduan::remahRoti([['Beranda', $dasar.'/'], ['Kebijakan redaksi', $dasar.'/kebijakan-redaksi']])]],
        );

        return view('publik.redaksi', $this->dengan($seo, ['kontak' => $this->kontak(), 'aktif' => 'tentang']));
    }

    public function syarat(Request $r): View
    {
        $dasar = rtrim((string) config('app.url'), '/');

        $seo = Seo::halaman(
            'Syarat layanan',
            'Syarat penggunaan situs dan platform EQOHSEE: akun, langganan dan pembayaran, '
            .'paket gratis dengan iklan, data perusahaan, dan batas tanggung jawab.',
            'syarat-layanan',
            ['jsonld' => [Panduan::remahRoti([['Beranda', $dasar.'/'], ['Syarat layanan', $dasar.'/syarat-layanan']])]],
        );

        return view('publik.syarat', $this->dengan($seo, ['kontak' => $this->kontak(), 'aktif' => 'tentang']));
    }

    /* ───────────────────────── pembantu ───────────────────────── */

    /**
     * Kontak penjualan dan privasi dari konfigurasi — satu sumber dengan
     * halaman depan dan etalase (config/pembelian.php), bukan salinan
     * yang dapat berbeda nomor.
     *
     * @return array{email:string, surel:string, wa:?array{tampil:string, url:string}, lain:list<array{nama:string, tampil:string, url:string}>, penyelenggara:string, alamat:string}
     */
    private function kontak(): array
    {
        $c = (array) config('pembelian.kontak');

        $format = function (?string $mentah): ?array {
            $n = Ekspor::nomorWa($mentah);
            if (! $n) return null;

            return [
                'tampil' => preg_match('/^62(\d{3})(\d{4})(\d+)$/', $n, $m) ? "+62 {$m[1]}-{$m[2]}-{$m[3]}" : '+'.$n,
                'url'    => 'https://wa.me/'.$n,
            ];
        };

        $lain = [];
        foreach ((array) ($c['whatsapp_lain'] ?? []) as $k) {
            if ($f = $format($k['nomor'] ?? null)) $lain[] = ['nama' => (string) $k['nama']] + $f;
        }

        return [
            'email' => trim((string) ($c['email'] ?? '')),
            'surel' => (string) config('hukum.surel'),
            'wa'    => $format($c['whatsapp'] ?? null),
            'lain'  => $lain,
            'penyelenggara' => (string) config('hukum.penyelenggara'),
            'alamat'        => (string) config('hukum.alamat'),
        ];
    }

    /**
     * Data bersama semua halaman bacaan: keterangan SEO dan tema pilihan.
     *
     * Nama view ditulis di tiap metode (view('publik.x', ...)) dan tidak
     * dilewatkan ke pembantu ini, supaya TampilanHidupTest dapat menelusuri
     * pemanggil setiap berkas Blade.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function dengan(array $seo, array $data): array
    {
        return $data + [
            'seo'  => $seo,
            'tema' => Tema::pilihan(auth()->user()),
        ];
    }
}
