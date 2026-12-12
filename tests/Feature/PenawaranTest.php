<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Pembelian\{Penawaran, PenawaranItem, Produk};
use App\Models\User;
use App\Support\{Pembelian, PenawaranHarga, PengaturanPenawaran, Terbilang};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Surat penawaran harga.
 *
 * ── YANG DIJAGA DI SINI ──
 *
 * Surat penawaran memuat angka yang dibaca calon pembeli dan, bila
 * disetujui, ditagihkan. Kegagalan yang paling mahal tidak menimbulkan
 * galat apa pun:
 *
 * Total yang datang dari layar. Layar menghitung pratinjau sendiri, tetapi
 * yang tersimpan dan tercetak harus lahir dari baris-barisnya di peladen.
 *
 * Nomor kembar atau berlubang pada surat yang sudah beredar. Dua surat
 * bernomor sama membuat "penawaran nomor 014" menunjuk dua harga.
 *
 * Surat yang sudah dikirim berubah isinya. Calon pembeli memegang kertas
 * bertotal tertentu; yang tersimpan tidak boleh berbeda diam-diam.
 *
 * Halaman penjual yang terbuka bagi non-admin. Penawaran memuat diskon dan
 * nama calon pembeli.
 */
class PenawaranTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private Produk $web;
    private Produk $apl;
    private Produk $apl2;
    private Produk $srv;
    private Produk $mel;

    protected function setUp(): void
    {
        parent::setUp();

        /* 10 Des 2026 pukul 09.00 UTC = 17.00 WITA. Dibekukan supaya nomor,
           tanggal berlaku, dan kedaluwarsa tidak bergantung pada hari uji
           dijalankan. */
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->c = Company::create(['name' => 'PT Uji Penawaran', 'code' => 'UPW']);

        $this->web = Produk::create([
            'kode' => 'WEB', 'nama' => 'Paket Website EQOHSEE', 'jenis' => Produk::WEBSITE,
            'harga' => 8_000_000, 'harga_tambahan' => 3_000_000, 'masa_bulan' => 0, 'aktif' => true, 'urutan' => 1,
            'keterangan' => 'Seluruh aplikasi di dalamnya.',
        ]);
        $this->apl = Produk::create([
            'kode' => 'APP1', 'nama' => 'Aplikasi Satu', 'jenis' => Produk::APLIKASI,
            'harga' => 1_500_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 2,
            'keterangan' => 'Modul satu.',
        ]);
        $this->apl2 = Produk::create([
            'kode' => 'APP2', 'nama' => 'Aplikasi Dua', 'jenis' => Produk::APLIKASI,
            'harga' => 2_000_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 3,
        ]);
        $this->srv = Produk::create([
            'kode' => 'SRV', 'nama' => 'Server dan Hosting', 'jenis' => Produk::LAYANAN,
            'harga' => 3_000_000, 'harga_cpu' => 500_000, 'harga_ram' => 500_000,
            'masa_bulan' => 12, 'aktif' => true, 'urutan' => 4,
        ]);
        $this->mel = Produk::create([
            'kode' => 'MEL', 'nama' => 'Pemeliharaan Tahunan', 'jenis' => Produk::PEMELIHARAAN,
            'harga' => 2_000_000, 'modul_per_blok' => 3, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Gambar tanda tangan uji di folder sementara; berkas asli di storage tidak disentuh. */
    private function berkasTtdUji(): string
    {
        $berkas = sys_get_temp_dir().'/ttd-uji-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($berkas, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        config(['pembelian.berkas_ttd' => $berkas]);

        return $berkas;
    }

    private function admin(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true, 'email_verified_at' => now()]);
    }

    private function biasa(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'is_admin' => false, 'email_verified_at' => now()]);
    }

    /** Kiriman formulir yang sah; $ubah menimpa kuncinya. */
    private function isian(array $ubah = []): array
    {
        return $ubah + [
            'penerima_nama' => 'Budi Santoso', 'penerima_jabatan' => 'Kepala Teknik Tambang',
            'perusahaan' => 'PT Tambang Uji', 'alamat' => 'Jl. Contoh No. 1, Samarinda',
            'email' => 'budi@tambang-uji.example', 'telepon' => '08123456789',
            'perihal' => 'Penawaran Harga Platform EQOHSEE',
            'tanggal' => '2026-12-10', 'berlaku_sampai' => '2027-01-09',
            'diskon_jenis' => 'persen', 'diskon_persen' => 0, 'diskon_nominal' => 0,
            'ppn_persen' => 0, 'sertakan_pemeliharaan' => false,
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1]],
        ];
    }

    private function buat(array $ubah = []): Penawaran
    {
        $this->actingAs($this->admin())
            ->post(route('pembelian.penawaran.simpan'), $this->isian($ubah))
            ->assertSessionHasNoErrors();

        return Penawaran::query()->orderByDesc('id')->firstOrFail();
    }

    /* ═══════════════════ penomoran ═══════════════════ */

    #[Test]
    public function nomor_dibentuk_dari_urut_bulan_romawi_dan_tahun(): void
    {
        $this->assertSame('014/EQO/PNW/XII/2026', Penawaran::bentukNomor(14, Carbon::parse('2026-12-03'), 'EQO/PNW'));
        $this->assertSame('001/EQO/PNW/I/2027', Penawaran::bentukNomor(1, Carbon::parse('2027-01-15'), 'EQO/PNW'));
        $this->assertSame('120/AB/IX/2026', Penawaran::bentukNomor(120, Carbon::parse('2026-09-01'), '/AB/'),
            'Garis miring di tepi awalan dibuang, bukan menjadi dua garis miring.');
        $this->assertSame('007/EQO/PNW/VI/2026', Penawaran::bentukNomor(7, Carbon::parse('2026-06-30'), ''),
            'Awalan kosong kembali ke bawaan, bukan menghasilkan nomor tanpa awalan.');
    }

    #[Test]
    public function nomor_berurut_per_tahun_dan_tidak_kembar(): void
    {
        $a = $this->buat();
        $b = $this->buat();
        $c = $this->buat(['tanggal' => '2027-01-05', 'berlaku_sampai' => '2027-02-04']);

        $this->assertSame('001/EQO/PNW/XII/2026', $a->nomor);
        $this->assertSame('002/EQO/PNW/XII/2026', $b->nomor);
        $this->assertSame('001/EQO/PNW/I/2027', $c->nomor, 'Urutan mulai dari satu lagi pada tahun yang baru.');

        $this->assertSame(3, Penawaran::query()->distinct()->count('nomor'));
    }

    #[Test]
    public function awalan_nomor_mengikuti_pengaturan(): void
    {
        PengaturanPenawaran::simpan(['awalan_nomor' => 'EQ/SAL']);

        $this->assertSame('001/EQ/SAL/XII/2026', $this->buat()->nomor);
    }

    #[Test]
    public function nomor_tidak_dipakai_ulang_oleh_surat_yang_gagal_disimpan(): void
    {
        $this->actingAs($this->admin())
            ->post(route('pembelian.penawaran.simpan'), $this->isian([
                'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1]] + [1 => ['produk_id' => 999999, 'jumlah' => 1]],
            ]));

        Produk::query()->update(['aktif' => false]);

        $this->actingAs($this->admin())
            ->post(route('pembelian.penawaran.simpan'), $this->isian())
            ->assertSessionHasErrors('butir');

        $this->assertSame(1, Penawaran::count(), 'Surat tanpa baris sah tidak meninggalkan baris.');

        // Nomor yang sempat diambil surat gagal tadi kembali dipakai surat berikutnya.
        Produk::query()->update(['aktif' => true]);
        $this->assertSame('002/EQO/PNW/XII/2026', $this->buat()->nomor);
    }

    /* ═══════════════════ hitungan ═══════════════════ */

    #[Test]
    public function harga_baris_katalog_dibaca_dari_peladen(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->apl->id, 'jumlah' => 2]]]);

        $this->assertSame(3_000_000, (int) $p->subtotal);
        $this->assertSame(3_000_000, (int) $p->total);

        $baris = $p->items->first();
        $this->assertSame('Aplikasi Satu', $baris->nama);
        $this->assertSame('Modul satu.', $baris->keterangan);
        $this->assertSame(1_500_000, (int) $baris->harga);
        $this->assertFalse($baris->harga_disesuaikan);
    }

    #[Test]
    public function angka_hasil_hitung_dan_status_dari_kiriman_diabaikan(): void
    {
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'total' => 1, 'subtotal' => 1, 'diskon' => 999_999_999, 'dpp' => 1, 'ppn' => 1,
            'status' => 'disetujui', 'nomor' => 'PALSU/1', 'tahun' => 1999, 'urut' => 77, 'dibuat_oleh' => 12345,
        ]))->assertSessionHasNoErrors();

        $p = Penawaran::firstOrFail();

        $this->assertSame(1_500_000, (int) $p->total);
        $this->assertSame(Penawaran::DRAF, $p->status);
        $this->assertSame('001/EQO/PNW/XII/2026', $p->nomor);
        $this->assertSame(2026, (int) $p->tahun);
        $this->assertNotSame(12345, $p->dibuat_oleh);
    }

    #[Test]
    public function model_tidak_dapat_diisi_massal_pada_nomor_status_dan_angka(): void
    {
        $p = new Penawaran(['status' => 'disetujui', 'nomor' => 'X', 'total' => 999, 'subtotal' => 999,
            'diskon' => 999, 'dpp' => 999, 'ppn' => 999, 'tahun' => 1, 'urut' => 1, 'dibuat_oleh' => 1,
            'perusahaan' => 'PT Boleh']);

        $this->assertSame(['perusahaan' => 'PT Boleh'], $p->getAttributes());
    }

    #[Test]
    public function diskon_persen_dihitung_dari_subtotal(): void
    {
        $p = $this->buat([
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 2], ['produk_id' => $this->apl2->id, 'jumlah' => 1]],
            'diskon_jenis' => 'persen', 'diskon_persen' => 10, 'diskon_label' => 'Diskon pelanggan baru',
        ]);

        $this->assertSame(5_000_000, (int) $p->subtotal);
        $this->assertSame(500_000, (int) $p->diskon);
        $this->assertSame(4_500_000, (int) $p->dpp);
        $this->assertSame(4_500_000, (int) $p->total);
        $this->assertSame('Diskon pelanggan baru', $p->diskon_label);
        $this->assertSame(1000, (int) $p->diskon_bp, 'Persen disimpan sebagai basis poin, bukan pecahan.');
    }

    #[Test]
    public function persen_pecahan_dan_ppn_dibulatkan_ke_rupiah_terdekat(): void
    {
        $p = $this->buat([
            'butir' => [['nama' => 'Jasa khusus', 'harga' => 1_234_567, 'jumlah' => 1, 'masa_bulan' => 0]],
            'diskon_persen' => 10, 'ppn_persen' => 11,
        ]);

        $this->assertSame(1_234_567, (int) $p->subtotal);
        $this->assertSame(123_457, (int) $p->diskon, '123.456,7 dibulatkan ke atas.');
        $this->assertSame(1_111_110, (int) $p->dpp);
        $this->assertSame(122_222, (int) $p->ppn, '122.222,1 dibulatkan ke bawah.');
        $this->assertSame(1_233_332, (int) $p->total);
    }

    #[Test]
    public function diskon_nominal_tidak_pernah_melampaui_subtotal(): void
    {
        $p = $this->buat([
            'butir' => [['nama' => 'Jasa khusus', 'harga' => 500_000, 'jumlah' => 1]],
            'diskon_jenis' => 'nominal', 'diskon_nominal' => 900_000, 'ppn_persen' => 11,
        ]);

        $this->assertSame(500_000, (int) $p->diskon);
        $this->assertSame(0, (int) $p->dpp);
        $this->assertSame(0, (int) $p->total, 'Total tidak negatif: surat tidak menawarkan uang kepada pembacanya.');
    }

    #[Test]
    public function diskon_nominal_dan_persen_tidak_saling_bocor(): void
    {
        $p = $this->buat([
            'diskon_jenis' => 'nominal', 'diskon_nominal' => 250_000, 'diskon_persen' => 50,
        ]);

        $this->assertSame(250_000, (int) $p->diskon, 'Jenis nominal memakai nominal; persen yang tertinggal di formulir diabaikan.');
    }

    #[Test]
    public function website_kedua_dan_seterusnya_memakai_harga_tambahan(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->web->id, 'jumlah' => 3]]]);

        $this->assertSame(8_000_000 + 2 * 3_000_000, (int) $p->subtotal);
    }

    #[Test]
    public function server_dihitung_dari_spesifikasi_yang_dipilih(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->srv->id, 'jumlah' => 2, 'cpu' => 4, 'ram' => 8]]]);

        $baris = $p->items->first();

        $this->assertSame(3_000_000 + 3 * 500_000 + 7 * 500_000, (int) $baris->harga);
        $this->assertSame(2 * 8_000_000, (int) $p->subtotal);
        $this->assertSame('Server dan Hosting (4 vCPU · RAM 8 GB)', $baris->nama);
        $this->assertSame('4 vCPU, RAM 8 GB', $baris->spesifikasi());
    }

    #[Test]
    public function spesifikasi_server_di_luar_batas_ditolak(): void
    {
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'butir' => [['produk_id' => $this->srv->id, 'jumlah' => 1, 'cpu' => 99, 'ram' => 1]],
        ]))->assertSessionHasErrors('butir.0.cpu');

        $this->assertSame(0, Penawaran::count());
    }

    #[Test]
    public function pemeliharaan_ditambahkan_peladen_per_kelipatan_modul(): void
    {
        $p = $this->buat([
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 4]],
            'sertakan_pemeliharaan' => true,
        ]);

        $oto = $p->items->firstWhere('otomatis', true);

        $this->assertNotNull($oto);
        $this->assertSame('Pemeliharaan Tahunan (4 modul)', $oto->nama);
        $this->assertSame(2, (int) $oto->jumlah, '4 modul = 2 kelipatan tiga.');
        $this->assertSame(4_000_000, (int) $oto->subtotal);
        $this->assertSame(4 * 1_500_000 + 4_000_000, (int) $p->total);
    }

    #[Test]
    public function pemeliharaan_paket_website_menghitung_seluruh_modulnya(): void
    {
        $p = $this->buat([
            'butir' => [['produk_id' => $this->web->id, 'jumlah' => 1]],
            'sertakan_pemeliharaan' => true,
        ]);

        $modul = Pembelian::modulPaket();
        $oto   = $p->items->firstWhere('otomatis', true);

        $this->assertNotNull($oto);
        $this->assertSame((int) ceil($modul / 3), (int) $oto->jumlah);
        $this->assertSame($modul, $p->jumlahModul());
    }

    #[Test]
    public function pemeliharaan_dapat_dimatikan_untuk_satu_surat(): void
    {
        $p = $this->buat([
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 4]],
            'sertakan_pemeliharaan' => false,
        ]);

        $this->assertSame(0, $p->items->where('otomatis', true)->count());
        $this->assertSame(6_000_000, (int) $p->total);
    }

    #[Test]
    public function pemeliharaan_tidak_dapat_dipilih_sebagai_baris_katalog(): void
    {
        $this->assertNull(PenawaranHarga::baris(['produk_id' => $this->mel->id, 'jumlah' => 50]));
    }

    #[Test]
    public function harga_ditimpa_hanya_bila_penjual_sengaja_mengisinya(): void
    {
        $p = $this->buat(['butir' => [
            ['produk_id' => $this->apl->id, 'jumlah' => 2, 'harga' => 1_000_000],
            ['produk_id' => $this->apl2->id, 'jumlah' => 1],
        ]]);

        [$a, $b] = $p->items->all();

        $this->assertTrue($a->harga_disesuaikan);
        $this->assertSame(2_000_000, (int) $a->subtotal);
        $this->assertFalse($b->harga_disesuaikan);
        $this->assertSame(2_000_000, (int) $b->subtotal, 'Baris tanpa penimpa memakai harga katalog.');
    }

    #[Test]
    public function baris_ketikan_wajib_bernama_dan_berharga(): void
    {
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'butir' => [['nama' => 'Jasa pelatihan', 'jumlah' => 1]],
        ]))->assertSessionHasErrors('butir.0.harga');

        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'butir' => [['harga' => 100_000, 'jumlah' => 1]],
        ]))->assertSessionHasErrors('butir.0.nama');

        $p = $this->buat(['butir' => [['nama' => 'Jasa pelatihan', 'harga' => 750_000, 'jumlah' => 2, 'masa_bulan' => 0]]]);

        $this->assertSame(1_500_000, (int) $p->total);
        $this->assertSame(PenawaranItem::KHUSUS, $p->items->first()->jenis);
        $this->assertSame('Sekali bayar', $p->items->first()->masa());
    }

    #[Test]
    public function produk_nonaktif_dilewati_dan_penjual_diberi_tahu(): void
    {
        $this->apl2->update(['aktif' => false]);

        $r = $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1], ['produk_id' => $this->apl2->id, 'jumlah' => 1]],
        ]));

        $p = Penawaran::firstOrFail();

        $r->assertRedirect(route('pembelian.penawaran.lihat', $p));
        $r->assertSessionHas('ok', fn ($pesan) => str_contains($pesan, '1 baris dilewati'));
        $this->assertSame(1, $p->items->count());
    }

    #[Test]
    public function termin_wajib_berjumlah_seratus_persen(): void
    {
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'termin' => [['label' => 'Uang muka', 'persen' => 30], ['label' => 'Pelunasan', 'persen' => 60]],
        ]))->assertSessionHasErrors('termin');

        $this->assertSame(0, Penawaran::count());

        $p = $this->buat(['butir' => [['nama' => 'Jasa', 'harga' => 1_000_001, 'jumlah' => 1]],
            'termin' => [['label' => 'Uang muka', 'persen' => 33.33], ['label' => 'Pelunasan', 'persen' => 66.67]]]);

        $rinci = $p->terminRinci();

        $this->assertSame(1_000_001, array_sum(array_column($rinci, 'nominal')),
            'Sisa pembulatan jatuh ke termin terakhir; jumlahnya tepat sama dengan total.');
        $this->assertSame(33.33, $rinci[0]['persen']);
    }

    #[Test]
    public function tanggal_berlaku_tidak_boleh_sebelum_tanggal_surat(): void
    {
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.simpan'), $this->isian([
            'tanggal' => '2026-12-10', 'berlaku_sampai' => '2026-12-09',
        ]))->assertSessionHasErrors('berlaku_sampai');
    }

    /* ═══════════════════ hak akses ═══════════════════ */

    #[Test]
    public function hanya_admin_yang_membuka_dan_menyimpan(): void
    {
        $p = $this->buat();
        $biasa = $this->biasa();

        foreach ([
            ['get',    route('pembelian.penawaran.daftar')],
            ['get',    route('pembelian.penawaran.baru')],
            ['get',    route('pembelian.penawaran.pengaturan')],
            ['get',    route('pembelian.penawaran.lihat', $p)],
            ['get',    route('pembelian.penawaran.ubah', $p)],
            ['get',    route('pembelian.penawaran.cetak', $p)],
            ['post',   route('pembelian.penawaran.simpan'), $this->isian()],
            ['put',    route('pembelian.penawaran.perbarui', $p), $this->isian()],
            ['put',    route('pembelian.penawaran.pengaturan.simpan'), ['perihal' => 'x']],
            ['post',   route('pembelian.penawaran.status', $p), ['status' => 'terkirim']],
            ['post',   route('pembelian.penawaran.gandakan', $p)],
            ['delete', route('pembelian.penawaran.hapus', $p)],
        ] as $pintu) {
            [$metode, $url] = $pintu;

            $this->actingAs($biasa)->{$metode}($url, $pintu[2] ?? [])->assertForbidden();
        }

        $this->assertSame(1, Penawaran::count(), 'Non-admin tidak membuat, menghapus, atau menggandakan apa pun.');
        $this->assertSame(Penawaran::DRAF, $p->fresh()->status);
    }

    #[Test]
    public function tamu_diarahkan_masuk(): void
    {
        $p = $this->buat();
        auth()->logout();

        $this->get(route('pembelian.penawaran.cetak', $p))->assertRedirect();
        $this->get(route('pembelian.penawaran.daftar'))->assertRedirect();
    }

    /* ═══════════════════ status ═══════════════════ */

    #[Test]
    public function status_berjalan_menurut_giliran(): void
    {
        $p = $this->buat();
        $admin = $this->admin();

        // Draf tidak melompat ke disetujui.
        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $p), ['status' => 'disetujui'])
            ->assertSessionHasErrors('status');
        $this->assertSame(Penawaran::DRAF, $p->fresh()->status);

        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $p), ['status' => 'terkirim'])
            ->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertSame(Penawaran::TERKIRIM, $p->status);
        $this->assertNotNull($p->dikirim_pada);

        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $p), ['status' => 'disetujui']);
        $this->assertSame(Penawaran::DISETUJUI, $p->fresh()->status);

        // Salah menekan disetujui dapat dibetulkan.
        $this->actingAs($admin)->post(route('pembelian.penawaran.status', $p), ['status' => 'terkirim']);
        $this->assertSame(Penawaran::TERKIRIM, $p->fresh()->status);
    }

    #[Test]
    public function status_di_luar_daftar_ditolak(): void
    {
        $p = $this->buat();

        $this->actingAs($this->admin())->post(route('pembelian.penawaran.status', $p), ['status' => 'lunas'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.status', $p), ['status' => 'kedaluwarsa'])
            ->assertSessionHasErrors('status');
    }

    #[Test]
    public function waktu_kirim_dihapus_saat_ditarik_ke_draf(): void
    {
        $p = $this->buat();
        $p->tandai(Penawaran::TERKIRIM);
        $this->assertNotNull($p->fresh()->dikirim_pada);

        $p->tandai(Penawaran::DRAF);
        $this->assertNull($p->fresh()->dikirim_pada);
    }

    #[Test]
    public function kedaluwarsa_diturunkan_dari_tanggal_menurut_zona_tampilan(): void
    {
        $p = $this->buat(['berlaku_sampai' => '2026-12-10']);

        // 10 Des 17.00 WITA: tanggal 10 masih berlaku.
        $this->assertSame(Penawaran::DRAF, $p->keadaan());

        // 10 Des 17.00 UTC = 11 Des 01.00 WITA: tanggal 10 sudah lewat di lokasi tambang.
        Carbon::setTestNow('2026-12-10 17:00:00');
        $this->assertSame(Penawaran::KEDALUWARSA, $p->fresh()->keadaan());
        $this->assertSame('Kedaluwarsa', $p->fresh()->keadaanLabel());

        // Yang sudah dijawab tidak ikut menjadi kedaluwarsa.
        $p->forceFill(['status' => Penawaran::DISETUJUI])->save();
        $this->assertSame(Penawaran::DISETUJUI, $p->fresh()->keadaan());
    }

    #[Test]
    public function surat_kedaluwarsa_tidak_dikirim_atau_disetujui_apa_adanya(): void
    {
        $p = $this->buat(['berlaku_sampai' => '2026-12-10']);
        Carbon::setTestNow('2026-12-20 09:00:00');

        $this->actingAs($this->admin())->post(route('pembelian.penawaran.status', $p), ['status' => 'terkirim'])
            ->assertSessionHasErrors('status');
        $this->assertSame(Penawaran::DRAF, $p->fresh()->status);

        // Menolaknya tetap boleh: itu jawaban calon pembeli, bukan janji harga.
        $p->forceFill(['status' => Penawaran::TERKIRIM])->save();
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.status', $p), ['status' => 'disetujui'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->admin())->post(route('pembelian.penawaran.status', $p), ['status' => 'ditolak'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Penawaran::DITOLAK, $p->fresh()->status);
    }

    /* ═══════════════════ ubah, hapus, gandakan ═══════════════════ */

    #[Test]
    public function draf_dapat_diubah_dan_angkanya_dihitung_ulang(): void
    {
        $p = $this->buat(['sertakan_pemeliharaan' => true,
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 3]]]);
        $nomor = $p->nomor;

        $this->actingAs($this->admin())->put(route('pembelian.penawaran.perbarui', $p), $this->isian([
            'penerima_nama' => 'Siti Aminah', 'perusahaan' => 'PT Lain',
            'tanggal' => '2030-01-01',   // diabaikan
            'butir' => [['produk_id' => $this->apl2->id, 'jumlah' => 1]],
            'sertakan_pemeliharaan' => false,
            'diskon_persen' => 50,
        ]))->assertRedirect(route('pembelian.penawaran.lihat', $p));

        $p->refresh();

        $this->assertSame('Siti Aminah', $p->penerima_nama);
        $this->assertSame($nomor, $p->nomor, 'Nomor tidak berubah saat surat disunting.');
        $this->assertSame('2026-12-10', $p->tanggal->toDateString(), 'Tanggal surat dikunci setelah bernomor.');
        $this->assertSame(1, $p->items->count());
        $this->assertSame(2_000_000, (int) $p->subtotal);
        $this->assertSame(1_000_000, (int) $p->total);
    }

    #[Test]
    public function surat_terkirim_dikunci_dari_perubahan_dan_penghapusan(): void
    {
        $p = $this->buat();
        $p->tandai(Penawaran::TERKIRIM);
        $total = (int) $p->total;

        $this->actingAs($this->admin())->put(route('pembelian.penawaran.perbarui', $p), $this->isian([
            'butir' => [['produk_id' => $this->apl2->id, 'jumlah' => 9]],
        ]))->assertSessionHasErrors('status');

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.ubah', $p))
            ->assertRedirect(route('pembelian.penawaran.lihat', $p));

        $this->actingAs($this->admin())->delete(route('pembelian.penawaran.hapus', $p))
            ->assertSessionHasErrors('status');

        $this->assertSame($total, (int) $p->fresh()->total, 'Yang dibaca calon pembeli tidak berubah diam-diam.');
        $this->assertSame(1, Penawaran::count());

        // Ditarik ke draf, barulah dapat disunting.
        $p->tandai(Penawaran::DRAF);
        $this->actingAs($this->admin())->get(route('pembelian.penawaran.ubah', $p))->assertOk();
    }

    #[Test]
    public function draf_dapat_dihapus_beserta_barisnya(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1], ['produk_id' => $this->apl2->id, 'jumlah' => 1]]]);

        $this->actingAs($this->admin())->delete(route('pembelian.penawaran.hapus', $p))
            ->assertRedirect(route('pembelian.penawaran.daftar'));

        $this->assertSame(0, Penawaran::count());
        $this->assertSame(0, PenawaranItem::count());
    }

    #[Test]
    public function gandakan_membuat_draf_bernomor_baru_dengan_harga_katalog_hari_ini(): void
    {
        $asli = $this->buat([
            'butir' => [
                ['produk_id' => $this->apl->id, 'jumlah' => 2],
                ['produk_id' => $this->apl2->id, 'jumlah' => 1, 'harga' => 1_800_000],
                ['nama' => 'Jasa pelatihan', 'harga' => 500_000, 'jumlah' => 1],
            ],
            'diskon_persen' => 5, 'sertakan_pemeliharaan' => true,
            'catatan' => 'Hubungi Pak Budi sebelum kirim.',
        ]);
        $asli->tandai(Penawaran::TERKIRIM);

        // Harga katalog naik setelah surat asli terbit.
        $this->apl->update(['harga' => 1_700_000]);
        $this->apl2->update(['harga' => 2_400_000]);

        $this->actingAs($this->admin())->post(route('pembelian.penawaran.gandakan', $asli))->assertRedirect();

        $salinan = Penawaran::query()->orderByDesc('id')->first();

        $this->assertNotSame($asli->id, $salinan->id);
        $this->assertSame('002/EQO/PNW/XII/2026', $salinan->nomor);
        $this->assertSame(Penawaran::DRAF, $salinan->status);
        $this->assertNull($salinan->dikirim_pada);
        $this->assertSame('Budi Santoso', $salinan->penerima_nama);
        $this->assertSame('Hubungi Pak Budi sebelum kirim.', $salinan->catatan);
        $this->assertSame(500, (int) $salinan->diskon_bp);

        $baris = $salinan->items->where('otomatis', false)->values();

        $this->assertSame(3, $baris->count());
        $this->assertSame(1_700_000, (int) $baris[0]->harga, 'Baris katalog memakai daftar harga hari ini.');
        $this->assertSame(1_800_000, (int) $baris[1]->harga, 'Harga yang dahulu ditimpa penjual ikut disalin.');
        $this->assertTrue($baris[1]->harga_disesuaikan);
        $this->assertSame(500_000, (int) $baris[2]->harga);
        $this->assertTrue($salinan->items->contains('otomatis', true), 'Pemeliharaan dihitung ulang, bukan disalin.');

        // Surat asli tidak tersentuh.
        $this->assertSame(1_500_000, (int) $asli->fresh()->items->first()->harga);
        $this->assertSame(Penawaran::TERKIRIM, $asli->fresh()->status);
    }

    /* ═══════════════════ layar ═══════════════════ */

    #[Test]
    public function daftar_menyaring_dan_menghitung_dari_seluruh_surat(): void
    {
        $a = $this->buat(['perusahaan' => 'PT Alfa']);
        $b = $this->buat(['perusahaan' => 'PT Beta']);
        $b->tandai(Penawaran::TERKIRIM);
        $c = $this->buat(['perusahaan' => 'PT Gama']);
        $c->tandai(Penawaran::TERKIRIM);
        $c->tandai(Penawaran::DISETUJUI);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.daftar', ['status' => 'terkirim']))
            ->assertOk()
            ->assertInertia(fn ($h) => $h->component('Penawaran/Daftar')
                ->has('baris', 1)
                ->where('baris.0.perusahaan', 'PT Beta')
                ->where('ringkas.draf', 1)
                ->where('ringkas.terkirim', 1)
                ->where('ringkas.disetujui', 1)
                ->where('ringkas.nilaiDisetujui', 1_500_000));

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.daftar', ['cari' => 'alfa']))
            ->assertInertia(fn ($h) => $h->has('baris', 1)->where('baris.0.id', $a->id));
    }

    #[Test]
    public function formulir_baru_membawa_katalog_dan_bawaan_pengaturan(): void
    {
        PengaturanPenawaran::simpan(['masa_berlaku_hari' => '14', 'perihal' => 'Penawaran Khusus']);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.baru'))->assertOk()
            ->assertInertia(fn ($h) => $h->component('Penawaran/Form')
                ->where('penawaran', null)
                ->where('nilai.perihal', 'Penawaran Khusus')
                ->where('nilai.tanggal', '2026-12-10')
                ->where('nilai.berlaku_sampai', '2026-12-24')
                ->has('katalog.aplikasi', 2)
                ->has('katalog.website', 1)
                ->where('katalog.layanan.0.aturan.hargaCpu', 500_000)
                ->where('pemeliharaan.harga', 2_000_000)
                ->where('pemeliharaan.modulPerBlok', 3)
                ->where('modulPaket', Pembelian::modulPaket()));
    }

    #[Test]
    public function formulir_ubah_mengisi_ulang_baris_tanpa_membawa_harga_katalog(): void
    {
        $p = $this->buat(['butir' => [
            ['produk_id' => $this->apl->id, 'jumlah' => 2],
            ['produk_id' => $this->apl2->id, 'jumlah' => 1, 'harga' => 1_800_000],
            ['nama' => 'Jasa pelatihan', 'harga' => 500_000, 'jumlah' => 1],
        ], 'sertakan_pemeliharaan' => true]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.ubah', $p))->assertOk()
            ->assertInertia(fn ($h) => $h->component('Penawaran/Form')
                ->where('penawaran.nomor', $p->nomor)
                ->has('nilai.butir', 3)
                ->where('nilai.butir.0.produk_id', $this->apl->id)
                ->where('nilai.butir.0.harga', null)
                ->where('nilai.butir.1.harga', 1_800_000)
                ->where('nilai.butir.2.produk_id', null)
                ->where('nilai.butir.2.nama', 'Jasa pelatihan'));
    }

    #[Test]
    public function halaman_lihat_menyebut_pilihan_status_yang_sah_saja(): void
    {
        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.lihat', $p))
            ->assertInertia(fn ($h) => $h->component('Penawaran/Lihat')
                ->where('p.nomor', $p->nomor)
                ->where('giliran.0.status', 'terkirim')
                ->has('giliran', 1)
                ->where('dapatDiubah', true)
                ->where('dapatDihapus', true));

        $p->tandai(Penawaran::TERKIRIM);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.lihat', $p))
            ->assertInertia(fn ($h) => $h->where('dapatDiubah', false)->where('dapatDihapus', false)
                ->has('giliran', 3));
    }

    /* ═══════════════════ cetak ═══════════════════ */

    #[Test]
    public function cetak_memuat_angka_tersimpan_terbilang_dan_kata_ganti_terisi(): void
    {
        PengaturanPenawaran::simpan([
            'pembuka' => "Kepada {nama} dari {perusahaan}.\n\nNomor {nomor}, total {total}, berlaku {berlaku}.",
            'syarat'  => "Masa berlaku | Harga berlaku sampai {berlaku}.\nTagihan berlaku {jam} jam.",
            'kota'    => 'Samarinda', 'penandatangan_nama' => 'Dewi Lestari', 'penandatangan_jabatan' => 'Penjualan',
        ]);

        $p = $this->buat([
            'butir' => [['produk_id' => $this->apl->id, 'jumlah' => 4]],
            'diskon_persen' => 10, 'ppn_persen' => 11,
        ]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))->assertOk()
            ->assertInertia(fn ($h) => $h->component('Print/Penawaran')
                ->where('p.nomor', '001/EQO/PNW/XII/2026')
                ->where('p.tanggalPanjang', '10 Desember 2026')
                ->where('p.berlakuPanjang', '9 Januari 2027')
                ->where('p.kota', 'Samarinda')
                ->where('p.subtotal', 6_000_000)
                ->where('p.diskon', 600_000)
                ->where('p.ppn', 594_000)
                ->where('p.total', 5_994_000)
                ->where('p.terbilang', Terbilang::rupiah(5_994_000))
                ->where('p.pembuka.0', 'Kepada Budi Santoso dari PT Tambang Uji.')
                ->where('p.pembuka.1', 'Nomor 001/EQO/PNW/XII/2026, total Rp 5.994.000, berlaku 9 Januari 2027.')
                ->where('p.syarat.0.istilah', 'Masa berlaku')
                ->where('p.syarat.0.isi', 'Harga berlaku sampai 9 Januari 2027.')
                ->where('p.syarat.1.istilah', null)
                ->where('p.syarat.1.isi', 'Tagihan berlaku '.config('pembelian.kedaluwarsa_jam').' jam.')
                ->where('p.penandatangan.nama', 'Dewi Lestari')
                ->where('p.butir.0.nama', 'Aplikasi Satu')
                ->where('p.butir.0.kelompok', 'Aplikasi')
                ->where('p.rekening', null)
                ->where('kembali', route('pembelian.penawaran.lihat', $p)));
    }

    /* ═══════════════════ tanda tangan dan stempel otomatis ═══════════════════ */

    #[Test]
    public function gambar_tanda_tangan_surat_penawaran_hanya_untuk_admin(): void
    {
        $this->berkasTtdUji();
        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.penandatangan.gambar', route('pembelian.penawaran.ttd')));
        $this->actingAs($this->admin())->get(route('pembelian.penawaran.ttd'))
            ->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->biasa())->get(route('pembelian.penawaran.ttd'))->assertForbidden();

        auth()->logout();
        $this->assertNotSame(200, $this->get(route('pembelian.penawaran.ttd'))->getStatusCode(),
            'Tamu tidak boleh mengunduh tanda tangan.');
    }

    #[Test]
    public function penandatangan_bawaan_adalah_eqohsee_developer_dengan_tanda_tangan_otomatis(): void
    {
        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h
                ->where('p.penandatangan.nama', 'Eqohsee')
                ->where('p.penandatangan.jabatan', 'Developer')
                ->where('p.penandatangan.otomatis', true));
    }

    #[Test]
    public function tanda_tangan_otomatis_dimatikan_dari_pengaturan_dan_nama_lain_dipakai(): void
    {
        $dasar = [
            'awalan_nomor' => 'EQO/PNW', 'masa_berlaku_hari' => 30, 'perihal' => 'Penawaran',
            'tampilkan_rekening' => true, 'lembar_persetujuan' => true, 'sertakan_pemeliharaan' => true, 'ppn_persen' => 0,
        ];

        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), $dasar + [
            'penandatangan_nama' => 'Dewi Lestari', 'penandatangan_jabatan' => 'Penjualan', 'ttd_otomatis' => false,
        ])->assertSessionHasNoErrors();

        $this->assertSame('0', PengaturanPenawaran::semua()['ttd_otomatis']);

        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h
                ->where('p.penandatangan.nama', 'Dewi Lestari')
                ->where('p.penandatangan.jabatan', 'Penjualan')
                ->where('p.penandatangan.otomatis', false));
    }

    #[Test]
    public function kiriman_pengaturan_tanpa_sakelar_tanda_tangan_membiarkan_nilai_tersimpan(): void
    {
        PengaturanPenawaran::simpan(['ttd_otomatis' => '0']);

        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), [
            'awalan_nomor' => 'EQO/PNW', 'masa_berlaku_hari' => 30, 'perihal' => 'Penawaran',
            'tampilkan_rekening' => true, 'lembar_persetujuan' => true, 'sertakan_pemeliharaan' => true, 'ppn_persen' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame('0', PengaturanPenawaran::semua()['ttd_otomatis'],
            'Layar lama yang tidak mengirim sakelarnya tidak boleh menyalakannya diam-diam.');

        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), [
            'awalan_nomor' => 'EQO/PNW', 'masa_berlaku_hari' => 30, 'perihal' => 'Penawaran',
            'tampilkan_rekening' => true, 'lembar_persetujuan' => true, 'sertakan_pemeliharaan' => true, 'ppn_persen' => 0,
            'ttd_otomatis' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame('1', PengaturanPenawaran::semua()['ttd_otomatis']);
    }

    #[Test]
    public function nama_penandatangan_yang_hanya_spasi_tidak_dicetak(): void
    {
        PengaturanPenawaran::simpan(['penandatangan_nama' => '   ', 'penandatangan_jabatan' => '']);

        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.penandatangan.nama', null)->where('p.penandatangan.jabatan', null));
    }

    #[Test]
    public function kata_ganti_tak_dikenal_dibiarkan_agar_salah_ketik_terlihat(): void
    {
        $this->assertSame('Yth {nama_lengkap}, nomor X', PengaturanPenawaran::isi('Yth {nama_lengkap}, nomor {nomor}', ['nomor' => 'X']));
    }

    #[Test]
    public function teks_per_surat_menimpa_pengaturan_dan_perusahaan_kosong_memakai_nama(): void
    {
        $p = $this->buat(['perusahaan' => null, 'pembuka' => 'Pembuka khusus untuk {perusahaan}.']);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.pembuka.0', 'Pembuka khusus untuk Budi Santoso.'));
    }

    #[Test]
    public function rekening_dicetak_hanya_bila_diizinkan_dan_sudah_diisi_di_server(): void
    {
        $p = $this->buat();
        $admin = $this->admin();

        config(['pembelian.bank.rekening' => '1234567890', 'pembelian.bank.atas_nama' => 'EQOHSEE Uji']);

        $this->actingAs($admin)->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.rekening.nomor', '1234567890')->where('p.rekening.atasNama', 'EQOHSEE Uji'));

        PengaturanPenawaran::simpan(['tampilkan_rekening' => '0']);

        $this->actingAs($admin)->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.rekening', null));
    }

    #[Test]
    public function harga_surat_tersimpan_tidak_ikut_berubah_saat_katalog_naik(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1]]]);
        $this->apl->update(['harga' => 9_999_999, 'nama' => 'Nama Baru']);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.total', 1_500_000)->where('p.butir.0.nama', 'Aplikasi Satu')
                ->where('p.butir.0.harga', 1_500_000));
    }

    #[Test]
    public function bagian_surat_tanpa_isian_pemilik_tidak_memuat_janji_apa_pun(): void
    {
        $p = $this->buat(['butir' => [
            ['produk_id' => $this->apl->id, 'jumlah' => 2],
            ['produk_id' => $this->apl2->id, 'jumlah' => 1],
        ]]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))->assertOk()
            ->assertInertia(fn ($h) => $h->component('Print/Penawaran')
                /* Sampul disusun dari data surat ini: jumlah modul dan nama perusahaan, tanpa angka lain. */
                ->where('p.judulSampul', '3 modul EQOHSEE untuk PT Tambang Uji')
                ->where('p.jaminanJudul', 'Jaminan')
                ->has('p.jaminan', 0)
                ->has('p.ruangLingkup', 0)
                ->has('p.tidakTermasuk', 0)
                ->where('p.catatanKaki', null)
                ->where('p.lembarPersetujuan', true)
                ->where('p.penjual.nama', 'EQOHSEE')
                ->where('p.butir.0.siklus', 'berlangganan')
                /* Alur dan "Tentang" hanya memuat yang memang dilakukan sistem. */
                ->has('p.langkah', 4)
                ->where('p.langkah.0.judul', 'Persetujuan')
                ->where('p.langkah.0.ket', 'Bapak/Ibu menyetujui penawaran ini secara tertulis.')
                ->where('p.langkah.3.judul', 'Aktivasi')
                ->whereType('p.tentang', 'string'));
    }

    #[Test]
    public function sampul_tanpa_modul_tidak_menyebut_jumlah_modul(): void
    {
        $p = $this->buat(['butir' => [['produk_id' => $this->srv->id, 'jumlah' => 1, 'cpu' => 2, 'ram' => 4]]]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.judulSampul', 'Penawaran platform EQOHSEE untuk PT Tambang Uji'));
    }

    #[Test]
    public function paket_website_tercetak_sekali_bayar_dan_aplikasi_berlangganan(): void
    {
        $p = $this->buat(['butir' => [
            ['produk_id' => $this->web->id, 'jumlah' => 1],
            ['produk_id' => $this->apl->id, 'jumlah' => 1],
        ]]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h
                ->where('p.butir.0.kelompok', 'Paket website')
                ->where('p.butir.0.siklus', 'sekali')
                ->where('p.butir.1.kelompok', 'Aplikasi')
                ->where('p.butir.1.siklus', 'berlangganan'));
    }

    #[Test]
    public function bagian_surat_yang_diisi_pemilik_tercetak_dengan_kata_ganti_terisi(): void
    {
        PengaturanPenawaran::simpan([
            'judul_sampul'   => '{modul} modul untuk {perusahaan}',
            'jaminan_judul'  => 'Komitmen kami',
            'jaminan'        => "Garansi aplikasi | Perbaikan galat selama 3 bulan.\nDukungan\nDana kembali | Bila gagal aktivasi.",
            'ruang_lingkup'  => "Pelatihan pengguna\nPendampingan pemasangan",
            'tidak_termasuk' => "Perangkat keras di lokasi\nBiaya perjalanan",
            'tentang'        => "  Platform untuk {perusahaan}.  ",
            'langkah'        => "Setuju | Tanda tangan.\nBayar | Tagihan berlaku {jam} jam.",
            'catatan_kaki'   => 'EQOHSEE, Sidoarjo',
        ]);

        $p = $this->buat(['butir' => [['produk_id' => $this->apl->id, 'jumlah' => 1]]]);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h
                ->where('p.judulSampul', '1 modul untuk PT Tambang Uji')
                ->where('p.jaminanJudul', 'Komitmen kami')
                ->has('p.jaminan', 3)
                ->where('p.jaminan.0', ['judul' => 'Garansi aplikasi', 'ket' => 'Perbaikan galat selama 3 bulan.'])
                /* Baris tanpa garis tegak jadi judul saja. */
                ->where('p.jaminan.1', ['judul' => 'Dukungan', 'ket' => null])
                ->where('p.ruangLingkup', ['Pelatihan pengguna', 'Pendampingan pemasangan'])
                ->where('p.tidakTermasuk', ['Perangkat keras di lokasi', 'Biaya perjalanan'])
                ->where('p.tentang', 'Platform untuk PT Tambang Uji.')
                ->where('p.langkah.1', ['judul' => 'Bayar', 'ket' => 'Tagihan berlaku '.config('pembelian.kedaluwarsa_jam').' jam.'])
                ->where('p.catatanKaki', 'EQOHSEE, Sidoarjo'));
    }

    #[Test]
    public function jaminan_dan_langkah_dipotong_sesuai_tempat_di_kertas(): void
    {
        /* Pengaturan yang sudah tersimpan sebelum batas ini ada tidak boleh membuat
           kertas meluap: yang kelebihan tidak dicetak. */
        PengaturanPenawaran::simpan([
            'jaminan' => "A | 1\nB | 2\nC | 3\nD | 4\nE | 5",
            'langkah' => "A | 1\nB | 2\nC | 3\nD | 4\nE | 5\nF | 6\nG | 7",
        ]);

        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->has('p.jaminan', 4)->has('p.langkah', 5));
    }

    #[Test]
    public function tentang_dan_langkah_yang_dikosongkan_tidak_dicetak(): void
    {
        PengaturanPenawaran::simpan(['tentang' => '', 'langkah' => '']);

        $p = $this->buat();

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.cetak', $p))
            ->assertInertia(fn ($h) => $h->where('p.tentang', null)->has('p.langkah', 0));
    }

    /* ═══════════════════ pengaturan ═══════════════════ */

    #[Test]
    public function pengaturan_bawaan_hanya_memuat_fakta_yang_dikenal_sistem(): void
    {
        $b = PengaturanPenawaran::bawaan();
        $semua = mb_strtolower(implode(' ', [
            $b['syarat'], $b['pembuka'], $b['penutup'], $b['pembayaran'], $b['tentang'], $b['langkah'],
        ]));

        foreach (['garansi', 'jaminan', 'sla', 'uptime', 'waktu pengerjaan', 'hari kerja', 'denda', 'ganti rugi'] as $janji) {
            $this->assertSame(0, preg_match('/\b'.preg_quote($janji, '/').'\b/u', $semua),
                "Bawaan tidak boleh menjanjikan '{$janji}': tidak tercatat di mana pun dalam aplikasi.");
        }

        /* Janji dagang (garansi, lama pengerjaan, apa yang dikecualikan) adalah keputusan
           pemiliknya. Bawaannya kosong, jadi surat yang dicetak sebelum pemiliknya mengisi
           tidak memuat janji yang dapat ditagih. */
        foreach (['jaminan', 'ruang_lingkup', 'tidak_termasuk'] as $kunci) {
            $this->assertSame('', $b[$kunci], "Bawaan '{$kunci}' harus kosong.");
        }

        $this->assertStringNotContainsString('—', implode(' ', $b), 'Teks bawaan tidak memakai tanda pisah panjang.');
    }

    #[Test]
    public function pengaturan_tersimpan_dan_nilai_kosong_yang_disengaja_tetap_kosong(): void
    {
        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), [
            'awalan_nomor' => 'EQ/PNW', 'masa_berlaku_hari' => 21, 'kota' => 'Balikpapan', 'alamat' => null,
            'penandatangan_nama' => 'Dewi Lestari', 'penandatangan_jabatan' => 'Penjualan',
            'perihal' => 'Penawaran Khusus', 'pembuka' => 'Halo {nama}.', 'penutup' => null,
            'ruang_lingkup' => "Pelatihan pengguna\nPendampingan pemasangan", 'syarat' => 'Harga dalam Rupiah.',
            'pembayaran' => null, 'tampilkan_rekening' => false, 'lembar_persetujuan' => true,
            'sertakan_pemeliharaan' => false, 'ppn_persen' => 11.0, 'catatan_kaki' => null,
        ])->assertSessionHasNoErrors();

        $s = PengaturanPenawaran::semua();

        $this->assertSame('Balikpapan', $s['kota']);
        $this->assertSame('21', $s['masa_berlaku_hari']);
        $this->assertSame('', $s['penutup'], 'Dikosongkan dengan sengaja: tidak kembali ke kalimat bawaan.');
        $this->assertSame('0', $s['tampilkan_rekening']);
        $this->assertSame('1', $s['lembar_persetujuan']);
        $this->assertSame('11', $s['ppn_persen'], 'Ditulis 11, bukan 11.00.');
        $this->assertSame(['Pelatihan pengguna', 'Pendampingan pemasangan'], PengaturanPenawaran::butir($s['ruang_lingkup']));

        $this->assertSame('', $s['pembayaran']);
    }

    #[Test]
    public function kunci_yang_belum_pernah_disimpan_memakai_bawaan(): void
    {
        PengaturanPenawaran::simpan(['kota' => 'Tarakan']);

        $s = PengaturanPenawaran::semua();

        $this->assertSame('Tarakan', $s['kota']);
        $this->assertSame(PengaturanPenawaran::bawaan()['penutup'], $s['penutup']);
        $this->assertSame(PengaturanPenawaran::bawaan()['syarat'], $s['syarat']);
    }

    #[Test]
    public function layar_pengaturan_menolak_awalan_berbahaya_dan_kunci_asing(): void
    {
        $admin = $this->admin();

        $dasar = [
            'awalan_nomor' => 'EQO/PNW', 'masa_berlaku_hari' => 30, 'perihal' => 'Penawaran',
            'tampilkan_rekening' => true, 'lembar_persetujuan' => true, 'sertakan_pemeliharaan' => true, 'ppn_persen' => 0,
        ];

        $this->actingAs($admin)->put(route('pembelian.penawaran.pengaturan.simpan'), ['awalan_nomor' => 'EQO PNW <b>'] + $dasar)
            ->assertSessionHasErrors('awalan_nomor');
        $this->actingAs($admin)->put(route('pembelian.penawaran.pengaturan.simpan'), ['masa_berlaku_hari' => 0] + $dasar)
            ->assertSessionHasErrors('masa_berlaku_hari');

        // Kunci milik modul lain tidak dapat ditulis lewat layar ini.
        $this->actingAs($admin)->put(route('pembelian.penawaran.pengaturan.simpan'), $dasar + ['monetisasi.adsense_client' => 'x', 'penawaran.kunci_asing' => 'x'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('app_settings', ['key' => 'monetisasi.adsense_client']);
        $this->assertDatabaseMissing('app_settings', ['key' => 'penawaran.kunci_asing']);
    }

    /** Kiriman pengaturan yang sah; $ubah menimpa kuncinya. */
    private function pengaturanSah(array $ubah = []): array
    {
        return $ubah + [
            'awalan_nomor' => 'EQO/PNW', 'masa_berlaku_hari' => 30, 'perihal' => 'Penawaran',
            'tampilkan_rekening' => true, 'lembar_persetujuan' => true, 'sertakan_pemeliharaan' => true, 'ppn_persen' => 0,
        ];
    }

    #[Test]
    public function bagian_surat_baru_tersimpan_apa_adanya(): void
    {
        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), $this->pengaturanSah([
            'judul_sampul'   => 'Penawaran untuk {perusahaan}',
            'jaminan_judul'  => 'Komitmen kami',
            'jaminan'        => "Dukungan | Pendampingan selama 12 bulan.\nDana kembali | Bila gagal aktivasi.",
            'tidak_termasuk' => "Perangkat keras\nBiaya perjalanan",
            'tentang'        => 'Platform keselamatan tambang.',
            'langkah'        => "Setuju | Tanda tangan.\nBayar | Lewat tautan.",
            'catatan_kaki'   => 'EQOHSEE, Sidoarjo',
        ]))->assertSessionHasNoErrors();

        $s = PengaturanPenawaran::semua();

        $this->assertSame('Penawaran untuk {perusahaan}', $s['judul_sampul'], 'Kata ganti disimpan mentah, diisi saat dicetak.');
        $this->assertSame('Komitmen kami', $s['jaminan_judul']);
        $this->assertSame(['Perangkat keras', 'Biaya perjalanan'], PengaturanPenawaran::butir($s['tidak_termasuk']));
        $this->assertSame('Platform keselamatan tambang.', $s['tentang']);
        $this->assertCount(2, PengaturanPenawaran::pasangan($s['langkah']));
        $this->assertSame('EQOHSEE, Sidoarjo', $s['catatan_kaki']);
    }

    #[Test]
    public function bagian_surat_yang_dikosongkan_dengan_sengaja_tidak_kembali_ke_bawaan(): void
    {
        $this->actingAs($this->admin())->put(route('pembelian.penawaran.pengaturan.simpan'), $this->pengaturanSah([
            'tentang' => null, 'langkah' => null,
        ]))->assertSessionHasNoErrors();

        $s = PengaturanPenawaran::semua();

        $this->assertSame('', $s['tentang']);
        $this->assertSame('', $s['langkah']);
    }

    #[Test]
    public function jaminan_dan_langkah_dibatasi_agar_muat_di_kertas(): void
    {
        $admin = $this->admin();
        $kirim = fn (array $ubah) => $this->actingAs($admin)
            ->put(route('pembelian.penawaran.pengaturan.simpan'), $this->pengaturanSah($ubah));

        // Jaminan: paling banyak empat butir, judul 40 dan keterangan 130 karakter.
        $kirim(['jaminan' => "A | 1\nB | 2\nC | 3\nD | 4\nE | 5"])->assertSessionHasErrors('jaminan');
        $kirim(['jaminan' => str_repeat('J', 41).' | isi'])->assertSessionHasErrors('jaminan');
        $kirim(['jaminan' => 'Judul | '.str_repeat('k', 131)])->assertSessionHasErrors('jaminan');
        $kirim(['jaminan' => "A | 1\nB | 2\nC | 3\nD | 4"])->assertSessionHasNoErrors();

        // Langkah: paling banyak lima butir, judul 30 dan keterangan 120 karakter.
        $kirim(['langkah' => "A | 1\nB | 2\nC | 3\nD | 4\nE | 5\nF | 6"])->assertSessionHasErrors('langkah');
        $kirim(['langkah' => str_repeat('L', 31).' | isi'])->assertSessionHasErrors('langkah');
        $kirim(['langkah' => 'Judul | '.str_repeat('k', 121)])->assertSessionHasErrors('langkah');
        $kirim(['langkah' => "A | 1\nB | 2\nC | 3\nD | 4\nE | 5"])->assertSessionHasNoErrors();
    }

    #[Test]
    public function panjang_teks_bagian_surat_dibatasi(): void
    {
        $admin = $this->admin();
        $kirim = fn (array $ubah) => $this->actingAs($admin)
            ->put(route('pembelian.penawaran.pengaturan.simpan'), $this->pengaturanSah($ubah));

        $kirim(['tentang' => str_repeat('t', 601)])->assertSessionHasErrors('tentang');
        $kirim(['tidak_termasuk' => str_repeat('x', 2001)])->assertSessionHasErrors('tidak_termasuk');
        $kirim(['judul_sampul' => str_repeat('s', 161)])->assertSessionHasErrors('judul_sampul');
        $kirim(['jaminan_judul' => str_repeat('j', 61)])->assertSessionHasErrors('jaminan_judul');
        $kirim(['catatan_kaki' => str_repeat('c', 161)])->assertSessionHasErrors('catatan_kaki');

        $kirim([
            'tentang' => str_repeat('t', 600), 'tidak_termasuk' => str_repeat('x', 2000),
            'judul_sampul' => str_repeat('s', 160), 'jaminan_judul' => str_repeat('j', 60),
            'catatan_kaki' => str_repeat('c', 160),
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function bagian_surat_baru_hanya_dapat_disimpan_admin(): void
    {
        $this->actingAs($this->biasa())->put(route('pembelian.penawaran.pengaturan.simpan'), $this->pengaturanSah([
            'tentang' => 'Disusupkan',
        ]))->assertForbidden();

        $this->assertDatabaseMissing('app_settings', ['key' => 'penawaran.tentang']);
    }

    #[Test]
    public function halaman_pengaturan_membawa_nilai_bawaan_dan_kata_ganti(): void
    {
        config(['pembelian.bank.rekening' => '']);

        $this->actingAs($this->admin())->get(route('pembelian.penawaran.pengaturan'))->assertOk()
            ->assertInertia(fn ($h) => $h->component('Penawaran/Pengaturan')
                ->where('nilai.awalan_nomor', 'EQO/PNW')
                ->where('bawaan.awalan_nomor', 'EQO/PNW')
                ->where('rekeningTerisi', false)
                ->has('kataGanti'));
    }
}
