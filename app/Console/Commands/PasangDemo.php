<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Support\DataContoh;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pasang beberapa perusahaan contoh sekaligus, beserta isinya.
 *
 * SATU perusahaan contoh tidak cukup untuk memeriksa apa pun yang
 * membedakan perusahaan. Hitungan hari kerja audit SMKP membaca jumlah
 * pekerja dan kelas risikonya; nomor dokumen membaca prefiksnya; batas
 * data membaca company_id-nya. Dengan satu baris saja, ketiganya
 * terlihat benar justru karena tidak ada pembandingnya: kolom tabel
 * mandays yang salah tetap menghasilkan angka, prefiks yang tertukar
 * tetap mencetak nomor, dan kebocoran antar perusahaan tidak mungkin
 * terlihat sebab tidak ada perusahaan lain yang datanya dapat bocor.
 *
 * Karena itu profil di bawah sengaja berjauhan satu sama lain — 40
 * pekerja sampai 900, ketiga kelas risiko terpakai, komoditas dan
 * jenis izin berbeda — dan bukan lima salinan dengan nama berbeda.
 *
 * Perintah ini AMAN DIULANG. Ia menandai tiap perusahaannya sebagai
 * perusahaan contoh lebih dulu, dan DataContoh::muat() membuang isi
 * lama sebelum mengisi ulang; menjalankannya dua kali menghasilkan
 * keadaan yang sama, bukan data berganda.
 *
 * Yang TIDAK dilakukannya: menyentuh perusahaan yang tidak ada dalam
 * daftar di bawah. Penghapusan di dalam DataContoh selalu menyebut
 * company_id secara tegas, dan company_id itu berasal dari baris yang
 * dibuat perintah ini sendiri.
 */
class PasangDemo extends Command
{
    protected $signature = 'demo:pasang
        {--hanya= : Kode perusahaan yang dikerjakan saja, dipisah koma (mis. CDI,ABG)}
        {--tanpa-isi : Buat perusahaan dan penggunanya saja, tanpa memuat data contohnya}
        {--kosongkan : Buang data contohnya, tanpa mengisi ulang}
        {--hapus : Buang data contohnya, akun-akunnya, DAN perusahaannya}
        {--paksa : Jangan bertanya lebih dulu pada --hapus}';

    protected $description = 'Pasang beberapa perusahaan contoh berprofil berbeda beserta pengguna dan data contohnya.';

    /** Kata sandi seluruh akun contoh. Sengaja seragam dan sengaja lemah:
     *  akun ini hanya ada pada pemasangan contoh. */
    private const SANDI = \App\Support\SandiContoh::BAWAAN;

    /** Surel kedua akun penjajal.
     *
     *  Ditulis sekali supaya yang membuat dan yang menghapus tidak dapat
     *  berselisih: berselisih, `--hapus` akan mengaku bersih sambil
     *  meninggalkan akun administrator berkata sandi contoh. */
    public const PENJAJAL_ADMIN = 'demo@contoh.test';
    public const PENJAJAL_BIASA = 'test@contoh.test';

    /**
     * Profil perusahaan contoh.
     *
     * `risiko` HARUS salah satu dari SmkpTahap::kelasRisiko() —
     * 'Rendah', 'Sedang', 'Tinggi'. Ejaan yang meleset sedikit saja
     * ("Menengah") ditolak validasi profil perusahaan dan Tahap I audit.
     */
    private const PROFIL = [
        [
            'kode' => 'CDI', 'nama' => 'PT Citra Dayak Indah',
            'izin' => 'IUP Operasi Produksi', 'komoditas' => 'Batubara',
            'lokasi' => 'Kabupaten Barito Utara, Kalimantan Tengah',
            'alamat' => 'Jalan Ahmad Yani KM 8, Muara Teweh, Kalimantan Tengah 73811',
            'risiko' => 'Tinggi', 'karyawan' => 120, 'jasa' => 340,
            'ktt' => 'Ir. Budi Santoso', 'pjo' => 'Rahmat Hidayat, S.T.',
            'prefiks' => 'CDI', 'dept' => 'OHSE',
        ],
        [
            'kode' => 'BMU', 'nama' => 'PT Borneo Mandiri Utama',
            'izin' => 'IUP Operasi Produksi', 'komoditas' => 'Nikel',
            'lokasi' => 'Kabupaten Kutai Timur, Kalimantan Timur',
            'alamat' => 'Jalan Poros Sangatta–Bengalon KM 14, Sangatta, Kalimantan Timur 75683',
            'risiko' => 'Sedang', 'karyawan' => 85, 'jasa' => 210,
            'ktt' => 'Ir. Slamet Riyadi', 'pjo' => 'Dewi Kartika, S.T.',
            'prefiks' => 'BMU', 'dept' => 'OHSE',
        ],
        [
            'kode' => 'SNP', 'nama' => 'PT Sulawesi Nikel Persada',
            'izin' => 'IUPK Operasi Produksi', 'komoditas' => 'Nikel',
            'lokasi' => 'Kabupaten Konawe Utara, Sulawesi Tenggara',
            'alamat' => 'Desa Molawe, Kecamatan Molawe, Konawe Utara, Sulawesi Tenggara 93353',
            'risiko' => 'Tinggi', 'karyawan' => 260, 'jasa' => 640,
            'ktt' => 'Ir. Haryanto Wibowo, M.T.', 'pjo' => 'Andi Mappatoba, S.T.',
            'prefiks' => 'SNP', 'dept' => 'OHSE',
        ],
        [
            'kode' => 'HBS', 'nama' => 'PT Halmahera Bumi Sejahtera',
            'izin' => 'IUP Operasi Produksi', 'komoditas' => 'Emas',
            'lokasi' => 'Kabupaten Halmahera Tengah, Maluku Utara',
            'alamat' => 'Desa Lelilef Sawai, Weda Tengah, Halmahera Tengah, Maluku Utara 97853',
            'risiko' => 'Sedang', 'karyawan' => 45, 'jasa' => 95,
            'ktt' => 'Ir. Yosef Tanamal', 'pjo' => 'Nurul Fadhilah, S.T.',
            'prefiks' => 'HBS', 'dept' => 'OHSE',
        ],
        [
            'kode' => 'ABG', 'nama' => 'PT Andalas Batu Gamping',
            'izin' => 'IUP Operasi Produksi Batuan', 'komoditas' => 'Batu Gamping',
            'lokasi' => 'Kabupaten Lima Puluh Kota, Sumatera Barat',
            'alamat' => 'Jorong Koto Tuo, Harau, Lima Puluh Kota, Sumatera Barat 26271',
            'risiko' => 'Rendah', 'karyawan' => 18, 'jasa' => 22,
            'ktt' => 'Ir. Zulkarnain Hamid', 'pjo' => 'Rina Marlina, S.T.',
            'prefiks' => 'ABG', 'dept' => 'OHSE',
        ],
    ];

    public function handle(): int
    {
        $hanya = array_filter(array_map(
            static fn ($s) => strtoupper(trim($s)),
            explode(',', (string) $this->option('hanya'))
        ));

        $profil = $hanya === []
            ? self::PROFIL
            : array_values(array_filter(self::PROFIL, static fn ($p) => in_array($p['kode'], $hanya, true)));

        if ($profil === []) {
            $this->error('Tidak ada profil yang cocok dengan --hanya. Kode yang tersedia: '
                .implode(', ', array_column(self::PROFIL, 'kode')).'.');

            return self::FAILURE;
        }

        $ditolak = 0;

        foreach ($profil as $p) {
            $c = $this->perusahaan($p);

            if ($c === null) {
                $ditolak++;
                $this->line('');
                $this->warn(sprintf('%s  (%s) DILEWATI', $p['nama'], $p['kode']));
                $this->line(sprintf('  %-14s kode %s sudah dipakai perusahaan yang BUKAN perusahaan contoh.',
                    'alasan', $p['kode']));
                $this->line(sprintf('  %-14s pakai --hanya untuk melewati kode ini, atau ganti kodenya lebih dulu.',
                    ''));

                continue;
            }

            [$ktt, $pjo] = $this->pengguna($c, $p);

            $this->line('');
            $this->info($c->name.'  ('.$p['kode'].')');
            $this->line(sprintf('  %-14s %s, kelas %s, %d pekerja',
                'profil', $p['komoditas'], $p['risiko'], $p['karyawan'] + $p['jasa']));
            $this->line(sprintf('  %-14s %s / %s', 'akun', $ktt->email, $pjo->email));

            if ($this->option('hapus')) {
                $this->hapus($c, $p);

                continue;
            }

            if ($this->option('kosongkan')) {
                $hasil = DB::transaction(fn () => DataContoh::buang($c));
                $this->line(sprintf('  %-14s %d baris dibuang', 'kosong', $hasil['dihapus']));

                continue;
            }

            if ($this->option('tanpa-isi')) {
                $this->line(sprintf('  %-14s dilewati (--tanpa-isi)', 'isi'));

                continue;
            }

            $hasil = DB::transaction(fn () => DataContoh::muat($c, $ktt));

            $this->line(sprintf('  %-14s %d baris lama dibuang, %d baris dibuat di %d modul',
                'isi', $hasil['dihapus'], array_sum($hasil['dibuat']), count($hasil['dibuat'])));

            foreach ($hasil['catatan'] as $catatan) {
                $this->warn('  catatan       '.$catatan);
            }
        }

        $this->line('');

        if ($ditolak) {
            $this->warn("{$ditolak} profil dilewati karena kodenya dipakai perusahaan sungguhan.");
        }

        /* Pada --hapus keduanya DIBUANG, bukan dibuat ulang. Tanpa
           percabangan ini, perintah yang barusan menghapus seluruh
           perusahaan contoh menutup dirinya dengan menerbitkan kembali
           akun administrator contohnya. */
        if ($this->option('hapus')) {
            $this->buangPenjajal();
        } else {
            $this->penjajal();
        }

        $this->info('Selesai. Kata sandi seluruh akun contoh: '.self::SANDI);

        /* Sandinya tertulis di kode sumber yang terbuka, jadi di luar
           local/testing ia ditolak di pintu masuk (App\Support\SandiContoh).
           Dikatakan di sini, bukan dibiarkan ditemukan sendiri sebagai
           "sandinya salah" pada demo pertama. */
        if (! \App\Support\SandiContoh::bolehDipakai()) {
            $this->warn('Di lingkungan ini sandi contoh TIDAK dapat dipakai masuk. Atur sandi baru '
                .'untuk akun yang hendak dipakai (terutama '.self::PENJAJAL_ADMIN.') di Kelola Pengguna.');
        }

        return self::SUCCESS;
    }

    /**
     * Perusahaannya, dikunci pada KODE dan bukan pada namanya.
     *
     * Nama perusahaan adalah kolom yang paling mungkin disunting orang
     * setelah pemasangan; dikunci padanya, menjalankan ulang perintah
     * ini akan membuat perusahaan KEDUA di samping yang sudah ada,
     * lengkap dengan data contoh berganda yang keduanya terlihat sah.
     */
    /**
     * Perusahaan contohnya, atau NULL bila kodenya sudah dipakai
     * perusahaan sungguhan.
     *
     * Barisnya dicari menurut `code`, dan kode itu tidak dijamin milik
     * data contoh. Tanpa penjagaan di bawah, menjalankan perintah ini
     * pada pemasangan yang dipakai sungguhan — yang perusahaannya
     * kebetulan berkode CDI, BMU, SNP, HBS, atau ABG — akan MENIMPA
     * namanya, lokasinya, komoditasnya, kelas risikonya, jumlah
     * pekerjanya, prefiks dokumennya, KTT dan PJO-nya, lalu menandainya
     * sebagai perusahaan contoh dan mengisinya dengan data karangan.
     *
     * Tidak ada galat yang muncul dari itu. Yang terlihat hanyalah
     * perusahaan yang mendadak berganti identitas — dan sesudah
     * ditandai contoh, ia ikut terhapus oleh `--hapus`.
     */
    private function perusahaan(array $p): ?Company
    {
        $c = Company::withoutGlobalScopes()->firstOrNew(['code' => $p['kode']]);

        if ($c->exists && !$c->demo) return null;

        $c->fill([
            'name'             => $p['nama'],
            'demo'             => true,
            'izin_type'        => $p['izin'],
            'commodity'        => $p['komoditas'],
            'location'         => $p['lokasi'],
            'address'          => $p['alamat'],
            'risk_class'       => $p['risiko'],
            'workers_employee' => $p['karyawan'],
            'workers_sub'      => $p['jasa'],
            'ktt'              => $p['ktt'],
            'pjo'              => $p['pjo'],
            'pic_name'         => $p['pjo'],
            'pic_email'        => 'pjo.'.strtolower($p['kode']).'@contoh.test',
            'pic_phone'        => '0811-'.random_int(1000, 9999).'-'.random_int(1000, 9999),
            'doc_no_prefix'    => $p['prefiks'],
            'dept_kode'        => $p['dept'],
            'divisi'           => \App\Support\KopDokumen::DIVISI,
            'departemen'       => \App\Support\KopDokumen::DEPARTEMEN,
            'doc_terbit'       => now()->subYear()->startOfMonth()->toDateString(),
            'doc_setuju'       => now()->subYear()->startOfMonth()->addDays(6)->toDateString(),
            'doc_revisi'       => 1,
            'parent'           => $c->parent ?? '',
        ])->save();

        $this->pasangLogo($c, $p['kode']);

        return $c;
    }

    /**
     * Logo karangan untuk perusahaan contoh.
     *
     * Tanpa logo, kop dokumen dan sertifikat perusahaan contoh tergambar
     * dengan lambang cadangan — bukan tampilan yang akan dilihat
     * perusahaan sungguhan, yang logonya diunggah di Profil Perusahaan.
     * Logo yang sudah diganti lewat Profil Perusahaan tidak ditimpa.
     */
    private function pasangLogo(Company $c, string $kode): void
    {
        $asal   = resource_path("demo/logo/{$kode}.png");
        $tujuan = 'logo/contoh-'.strtolower($kode).'.png';

        if (!is_file($asal) || ($c->logo && $c->logo !== $tujuan)) return;

        Storage::disk('public')->put($tujuan, (string) file_get_contents($asal));
        $c->forceFill(['logo' => $tujuan])->save();
        $this->tautanPenyimpanan();
    }

    /**
     * Logo disajikan dari disk `public` lewat tautan public/storage. Tanpa
     * tautan itu permintaan /storage/… jatuh ke rute penyaji disk `local`
     * (bertanda tangan) dan memulangkan 403 — kop kartu dan sertifikat
     * contoh tergambar tanpa logo. Dibuat sekali bila belum ada.
     */
    private function tautanPenyimpanan(): void
    {
        if (file_exists(public_path('storage')) || app()->runningUnitTests()) return;

        $this->callSilently('storage:link');
    }

    /**
     * Dua akun per perusahaan: satu yang mengajukan, satu yang meninjau.
     *
     * Keduanya harus ADA DAN BERBEDA. Alur persetujuan menolak orang
     * yang menyetujui pekerjaannya sendiri — penolakan yang memang
     * benar — sehingga perusahaan berakun tunggal hanya menghasilkan
     * draf, dan seluruh angka KPI-nya nol tanpa satu pun galat.
     *
     * @return array{0:User,1:User}
     */
    /**
     * Buang perusahaan contoh beserta isinya DAN akun-akunnya.
     *
     * `--kosongkan` hanya mengosongkan isinya; perusahaannya dan kedua
     * akunnya tetap tinggal. Itu memang yang dimaui saat menyiapkan
     * ulang pratinjau, tetapi bukan saat membersihkan setelahnya —
     * terutama di pemasangan yang dipakai sungguhan, tempat lima
     * perusahaan karangan menumpuk di pemilih perusahaan dan sepuluh
     * akun berkata sandi seragam yang lemah tetap dapat masuk.
     *
     * DUA PENJAGA, dan keduanya harus terpenuhi bersama: kodenya ada
     * dalam PROFIL di berkas ini, DAN barisnya bertanda perusahaan
     * contoh. Yang pertama saja tidak cukup — perusahaan sungguhan boleh
     * saja kebetulan berkode "CDI".
     */
    private function hapus(Company $c, array $p): void
    {
        if (!$c->demo) {
            $this->warn(sprintf('  %-14s BUKAN perusahaan contoh — tidak disentuh.', 'hapus'));

            return;
        }

        if (Company::count() <= 1) {
            $this->warn(sprintf('  %-14s perusahaan terakhir, dibiarkan supaya aplikasinya tidak kehilangan semuanya.', 'hapus'));

            return;
        }

        if (!$this->option('paksa')
            && !$this->confirm("Hapus {$c->name} beserta isinya dan kedua akunnya?", false)) {
            $this->line(sprintf('  %-14s dilewati', 'hapus'));

            return;
        }

        DB::transaction(function () use ($c) {
            $dibuang = DataContoh::buang($c)['dihapus'];

            /* SELURUH pengguna perusahaan ini, bukan hanya KTT dan PJO.
               Data contoh Miners menerbitkan enam akun pekerja lagi per
               perusahaan, dan `DataContoh::buang()` sengaja tidak
               menyentuh pengguna — tabel users memang berada di luar
               jangkauannya.

               Id-nya dikumpulkan SEBELUM perusahaannya dihapus. Sesudah
               itu company_id mereka menjadi NULL, sehingga tidak ada lagi
               cara menghubungkan mereka dengan perusahaan mana pun —
               terukur: dua perusahaan contoh yang dihapus meninggalkan
               dua belas akun pekerja tanpa perusahaan, seluruhnya masih
               aktif dan masih dapat masuk dengan sandi contoh yang
               seragam dan lemah.

               Akunnya DIHAPUS, bukan dilepas seperti pada penghapusan
               perusahaan biasa: yang dilepas tetap dapat masuk. */
            $id   = User::where('company_id', $c->id)->pluck('id');
            $akun = User::whereIn('id', $id)->delete();

            if ($c->logo && str_starts_with($c->logo, 'logo/contoh-')) {
                Storage::disk('public')->delete($c->logo);
            }

            $c->delete();

            $this->line(sprintf('  %-14s %d baris, %d akun, dan perusahaannya dihapus', 'hapus', $dibuang, $akun));
        });
    }

    private function pengguna(Company $c, array $p): array
    {
        $kode = strtolower($p['kode']);

        $ktt = $this->akun('ktt.'.$kode.'@contoh.test', [
            'name'       => $p['ktt'],
            'company_id' => $c->id,
            'position'   => 'Kepala Teknik Tambang',
            'department' => 'Operasi Tambang',
            'lms_role'   => 'ktt',
            // Audit SMKP: KTT dan PJO adalah dua akun auditi perusahaannya
            // (batas User::MAKS_AUDITI) — membaca audit, mengunggah bukti,
            // menyampaikan tindak lanjut, dan menerima pengingatnya.
            'audit_role' => User::ROLE_AUDITI,
            'active'     => true,
        ]);

        $pjo = $this->akun('pjo.'.$kode.'@contoh.test', [
            'name'       => $p['pjo'],
            'company_id' => $c->id,
            'position'   => 'Penanggung Jawab Operasional',
            'department' => 'Occupational Health, Safety and Environment',
            'lms_role'   => 'trainee',
            'audit_role' => User::ROLE_AUDITI,
            'active'     => true,
        ]);

        /* Penyetuju Miners bernama (mnr_skema): HSE untuk verifikasi dan
           paramedis untuk penilaian MCU. Tanpa keduanya DataContoh jatuh
           ke peninjau (KTT) untuk ketiga peran, dan KTT tidak boleh
           membuka berkas hasil MCU — alur contohnya macet di langkah
           dokter. Nama jabatannya saja, bukan nama orang. */
        $this->akun('hse.'.$kode.'@contoh.test', [
            'name'       => 'Petugas HSE '.$p['kode'],
            'company_id' => $c->id,
            'position'   => 'Officer HSE',
            'department' => 'Occupational Health, Safety and Environment',
            'lms_role'   => 'trainee',
            'ohse_role'  => 'ohse',
            'active'     => true,
        ]);
        $this->akun('paramedis.'.$kode.'@contoh.test', [
            'name'       => 'Paramedis Klinik '.$p['kode'],
            'company_id' => $c->id,
            'position'   => 'Paramedis',
            'department' => 'Klinik Site',
            'lms_role'   => 'trainee',
            'ohse_role'  => 'paramedis',
            'active'     => true,
        ]);

        return [$ktt, $pjo];
    }

    /**
     * Dua akun untuk MENJAJAL situsnya, bukan untuk mengisinya.
     *
     * Disebut "penjajal" dan bukan "peninjau" dengan sengaja: di dalam
     * aplikasi ini peninjau adalah orang yang MENYETUJUI pengajuan —
     * lihat App\Support\Alur dan trait Ditinjau — dan memakai kata
     * yang sama untuk "orang yang sedang mencoba-coba situsnya" membuat
     * dua hal yang sama sekali berbeda terbaca sama pada tiap komentar
     * dan tiap pesan kegagalan uji.
     *
     * Akun KTT dan PJO tiap perusahaan sudah ada, tetapi keduanya
     * pengguna biasa: modul Administrasi tertutup bagi mereka, dan
     * separuh halaman yang ingin diperiksa orang justru ada di situ.
     * Yang hendak menguji "apakah tiap fitur jalan" karena itu selalu
     * berakhir meminjam akun administrator sungguhan — akun yang paling
     * tidak pantas dipinjamkan.
     *
     * Maka dua akun, sengaja dibedakan perannya:
     *
     *   demo@contoh.test  administrator, melihat SELURUH perusahaan dan
     *                     seluruh modul termasuk Administrasi
     *   test@contoh.test  pengguna biasa di satu perusahaan berdata,
     *                     untuk memeriksa apa yang benar-benar dilihat
     *                     pemakai harian — termasuk modul yang MEMANG
     *                     harus tertutup baginya
     *
     * Keduanya menumpang data yang sudah dipasang di atas; tidak ada
     * baris tambahan yang dibuat untuk mereka. Yang satu tanpa
     * company_id supaya pemilih "Semua perusahaan" benar-benar dapat
     * dicoba; yang satu terikat perusahaan berdata supaya halamannya
     * tidak kosong.
     *
     * Keduanya juga sengaja dibiarkan BELUM menyelesaikan pengenalan
     * situs — sambutan bagi akun baru itu sendiri salah satu fitur yang
     * hendak dicoba, dan akun penjajal yang melewatinya diam-diam
     * membuatnya satu-satunya fitur yang tidak dapat diperiksa dari
     * sini. `akun()` tidak menyentuh penandanya pada akun yang sudah
     * ada, jadi yang sudah menutupnya tidak dibuka paksa tiap pemasangan
     * ulang.
     */
    private function penjajal(): void
    {
        $berdata = Company::withoutGlobalScopes()
            ->where('demo', true)->where('sandbox_demo', false)->orderBy('id')->first();

        if ($berdata === null) {
            $this->warn('Akun penjajal dilewati: tidak ada perusahaan contoh.');

            return;
        }

        $this->akun(self::PENJAJAL_ADMIN, [
            'name'       => 'Demo Penjajal',
            'company_id' => null,
            'position'   => 'Penjajal Sistem',
            'department' => 'Administrasi',
            'is_admin'   => true,
            'lms_role'   => 'ktt',
            'active'     => true,
        ]);

        $this->akun(self::PENJAJAL_BIASA, [
            'name'       => 'Penguji Lapangan',
            'company_id' => $berdata->id,
            'position'   => 'Pengawas Operasional',
            'department' => 'Operasi Tambang',
            'is_admin'   => false,
            'lms_role'   => 'trainee',
            // Penjajal biasa dapat mencoba alur auditor audit SMKP tanpa hak admin.
            'audit_role' => User::ROLE_AUDITOR,
            'active'     => true,
        ]);

        $this->line('');
        $this->line('  akun penjajal');
        $this->line('    '.self::PENJAJAL_ADMIN.'  administrator, seluruh perusahaan dan seluruh modul');
        $this->line('    '.self::PENJAJAL_BIASA.'  pengguna biasa di '.$berdata->name.' (auditor audit SMKP)');
    }

    /**
     * Keduanya ikut dibuang oleh `--hapus`.
     *
     * Ini BUKAN kerapian. `hapus()` membuang akun lewat company_id
     * perusahaan yang dihapusnya, dan akun penjajal administrator
     * sengaja tidak punya company_id — tanpa penghapusan tersendiri ia
     * selamat dari tiap `--hapus`, dan yang tertinggal adalah akun
     * ADMINISTRATOR berkata sandi contoh yang seragam dan lemah, pada
     * pemasangan yang pemiliknya baru saja diberi tahu sudah bersih.
     * Terukur: satu akun tersisa, is_admin, dan masih dapat masuk.
     *
     * Dihapus lewat surelnya, bukan lewat penjaga berlapis seperti
     * perusahaannya. Perusahaan sungguhan boleh saja kebetulan berkode
     * "CDI"; akun sungguhan tidak akan pernah bersurel di contoh.test —
     * `.test` adalah ranah yang dicadangkan RFC 6761 dan tidak dapat
     * menerima surat, sehingga tidak ada orang yang dapat mendaftar
     * dengannya walau mencoba.
     *
     * Dibuang seluruhnya bahkan pada `--hapus --hanya=X`, walau
     * perusahaan contoh lain masih tinggal. Menyisakan kredensial
     * karena penghapusannya kebetulan sebagian adalah galat yang
     * mahal; menerbitkannya kembali cukup dengan menjalankan
     * `demo:pasang` sekali lagi.
     */
    private function buangPenjajal(): void
    {
        $dibuang = User::withoutGlobalScopes()
            ->whereIn('email', [self::PENJAJAL_ADMIN, self::PENJAJAL_BIASA])
            ->delete();

        if ($dibuang) {
            $this->line('');
            $this->line(sprintf('  %-14s %d akun penjajal dihapus', 'penjajal', $dibuang));
        }
    }

    /**
     * Satu akun.
     *
     * KATA SANDINYA TIDAK DITIMPA pada akun yang sudah ada. Perintah
     * ini dijalankan ulang tiap kali data contohnya disegarkan, dan
     * menimpa sandi setiap kali berarti sandi yang diganti orang
     * kembali ke bawaannya diam-diam — pada akun yang, di pemasangan
     * demo yang terbuka ke jaringan, tidak lagi sekadar akun contoh.
     */
    private function akun(string $surel, array $atribut): User
    {
        $u = User::withoutGlobalScopes()->firstOrNew(['email' => $surel]);

        if (!$u->exists) {
            $u->password          = self::SANDI;
            $u->email_verified_at = now();
        }

        $u->fill($atribut)->save();

        return $u;
    }
}
