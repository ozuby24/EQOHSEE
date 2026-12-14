<?php

namespace App\Support;

/**
 * Delapan aspek EQOHSEE.
 *
 * Tujuh mengikuti ejaan namanya — Energy, Quality, Occupational Health,
 * Hygiene, Safety, Environment, Engineering — dan satu lagi, Konservasi
 * Minerba, berdiri di luar akronim karena merupakan kewajiban tersendiri
 * dalam kaidah teknik pertambangan yang baik.
 *
 * Berkas ini adalah SUMBER TUNGGAL identitas pilar. Sebelumnya warna pilar
 * ditulis ulang di tiga tempat (registry ini, layouts/guest, dan halaman
 * pilar) dengan nilai yang berbeda-beda, sehingga satu pilar tampil dengan
 * warna berlainan tergantung halaman. Seluruh tampilan kini membaca dari sini.
 *
 * Tiap pilar membawa: palet tiga tingkat (deep/base/light) untuk gradien,
 * ringkasan, cakupan kerja, dan modul yang menopangnya.
 *
 * ── TIGA WARNA MEREK, BERULANG ──
 *
 * Teal (Deep Teal merek), zaitun (Olive merek), dan oker tanah tambang —
 * menggantikan jingga-cyan-hijau identitas lama. Ketiganya lolos 4,5:1
 * sebagai teks di atas putih DAN sebagai latar bertulisan putih; jingga
 * lama hanya 2,9:1 untuk keduanya. Tetap tiga warna, bukan delapan:
 * nama aspeklah yang membedakan (KatalogTest).
 *
 * ── `ket` MENYEBUT PEKERJAANNYA, BUKAN CITA-CITANYA ──
 *
 * Kalimat satu baris di bawah nama tiap aspek sempat berisi semboyan:
 * "Zero compromise, zero tolerance", "Jaga alam untuk masa depan",
 * "Solusi andal & efisien". Kalimat semacam itu dapat dipasang pada
 * perusahaan mana pun di industri mana pun tanpa satu kata pun berubah —
 * dan justru karena itu ia tidak memberi tahu pembacanya apa pun.
 *
 * Yang membaca halaman ini kepala teknik tambang yang sedang menimbang
 * membeli. Ia tidak sedang mencari perusahaan yang berjanji peduli
 * keselamatan; ia mencari tahu apakah aplikasinya menghitung recovery
 * penambangan atau tidak. Maka tiap `ket` sekarang menyebut hal yang
 * benar-benar dikerjakan aspek itu — dan tiap kata di dalamnya harus
 * dapat ditemukan lagi pada `cakupan` di bawahnya.
 */
class Pillars
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [
            'energy' => [
                'nama'  => 'Energy',
                'ket'   => 'Energi dan emisi per ton produksi',
                'deep'  => '#6F3F0C', 'warna' => '#9A5A14', 'light' => '#C98A3E',
                'ikon'  => 'bolt',
                'ringkas' => 'Mengelola konsumsi, keandalan, dan emisi energi di seluruh rantai operasi tambang — dari alat berat di lapangan sampai laporan ke regulator dan direksi.',
                'cakupan' => [
                    ['Efisiensi bahan bakar alat berat', 'Pemantauan konsumsi per unit dan per ton produksi.'],
                    ['Keandalan kelistrikan',            'Kelayakan instalasi, proteksi, dan jadwal pemeliharaan.'],
                    ['Kepatuhan manajemen energi',       'Ambang TOE, manajer energi, audit, dan laporan ke ESDM; emisinya dikelola Carbon Management.'],
                ],
                'modul' => ['Energy Performance Center', 'Carbon Management Center', 'Keselamatan Operasi (KO)', 'ISO & Dokumen'],
            ],

            'quality' => [
                'nama'  => 'Quality',
                'ket'   => 'Satu versi prosedur yang berlaku',
                'deep'  => '#0A3F38', 'warna' => '#0F5C52', 'light' => '#2E9C7E',
                'ikon'  => 'gem',
                'ringkas' => 'Menjaga hasil kerja tetap konsisten terhadap standar — lewat prosedur yang terkendali, kompetensi terverifikasi, dan pemeriksaan berkala.',
                'cakupan' => [
                    ['Kendali dokumen & revisi', 'Satu versi berlaku, riwayat perubahan terlacak.'],
                    ['Kompetensi terverifikasi',  'Sertifikat digital ber-barcode yang dapat diperiksa publik.'],
                    ['Audit & tinjauan berkala',  'Temuan ditindaklanjuti sampai tuntas, bukan sekadar dicatat.'],
                ],
                'modul' => ['ISO & Dokumen', 'Studio Dokumen', 'LMS — Learning Center', 'SMKP Audit'],
            ],

            'occhealth' => [
                'nama'  => 'Occupational Health',
                'ket'   => 'Pemeriksaan kesehatan dan kebugaran kerja',
                'deep'  => '#3F5A12', 'warna' => '#5B7D1F', 'light' => '#8DB33A',
                'ikon'  => 'health',
                'ringkas' => 'Menjaga pekerja pulang dalam keadaan sehat — mengendalikan pajanan di lingkungan kerja sebelum menjadi penyakit akibat kerja.',
                'cakupan' => [
                    ['Pengukuran faktor bahaya', 'Debu, bising, getaran, pencahayaan, dan bahan kimia.'],
                    ['Pemeriksaan kesehatan',     'Awal, berkala, dan khusus sesuai risiko jabatan.'],
                    ['Kebugaran kerja',           'Kelayakan bekerja pada tugas berisiko tinggi.'],
                ],
                'modul' => ['Hazard Report & Inspeksi', 'LMS — Learning Center'],
            ],

            'hygiene' => [
                'nama'  => 'Hygiene',
                'ket'   => 'Debu, bising, getaran, dan bahan kimia',
                'deep'  => '#6F3F0C', 'warna' => '#9A5A14', 'light' => '#C98A3E',
                'ikon'  => 'droplet',
                'ringkas' => 'Higiene industri: mengukur pajanan di lingkungan kerja lalu menekannya pada sumbernya, sebelum tubuh pekerja yang menanggung.',
                'cakupan' => [
                    ['Pengukuran pajanan',      'Debu respirabel, bising, getaran, iklim kerja, pencahayaan, dan bahan kimia.'],
                    ['Nilai ambang batas',      'Hasil ukur dibandingkan NAB, yang melampaui wajib dikendalikan.'],
                    ['Hierarki pengendalian',   'Eliminasi dan rekayasa lebih dulu; alat pelindung diri jalan terakhir.'],
                ],
                'modul' => ['Hazard Report & Inspeksi', 'ISO & Dokumen'],
            ],

            'safety' => [
                'nama'  => 'Safety',
                'ket'   => 'Pelaporan bahaya dan inspeksi terjadwal',
                'deep'  => '#0A3F38', 'warna' => '#0F5C52', 'light' => '#2E9C7E',
                'ikon'  => 'shield',
                'ringkas' => 'Inti dari seluruh kerangka: mengenali bahaya lebih dulu, mengendalikannya berjenjang, dan memastikan tindak lanjut benar-benar menutup risiko.',
                'cakupan' => [
                    ['Pelaporan bahaya lapangan', 'Siapa pun boleh melapor, setiap laporan punya pemilik tindak lanjut.'],
                    ['Inspeksi terjadwal',        'Parameter per jenis inspeksi, temuan naik jadi tindakan.'],
                    ['Tingkat kematangan',        '194 item penilaian, dari Dasar sampai Resilient.'],
                ],
                'modul' => ['Hazard Report & Inspeksi', 'Safety Maturity Level', 'SMKP Audit',
                            'Pemantauan Perusahaan Jasa (PJP)', 'Scaffolding Management', 'Lifting & Rigging Management',
                            'Tanggap Darurat', 'Komite KP & P5M'],
            ],

            'environment' => [
                'nama'  => 'Environment',
                'ket'   => 'Limbah, air, dan reklamasi lahan',
                'deep'  => '#3F5A12', 'warna' => '#5B7D1F', 'light' => '#8DB33A',
                'ikon'  => 'leaf',
                'ringkas' => 'Menekan dampak operasi terhadap lingkungan sekitar tambang, dari pengelolaan limbah hingga pemulihan lahan pascatambang.',
                'cakupan' => [
                    ['Pengelolaan limbah B3', 'Identifikasi, penyimpanan, dan penanganan sesuai ketentuan.'],
                    ['Kualitas air & udara',  'Pemantauan titik penaatan secara berkala.'],
                    ['Reklamasi lahan',       'Rencana dan realisasi pemulihan area terganggu.'],
                ],
                'modul' => ['Carbon Management Center', 'Life Cycle Assessment', 'Rehabilitasi DAS', 'MERANTI · Reklamasi & Nursery', 'Sistem Informasi Gudang & Penyimpanan', 'ISO & Dokumen', 'SMKP Audit'],
            ],

            'engineering' => [
                'nama'  => 'Engineering',
                'ket'   => 'Kelayakan sarana dan perawatannya',
                'deep'  => '#6F3F0C', 'warna' => '#9A5A14', 'light' => '#C98A3E',
                'ikon'  => 'gear',
                'ringkas' => 'Memastikan sarana, prasarana, instalasi, dan peralatan tambang layak dioperasikan — dan tetap layak sepanjang umur pakainya.',
                'cakupan' => [
                    ['Kelayakan objek',        'Sertifikasi, masa berlaku, dan status operasi tiap unit.'],
                    ['Perawatan terencana',    'Jadwal preventif dengan pengingat jatuh tempo.'],
                    ['Kajian teknis & pengaman','Analisis kelayakan dan kelengkapan alat pengaman.'],
                ],
                'modul' => ['Keselamatan Operasi (KO)', 'Scaffolding Management', 'Lifting & Rigging Management'],
            ],

            // Di luar akronim: kewajiban tersendiri pada kaidah teknik
            // pertambangan yang baik, bukan turunan dari huruf mana pun.
            'konservasi' => [
                'nama'  => 'Konservasi Minerba',
                'ket'   => 'Recovery tambang dan neraca cadangan',
                'deep'  => '#0A3F38', 'warna' => '#0F5C52', 'light' => '#2E9C7E',
                'ikon'  => 'layers',
                'ringkas' => 'Memastikan mineral dan batubara terambil seoptimal mungkin dan tidak terbuang percuma — termasuk yang berkadar rendah dan mineral ikutannya.',
                'cakupan' => [
                    ['Recovery penambangan',   'Perbandingan cadangan tergali terhadap cadangan tersedia.'],
                    ['Pengelolaan kadar rendah','Batubara dan bijih kadar rendah disimpan, bukan dibuang.'],
                    ['Neraca sumber daya',     'Pencatatan cadangan, produksi, dan sisa umur tambang.'],
                ],
                'modul' => ['ISO & Dokumen', 'SMKP Audit'],
            ],
        ];
    }

    /** Ambil satu pilar. */
    public static function get(string $slug): ?array
    {
        return static::all()[$slug] ?? null;
    }

    /** Warna dasar sebuah pilar (fallback: Deep Teal merek). */
    public static function color(string $slug): string
    {
        return static::all()[$slug]['warna'] ?? '#0F4C45';
    }

    /** Gradien siap pakai untuk latar kartu dan ikon. */
    public static function gradient(string $slug): string
    {
        $p = static::get($slug);
        return $p
            ? "linear-gradient(135deg,{$p['deep']} 0%,{$p['warna']} 55%,{$p['light']} 100%)"
            : 'linear-gradient(135deg,#072420 0%,#13806B 100%)';
    }

    /** Urutan slug: tujuh mengikuti ejaan E-Q-O-H-S-E-E, lalu Konservasi. */
    public static function slugs(): array
    {
        return array_keys(static::all());
    }

    /**
     * Pilar utama sebuah modul.
     *
     * Dibaca dari registry modul, bukan ditebak dari potongan nama seperti
     * sebelumnya — pencocokan teks itu meleset (LMS terbaca Safety) dan
     * menaruh kebenaran yang sama di dua tempat.
     */
    public static function forModule(string $modul): string
    {
        foreach (Modules::all() as $m) {
            if ($m['nama'] === $modul) return $m['pilar'] ?? 'engineering';
        }
        return 'engineering';
    }
}
