<?php

namespace Tests\Feature\Anggota;

use App\Mail\SurelLangganan;
use App\Models\Anggota\{Langganan, Paket, Undangan};
use App\Models\{Company, SmkpAudit, SmkpBukti, TpkkpAssessment, User};
use App\Support\Anggota\{Hak, PeranWorkspace, Siklus};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Perjalanan pelanggan Cloud dari "Buat workspace" sampai audit berjalan
 * (PASANG Update 31).
 *
 * Sebelum Update 31 pemilik workspace yang mengambil uji coba Gold
 * mendapat modul Audit SMKP di menunya, tetapi tidak dapat membuat satu
 * audit pun: peran auditor hanya dapat ditetapkan admin platform. Setiap
 * uji di sini menelusuri alur lewat layar yang sama dengan pelanggan
 * sungguhan — bukan dengan menulis peran langsung ke basis data — agar
 * celah seperti itu tertangkap di sini, bukan oleh pelanggan.
 */
class PeranWorkspaceTest extends TestCase
{
    use RefreshDatabase, BantuAnggota;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanCloud();
        Mail::fake();
    }

    /** Workspace dibuat lewat layar "Buat workspace" (uji coba Gold). */
    private function buatWorkspace(string $izin = 'IUP', string $nama = 'PT Induk Tambang'): User
    {
        $u = $this->bronze();
        $this->actingAs($u)->post('/workspace/baru', ['nama' => $nama, 'izin' => $izin])->assertSessionHasNoErrors();
        Hak::lupakan();

        return $u->refresh();
    }

    /**
     * Workspace yang sudah berlangganan Gold (lunas): kuota 3 IUJP, tanpa batas
     * uji coba. Sejak Update 35 uji coba workspace baru adalah Silver 7 hari
     * (1 IUJP, sampai Berita Acara Tahap I), jadi uji tentang banyak IUJP dan
     * bukti audit memakai langganan Gold yang dibayar.
     */
    private function buatWorkspaceGold(string $izin = 'IUP', string $nama = 'PT Induk Tambang'): User
    {
        $u = $this->buatWorkspace($izin, $nama);
        Langganan::query()->where('company_id', $u->company_id)->update([
            'paket_id' => Paket::kode(Paket::GOLD)->id, 'status' => Langganan::AKTIF, 'berakhir' => today()->addMonth(),
        ]);
        Hak::lupakan();

        return $u->refresh();
    }

    private function anggota(int $companyId): User
    {
        $u = User::factory()->create(['company_id' => $companyId, 'email_verified_at' => now()]);
        $u->forceFill(['tur_selesai_pada' => now()])->save();

        return $u;
    }

    /** Undang lewat layar; kembalikan token mentah dari tautan yang ditampilkan sekali. */
    private function undang(User $pemilik, string $email, array $isi = []): string
    {
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => $email] + $isi)->assertSessionHasNoErrors();

        return basename(parse_url((string) session('tautanUndangan'), PHP_URL_PATH));
    }

    private function tambahIujp(User $pemilik, string $nama): Company
    {
        $this->actingAs($pemilik)->post('/workspace/tim/iujp', ['nama' => $nama])->assertSessionHasNoErrors();

        return Company::query()->where('parent_id', $pemilik->company_id)->where('name', $nama)->sole();
    }

    #[Test]
    public function uji_coba_menjadikan_pemilik_auditor_yang_dapat_membuat_audit_smkp(): void
    {
        $u = $this->buatWorkspace();

        $this->assertNotSame($this->demo->id, $u->company_id);
        $this->assertSame(User::ROLE_AUDITOR, $u->audit_role);
        $this->assertTrue($u->bisaAudit());

        $this->actingAs($u)->get('/smkp/buat')->assertOk();
        $this->actingAs($u)->post('/smkp', ['company_id' => $u->company_id, 'tahun' => 2026, 'status' => 'draft'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $a = SmkpAudit::withoutGlobalScopes()->where('company_id', $u->company_id)->sole();
        $this->actingAs($u)->get("/smkp/{$a->id}")->assertOk();
        $this->actingAs($u)->get("/smkp/{$a->id}/ubah")->assertOk();

        // Anggota tim tanpa peran membaca, tetapi tidak membuat audit.
        $biasa = $this->anggota($u->company_id);
        $this->actingAs($biasa)->get("/smkp/{$a->id}")->assertOk();
        $this->actingAs($biasa)->get('/smkp/buat')->assertForbidden();
    }

    #[Test]
    public function paket_tanpa_modul_audit_tidak_menjadikan_pemilik_auditor(): void
    {
        $pemilik = $this->pelanggan('SILVER', Langganan::AKTIF, []);

        $this->assertFalse(PeranWorkspace::selaraskan($pemilik->company));
        $this->artisan('anggota:selaraskan')->assertSuccessful();
        $this->assertNull($pemilik->refresh()->audit_role);
        $this->actingAs($pemilik)->get('/smkp/buat')->assertStatus(402);   // layar Terkunci: modul di luar paket
    }

    #[Test]
    public function workspace_lama_diperbaiki_oleh_anggota_selaraskan(): void
    {
        // Workspace yang sudah ada sebelum Update 31: peran pemiliknya masih kosong.
        $silver = $this->pelanggan('SILVER');
        $diamond = $this->pelanggan('DIAMOND', Langganan::AKTIF, []);
        $this->assertNull($silver->audit_role);

        config(['anggota.mode' => 'dedicated']);
        $this->artisan('anggota:selaraskan')->assertSuccessful();
        $this->assertNull($silver->refresh()->audit_role, 'Server dedicated: peran diatur admin, bukan perintah ini.');

        config(['anggota.mode' => 'cloud']);
        Hak::lupakan();
        $this->artisan('anggota:selaraskan')->assertSuccessful();

        $this->assertSame(User::ROLE_AUDITOR, $silver->refresh()->audit_role);
        $this->assertNull($silver->ko_role, 'Silver dengan modul SMKP tidak memuat Keselamatan Operasi.');
        $this->assertSame(User::ROLE_AUDITOR, $diamond->refresh()->audit_role);
        $this->assertSame('pengawas', $diamond->ko_role, 'Diamond memuat seluruh modul audit, termasuk KO.');

        // Idempoten: dijalankan ulang tidak mengubah apa pun.
        $this->assertSame(0, PeranWorkspace::selaraskanSemua());
    }

    #[Test]
    public function siklus_harian_ikut_menyelaraskan_peran(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        $n = Siklus::jalankan();

        $this->assertSame(1, $n['peran']);
        $this->assertSame(User::ROLE_AUDITOR, $pemilik->refresh()->audit_role);
    }

    #[Test]
    public function ganti_modul_ke_keselamatan_operasi_menjadikan_pemilik_pengawas_ko(): void
    {
        $pemilik = $this->pelanggan('SILVER');
        PeranWorkspace::selaraskan($pemilik->company);
        $this->assertNull($pemilik->refresh()->ko_role);

        $this->actingAs($pemilik)->post('/langganan/modul', ['dari' => 'audit.smkp', 'ke' => 'audit.ko'])
            ->assertSessionHas('sukses');

        $this->assertSame('pengawas', $pemilik->refresh()->ko_role);
        $this->assertSame(User::ROLE_AUDITOR, $pemilik->audit_role, 'Peran yang sudah ada tidak diturunkan.');
    }

    #[Test]
    public function upgrade_berbayar_ke_diamond_menjadikan_pemilik_pengawas_ko_saat_lunas(): void
    {
        $pemilik = $this->pelanggan('SILVER');
        PeranWorkspace::selaraskan($pemilik->company);
        $this->assertNull($pemilik->refresh()->ko_role);

        $this->actingAs($pemilik)->post('/harga/checkout', ['paket' => 'diamond', 'siklus' => 'bulanan'])->assertRedirect();
        $p = \App\Models\Pembelian\Pesanan::query()->where('jenis_tagihan', \App\Models\Pembelian\Pesanan::UPGRADE)->latest('id')->sole();
        $this->assertNull($pemilik->refresh()->ko_role, 'Belum lunas: belum ada perubahan peran.');

        \App\Support\Pembelian::tandaiLunas($p, null);

        $this->assertSame('pengawas', $pemilik->refresh()->ko_role);
        $this->assertSame(User::ROLE_AUDITOR, $pemilik->audit_role);
    }

    #[Test]
    public function paket_yang_diberikan_admin_langsung_memberi_peran(): void
    {
        $c = Company::create(['name' => 'PT Kontrak VVIP', 'code' => 'KV', 'demo' => false]);
        $pemilik = $this->anggota($c->id);
        $c->forceFill(['pemilik_user_id' => $pemilik->id])->save();

        Siklus::berikan($c, Paket::kode(Paket::VVIP), 'kontrak', today()->addYear(), $this->admin(), 'Kontrak tahunan');

        $pemilik->refresh();
        $this->assertSame(User::ROLE_AUDITOR, $pemilik->audit_role);
        $this->assertSame('pengawas', $pemilik->ko_role);
    }

    #[Test]
    public function auditor_workspace_menyunting_tpkkp_perusahaannya_sendiri_saja(): void
    {
        // Penilaian bersama lama tanpa perusahaan — tidak boleh tersentuh.
        $bersama = TpkkpAssessment::withoutGlobalScopes()->create([
            'tahun' => (int) now()->year, 'judul' => 'Penilaian bersama', 'status' => 'draft',
            'scores' => [], 'roster' => [], 'profil' => [], 'tim' => [], 'programs' => [], 'jadwal' => [], 'sampling' => [],
        ]);
        $this->assertNull($bersama->company_id);

        $pemilik = $this->pelanggan('GOLD', Langganan::AKTIF, ['audit.tpkkp']);
        PeranWorkspace::selaraskan($pemilik->company);

        $this->actingAs($pemilik)->get('/tpkkp/profil')->assertOk()
            ->assertInertia(fn ($p) => $p->where('bisaSunting', true));
        $this->actingAs($pemilik)->post('/tpkkp/profil', ['judul' => 'SML PT Pelanggan', 'organisasi' => 'PT Pelanggan'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $milik = TpkkpAssessment::withoutGlobalScopes()->where('company_id', $pemilik->company_id)->sole();
        $this->assertSame('SML PT Pelanggan', $milik->judul);
        $this->assertSame('Penilaian bersama', $bersama->refresh()->judul);

        // Anggota tanpa peran auditor: membaca saja.
        $biasa = $this->anggota($pemilik->company_id);
        $this->actingAs($biasa)->post('/tpkkp/profil', ['judul' => 'Diubah anggota'])->assertForbidden();
        $this->assertSame('SML PT Pelanggan', $milik->refresh()->judul);
    }

    #[Test]
    public function pemilik_iup_menambah_iujp_lalu_auditinya_bergabung_dan_mengunggah_bukti(): void
    {
        $pemilik = $this->buatWorkspaceGold('IUP', 'PT Induk Tambang');
        $this->actingAs($pemilik)->get('/workspace/tim')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Workspace/Tim')->where('adaAudit', true)
                ->where('iujp.tampil', true)->where('iujp.batas', 3)->where('iujp.bolehTambah', true));

        $iujp = $this->tambahIujp($pemilik, 'PT Kontraktor Jaya');
        $this->assertSame(['IUJP', 'pjp', false, null], [$iujp->izin_type, $iujp->kategori, $iujp->demo, $iujp->pemilik_user_id]);
        // Objek pengguna baru = permintaan baru (jangkauan diingat per objek, sekali per permintaan).
        $pemilik = $pemilik->fresh();
        $this->assertContains($iujp->id, $pemilik->jangkauan());

        // Undangan langsung ke IUJP dengan peran auditi.
        $tamu = $this->bronze();
        $token = $this->undang($pemilik, $tamu->email, ['perusahaan_id' => $iujp->id, 'peran' => PeranWorkspace::AUDITI]);
        Mail::assertSent(SurelLangganan::class, fn ($m) => $m->hasTo(strtolower($tamu->email)) && str_contains($m->judul, 'PT Kontraktor Jaya'));

        $this->actingAs($tamu)->get("/undangan/{$token}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('undangan.workspace', 'PT Kontraktor Jaya')
                ->where('undangan.peran', PeranWorkspace::LABEL[PeranWorkspace::AUDITI]));
        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertRedirect(route('dashboard'));

        $tamu->refresh();
        $this->assertSame($iujp->id, $tamu->company_id);
        $this->assertSame(User::ROLE_AUDITI, $tamu->audit_role);
        Hak::lupakan();
        $this->assertSame(Hak::paket($pemilik)?->kode, Hak::paket($tamu)?->kode, 'IUJP terhubung memakai paket workspace induknya.');
        $this->assertTrue(Hak::boleh($tamu, 'audit.smkp'));

        // Auditor (pemilik) mengaudit IUJP-nya sendiri dan perusahaannya.
        $this->actingAs($pemilik)->post('/smkp', ['company_id' => $iujp->id, 'tahun' => 2026, 'status' => 'berjalan'])
            ->assertSessionHasNoErrors();
        $this->actingAs($pemilik)->post('/smkp', ['company_id' => $pemilik->company_id, 'tahun' => 2026, 'status' => 'berjalan'])
            ->assertSessionHasNoErrors();
        $audit = SmkpAudit::withoutGlobalScopes()->where('company_id', $iujp->id)->sole();
        $auditInduk = SmkpAudit::withoutGlobalScopes()->where('company_id', $pemilik->company_id)->sole();

        // Auditi melihat audit perusahaannya, mengunggah bukti, tetapi tidak membuat audit
        // dan tidak melihat audit pemegang IUP.
        Storage::fake('local');
        Hak::lupakan();
        $this->actingAs($tamu)->get("/smkp/{$audit->id}")->assertOk();
        $this->actingAs($tamu)->get("/smkp/{$auditInduk->id}")->assertNotFound();
        $this->actingAs($tamu)->get('/smkp/buat')->assertForbidden();
        $this->actingAs($tamu)->from("/smkp/{$audit->id}/bukti")->post("/smkp/{$audit->id}/bukti", [
            'kode' => 'II.2.1', 'berkas' => [UploadedFile::fake()->createWithContent('sop.pdf', self::PDF)],
        ])->assertSessionHasNoErrors();
        $this->assertSame(SmkpBukti::MENUNGGU, SmkpBukti::query()->where('audit_id', $audit->id)->sole()->status);

        // Kursi workspace menghitung anggota IUJP terhubung.
        $this->assertSame(2, Undangan::anggota($pemilik->company));
    }

    #[Test]
    public function anggota_iujp_tidak_melihat_tim_induk_maupun_iujp_lain(): void
    {
        $pemilik = $this->buatWorkspaceGold();
        $a = $this->tambahIujp($pemilik, 'PT Kontraktor Alfa');
        $b = $this->tambahIujp($pemilik, 'PT Kontraktor Beta');
        $alfa = $this->anggota($a->id);
        $beta = $this->anggota($b->id);
        $staf = $this->anggota($pemilik->company_id);

        $this->actingAs($alfa)->get('/workspace/tim')->assertOk()
            ->assertInertia(fn ($p) => $p->where('pemilik', false)
                ->where('anggota', fn ($daftar) => collect($daftar)->pluck('id')->all() === [$alfa->id])
                ->where('iujp.tampil', false)->where('iujp.daftar', [])->where('perusahaan', []));

        // Staf pemegang IUP melihat seluruh workspace beserta IUJP-nya.
        $this->actingAs($staf)->get('/workspace/tim')->assertOk()
            ->assertInertia(fn ($p) => $p->where('anggota', fn ($daftar) => collect($daftar)->pluck('id')->sort()->values()->all()
                === collect([$pemilik->id, $alfa->id, $beta->id, $staf->id])->sort()->values()->all()));

        // Bukan pemilik: tidak dapat mengelola apa pun.
        $this->actingAs($staf)->post('/workspace/tim/iujp', ['nama' => 'PT Liar'])->assertForbidden();
        $this->actingAs($staf)->post("/workspace/tim/anggota/{$alfa->id}/peran", ['peran' => 'auditor'])->assertForbidden();
        $this->actingAs($alfa)->post("/workspace/tim/iujp/{$b->id}/hapus")->assertForbidden();
    }

    #[Test]
    public function pemilik_menetapkan_peran_anggota_dengan_batas_auditi(): void
    {
        $pemilik = $this->pelanggan('GOLD');
        PeranWorkspace::selaraskan($pemilik->company);
        [$x, $y, $z] = [$this->anggota($pemilik->company_id), $this->anggota($pemilik->company_id), $this->anggota($pemilik->company_id)];
        $peran = fn (User $m, string $p) => $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$m->id}/peran", ['peran' => $p]);

        $peran($x, PeranWorkspace::AUDITOR)->assertSessionHas('ok');
        $this->assertSame(User::ROLE_AUDITOR, $x->refresh()->audit_role);
        $this->assertTrue($x->bisaAudit());

        $peran($y, PeranWorkspace::AUDITI)->assertSessionHas('ok');
        $peran($z, PeranWorkspace::AUDITI)->assertSessionHas('ok');
        $peran($x, PeranWorkspace::AUDITI)->assertSessionHas('galat');   // batas 2 auditi per perusahaan
        $this->assertSame(User::ROLE_AUDITOR, $x->refresh()->audit_role);

        $peran($y, PeranWorkspace::ANGGOTA)->assertSessionHas('ok');
        $this->assertNull($y->refresh()->audit_role);
        $peran($pemilik, PeranWorkspace::ANGGOTA)->assertSessionHas('galat');
        $this->assertSame(User::ROLE_AUDITOR, $pemilik->refresh()->audit_role);
        $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$x->id}/peran", ['peran' => 'admin'])->assertSessionHasErrors('peran');

        // Anggota workspace lain tidak terjangkau.
        $luar = $this->pelanggan('GOLD');
        $peran($luar, PeranWorkspace::AUDITOR)->assertNotFound();

        // Dikeluarkan: peran auditnya ikut dicabut.
        $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$x->id}/keluarkan")->assertSessionHas('ok');
        $x->refresh();
        $this->assertSame([$this->demo->id, null, null], [$x->company_id, $x->audit_role, $x->ko_role]);
    }

    #[Test]
    public function peran_tidak_dapat_ditetapkan_bila_paket_tanpa_modul_audit(): void
    {
        $pemilik = $this->pelanggan('SILVER', Langganan::AKTIF, []);
        $m = $this->anggota($pemilik->company_id);

        $this->actingAs($pemilik)->get('/workspace/tim')->assertInertia(fn ($p) => $p->where('adaAudit', false)
            ->where('anggota', fn ($d) => collect($d)->every(fn ($a) => $a['ubahPeran'] === null)));
        $this->actingAs($pemilik)->post("/workspace/tim/anggota/{$m->id}/peran", ['peran' => 'auditor'])->assertSessionHas('galat');
        $this->assertNull($m->refresh()->audit_role);
    }

    #[Test]
    public function kuota_iujp_dan_kursi_dihitung_lintas_iujp(): void
    {
        $pemilik = $this->pelanggan('SILVER');   // kuota.pengguna 3, kuota.iujp 1
        $pemilik->company->forceFill(['izin_type' => 'IUP'])->save();

        $iujp = $this->tambahIujp($pemilik, 'PT Kontraktor Satu');
        $this->actingAs($pemilik)->post('/workspace/tim/iujp', ['nama' => 'PT Kontraktor Dua'])->assertSessionHasErrors('nama');
        $this->assertSame(1, Company::query()->where('parent_id', $pemilik->company_id)->count());

        $this->anggota($iujp->id);                              // kursi 2: pemilik + anggota IUJP
        $this->undang($pemilik, 'calon@kontraktor.co.id');      // kursi 3: undangan berlaku
        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'lagi@kontraktor.co.id'])
            ->assertSessionHasErrors('email');

        // Workspace IUJP tidak dapat menambah IUJP terhubung.
        $kontraktor = $this->buatWorkspace('IUJP', 'PT Jasa Tambang');
        $this->actingAs($kontraktor)->post('/workspace/tim/iujp', ['nama' => 'PT Anak'])->assertSessionHas('galat');
        $this->actingAs($kontraktor)->get('/workspace/tim')->assertInertia(fn ($p) => $p->where('iujp.tampil', false));
    }

    #[Test]
    public function undangan_ke_perusahaan_di_luar_workspace_ditolak(): void
    {
        $pemilik = $this->buatWorkspace();
        $lain = $this->buatWorkspace('IUP', 'PT Tetangga');

        $this->actingAs($pemilik)->post('/workspace/tim/undang', ['email' => 'x@contoh.co.id', 'perusahaan_id' => $lain->company_id])
            ->assertSessionHasErrors('perusahaan_id');
        $this->assertSame(0, Undangan::query()->count());
    }

    #[Test]
    public function auditi_ketiga_di_iujp_masuk_sebagai_anggota_biasa(): void
    {
        $pemilik = $this->pelanggan('DIAMOND', Langganan::AKTIF, []);   // 30 kursi, 10 IUJP
        $pemilik->company->forceFill(['izin_type' => 'IUP'])->save();
        PeranWorkspace::selaraskan($pemilik->company);
        $iujp = $this->tambahIujp($pemilik, 'PT Kontraktor Ramai');
        foreach (range(1, User::MAKS_AUDITI) as $_) {
            $this->anggota($iujp->id)->forceFill(['audit_role' => User::ROLE_AUDITI])->save();
        }

        $tamu = $this->bronze();
        $token = $this->undang($pemilik, $tamu->email, ['perusahaan_id' => $iujp->id, 'peran' => PeranWorkspace::AUDITI]);
        $this->actingAs($tamu)->post("/undangan/{$token}/terima")->assertRedirect(route('dashboard'));

        $tamu->refresh();
        $this->assertSame($iujp->id, $tamu->company_id);
        $this->assertNull($tamu->audit_role);
        $this->assertStringContainsString('auditi aktif', (string) session('sukses'));
    }

    #[Test]
    public function iujp_dilepas_hanya_bila_kosong(): void
    {
        $pemilik = $this->buatWorkspaceGold();
        $berdata = $this->tambahIujp($pemilik, 'PT Sudah Diaudit');
        $kosong = $this->tambahIujp($pemilik, 'PT Belum Mulai');
        $berorang = $this->tambahIujp($pemilik, 'PT Ada Orangnya');

        SmkpAudit::withoutGlobalScopes()->create(['company_id' => $berdata->id, 'tahun' => 2026, 'status' => 'draft', 'tahap' => 1, 'hasil' => []]);
        $orang = $this->anggota($berorang->id);
        $this->undang($pemilik, 'calon@belum.co.id', ['perusahaan_id' => $kosong->id]);

        $this->actingAs($pemilik)->post("/workspace/tim/iujp/{$berdata->id}/hapus")->assertSessionHas('galat');
        $this->actingAs($pemilik)->post("/workspace/tim/iujp/{$berorang->id}/hapus")->assertSessionHas('galat');
        $this->assertNotNull(Company::query()->find($berdata->id));
        $this->assertSame($berorang->id, $orang->refresh()->company_id);

        $this->actingAs($pemilik)->post("/workspace/tim/iujp/{$kosong->id}/hapus")->assertSessionHas('ok');
        $this->assertNull(Company::query()->find($kosong->id));
        $this->assertSame(0, Undangan::query()->berlaku()->count(), 'Undangan ke IUJP yang dilepas ikut dibatalkan.');

        // Pemilik workspace lain tidak dapat melepas IUJP orang.
        $lain = $this->buatWorkspace('IUP', 'PT Tetangga');
        $this->actingAs($lain)->post("/workspace/tim/iujp/{$berorang->id}/hapus")->assertNotFound();
    }
}
