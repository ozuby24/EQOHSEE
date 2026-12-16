<?php

namespace App\Support;

/**
 * Daftar rute yang dirender Inertia (Vue), bukan Blade.
 *
 * Ini menentukan bentuk tautan yang digambar sisi Vue: <Link> Inertia
 * untuk sesama halaman Inertia, dan <a href> biasa untuk halaman Blade.
 *
 * Bukan sekadar soal cepat-lambat — ini soal jalan atau tidak.
 * Bertentangan dengan dugaan yang wajar, <Link> TIDAK jatuh ke navigasi
 * peramban biasa ketika tanggapannya bukan Inertia: ia mengirim
 * permintaan ber-header X-Inertia, menerima HTML utuh, lalu menampilkan
 * modal galat dan tetap diam di halaman yang sama. Sempat terjadi:
 * seluruh bilah samping memakai <Link>, dan dari halaman Vue tidak ada
 * satu pun menu yang bisa diklik — satu-satunya jalan keluar adalah
 * tombol back peramban.
 *
 * Daftar ini harus tumbuh setiap kali satu halaman dipindah ke Inertia.
 * Yang menjaganya bukan disiplin melainkan uji: ada uji yang memanggil
 * tiap rute dan membandingkan jenis tanggapannya dengan daftar ini,
 * sehingga daftar yang tertinggal maupun kelebihan sama-sama ketahuan.
 */
final class RuteInertia
{
    /** Nama rute yang mengembalikan Inertia::render(). */
    public const NAMA = [
        'pilar',
        'dashboard',
        'lms.dasbor',
        'temuan.index',
        'password.confirm',

        'tpkkp.index',
        'tpkkp.assess',
        'tpkkp.rekap',
        'tpkkp.matriks',
        'tpkkp.summary',
        'tpkkp.hasil',
        'tpkkp.metode',
        'tpkkp.tentang',
        'tpkkp.visual',
        'tpkkp.rubrik',
        'tpkkp.jadwal',
        'tpkkp.profile',
        'tpkkp.program',
        'tpkkp.sampling',
        'tpkkp.sampel',
        'tpkkp.roster',
        'tpkkp.data',

        // Satu aksi, dua nama rute: bilah samping memakai tpkkp.kuesioner
        // dan chip PTPKKP memakai kuesioner.admin. Keduanya harus ada di
        // sini, kalau tidak salah satunya menggambar <a href> biasa dan
        // memuat ulang halaman penuh tanpa alasan yang tampak.
        'tpkkp.kuesioner',
        'kuesioner.admin',

        // Sama untuk Pengujian: bilah PTPKKP memakai tpkkp.pengujian,
        // tautan lain memakai pengujian.admin.
        'tpkkp.pengujian',
        'pengujian.admin',

        /* Bantuan */
        'bantuan.index',
        'bantuan.masuk',

        /* Pesan */
        'pesan.index',

        /* Hazard */
        'hazard.index',
        'hazard.create',
        'hazard.analytics',
        'hazard.evaluasi',
        'hazard.berulang',
        'hazard.pengingat',

        /* Inspeksi */
        'inspeksi.index',
        'inspeksi.create',
        'inspeksi.kpi',
        'inspeksi.template.index',
        'inspeksi.template.create',

        /* LMS */
        'news.index',
        'news.create',
        'procedures.index',
        'procedures.create',
        'signatories.index',
        'certificates.index',
        'evaluations.index',
        'evaluations.create',
        'courses.index',
        'courses.create',
        'sop.index',
        'frop.index',
        'frop.create',
        'frop.operator',
        'frop.kpi',
        'frop.tracker',
        'frop.coaching',
        'frop.impor',
        'frop.panduan',

        /* Admin */
        'admin.system',
        'admin.system.diagnosa',
        'admin.keamanan',
        'admin.superadmin',
        'admin.perisai',
        'admin.pemilik',
        'admin.ai',
        'admin.pengingat',
        'keamanan.perangkat',
        'keamanan.dua-faktor',
        'admin.users.index',
        'admin.users.create',
        'admin.companies.index',
        'admin.companies.create',

        /* Dokumen & ISO */
        'dokumen.index',
        'dokumen.create',
        'dokumen.piramida',
        'dokumen.daftar-induk',
        'iso.index',
        'kepatuhan.dasbor',
        'kepatuhan.index',
        'kepatuhan.rekap',
        'kepatuhan.create',
        'kepatuhan.unggah',
        'kepatuhan.pustaka',
        'audit-lingkungan.index',
        'audit-lingkungan.create',

        /* Berkas cetak HSE */
        'hazard.ekspor.cetak',
        'hazard.evaluasi.cetak',
        'inspeksi.ekspor.cetak',

        /* Energy Performance */
        'energi.index',
        'energi.input',
        'energi.konsumsi',
        'energi.fuel',
        'energi.listrik',
        'energi.equipment',
        'energi.kpi',
        'energi.baseline',
        'energi.hemat',
        'energi.kalkulator',
        'energi.laporan',
        'energi.master',
        'energi.me.index',
        'energi.me.personel',
        'energi.me.program',
        'energi.me.audit',
        'energi.me.tinjauan',
        'energi.enpi',
        'energi.seu',
        'energi.periode.index',
        'energi.lapor.index',
        'energi.kalender',
        'energi.bod.index',
        'energi.bod.layar',

        /* Carbon Management */
        'karbon.index',
        'karbon.grk',
        'karbon.batas',
        'karbon.s3',
        'karbon.mitigasi',
        'karbon.faktor.index',

        /* Life Cycle Assessment */
        'lca.index',
        'lca.studi',
        'lca.faktor',

        /* Scaffolding Management */
        'studio.index',
        'studio.buat',
        'studio.unggah',
        'darurat.index',
        'darurat.skenario',
        'darurat.tim',
        'darurat.ert.cetak',
        'darurat.sarana',
        'darurat.sarana.cetak',
        'darurat.latihan',
        'darurat.kontak',
        'darurat.struktur',
        'darurat.roster',
        'darurat.zona',
        'darurat.kompetensi',
        'darurat.aktivasi',
        'darurat.medis',
        'darurat.bank',
        'darurat.ujian',
        'darurat.papan',
        'komite.index',
        'komite.cetak',
        'komite.anggota',
        'komite.rapat',
        'komite.p5m',
        'komite.p5m.baru',
        'komite.p5m.cetak',
        'komite.topik',
        'perancah.index',
        'perancah.peta',
        'perancah.baru',
        'angkat.index',
        'angkat.daftar',
        'angkat.baru',
        'angkat.peralatan',
        'angkat.riksa',
        'angkat.riksa.baru',
        'rdas.index',
        'rdas.peta',
        'rdas.ppkh',
        'rdas.blok.baru',
        'rdas.penilaian',
        'rdas.acuan',

        /* MERANTI — Reklamasi & Nursery */
        'meranti.index',
        'meranti.capaian',
        'meranti.peta',
        'meranti.log',
        'meranti.pengguna',
        'meranti.impor',
        'meranti.stok_bibit',
        'meranti.bibit_masuk',
        'meranti.bibit_keluar',
        'meranti.bibit_kembali',
        'meranti.bibit_mati',
        'meranti.bibit_rusak',
        'meranti.master_tanaman',
        'meranti.stok_material',
        'meranti.material_masuk',
        'meranti.material_keluar',
        'meranti.progres_mingguan',
        'meranti.target_blok',
        'meranti.actual_capaian',
        'meranti.aktual_penanaman',
        'meranti.rencana_reklamasi',
        'meranti.penilaian_keberhasilan',
        'meranti.jaminan_reklamasi',
        'meranti.surat',
        'meranti.pengajuan_dana',
        'meranti.berita_acara',
        'meranti.periode_pengajuan',
        'meranti.master_project',
        'meranti.master_pelaksana',
        'meranti.project_vendor',
        'meranti.peta_spasial',

        /* PROPERTIA — Developer Perumahan */
        'propertia.index',
        'propertia.siteplan',
        'propertia.pipeline',
        'propertia.simulasi',
        'propertia.unit',
        'propertia.log',
        'propertia.pengguna',
        'propertia.proyek',
        'propertia.tipe_rumah',
        'propertia.kavling',
        'propertia.lead',
        'propertia.customer',
        'propertia.booking',
        'propertia.penjualan',
        'propertia.kpr',
        'propertia.legal',
        'propertia.berkas',
        'propertia.notaris',
        'propertia.bank',
        'propertia.pembayaran',
        'propertia.biaya',
        'propertia.progres',
        'propertia.material',
        'propertia.material_masuk',
        'propertia.material_pakai',
        'propertia.supplier',
        'propertia.tukang',
        'propertia.kasbon',
        'propertia.campaign',
        'propertia.template_wa',
        'propertia.petasatelit',
        'propertia.galeri',
        'propertia.studio',
        'propertia.peta',
        'propertia.foto',
        'propertia.iklan',

        /* Crocolie Garage — Toko Thrift */
        'crocolie.index',
        'crocolie.antrean',
        'crocolie.log',
        'crocolie.pengguna',
        'crocolie.produk',
        'crocolie.drop',
        'crocolie.sumber',
        'crocolie.kategori',
        'crocolie.pesanan',
        'crocolie.komplain',
        'crocolie.voucher',
        'crocolie.pelanggan',
        'crocolie.galeri',
        'crocolie.studio',
        'crocolie.foto',
        'crocolie.iklan',

        /* OHSEC Statistik — K3 pertambangan */
        'statistik.index',
        'statistik.manpower',
        'statistik.kecelakaan',
        'statistik.akar',
        'statistik.kesehatan',
        'statistik.kepatuhan',
        'statistik.rapor',
        'statistik.periode',
        'statistik.log',
        'statistik.pengguna',
        'statistik.program',
        'statistik.mcu',
        'statistik.kompetensi',
        'statistik.perusahaan',
        'statistik.area',
        'statistik.target',

        /* MOHIS — Kesehatan Kerja Tambang */
        'mohis.index',
        'mohis.kohort',
        'mohis.kalkulator',
        'mohis.pengaturan',
        'mohis.jejak',
        'mohis.antrean',
        'mohis.periksa',
        'mohis.kelayakan',
        'mohis.pak',
        'mohis.surveilans',
        'mohis.impor',
        'mohis.log',
        'mohis.pengguna',
        'mohis.pajanan',
        'mohis.pekerja',

        /* Konservasi Minerba */
        'konservasi.index',
        'konservasi.data',
        'konservasi.laporan',
        'konservasi.cetak',
        'operasi.index',
        'operasi.data',
        'operasi.target',
        'operasi.gis',
        'operasi.cetak',

        /* Pemeliharaan & Keandalan */
        'maintenance.index',
        'maintenance.order',
        'maintenance.armada',
        'maintenance.p2h',
        'maintenance.cetak',

        /* Mode lapangan — hanya yang tanpa parameter; detail laporan dan
           isian P2H per unit dicapai dari dalam layar lapangan sendiri. */
        'lapangan.beranda',
        'lapangan.modul',
        'lapangan.tugas',
        'lapangan.profil',
        'lapangan.lapor',
        'lapangan.izin',
        'lapangan.sertifikat',
        'lapangan.p2h',

        /* Air & Penirisan */
        'air.index',
        'air.catatan',
        'air.kolam',
        'air.cetak',
        'air.limbah',
        'air.limbah.laporan',
        'air.limbah.cetak',
        'air.papan',

        /* Lingkungan & Reklamasi */
        'lingkungan.index',
        'lingkungan.lahan',
        'lingkungan.pemantauan',
        'lingkungan.baku',
        'lingkungan.cetak',
        'lingkungan.limbah',
        'lingkungan.limbah.logbook',
        'lingkungan.limbah.logbook.cetak',
        'lingkungan.limbah.tps',
        'lingkungan.limbah.neraca',
        'lingkungan.limbah.neraca.cetak',
        'lingkungan.limbah.daftar',
        'lingkungan.rkl',
        'lingkungan.rkl.cetak',
        'lingkungan.titik',

        /* Pengeboran & Peledakan */
        'peledakan.index',
        'peledakan.rencana',
        'peledakan.titik',
        'peledakan.getaran',
        'peledakan.cetak',
        'peledakan.juru',
        'peledakan.gudang',
        'peledakan.hari',

        /* Dispatch & Pengangkutan */
        'angkutan.index',
        'angkutan.regu',
        'angkutan.armada',
        'angkutan.muatan',
        'angkutan.cetak',
        'angkutan.kesiapan',
        'angkutan.jalan',
        'angkutan.jalan.inspeksi',
        'angkutan.kecepatan',
        'angkutan.pelanggaran',
        'angkutan.papan',

        /* Pengendalian Biaya */
        'biaya.index',
        'biaya.realisasi',
        'biaya.anggaran',
        'biaya.akun',
        'biaya.cetak',

        /* Izin Kerja Aman */
        'izin.index',
        'izin.daftar',
        'izin.syarat',
        'izin.ambang',
        'izin.cetak',
        'izin.isolasi',
        'izin.penerbit',
        'izin.audit',
        'izin.papan',

        /* Kestabilan Lereng */
        'geoteknik.index',
        'geoteknik.bacaan',
        'geoteknik.lereng',
        'geoteknik.cetak',
        'geoteknik.tarp',
        'geoteknik.inspeksi',
        'geoteknik.papan',

        /* Mining Engineering Hub */
        'meh.index',
        'meh.monitor',
        'meh.energy',
        'meh.fleet',
        'meh.equipment',
        'meh.maintenance',
        'meh.hse',
        'meh.kpi',
        'meh.tools',
        'meh.regulations',

        /* Audit SMKP (porting Aurorasys) */
        'smkp.index',
        'smkp.create',
        'smkp.acuan',
        'smkp.tindak-lanjut',
        'smkp.dasbor',
        'admin.akses-audit',
        'admin.monetisasi',
        'admin.monetisasi.pengaturan',
        'admin.kupon',
        'admin.demo',
        'admin.iklan',
        'admin.aplikasi',
        'admin.akses-paket',
        'admin.backup',
        'admin.backup.pengaturan',
        'smkp.grup',

        /* Keselamatan Operasi */
        'investigasi.dasbor',
        'investigasi.insiden',
        'investigasi.insiden.baru',
        'investigasi.daftar',

        /* Pemantauan perusahaan jasa. Hanya yang tanpa parameter yang
           disebut: uji di Tests\Feature\RuteInertiaTest memanggil tiap
           nama di sini tanpa argumen, dan rute ber-{pjp} tidak dapat
           dibangun begitu. Tautan ke halaman rinci ditulis langsung
           sebagai <Link href="/pjp/…"> di sisi Vue. */
        'pjp.index',
        'pjp.persyaratan',
        'pjp.pelaporan',
        'pjp.evaluasi',
        'pjp.kontrak',
        'pjp.kinerja',
        'pjp.daftar',
        'pjp.baru',
        'pjp.bantuan',

        'miners.index',
        'miners.dasbor',
        'miners.kedaluwarsa',
        'miners.riwayat-karyawan',
        'miners.data-lama',
        'miners.mcu.index',
        'miners.induksi.index',
        'miners.permit.index',
        'miners.simper.index',

        'hris.index',
        'hris.roster.index',
        'hris.roster.pola',
        'hris.roster.kebutuhan',
        'hris.absensi.index',
        'hris.absensi.rekap',
        'hris.absensi.mesin',
        'hris.cuti.index',
        'hris.cuti.saldo',
        'hris.lembur.index',
        'hris.lembur.upah',
        'hris.gaji.index',
        'hris.gaji.acuan',
        'hris.kontrak.index',
        'hris.saya.index',
        'hris.saya.kehadiran',
        'hris.saya.cuti',
        'hris.saya.gaji',
        'hris.saya.kontrak',
        'miners.riwayat.mcu',
        'miners.riwayat.induksi',
        'miners.riwayat.mine-permit',
        'miners.riwayat.mine-license',
        'miners.riwayat.authority',

        /* Daftar menyilang orang. Kesembilannya memakai komponen
           Miners/Riwayat yang sama, dan seluruhnya Inertia. */
        'miners.daftar.outstanding-mcu',
        'miners.daftar.outstanding-permit',
        'miners.daftar.outstanding-simper',
        'miners.daftar.outstanding-induksi',
        'miners.daftar.penambahan-unit',
        'miners.daftar.upgrade-simper',
        'miners.daftar.perpanjangan',
        'miners.daftar.rujukan',
        'miners.daftar.cetak-kartu',
        'miners.daftar.perpanjangan-permit',
        'miners.perpanjangan-permit.index',
        'miners.alur.index',
        'miners.master.unit',
        'miners.master.type-unit',
        'miners.master.sub-unit',
        'miners.master.jabatan',
        'miners.master.departemen',
        'miners.master.hasil-mcu',
        'miners.master.pjo',
        'miners.master.subkontraktor',
        'miners.master.perusahaan',

        /* Pembelian. Halaman bayar TIDAK didaftarkan di sini: ia
           berparameter token dan berada di luar grup auth, sedangkan
           daftar ini dipanggil tanpa parameter oleh RuteInertiaTest. */
        'pembelian.katalog',
        'pembelian.produk',
        'pembelian.daftar',
        'pembelian.penawaran.daftar',
        'pembelian.penawaran.baru',
        'pembelian.penawaran.pengaturan',

        /* Etalase publik. Di luar grup auth, jadi uji "lupa didaftarkan"
           tidak akan menemukannya sendiri — ia hanya memeriksa rute
           ber-middleware auth. Didaftarkan tangan supaya <Link> dari
           halaman depan benar-benar berpindah. */
        'katalog.publik',
        'ko.index',
        'ko.register',
        'ko.create',
        'ko.kelayakan',
        'ko.unit',
        'ko.uji',
        'ko.perawatan',
        'ko.pengaman',
        'ko.kajian',
        'ko.tenaga',
        'ko.tindak',
        'ko.pengaturan',

        /* Gudang */
        'gudang.index',
        'gudang.barang',
        'gudang.barang.baru',
        'gudang.mutasi',
        'gudang.opname',
        'gudang.lokasi',
        'gudang.b3',
        'gudang.laporan',
        'gudang.apd',
        'gudang.apd.matriks',
        'gudang.apd.pekerja',
        'gudang.apd.kepatuhan',
        'gudang.apd.pemusnahan',

        /* Personalia */
        'personalia.index',
        'personalia.perusahaan',
        'personalia.direktori',

        /* Profil akun */
        'profile.edit',
    ];

    public static function ada(?string $rute): bool
    {
        return $rute !== null && in_array($rute, self::NAMA, true);
    }
}
