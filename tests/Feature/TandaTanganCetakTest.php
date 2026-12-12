<?php

namespace Tests\Feature;

use App\Support\KopSurat;
use App\Support\PengaturanPenawaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\MenjalankanTs;
use Tests\TestCase;

/**
 * Tanda tangan dan stempel EQOHSEE di surat penawaran dan faktur.
 *
 * Kegagalan di sini tidak pernah mengeluarkan galat. Goresan yang tidak
 * tercetak, stempel yang miring dari garisnya, atau tanda tangan Eqohsee di
 * atas nama orang lain tampak benar dari server dan hanya terlihat di atas
 * kertas, setelah suratnya sampai ke pembeli.
 *
 * Isi payload (nama, jabatan, sakelar) diuji di PenawaranTest dan
 * Anggota/PengaturanMonetisasiTest. Yang diuji di sini: migrasi bawaan,
 * rumus susunannya (dijalankan dengan node sungguhan), dan berkas yang
 * menopang CSS komponennya.
 */
class TandaTanganCetakTest extends TestCase
{
    use RefreshDatabase, MenjalankanTs;

    /* ═══════════════════ berkas dan pemasangan ═══════════════════ */

    #[Test]
    public function ukuran_gambar_tanda_tangan_yang_ditulis_di_komponen_sama_dengan_berkasnya(): void
    {
        /* Berkas asli hanya ada di server (storage/app/private, di luar git). Di mesin
           tanpa berkas itu, uji ini dilewati; uji rute memakai gambar sementara. */
        $png = KopSurat::berkasTandaTangan();
        if (! is_file($png)) {
            $this->markTestSkipped('Berkas tanda tangan tidak ada di mesin ini: '.$png);
        }

        [$lebar, $tinggi] = getimagesize($png);
        $vue = (string) file_get_contents(resource_path('js/Components/Cetak/TandaTangan.vue'));

        $this->assertStringContainsString('width="'.$lebar.'" height="'.$tinggi.'"', $vue,
            'Atribut ukuran gambar harus sama dengan berkasnya.');

        /* CSS komponen menghitung letak goresan dari bentuk gambar (lebar 0,4628 tinggi) dan
           letak ujung bawahnya (0,409 lebar). Gambar pengganti yang bentuknya lain menggeser
           stempel dari goresannya; angka CSS harus dihitung ulang bersama berkasnya. */
        $this->assertEqualsWithDelta(0.4628, $lebar / $tinggi, 0.002,
            'Bentuk gambar berubah: hitung ulang letak di CSS TandaTangan.vue.');

        $this->assertSame(6, ord((string) file_get_contents($png, false, null, 25, 1)),
            'Tanda tangan harus PNG RGBA bertransparansi, bukan berlatar putih yang menutupi stempel.');
    }

    #[Test]
    public function tanda_tangan_tidak_lagi_dapat_diunduh_dari_public(): void
    {
        $this->assertFileDoesNotExist(public_path('brand/ttd-eqohsee.png'));
        $this->assertStringStartsWith(storage_path('app/private'), storage_path('app/private/brand/ttd-eqohsee.png'));

        $vue = (string) file_get_contents(resource_path('js/Components/Cetak/TandaTangan.vue'));
        $this->assertStringNotContainsString('/brand/ttd-eqohsee.png', $vue,
            'Komponen harus memakai alamat dari server (rute bertoken atau admin), bukan alamat tetap.');
        $this->assertStringContainsString(':src="gambar"', $vue);
    }

    #[Test]
    public function stempel_memakai_berkas_logo_resmi_bukan_salinannya(): void
    {
        $vue = (string) file_get_contents(resource_path('js/Components/Cetak/TandaTangan.vue'));

        $this->assertFileExists(public_path('brand/eqohsee-icon.svg'));
        $this->assertStringContainsString('href="/brand/eqohsee-icon.svg"', $vue,
            'Logo di tengah stempel diambil dari berkas logo yang sama dengan kop, supaya logo baru tidak diganti di dua tempat.');
        $this->assertStringNotContainsString('linearGradient', $vue, 'Salinan jalur logo di komponen akan tertinggal saat logo diganti.');
    }

    #[Test]
    public function surat_penawaran_dan_faktur_memasang_komponen_tanda_tangan(): void
    {
        foreach (['Penawaran', 'Faktur'] as $halaman) {
            $vue = (string) file_get_contents(resource_path("js/Pages/Print/{$halaman}.vue"));

            $this->assertStringContainsString("import TandaTangan from '../../Components/Cetak/TandaTangan.vue'", $vue,
                "Print/{$halaman}.vue harus memakai komponen tanda tangan, bukan menggambar sendiri.");
            $this->assertStringContainsString('<TandaTangan', $vue);
        }
    }

    /* ═══════════════════ migrasi bawaan ═══════════════════ */

    #[Test]
    public function migrasi_memindahkan_bawaan_lama_ke_eqohsee_dan_developer(): void
    {
        $this->tulis('penawaran.penandatangan_nama', '');
        $this->tulis('penawaran.penandatangan_jabatan', 'Penjualan');

        $this->migrasi()->up();

        $s = PengaturanPenawaran::semua();
        $this->assertSame('Eqohsee', $s['penandatangan_nama']);
        $this->assertSame('Developer', $s['penandatangan_jabatan']);
        $this->assertSame('1', $s['ttd_otomatis']);
    }

    #[Test]
    public function migrasi_mematikan_tanda_tangan_otomatis_bila_penandatangannya_orang_lain(): void
    {
        $this->tulis('penawaran.penandatangan_nama', 'Dewi Lestari');
        $this->tulis('penawaran.penandatangan_jabatan', 'Penjualan');

        $this->migrasi()->up();

        $s = PengaturanPenawaran::semua();
        $this->assertSame('Dewi Lestari', $s['penandatangan_nama'], 'Nama yang diisi pemilik tidak diganti.');
        $this->assertSame('Penjualan', $s['penandatangan_jabatan'], 'Jabatan orang itu tidak ikut diganti.');
        $this->assertSame('0', $s['ttd_otomatis'], 'Goresan Eqohsee tidak boleh tercetak di atas nama orang lain.');
    }

    #[Test]
    public function migrasi_tidak_menulis_apa_pun_bila_pemilik_belum_pernah_menyimpan(): void
    {
        $this->migrasi()->up();

        $this->assertSame(0, DB::table('app_settings')->where('key', 'like', 'penawaran.%')->count());
        $this->assertSame('Eqohsee', PengaturanPenawaran::semua()['penandatangan_nama']);
        $this->assertSame('1', PengaturanPenawaran::semua()['ttd_otomatis']);
    }

    #[Test]
    public function migrasi_menganggap_eqohsee_berhuruf_lain_sebagai_bawaan_dan_aman_diulang(): void
    {
        $this->tulis('penawaran.penandatangan_nama', ' eqohsee ');
        $this->tulis('penawaran.penandatangan_jabatan', 'Penjualan');

        $migrasi = $this->migrasi();
        $migrasi->up();
        $migrasi->up();

        $s = PengaturanPenawaran::semua();
        $this->assertSame(' eqohsee ', $s['penandatangan_nama'], 'Nama yang sudah Eqohsee tidak ditulis ulang.');
        $this->assertSame('Developer', $s['penandatangan_jabatan']);
        $this->assertSame('1', $s['ttd_otomatis']);
    }

    /* ═══════════════════ susunan, dijalankan dengan node ═══════════════════ */

    #[Test]
    public function garis_tanda_tangan_dua_kolom_selalu_sejajar(): void
    {
        $h = $this->jalankanTs(<<<'TS'
            import { BARIS_TTD, RUANG_BASAH, RUANG_OTOMATIS, mengulangOrganisasi, ruangPenandatangan, susunanPenutup } from './tandaTangan.ts';

            const hasil = [];
            for (const otomatis of [true, false]) {
              for (const nama of ['Eqohsee', 'EQOHSEE ', 'Dewi Lestari', null, '']) {
                const s = susunanPenutup({ nama, jabatan: 'Developer', otomatis }, 'EQOHSEE');
                hasil.push({
                  otomatis, nama,
                  kiri: BARIS_TTD + (s.barisPenjual ? BARIS_TTD : 0) + s.ruangKiri,
                  kanan: BARIS_TTD + BARIS_TTD + s.ruangKanan,
                  barisPenjual: s.barisPenjual, ruangKiri: s.ruangKiri,
                });
              }
            }

            console.log(JSON.stringify({
              hasil,
              basah: ruangPenandatangan(false, true), basahTanpaBaris: ruangPenandatangan(false, false),
              oto: ruangPenandatangan(true, true), otoTanpaBaris: ruangPenandatangan(true, false),
              konstanta: { baris: BARIS_TTD, basah: RUANG_BASAH, otomatis: RUANG_OTOMATIS },
              sama: mengulangOrganisasi(' eqohsee ', 'EQOHSEE'), beda: mengulangOrganisasi('Dewi Lestari', 'EQOHSEE'),
              kosong: mengulangOrganisasi(null, 'EQOHSEE'), spasi: mengulangOrganisasi('   ', 'EQOHSEE'),
            }));
            TS, ['tandaTangan']);

        foreach ($h['hasil'] as $k) {
            $this->assertEqualsWithDelta($k['kiri'], $k['kanan'], 1e-9,
                'Garis tanda tangan kolom penjual dan pembeli harus setinggi: '.json_encode($k));
        }

        // Nama sama dengan penjual hanya dilewati pada mode otomatis, dan tingginya pindah ke ruang stempel.
        $oto = collect($h['hasil'])->where('otomatis', true);
        foreach ($oto->whereIn('nama', ['Eqohsee', 'EQOHSEE ']) as $k) {
            $this->assertFalse($k['barisPenjual']);
            $this->assertEqualsWithDelta($h['konstanta']['otomatis'] + $h['konstanta']['baris'], $k['ruangKiri'], 1e-9);
        }
        foreach ($oto->whereIn('nama', ['Dewi Lestari', '']) as $k) {
            $this->assertTrue($k['barisPenjual']);
            $this->assertEqualsWithDelta($h['konstanta']['otomatis'], $k['ruangKiri'], 1e-9);
        }
        foreach (collect($h['hasil'])->where('otomatis', false) as $k) {
            $this->assertTrue($k['barisPenjual'], 'Tanpa stempel, surat tetap seperti semula: baris penjual dicetak.');
            $this->assertEqualsWithDelta($h['konstanta']['basah'], $k['ruangKiri'], 1e-9);
        }

        $this->assertTrue($h['sama']);
        $this->assertFalse($h['beda']);
        $this->assertFalse($h['kosong']);
        $this->assertFalse($h['spasi'], 'Nama kosong tidak "mengulang" nama penjual.');
        $this->assertGreaterThan($h['konstanta']['basah'], $h['konstanta']['otomatis'],
            'Ruang stempel harus lebih lapang dari ruang tanda tangan basah.');
    }

    /* ─────────── bantu ─────────── */

    private function migrasi(): object
    {
        return require database_path('migrations/2026_12_10_200001_penandatangan_otomatis.php');
    }

    private function tulis(string $kunci, string $isi): void
    {
        DB::table('app_settings')->updateOrInsert(['key' => $kunci], ['value' => $isi, 'created_at' => now(), 'updated_at' => now()]);
    }
}
