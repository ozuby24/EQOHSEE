<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, User};
use App\Models\Propertia as P;
use App\Support\Propertia\{Hitung, Katalog};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PROPERTIA — Developer Perumahan.
 *
 * Yang dijaga: empat peran PROPERTIA, batas perusahaan, keunikan kode per
 * perusahaan, dan alur yang menghubungkan modulnya — booking mengunci
 * kavling, penjualan akad menjadikannya terjual, SP3K menandainya,
 * progres tahapan berbobot menghitung persen unit, dan pembatalan
 * melepasnya kembali.
 */
class PropertiaTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->c = Company::create(['name' => 'PT Griya Hijau Lestari']);
        $this->staf = $this->pengguna('staf');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran, ?Company $c = null): User
    {
        return User::factory()->create(['company_id' => ($c ?? $this->c)->id, 'propertia_role' => $peran]);
    }

    private function kavling(string $kode = 'A-01', string $status = 'Tersedia'): P\Kavling
    {
        $this->actingAs($this->pengguna('staf'))->post('/propertia/data/kavling', [
            'kode' => $kode, 'proyek' => 'Green Hills', 'blok' => 'Blok A', 'nomor' => 1, 'tipe' => 'Type 36/72',
            'harga' => 465_000_000, 'status' => $status, 'anggaran_bangun' => 200_000_000,
        ])->assertSessionHasNoErrors();

        return P\Kavling::where('kode', strtoupper($kode))->firstOrFail();
    }

    public function test_semua_halaman_terbuka(): void
    {
        $this->actingAs($this->pengguna('pengelola'));
        foreach (Katalog::semua() as $kunci => $m) {
            $this->get('/propertia/'.$m['slug'])->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')
                ->where('modul.kunci', $kunci)->where('aplikasi.kunci', 'propertia')->has('baris', 0));
        }
        $this->get('/propertia')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Dasbor')->where('dasbor.kartu.kavling', 0));
        $this->get('/propertia/site-plan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/SitePlan'));
        $this->get('/propertia/pipeline')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Pipeline')->has('tahap', 9));
        $this->get('/propertia/simulasi-kpr')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Simulasi'));
        $this->get('/propertia/unit')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Propertia/Unit'));
        $this->get('/propertia/log')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Log'));
        $this->get('/propertia/pengguna')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Pengguna')->has('peran', 4));
        $this->assertSame('/propertia/kavling', route('propertia.kavling', [], false));
    }

    public function test_empat_peran_propertia(): void
    {
        $data = ['nama' => 'Arif Budiman', 'tanggal' => '2026-12-01', 'tahap' => 'Lead Baru', 'sumber' => 'Website'];

        // Bawaan: boleh menambah, tidak boleh mengubah atau menghapus.
        $bawaan = $this->pengguna(null);
        $this->actingAs($bawaan)->post('/propertia/data/lead', $data)->assertSessionHasNoErrors()->assertRedirect();
        $lead = P\Lead::firstOrFail();
        $this->assertSame($this->c->id, $lead->company_id);
        $this->assertSame($bawaan->id, $lead->user_id);
        $this->put("/propertia/data/lead/{$lead->id}", ['tahap' => 'Dihubungi'] + $data)->assertForbidden();
        $this->delete("/propertia/data/lead/{$lead->id}")->assertForbidden();
        $this->get('/propertia/log')->assertForbidden();

        // Pemantau: hanya melihat.
        $this->actingAs($this->pengguna('pemantau'))->post('/propertia/data/lead', $data)->assertForbidden();
        $this->get('/propertia/leads')->assertOk()->assertInertia(fn (Assert $p) => $p->where('izin.tambah', false)->where('izin.ubah', false));

        // Staf: ubah dan hapus, tetapi bukan data master.
        $this->actingAs($this->staf)->put("/propertia/data/lead/{$lead->id}", ['tahap' => 'Dihubungi'] + $data)->assertSessionHasNoErrors();
        $this->assertSame('Dihubungi', $lead->fresh()->tahap);
        $this->post('/propertia/data/bank', ['nama' => 'Bank BTN', 'bunga' => 7.25])->assertForbidden();
        $this->delete("/propertia/data/lead/{$lead->id}")->assertRedirect();
        $this->assertNull(P\Lead::find($lead->id));

        // Pengelola: data master dan log.
        $this->actingAs($this->pengguna('pengelola'))->post('/propertia/data/bank', ['nama' => 'Bank BTN', 'bunga' => 7.25, 'status' => 'Aktif'])->assertSessionHasNoErrors();
        $this->assertSame(1, P\Bank::count());
        $this->get('/propertia/log')->assertOk()->assertInertia(fn (Assert $p) => $p->has('log.data', 4));
        $this->assertSame(['Tambah', 'Ubah', 'Hapus', 'Tambah'], ActivityLog::where('module', 'propertia')->orderBy('id')->pluck('action')->all());
    }

    public function test_validasi_dan_kode_unik_per_perusahaan(): void
    {
        $this->actingAs($this->staf)->post('/propertia/data/kavling', ['kode' => 'A-01', 'status' => 'Laku Keras', 'harga' => -5])
            ->assertSessionHasErrors(['proyek', 'blok', 'status', 'harga']);
        $this->post('/propertia/data/berkas', ['customer' => 'Andi', 'jenis' => 'KTP', 'status' => 'Diterima', 'tautan' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('tautan');

        $this->kavling('a-01');
        $this->assertSame('A-01', P\Kavling::firstOrFail()->kode, 'Kode ditulis kapital sebelum diperiksa keunikannya.');
        $this->actingAs($this->staf)->post('/propertia/data/kavling', ['kode' => 'A-01', 'proyek' => 'X', 'blok' => 'Blok A', 'status' => 'Tersedia'])
            ->assertSessionHasErrors('kode');

        // Perusahaan lain boleh memakai kode yang sama.
        $lain = Company::create(['name' => 'PT Lain']);
        $this->actingAs($this->pengguna('staf', $lain))->post('/propertia/data/kavling', ['kode' => 'A-01', 'proyek' => 'X', 'blok' => 'Blok A', 'status' => 'Tersedia'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, P\Kavling::withoutGlobalScopes()->count());
    }

    public function test_kolom_tersembunyi_tidak_hilang_saat_diubah(): void
    {
        $this->actingAs($this->staf)->post('/propertia/data/customer', ['nama' => 'Andi', 'nik' => '6471010101010001', 'alamat' => 'Jl. Mulawarman 1'])
            ->assertSessionHasNoErrors();
        $c = P\Customer::firstOrFail();

        // Formulir Ubah diisi dari baris di halaman daftar — kolom yang tidak tampil di tabel tetap ikut.
        $this->get('/propertia/customer')->assertInertia(fn (Assert $p) => $p->where('baris.0.nik', '6471010101010001')
            ->where('baris.0.alamat', 'Jl. Mulawarman 1')->where('modul.kolom', fn ($k) => collect($k)->firstWhere('k', 'nik')['daftar'] === false));
    }

    public function test_batas_perusahaan(): void
    {
        $kav = $this->kavling();
        $lain = $this->pengguna('pengelola', Company::create(['name' => 'PT Lain']));

        $this->actingAs($lain)->get('/propertia/kavling')->assertOk()->assertInertia(fn (Assert $p) => $p->has('baris', 0));
        $this->put("/propertia/data/kavling/{$kav->id}", ['kode' => 'A-01', 'proyek' => 'X', 'blok' => 'Blok A', 'status' => 'Hold'])->assertNotFound();
        $this->delete("/propertia/data/kavling/{$kav->id}")->assertNotFound();
        $this->assertSame('Tersedia', $kav->fresh()->status);
    }

    public function test_booking_mengunci_kavling_dan_pembatalan_melepasnya(): void
    {
        $kav = $this->kavling();
        $book = ['kode' => 'BK-001', 'tanggal' => '2026-12-01', 'kavling' => 'a-01', 'customer' => 'Andi Pratama', 'booking_fee' => 5_000_000, 'status' => 'Aktif'];

        $this->actingAs($this->staf)->post('/propertia/data/booking', $book)->assertSessionHasNoErrors();
        $this->assertSame(['Booking', 'Andi Pratama'], [$kav->fresh()->status, $kav->fresh()->customer]);
        $this->assertSame('2026-12-15', P\Booking::firstOrFail()->kedaluwarsa->toDateString(), 'Tanpa tanggal: 14 hari sejak booking.');

        // Kavling yang sudah dibooking tidak dapat dibooking lagi.
        $this->post('/propertia/data/booking', ['kode' => 'BK-002', 'customer' => 'Siti'] + $book)->assertSessionHasErrors('kavling');
        // Kavling yang belum terdaftar ditolak.
        $this->post('/propertia/data/booking', ['kode' => 'BK-003', 'kavling' => 'Z-99'] + $book)->assertSessionHasErrors('kavling');

        $b = P\Booking::firstOrFail();
        $this->put("/propertia/data/booking/{$b->id}", ['status' => 'Batal'] + $book)->assertSessionHasNoErrors();
        $this->assertSame('Tersedia', $kav->fresh()->status);
        $this->assertNull($kav->fresh()->customer);

        // Kavling Hold tidak dilepas oleh booking yang batal.
        $hold = $this->kavling('A-02', 'Hold');
        $this->actingAs($this->staf)->post('/propertia/data/booking', ['kode' => 'BK-004', 'kavling' => 'A-02'] + $book)->assertSessionHasErrors('kavling');
        $this->assertSame('Hold', $hold->fresh()->status);
    }

    public function test_penjualan_akad_menjadikan_kavling_terjual_dan_total_dihitung_server(): void
    {
        $kav = $this->kavling();
        $this->actingAs($this->staf)->post('/propertia/data/booking', ['kode' => 'BK-001', 'tanggal' => '2026-11-01', 'kavling' => 'A-01', 'customer' => 'Andi', 'status' => 'Aktif']);

        $jual = ['kode' => 'SL-001', 'tanggal' => '2026-11-10', 'kavling' => 'A-01', 'customer' => 'Andi', 'harga' => 465_000_000, 'diskon' => 10_000_000,
            'biaya_tambahan' => 15_000_000, 'total' => 1, 'uang_muka' => 47_000_000, 'skema' => 'KPR', 'status' => 'Proses'];
        $this->post('/propertia/data/penjualan', $jual)->assertSessionHasNoErrors();
        $s = P\Penjualan::firstOrFail();
        $this->assertSame(470_000_000, $s->total, 'Kolom hitung tidak dapat diketik.');
        $this->assertSame('Dikonversi', P\Booking::firstOrFail()->status);
        $this->assertSame('Booking', $kav->fresh()->status);

        // SP3K terbit menandai kavling.
        $this->post('/propertia/data/kpr', ['kode' => 'KPR-001', 'customer' => 'Andi', 'kavling' => 'A-01', 'plafon' => 423_000_000, 'tenor' => 180, 'bunga' => 7.5, 'status' => 'SP3K Terbit'])
            ->assertSessionHasNoErrors();
        $this->assertSame('SP3K', $kav->fresh()->status);
        $this->assertSame(Hitung::angsuran(423_000_000, 7.5, 180), P\Kpr::firstOrFail()->angsuran);

        // Akad tanpa tanggal akad ditolak; dengan tanggalnya kavling terjual.
        $this->put("/propertia/data/penjualan/{$s->id}", ['status' => 'Akad'] + $jual)->assertSessionHasErrors('tanggal_akad');
        $this->put("/propertia/data/penjualan/{$s->id}", ['status' => 'Akad', 'tanggal_akad' => '2026-12-01'] + $jual)->assertSessionHasNoErrors();
        $this->assertSame('Terjual', $kav->fresh()->status);

        // Satu kavling satu penjualan berjalan.
        $this->post('/propertia/data/penjualan', ['kode' => 'SL-002'] + $jual)->assertSessionHasErrors('kavling');

        // Penjualan batal melepas kavling.
        $this->put("/propertia/data/penjualan/{$s->id}", ['status' => 'Batal'] + $jual)->assertSessionHasNoErrors();
        $this->assertSame('Tersedia', $kav->fresh()->status);
    }

    public function test_progres_berbobot_dan_siap_huni(): void
    {
        $kav = $this->kavling();
        $this->actingAs($this->staf)->post('/propertia/data/booking', ['kode' => 'BK-001', 'tanggal' => '2026-11-01', 'kavling' => 'A-01', 'customer' => 'Andi', 'status' => 'Aktif']);
        $this->post('/propertia/data/penjualan', ['kode' => 'SL-001', 'tanggal' => '2026-11-10', 'kavling' => 'A-01', 'customer' => 'Andi', 'harga' => 465_000_000,
            'status' => 'Akad', 'tanggal_akad' => '2026-11-20']);

        foreach (['Persiapan', 'Pondasi', 'Struktur'] as $t) {
            $this->post('/propertia/data/progres', ['kavling' => 'A-01', 'tahap' => $t, 'status' => 'Selesai'])->assertSessionHasNoErrors();
        }
        $this->post('/propertia/data/progres', ['kavling' => 'A-01', 'tahap' => 'Dinding', 'status' => 'Berjalan', 'persen' => 60])->assertSessionHasNoErrors();
        $this->assertSame([30, 'Struktur'], [$kav->fresh()->progres, $kav->fresh()->tahap_bangun], 'Progres = bobot tahap terakhir yang selesai.');
        $this->assertSame(100, P\Progres::where('tahap', 'Pondasi')->value('persen'), 'Tahap selesai selalu 100%.');

        $this->post('/propertia/data/progres', ['kavling' => 'A-01', 'tahap' => 'Pondasi', 'status' => 'Selesai'])->assertSessionHasErrors('tahap');

        $ready = P\Progres::create(['company_id' => $this->c->id, 'kavling' => 'A-01', 'tahap' => 'Ready', 'status' => 'Berjalan']);
        $this->put("/propertia/data/progres/{$ready->id}", ['kavling' => 'A-01', 'tahap' => 'Ready', 'status' => 'Selesai'])->assertSessionHasNoErrors();
        $this->assertSame([100, 'Siap Huni'], [$kav->fresh()->progres, $kav->fresh()->status]);

        $this->delete("/propertia/data/progres/{$ready->id}")->assertRedirect();
        $this->assertSame([30, 'Terjual'], [$kav->fresh()->progres, $kav->fresh()->status]);
    }

    public function test_kasbon_berjenjang(): void
    {
        $data = ['tanggal' => '2026-12-01', 'tukang' => 'Pak Joko', 'jumlah' => 1_000_000, 'keperluan' => 'Berobat'];

        $lapangan = $this->pengguna('lapangan');
        $this->actingAs($lapangan)->post('/propertia/data/kasbon', $data + ['status' => 'Disetujui'])->assertSessionHasErrors('status');
        $this->post('/propertia/data/kasbon', $data + ['status' => 'Diajukan'])->assertSessionHasNoErrors();

        $k = P\Kasbon::firstOrFail();
        $this->actingAs($this->staf)->put("/propertia/data/kasbon/{$k->id}", $data + ['status' => 'Disetujui'])->assertSessionHasNoErrors();
        $this->assertSame($this->staf->name, $k->fresh()->disetujui_oleh);
        $this->put("/propertia/data/kasbon/{$k->id}", $data + ['status' => 'Lunas', 'dilunasi' => 2_000_000])->assertSessionHasErrors('dilunasi');
        $this->put("/propertia/data/kasbon/{$k->id}", $data + ['status' => 'Lunas'])->assertSessionHasNoErrors();
        $this->assertSame(1_000_000, $k->fresh()->dilunasi);
    }

    public function test_pipeline_memindah_tahap_dan_batal_wajib_beralasan(): void
    {
        $this->actingAs($this->staf)->post('/propertia/data/lead', ['nama' => 'Arif', 'tanggal' => '2026-12-01', 'tahap' => 'Lead Baru', 'telepon' => '0812 3456 789']);
        $l = P\Lead::firstOrFail();

        $this->get('/propertia/pipeline')->assertInertia(fn (Assert $p) => $p->where('lead.0.wa', '628123456789'));
        $this->put("/propertia/pipeline/{$l->id}", ['tahap' => 'Dihubungi'])->assertSessionHasNoErrors();
        $this->assertSame('Dihubungi', $l->fresh()->tahap);
        $this->put("/propertia/pipeline/{$l->id}", ['tahap' => 'Batal'])->assertSessionHasErrors('alasan_batal');
        $this->put("/propertia/pipeline/{$l->id}", ['tahap' => 'Batal', 'alasan_batal' => 'Pindah kota'])->assertSessionHasNoErrors();
        $this->assertSame(['Batal', 'Pindah kota'], [$l->fresh()->tahap, $l->fresh()->alasan_batal]);

        $this->actingAs($this->pengguna(null))->put("/propertia/pipeline/{$l->id}", ['tahap' => 'Survey'])->assertForbidden();
    }

    public function test_ekspor_csv_tidak_meloloskan_rumus(): void
    {
        $this->actingAs($this->staf)->post('/propertia/data/customer', ['nama' => '=HYPERLINK("http://jahat")', 'penghasilan' => 9_000_000])->assertSessionHasNoErrors();

        $isi = $this->get('/propertia/data/customer/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $isi);
        $this->assertStringNotContainsString(';"=HYPERLINK', $isi);
    }

    public function test_hitungan_murni(): void
    {
        $this->assertSame(0, Hitung::angsuran(0, 7.5, 180));
        $this->assertSame(100_000, Hitung::angsuran(12_000_000, 0, 120));
        $this->assertSame(3_921_000, (int) round(Hitung::angsuran(423_000_000, 7.5, 180), -3));
        $this->assertSame(['Persiapan', 0], Hitung::progresUnit([]));
        $this->assertSame(['Atap', 65], Hitung::progresUnit(['Pondasi', 'Atap', 'Dinding']));
        $this->assertSame(0, Hitung::totalPenjualan(10, 50, 0));
    }

    public function test_dasbor_dan_unit_membaca_data_contoh_perusahaan(): void
    {
        $this->c->forceFill(['demo' => true])->save();
        \App\Support\DataContoh::muat($this->c, $this->pengguna('pengelola'));

        $this->actingAs($this->pengguna('pengelola'));
        $this->get('/propertia')->assertOk()->assertInertia(fn (Assert $p) => $p->where('dasbor.kartu.kavling', 42)
            ->where('dasbor.kartu.telat', fn ($n) => $n > 0)->where('dasbor.pengingat', fn ($p) => count($p) > 3));
        $this->get('/propertia/site-plan')->assertOk()->assertInertia(fn (Assert $p) => $p->has('blok', 4)->where('pilihan', 'Green Hills Residence'));
        $this->get('/propertia/unit')->assertOk()->assertInertia(fn (Assert $p) => $p->where('unit', function ($u) {
            $u = collect($u);

            return $u->contains(fn ($x) => $x['terlambat']) && $u->contains(fn ($x) => $x['anggaran'] > 0 && $x['selisih'] < 0) && $u->contains(fn ($x) => count($x['boros']) > 0);
        }));

        // Status kavling contoh sejalan dengan transaksinya.
        $this->assertSame(P\Penjualan::whereIn('status', ['Akad', 'Serah Terima'])->count(), P\Kavling::whereIn('status', ['Terjual', 'Siap Huni'])->count());
        $this->assertSame(P\Booking::where('status', 'Aktif')->count(), P\Kavling::where('status', 'Booking')->count());
    }
}
