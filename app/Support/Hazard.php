<?php

namespace App\Support;

/**
 * Aturan Hazard Report — replika dari aplikasi asli (Hazrep/Index.html).
 * Target KPI ditentukan dari GOLONGAN JABATAN, bukan dari peran aplikasi.
 */
class Hazard
{
    public const RISIKO   = ['Rendah', 'Sedang', 'Tinggi'];
    public const STATUS   = ['Open', 'In Progress', 'Closed'];
    public const HIRARKI  = ['Eliminasi', 'Substitusi', 'Rekayasa', 'Administratif', 'APD'];

    /** Kategori hazard — sesuai daftar pada aplikasi asli. */
    public const KATEGORI = [
        'Unsafe Action',
        'Unsafe Condition',
        'Unsafe Action & Unsafe Condition',
        'Near Miss',
        'Bahaya Lingkungan',
    ];

    /** Jabatan baku — menentukan golongan & target KPI, karena itu dipilih, bukan diketik. */
    public const JABATAN = [
        'General Manager', 'Manager', 'Penanggung Jawab Operasional',
        'Superintendent', 'Supervisor', 'Officer', 'Non Staff', 'Lainnya',
    ];

    /** Departemen baku (bisa diketik lain lewat datalist). */
    public const DEPARTEMEN = [
        'OHSE', 'Operation', 'Engineering', 'Geolist and Quality Control',
        'MIK - CHF', 'BPK - CHRM', 'HRGA', 'ICT', 'PAM', 'Finance', 'EAS',
    ];

    /**
     * Tenggat tindak lanjut menurut tingkat risiko — kartu Hazard Report
     * v3.0: AAA diproses 1 × 24 jam, AA 3 × 24 jam, A 7 × 24 jam.
     *
     * Sama dengan pita Mode Lapangan (App\Support\RisikoLapangan), supaya
     * temuan yang sama bertenggat sama dari pintu mana pun ia masuk.
     */
    public const TENGGAT_HARI = ['Tinggi' => 1, 'Sedang' => 3, 'Rendah' => 7];

    /** Kelas prioritas pada kartu laporan. */
    public const LEVEL = ['Tinggi' => 'AAA', 'Sedang' => 'AA', 'Rendah' => 'A'];

    /** Lokasi baku dikelompokkan per area — sesuai daftar pilihan v3.0. */
    public const LOKASI_KELOMPOK = [
        'Mining Area'     => ['Area PIT - Front Loading', 'Area PIT - Disposal', 'Area PIT - Jalan Tambang', 'Banksoil', 'Reklamasi'],
        'Coal Processing' => ['CPP 62', 'CPP 64', 'Stockpile', 'Port', 'ROM'],
        'Infrastruktur'   => ['Workshop PT PST', 'Workshop PT DMP', 'Coal Hauling Road', 'Fuel Station/Storage'],
        'Fasilitas'       => ['Office 22', 'Office 63', 'Gudang', 'Mess', 'Kantin'],
    ];

    /** Lokasi baku — sesuai daftar pada aplikasi asli (20 lokasi). */
    public const LOKASI = [
        'Area PIT - Front Loading',
        'Area PIT - Disposal',
        'Area PIT - Jalan Tambang',
        'Banksoil',
        'Reklamasi',
        'CPP 62',
        'CPP 64',
        'Stockpile',
        'Port',
        'ROM',
        'Workshop PT PST',
        'Workshop PT DMP',
        'Coal Hauling Road',
        'Fuel Station/Storage',
        'Office 22',
        'Office 63',
        'Gudang',
        'Mess',
        'Kantin',
        'Lainnya',
    ];

    /** Bentuk unsafe action — daftar centang pada aplikasi asli (15 butir). */
    public const UNSAFE_ACTION = [
        'Mengoperasikan Perlatan Tanpa Izin',
        'Gagal Untuk Memperingatkan',
        'Gagal Untuk Mengamankan',
        'Mengoperasikan Dengan Kecepatan Tidak Layak',
        'Membuat Peralatan Pengaman Tidak Berfungsi',
        'Menggunakan Peralatan Yang Rusak',
        'Tidak Menggunakan APD Dengan Benar',
        'Muatan Yang Tidak Layak Berfungsi',
        'Penempatan Yang Tidak Layak',
        'Pengangkatan Yang Tidak Tepat',
        'Posisi Kerja Tidak Tepat',
        'Perawatan/Perbaikan Perlatan Yang Sedang Beroperasi',
        'Bercada Atau Bersendagurau',
        'Dibawah Pengaruh Alkhol atau Obat-obatan Terlarang',
        'Tidak Mengikuti Prosedur',
    ];

    /** Bentuk unsafe condition — daftar centang pada aplikasi asli (20 butir). */
    public const UNSAFE_CONDITION = [
        'Pengaman/Pelindung Tidak Layak',
        'Kurang Atau Tidak Tersedia Peralatan Pengaman',
        'Peralatan Atau Material Rusak',
        'Kepadatan atau Keterbatasan Gerak',
        'Sistem Pemberitahuan/Peringatan Tidak Layak',
        'Bahaya Kebakaran Atau Ledakan',
        'Kebersihan Atau Kerapian Tidak Layak',
        'Paparan Debu',
        'Paparan Radiasi',
        'Temperatur Ekstrim',
        'Penerangan Berlebihan atau Kurang',
        'Kurang Ventilasi',
        'Kondisi Lingkungan Berbahaya',
        'Kondisi Jalan Tambang/Jalan Hauling Kurang Dari 3,5 x Lebar Kendaraan Terbesar',
        'Tinggi Tanggul Kurang Dari 3/4 Tinggi Ban Kendaraan Terbesar',
        'Grade Jalan Lebih Dari 8%',
        'Grade Front Loading Lebih Dari 2%',
        'Luasan Area Front Loading Tidak Standar',
        'Tinggi Slope Lebih Dari 10m dan Bench Kurang dari 5m',
        'Kondisi Jalan Tambang Undulating /Tidak Layak/Tergenang',
    ];

    public const JENIS_INSPEKSI = ['Harian', 'Mingguan', 'Bulanan', 'Khusus'];
    public const KONDISI        = ['Sesuai', 'Tidak Sesuai', 'N/A'];

    public const WARNA_RISIKO = ['Rendah' => '#84cc16', 'Sedang' => '#f59e0b', 'Tinggi' => '#ef4444'];
    public const WARNA_STATUS = ['Open' => '#ef4444', 'In Progress' => '#f59e0b', 'Closed' => '#84cc16'];

    /** Golongan jabatan untuk pengelompokan KPI. */
    public static function golongan(?string $jabatan): string
    {
        $j = mb_strtolower((string) $jabatan);
        return match (true) {
            str_contains($j, 'general manager')      => 'General Manager',
            str_contains($j, 'manager')              => 'Manager',
            str_contains($j, 'penanggung jawab')     => 'Manager',      // setara Manager
            str_contains($j, 'superintendent')       => 'Superintendent',
            str_contains($j, 'supervisor')           => 'Supervisor',
            str_contains($j, 'officer')              => 'Officer',
            str_contains($j, 'non staff'),
            str_contains($j, 'nonstaff')             => 'Non Staff',
            default                                  => $jabatan ?: 'Lainnya',
        };
    }

    /**
     * Batas akhir tindak lanjut dari tanggal temuan dan tingkat risikonya.
     *
     * Dihitung dari TANGGAL TEMUAN, bukan dari saat laporan diketik:
     * temuan yang baru dilaporkan dua hari kemudian tidak mendapat
     * tambahan dua hari — bahayanya sudah ada sejak ditemukan.
     */
    public static function batasAkhir(?string $risiko, \DateTimeInterface|string|null $tanggal): ?\Illuminate\Support\Carbon
    {
        $hari = self::TENGGAT_HARI[$risiko ?? ''] ?? null;
        $awal = Waktu::tanggal($tanggal instanceof \DateTimeInterface ? $tanggal->format('Y-m-d') : $tanggal);

        return ($hari === null || $awal === null) ? null : $awal->addDays($hari);
    }

    /** "AAA · diproses 1 × 24 jam" — label tenggat untuk layar. */
    public static function sla(?string $risiko): ?string
    {
        if (!isset(self::LEVEL[$risiko ?? ''])) return null;

        return self::LEVEL[$risiko].' · diproses '.self::TENGGAT_HARI[$risiko].' × 24 jam';
    }

    /**
     * Bagian penyebab yang boleh diisi untuk sebuah kategori.
     *
     * Kategori dan centangnya saling mengunci, seperti formulir v3.0:
     * laporan berkategori "Unsafe Condition" yang membawa centang tindakan
     * tidak aman akan terhitung di dua tumpukan Pareto sekaligus, dan
     * Near Miss / Bahaya Lingkungan tidak diuraikan lewat kedua daftar itu.
     * Kategori yang belum dipilih atau tidak dikenal membuka keduanya.
     *
     * @return array{action: bool, condition: bool}
     */
    public static function bagianUnsafe(?string $kategori): array
    {
        return match ($kategori) {
            'Unsafe Action'                    => ['action' => true,  'condition' => false],
            'Unsafe Condition'                 => ['action' => false, 'condition' => true],
            'Unsafe Action & Unsafe Condition' => ['action' => true,  'condition' => true],
            'Near Miss', 'Bahaya Lingkungan'   => ['action' => false, 'condition' => false],
            default                            => ['action' => true,  'condition' => true],
        };
    }

    /**
     * Teks WhatsApp satu laporan — format kartu Hazard Report v3.0.
     *
     * Disusun di server, satu sumber untuk tombol salin dan tombol kirim,
     * supaya keduanya tidak pernah berbeda isi.
     */
    public static function teksWa(\App\Models\HazardReport $r, ?string $tautan = null): string
    {
        $centang = fn (bool $ya) => $ya ? ' ✅' : '';
        $kat = (string) $r->kategori;

        $tanggal = $r->tanggal
            ? \Illuminate\Support\Carbon::parse($r->tanggal->format('Y-m-d'))->locale('id')->translatedFormat('l, j F Y')
            : '-';
        $jam = $r->waktu ? str_replace(':', '.', substr((string) $r->waktu, 0, 5)).' '.Waktu::singkatan() : '-';

        $tujuan  = $r->company?->name ?: ($r->terlapor ?: '-');
        if ($r->company && $r->terlapor && $r->terlapor !== $r->company->name) $tujuan .= ' ('.$r->terlapor.')';

        $tindakan = trim((string) $r->catatan_penutupan)
            ?: '(wajib dishare di group evident apabila sdh ditindaklanjuti)';

        $t  = '*HAZARD REPORT* · '.$r->kode."\n\n";
        $t .= '*Nama Pelapor :* '.($r->pelapor_nama ?: '-')."\n\n";
        $t .= '*Tanggal/waktu temuan bahaya :* '.$tanggal.' / Jam '.$jam."\n\n";
        $t .= '*Departemen :* '.($r->pelapor_departemen ?: '-')."\n\n";
        $t .= "*Level Resiko :*\n"
            .'AAA (Prgs. 1 x 24 Jam)'.$centang($r->risiko === 'Tinggi')."\n"
            .'AA (Prgs. 3 x 24 Jam)'.$centang($r->risiko === 'Sedang')."\n"
            .'A (Prgs. 7 x 24 Jam)'.$centang($r->risiko === 'Rendah')."\n\n";
        $t .= '*Lokasi :* '.($r->lokasi ?: '-')."\n\n";
        $t .= "*Bahaya Terkait :*\n"
            .'Tindakan Tidak Aman :'.$centang(str_contains($kat, 'Action'))."\n"
            .'Kondisi Tidak Aman :'.$centang(str_contains($kat, 'Condition'))."\n"
            .'Metode Kerja :'.$centang(str_contains($kat, 'Near Miss') || str_contains($kat, 'Metode'))."\n\n";
        $t .= '*Ditujukan kepada :* '.$tujuan."\n\n";
        $t .= "*Deskripsi Bahaya*\n".($r->deskripsi ?: '-')."\n\n";
        $t .= "*Rekomendasi Tindakan Perbaikan Bahaya :*\n(".($r->hirarki ?: '-').")\n".($r->rekomendasi ?: '-')."\n\n";
        $t .= "*Tindakan yang telah dilakukan utk meminimalkan Bahaya :*\n".$tindakan;

        if ($r->batas_akhir) {
            $t .= "\n\n*Batas akhir perbaikan :* ".$r->batas_akhir->format('d/m/Y').' · Status '.$r->status;
        }
        if ($tautan) $t .= "\n\nFoto & rincian: ".$tautan;

        return $t;
    }

    /** Target laporan per bulan menurut golongan jabatan. */
    public static function target(?string $jabatan): int
    {
        $j = mb_strtolower((string) $jabatan);
        return match (true) {
            str_contains($j, 'general manager')  => 1,
            str_contains($j, 'manager')          => 1,
            str_contains($j, 'penanggung jawab') => 1,
            str_contains($j, 'superintendent')   => 3,
            default                              => 4,   // supervisor, officer, non staff, lainnya
        };
    }
}
