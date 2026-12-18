<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

/**
 * Sepuluh migrasi porting SMKP (Aurorasys) dan Miners (Safe Track) dapat
 * dibalik lalu dijalankan ulang — jalan pulang bila deploy harus mundur.
 *
 * Yang dijaga: urutan pembuangan di down(). MySQL memakai indeks gabungan
 * sebagai indeks kunci asing, sehingga indeks itu tidak dapat dibuang
 * selama kuncinya masih ada; SQLite dan PostgreSQL tidak keberatan. Uji ini
 * karena itu baru menggigit bila suite dijalankan pada MySQL.
 */
class BalikMigrasiPortingTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI = [
        '2026_11_07_000001_kategori_perusahaan', '2026_11_07_000002_skema_smkp_aurorasys', '2026_11_07_000003_pindah_data_smkp_aurorasys',
        '2026_11_07_100001_miners_safetrack_dasar', '2026_11_08_000001_kop_formulir_perusahaan', '2026_11_08_100001_miners_safetrack_mcu_induksi_permit',
        '2026_11_11_100001_miners_safetrack_simper', '2026_11_12_100001_miners_pengingat_masa_berlaku', '2026_11_12_100002_miners_asal_data_lama',
        '2026_11_12_100003_miners_pekerja_dibuat_oleh',
        // Update 14: RTP Audit Lingkungan dan Riwayat Karyawan Miners — ikut dibalik dan dijalankan ulang.
        '2026_11_16_000003_create_env_audit_rtps_table', '2026_11_16_000004_terbitkan_rtp_lingkungan_lama',
        '2026_11_16_100001_miners_riwayat_karyawan',
        // Update 15: Aturan Akses Audit dan audit perusahaan grup.
        '2026_11_16_100002_create_audit_akses_table', '2026_11_16_100003_smkp_audit_perusahaan_grup',
        // Update 17: Manajemen Energi & Karbon — fondasi data dan tata kelola.
        '2026_11_21_000001_energi_karbon_fondasi', '2026_11_21_000002_energi_karbon_tata_kelola',
        // Update 19: Scaffolding Management dan Life Cycle Assessment.
        '2026_11_23_000001_perancah', '2026_11_23_000002_lca',
        // Update 20: Lifting & Rigging Management.
        '2026_11_23_000003_angkat',
        // Update 21: Rehabilitasi DAS.
        '2026_11_24_000001_rdas',
        // Update 22: MERANTI — Reklamasi & Nursery.
        '2026_11_26_000001_meranti',
        // Keamanan & harga: website ke-2, milik bersama, server dapat diatur, website permanen.
        '2026_11_26_200001_harga_website_tambahan_tiga_juta', '2026_11_26_200002_milik_bersama_prosedur_berita',
        '2026_11_26_200003_harga_server_dapat_diatur', '2026_11_26_200004_website_permanen_dan_pemeliharaan',
        // Update 23: rata-rata nasional FR/SR/ASR/MFR Surat Edaran (SMKP).
        '2026_11_27_000001_smkp_rata_nasional', '2026_11_27_000002_kunjungan_harian',
        // Update 28: Membership EQOHSEE Cloud — paket & langganan, tagihan berjenis & webhook, iklan & sponsor.
        '2026_11_28_100001_anggota_membership', '2026_11_28_100002_pembelian_langganan_dan_gerbang',
        '2026_11_28_100003_iklan_pembuka_modul',
        // Update 29: klik item bersponsor jaringan iklan (Monetag).
        '2026_11_30_100001_iklan_klik_jaringan',
        // Update 30: surel otomatis membership.
        '2026_11_30_100002_anggota_surel', '2026_11_30_100003_anggota_kupon', '2026_11_30_100004_anggota_undangan',
        // Update 31: undangan tim membawa peran dan perusahaan tujuan (IUJP terhubung).
        '2026_12_01_100001_anggota_undangan_peran',
        // Update 33: kupon personal (penawaran lanjut sesudah uji coba).
        '2026_12_02_100001_anggota_kupon_personal',
        // Update 34: diagnosis keadaan unit AdSense per hari.
        '2026_12_02_100002_iklan_adsense_unit',
        // Update 35: uji coba Gold yang berjalan menjadi Silver (migrasi data; down() sengaja kosong).
        '2026_12_02_100003_uji_coba_gold_menjadi_silver',
        // Update 36: PROPERTIA (developer perumahan) dan Crocolie Garage (toko thrift).
        '2026_12_03_000001_propertia', '2026_12_03_000002_crocolie',
        // Update 42 (lanjutan Update 36): iklan & media — peta kavling, foto kegiatan/produk, konten iklan.
        '2026_12_03_000003_iklan_media_propertia_crocolie',
        // Update 37: OHSEC Statistik (keselamatan & kesehatan pertambangan).
        '2026_12_04_000001_ohsec_statistik',
        // Update 41: MOHIS (kesehatan kerja tambang) — tabel mohis_*, users.mohis_role, stat_pak.asal_ref.
        '2026_12_07_000001_mohis',
        // Update 44: hash laporan energi/GRK utuh di MySQL (migrasi data; down() sengaja kosong).
        '2026_12_09_000001_energi_segel_hash_kanonik',
        // Update 45: surat penawaran harga, tabel beli_penawaran dan beli_penawaran_item.
        '2026_12_10_100001_penawaran_harga',
        // Update 46: tanda tangan dan stempel otomatis (migrasi data; down() sengaja kosong).
        '2026_12_10_200001_penandatangan_otomatis',
        // Update 47: tagihan memuat diskon dan terkait surat penawaran.
        '2026_12_11_100001_tagihan_diskon_dan_penawaran',
        // Update 52: akun demo lewat tautan pendaftaran sekali pakai.
        '2026_12_13_000001_akun_demo',
        // Update 58: Studio Dokumen (SOP, IK, IBPR, JSEA) dan meteran kredit AI.
        '2026_12_14_000001_studio_dokumen',
        // Update 62: Tanggap Darurat (skenario, tim, sarana, latihan, kontak).
        '2026_12_14_100001_tanggap_darurat',
        // Update 63: Komite KP & P5M.
        '2026_12_14_200001_komite_p5m',
        // Update 64: organisasi ERT (struktur, mitra, roster, zona, kompetensi).
        '2026_12_14_300001_darurat_ert',
        // Update 65: aktivasi darurat, ECC, korban.
        '2026_12_14_400001_darurat_aktivasi',
        // Update 66: bank soal, ujian ERT, papan siaga.
        '2026_12_14_500001_darurat_ujian',
        // Update 67: isolasi energi (LOTO), pekerja di bawah izin, penerbit berwenang.
        '2026_12_15_100001_izin_kerja_isolasi_pekerja',
        // Update 68: penghentian, perpanjangan, serah terima, audit lapangan izin.
        '2026_12_15_200001_izin_kerja_jeda_perpanjangan_audit',
        // Update 69: token QR izin dan papan izin aktif.
        '2026_12_15_300001_izin_kerja_qr_papan',
        // Update 70: juru ledak (KIM) dan gudang bahan peledak.
        '2026_12_16_100001_peledakan_juru_gudang',
        // Update 71: pengamanan hari peledakan dan misfire.
        '2026_12_16_200001_peledakan_pengamanan_misfire',
        // Update 73: Backup Data.
        '2026_12_16_900001_backup_data',
        // Update 88: Perisai Akun — karantina akun dan tembolok lokasi IP.
        '2026_12_17_100000_perisai_karantina',
        // Update 72: TARP lereng.
        '2026_12_17_100001_geoteknik_tarp',
        // Update 74: inspeksi visual lereng dan papan status lereng.
        '2026_12_17_200001_geoteknik_inspeksi_papan',
        // Update 76: kesiapan kerja operator dan kejadian kelelahan.
        '2026_12_18_100001_angkutan_kesiapan_kelelahan',
        // Update 77: jalan tambang, inspeksi jalan, dan riwayat status jalan.
        '2026_12_18_200001_angkutan_jalan_tambang',
        // Update 78: survei kecepatan, pelanggaran lalu lintas, papan status jalan.
        '2026_12_18_300001_angkutan_lalu_lintas',
        // Update 79: CSMS kontraktor, kontrak kerja dan syarat pra-kerja.
        '2026_12_19_100001_csms_kontrak_mobilisasi',
        // Update 80: inspeksi lapangan, kinerja bulanan, dan evaluasi akhir kontrak.
        '2026_12_19_200001_csms_inspeksi_kinerja_evaluasi',
        // Update 81: APD pekerja, matriks, penyerahan, observasi, dan pemusnahan.
        '2026_12_19_300001_apd_pekerja',
        // Update 82: limbah B3, logbook TPS, penyerahan berizin, inspeksi, neraca semester.
        '2026_12_20_100001_limbah_b3',
        // Update 83: dokumen lingkungan, matriks RKL-RPL, titik dan jadwal pantau, realisasi, laporan semester.
        '2026_12_21_100001_rkl_rpl',
        // Update 84: titik penaatan air limbah, baku mutu per titik, pelampauan, laporan triwulan, papan penirisan.
        '2026_12_22_100001_air_limbah',
        // Update 90: Respon Manajemen audit SMKP (kolom smkp_audits.respon).
        '2026_12_23_100001_smkp_respon_manajemen',
        // Update 92: departemen peserta rapat audit SMKP.
        '2026_12_24_100001_smkp_hadir_departemen',
        // Update 94: penanda temuan SMKP otomatis dari nilai.
        '2026_12_25_100001_smkp_temuan_otomatis',
        // Update 98: penerima dan saklar email pengingat per temuan SMKP.
        '2026_12_26_100001_smkp_pengingat_per_temuan',
    ];

    public function test_migrasi_porting_dapat_dibalik_lalu_dijalankan_ulang(): void
    {
        $terakhir = DB::table('migrations')->orderByDesc('id')->limit(count(self::MIGRASI))->pluck('migration')->sort()->values()->all();
        $this->assertSame(self::MIGRASI, $terakhir, 'Sepuluh migrasi terakhir bukan lagi migrasi porting — sesuaikan uji ini.');

        $this->artisan('migrate:rollback', ['--step' => count(self::MIGRASI), '--force' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('mnr_skema'));
        $this->assertFalse(Schema::hasColumn('mnr_alur', 'ditugaskan_user_id'));
        $this->assertTrue(Schema::hasTable('smkp_ofi'));
        $this->assertFalse(Schema::hasTable('mohis_jejak'));
        $this->assertFalse(Schema::hasColumn('users', 'mohis_role'));
        $this->assertFalse(Schema::hasTable('stat_pak'));
        $this->assertFalse(Schema::hasTable('beli_penawaran_item'));
        $this->assertFalse(Schema::hasTable('beli_penawaran'));
        $this->assertFalse(Schema::hasColumn('beli_pesanan', 'penawaran_id'));
        $this->assertFalse(Schema::hasTable('demo_akun'));
        $this->assertFalse(Schema::hasColumn('users', 'demo_berakhir_at'));
        $this->assertFalse(Schema::hasColumn('companies', 'sandbox_demo'));
        $this->assertFalse(Schema::hasTable('studio_dokumen'));
        $this->assertFalse(Schema::hasTable('ai_kredit_pakai'));
        $this->assertFalse(Schema::hasTable('darurat_latihan'));
        $this->assertFalse(Schema::hasTable('darurat_sarana'));
        $this->assertFalse(Schema::hasTable('darurat_roster'));
        $this->assertFalse(Schema::hasTable('darurat_zona'));
        $this->assertFalse(Schema::hasTable('darurat_aktivasi'));
        $this->assertFalse(Schema::hasTable('darurat_korban'));
        $this->assertFalse(Schema::hasTable('izin_isolasis'));
        $this->assertFalse(Schema::hasTable('izin_audits'));
        $this->assertFalse(Schema::hasTable('izin_papans'));
        $this->assertFalse(Schema::hasTable('ledak_mutasis'));
        $this->assertFalse(Schema::hasTable('ledak_misfires'));
        $this->assertFalse(Schema::hasTable('geo_kejadians'));
        $this->assertFalse(Schema::hasTable('geo_inspeksis'));
        $this->assertFalse(Schema::hasTable('angkut_kesiapans'));
        $this->assertFalse(Schema::hasTable('angkut_lelahs'));
        $this->assertFalse(Schema::hasTable('angkut_jalans'));
        $this->assertFalse(Schema::hasTable('angkut_jalan_inspeksis'));
        $this->assertFalse(Schema::hasTable('angkut_jalan_statuses'));
        $this->assertFalse(Schema::hasTable('angkut_surveis'));
        $this->assertFalse(Schema::hasTable('angkut_survei_ukurs'));
        $this->assertFalse(Schema::hasTable('angkut_pelanggarans'));
        $this->assertFalse(Schema::hasTable('angkut_papans'));
        $this->assertFalse(Schema::hasTable('pjp_kontraks'));
        $this->assertFalse(Schema::hasTable('pjp_kontrak_syarats'));
        $this->assertFalse(Schema::hasTable('pjp_kontrak_inspeksis'));
        $this->assertFalse(Schema::hasTable('pjp_kontrak_kinerjas'));
        $this->assertFalse(Schema::hasTable('pjp_kontrak_evaluasis'));
        $this->assertFalse(Schema::hasTable('apd_kebutuhans'));
        $this->assertFalse(Schema::hasTable('apd_distribusis'));
        $this->assertFalse(Schema::hasTable('apd_observasis'));
        $this->assertFalse(Schema::hasTable('apd_pemusnahans'));
        $this->assertFalse(Schema::hasColumn('gudang_barang', 'jenis_apd'));
        $this->assertFalse(Schema::hasTable('limbah_jenis'));
        $this->assertFalse(Schema::hasTable('limbah_masuks'));
        $this->assertFalse(Schema::hasTable('limbah_alokasis'));
        $this->assertFalse(Schema::hasTable('limbah_laporans'));
        $this->assertFalse(Schema::hasTable('lingkungan_dokumens'));
        $this->assertFalse(Schema::hasTable('lingkungan_jadwals'));
        $this->assertFalse(Schema::hasTable('lingkungan_laporans'));
        $this->assertFalse(Schema::hasColumn('lingkungan_pantaus', 'titik_id'));
        $this->assertFalse(Schema::hasTable('air_penaatans'));
        $this->assertFalse(Schema::hasTable('air_pelampauans'));
        $this->assertFalse(Schema::hasTable('air_laporans'));
        $this->assertFalse(Schema::hasTable('air_papans'));
        $this->assertFalse(Schema::hasColumn('angkut_alats', 'diameter_roda_m'));
        $this->assertFalse(Schema::hasColumn('ledak_rencanas', 'ledak_juru_id'));
        $this->assertFalse(Schema::hasColumn('izin_kerjas', 'token'));
        $this->assertFalse(Schema::hasColumn('izin_kerjas', 'perlu_isolasi'));
        $this->assertFalse(Schema::hasTable('komite_rapat'));
        $this->assertFalse(Schema::hasTable('p5m'));
        $this->assertFalse(Schema::hasTable('backup_jalan'));

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('studio_saran'));
        $this->assertTrue(Schema::hasTable('ai_kredit_pakai'));
        $this->assertTrue(Schema::hasTable('darurat_temuan'));
        $this->assertTrue(Schema::hasTable('darurat_kontak'));
        $this->assertTrue(Schema::hasTable('darurat_pelatihan_peserta'));
        $this->assertTrue(Schema::hasTable('darurat_dispatch'));
        $this->assertTrue(Schema::hasTable('izin_penerbits'));
        $this->assertTrue(Schema::hasTable('izin_jedas'));
        $this->assertTrue(Schema::hasTable('izin_papans'));
        $this->assertTrue(Schema::hasTable('ledak_opnames'));
        $this->assertTrue(Schema::hasTable('ledak_pos_jagas'));
        $this->assertTrue(Schema::hasTable('geo_tarps'));
        $this->assertTrue(Schema::hasTable('geo_papans'));
        $this->assertTrue(Schema::hasTable('angkut_kesiapans'));
        $this->assertTrue(Schema::hasTable('angkut_lelahs'));
        $this->assertTrue(Schema::hasTable('angkut_jalans'));
        $this->assertTrue(Schema::hasTable('angkut_jalan_inspeksis'));
        $this->assertTrue(Schema::hasTable('angkut_jalan_statuses'));
        $this->assertTrue(Schema::hasTable('angkut_surveis'));
        $this->assertTrue(Schema::hasTable('angkut_survei_ukurs'));
        $this->assertTrue(Schema::hasTable('angkut_pelanggarans'));
        $this->assertTrue(Schema::hasTable('angkut_papans'));
        $this->assertTrue(Schema::hasTable('pjp_kontraks'));
        $this->assertTrue(Schema::hasTable('pjp_kontrak_syarats'));
        $this->assertTrue(Schema::hasTable('pjp_kontrak_inspeksis'));
        $this->assertTrue(Schema::hasTable('pjp_kontrak_kinerjas'));
        $this->assertTrue(Schema::hasTable('pjp_kontrak_evaluasis'));
        $this->assertTrue(Schema::hasColumn('pjp_kontraks', 'mulai_kerja_pada'));
        $this->assertTrue(Schema::hasTable('apd_kebutuhans'));
        $this->assertTrue(Schema::hasTable('apd_distribusis'));
        $this->assertTrue(Schema::hasTable('apd_observasis'));
        $this->assertTrue(Schema::hasTable('apd_pemusnahans'));
        $this->assertTrue(Schema::hasTable('limbah_tps'));
        $this->assertTrue(Schema::hasTable('limbah_inspeksis'));
        $this->assertTrue(Schema::hasTable('lingkungan_titiks'));
        $this->assertTrue(Schema::hasTable('lingkungan_realisasis'));
        $this->assertTrue(Schema::hasColumn('lingkungan_pantaus', 'titik_id'));
        $this->assertTrue(Schema::hasTable('air_penaatans'));
        $this->assertTrue(Schema::hasTable('air_penaatan_bakus'));
        $this->assertTrue(Schema::hasTable('air_laporans'));
        $this->assertTrue(Schema::hasTable('air_papans'));
        $this->assertTrue(Schema::hasColumn('gudang_barang', 'jenis_apd'));
        $this->assertTrue(Schema::hasColumn('angkut_alats', 'diameter_roda_m'));
        $this->assertTrue(Schema::hasColumn('ledak_rencanas', 'ledak_juru_id'));
        $this->assertTrue(Schema::hasColumn('izin_kerjas', 'token'));
        $this->assertTrue(Schema::hasColumn('izin_kerjas', 'rencana_penyelamatan'));
        $this->assertTrue(Schema::hasTable('darurat_aktivasi_log'));
        $this->assertTrue(Schema::hasColumn('darurat_sarana', 'kalibrasi_sampai'));
        $this->assertTrue(Schema::hasTable('p5m_masukan'));
        $this->assertTrue(Schema::hasTable('komite_keputusan'));
        $this->assertTrue(Schema::hasTable('backup_salinan'));
        $this->assertTrue(Schema::hasColumn('mnr_alur', 'ditugaskan_user_id'));
        $this->assertTrue(Schema::hasColumn('mnr_pekerja', 'dibuat_oleh'));
        $this->assertFalse(Schema::hasTable('smkp_ofi'));
        $this->assertTrue(Schema::hasTable('env_audit_rtps'));
        $this->assertTrue(Schema::hasColumn('mnr_pekerja', 'sebab_nonaktif'));
        $this->assertTrue(Schema::hasTable('energi_faktor'));
        $this->assertTrue(Schema::hasTable('energi_laporan'));
        $this->assertTrue(Schema::hasColumn('energy_fuel_logs', 'persen_fame'));
        $this->assertTrue(Schema::hasColumn('users', 'energi_role'));
        $this->assertTrue(Schema::hasTable('perancah_tag'));
        $this->assertTrue(Schema::hasTable('lca_inventori'));
        $this->assertTrue(Schema::hasTable('angkat_rencana'));
        $this->assertTrue(Schema::hasTable('angkat_riksa'));
        $this->assertTrue(Schema::hasTable('rdas_pantau'));
        $this->assertTrue(Schema::hasTable('meranti_peta'));
        $this->assertTrue(Schema::hasColumn('users', 'meranti_role'));
        $this->assertTrue(Schema::hasColumn('procedures', 'bersama'));
        $this->assertTrue(Schema::hasColumn('beli_produk', 'harga_cpu'));
        $this->assertTrue(Schema::hasColumn('beli_item', 'ram'));
        $this->assertTrue(Schema::hasColumn('beli_produk', 'modul_per_blok'));
        $this->assertTrue(Schema::hasTable('smkp_rata_nasional'));
        $this->assertTrue(Schema::hasTable('kunjungan_harian'));
        $this->assertTrue(Schema::hasTable('anggota_langganan'));
        $this->assertTrue(Schema::hasColumn('companies', 'pemilik_user_id'));
        $this->assertTrue(Schema::hasColumn('beli_pesanan', 'jenis_tagihan'));
        $this->assertTrue(Schema::hasTable('beli_webhook'));
        $this->assertTrue(Schema::hasTable('iklan_prospek'));
        $this->assertTrue(Schema::hasTable('iklan_klik_harian'));
        $this->assertTrue(Schema::hasTable('anggota_surel'));
        $this->assertTrue(Schema::hasTable('anggota_kupon_pakai'));
        $this->assertTrue(Schema::hasTable('anggota_undangan'));
        $this->assertTrue(Schema::hasColumn('anggota_undangan', 'peran'));
        $this->assertTrue(Schema::hasColumn('anggota_undangan', 'tujuan_company_id'));
        $this->assertTrue(Schema::hasColumn('anggota_kupon', 'company_id'));
        $this->assertTrue(Schema::hasColumn('anggota_kupon', 'asal'));
        $this->assertTrue(Schema::hasTable('iklan_adsense_harian'));
        $this->assertTrue(Schema::hasTable('propertia_kavling'));
        $this->assertTrue(Schema::hasColumn('users', 'propertia_role'));
        $this->assertTrue(Schema::hasTable('crocolie_pesanan'));
        $this->assertTrue(Schema::hasColumn('users', 'crocolie_role'));
        $this->assertTrue(Schema::hasTable('stat_manpower'));
        $this->assertTrue(Schema::hasTable('stat_spell'));
        $this->assertTrue(Schema::hasColumn('users', 'statistik_role'));
        $this->assertTrue(Schema::hasTable('mohis_pemeriksaan'));
        $this->assertTrue(Schema::hasTable('mohis_jejak'));
        $this->assertTrue(Schema::hasColumn('users', 'mohis_role'));
        $this->assertTrue(Schema::hasColumn('stat_pak', 'asal_ref'));
        $this->assertTrue(Schema::hasTable('propertia_peta'));
        $this->assertTrue(Schema::hasColumn('propertia_foto', 'publikasi'));
        $this->assertTrue(Schema::hasTable('crocolie_iklan'));
        $this->assertTrue(Schema::hasTable('beli_penawaran'));
        $this->assertTrue(Schema::hasTable('beli_penawaran_item'));
        $this->assertTrue(Schema::hasColumn('beli_penawaran_item', 'harga_disesuaikan'));
        $this->assertTrue(Schema::hasTable('demo_tautan'));
        $this->assertTrue(Schema::hasTable('demo_akun'));
        $this->assertTrue(Schema::hasColumn('users', 'demo_berakhir_at'));
        $this->assertTrue(Schema::hasColumn('companies', 'sandbox_demo'));
    }
}
