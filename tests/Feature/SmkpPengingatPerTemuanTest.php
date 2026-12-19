<?php

namespace Tests\Feature;

use App\Mail\PengingatTindakLanjut as SuratPengingat;
use App\Models\{ActivityLog, Company, Pengaturan, SmkpAudit, SmkpFinding, SmkpPengingat};
use App\Services\PengingatTindakLanjut;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Email pengingat per temuan (port DBEST #54) dan rekap & kirim pengingat
 * per PIC (port DBEST #53/#56): penerima pilihan auditor menggantikan atau
 * menambah akun auditi, sakelar per temuan, email satu PIC berlaku untuk
 * seluruh temuannya, dan calon penerima tidak membaca akun penyewa lain.
 */
class SmkpPengingatPerTemuanTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    private SmkpAudit $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $this->audit = SmkpAudit::withoutGlobalScopes()->create([
            'company_id' => $this->pjp->id, 'tahun' => 2026, 'status' => 'selesai', 'tahap' => 3, 'hasil' => [],
        ]);
    }

    private function temuan(array $isi = []): SmkpFinding
    {
        static $n = 0;
        $n++;

        return SmkpFinding::withoutGlobalScopes()->create($isi + [
            'audit_id' => $this->audit->id, 'nomor' => sprintf('KTS-%02d', $n), 'kode_kriteria' => 'II.2.'.$n, 'jenis' => 'minor',
            'uraian' => 'Identifikasi bahaya belum mencakup seluruh area kerja', 'status' => 'Open', 'target_selesai' => '2026-12-15',
        ]);
    }

    private function atur(SmkpFinding $t, array $penerima, bool $aktif = true): SmkpFinding
    {
        $t->penerima_pengingat = $penerima ?: null;
        $t->pengingat_aktif = $aktif;
        $t->save();

        return $t->refresh();
    }

    private function jalankan(string $tanggal): void
    {
        $this->travelTo(CarbonImmutable::parse($tanggal.' 07:15'));
        $this->artisan('smkp:pengingat-tindak-lanjut')->assertSuccessful();
    }

    public function test_rapikan_penerima_huruf_kecil_tanpa_ganda_dan_paling_banyak_sepuluh(): void
    {
        $daftar = [' PIC@Contoh.TEST ', 'pic@contoh.test', 'bukan-email', ['email' => 'B@contoh.test', 'nama' => str_repeat('x', 200), 'users_id' => '7']];
        for ($i = 0; $i < 15; $i++) $daftar[] = "orang{$i}@contoh.test";
        $r = SmkpFinding::rapikanPenerima($daftar);

        $this->assertCount(SmkpFinding::MAKS_PENERIMA, $r);
        $this->assertSame(['email' => 'pic@contoh.test', 'nama' => '', 'users_id' => null], $r[0]);
        $this->assertSame('b@contoh.test', $r[1]['email']);
        $this->assertSame(120, mb_strlen($r[1]['nama']));
        $this->assertSame(7, $r[1]['users_id']);
    }

    public function test_penerima_pilihan_menggantikan_akun_auditi_hanya_untuk_temuannya(): void
    {
        $a1 = $this->auditi($this->pjp);
        $t1 = $this->atur($this->temuan(), [['email' => 'pic@luar.test', 'nama' => 'PIC Luar']]);
        $t2 = $this->temuan();

        $this->jalankan('2026-10-15');
        Mail::assertSent(SuratPengingat::class, 2);
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => count($m->to) === 1 && $m->hasTo('pic@luar.test')
            && array_column($m->temuan, 'nomor') === [$t1->nomor] && $m->penerima[0]['peran'] === 'pilihan');
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => count($m->to) === 1 && $m->hasTo($a1->email)
            && array_column($m->temuan, 'nomor') === [$t2->nomor]);
        $this->assertSame('pic@luar.test', SmkpPengingat::where('finding_id', $t1->id)->value('penerima'));
        $this->assertSame($a1->email, SmkpPengingat::where('finding_id', $t2->id)->value('penerima'));
        $this->assertTrue(ActivityLog::where('module', 'pengingat')->where('detail', '2 email terkirim untuk 2 temuan')->exists());
    }

    public function test_mode_tambah_mengirim_ke_auditi_dan_penerima_pilihan(): void
    {
        Pengaturan::simpan([PengingatTindakLanjut::KUNCI_PILIHAN => 'tambah']);
        $a1 = $this->auditi($this->pjp);
        $t1 = $this->atur($this->temuan(), ['pic@luar.test']);
        $t2 = $this->temuan();

        $this->jalankan('2026-10-15');
        Mail::assertSent(SuratPengingat::class, 2);
        // Akun auditi menerima kedua temuan dalam satu email; penerima pilihan hanya temuannya.
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => $m->hasTo($a1->email) && !$m->hasTo('pic@luar.test')
            && array_column($m->temuan, 'nomor') === [$t1->nomor, $t2->nomor]);
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => $m->hasTo('pic@luar.test') && array_column($m->temuan, 'nomor') === [$t1->nomor]);
        $this->assertSame("pic@luar.test, {$a1->email}", SmkpPengingat::where('finding_id', $t1->id)->value('penerima'));
    }

    public function test_pengingat_yang_dimatikan_tidak_dikirim(): void
    {
        $this->auditi($this->pjp);
        $this->atur($this->temuan(), ['pic@luar.test'], false);

        $this->jalankan('2026-10-15');
        Mail::assertNothingSent();
        $this->assertSame(0, SmkpPengingat::count());
    }

    public function test_auditor_menetapkan_penerima_pada_formulir_temuan_tanpa_membaca_akun_penyewa_lain(): void
    {
        $a1 = $this->auditi($this->pjp);
        $luar = $this->auditi($this->sister);   // penyewa lain: tidak pernah jadi calon & namanya tidak dibaca
        $t = $this->temuan(['penanggung_jawab' => 'Budi']);
        $this->actingAs($this->auditor($this->induk));
        $isi = ['status' => 'Open', 'penanggung_jawab' => 'Budi', '_pengingat' => 1];

        $this->put("/smkp/{$this->audit->id}/temuan/{$t->id}", $isi + [
            'pengingat_ke' => ['  '.strtoupper($a1->email).' ', $luar->email, $a1->email], 'pengingat_aktif' => true,
        ])->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($p) => str_contains($p, 'Email pengingat ke '.strtolower($a1->email)));
        $t->refresh();
        $this->assertSame([
            ['email' => strtolower($a1->email), 'nama' => $a1->name, 'users_id' => $a1->id],
            ['email' => strtolower($luar->email), 'nama' => '', 'users_id' => null],
        ], $t->penerimaPengingat());
        $this->assertTrue($t->pengingatAktif());

        // Tanpa `_pengingat` (formulir lama) isian pengingat tidak tersentuh.
        $this->put("/smkp/{$this->audit->id}/temuan/{$t->id}", ['status' => 'Open'])->assertSessionHasNoErrors();
        $this->assertCount(2, $t->refresh()->penerimaPengingat());

        $this->put("/smkp/{$this->audit->id}/temuan/{$t->id}", $isi + ['pengingat_ke' => ['bukan email'], 'pengingat_aktif' => true])
            ->assertSessionHasErrors('pengingat_ke.0');
        $banyak = array_map(fn ($i) => "orang{$i}@contoh.test", range(1, SmkpFinding::MAKS_PENERIMA + 1));
        $this->put("/smkp/{$this->audit->id}/temuan/{$t->id}", $isi + ['pengingat_ke' => $banyak, 'pengingat_aktif' => true])
            ->assertSessionHasErrors('pengingat_ke');

        // Dikosongkan & dimatikan.
        $this->put("/smkp/{$this->audit->id}/temuan/{$t->id}", $isi + ['pengingat_ke' => [], 'pengingat_aktif' => false])
            ->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($p) => str_contains($p, 'Email pengingat dimatikan'));
        $t->refresh();
        $this->assertNull($t->penerima_pengingat);
        $this->assertFalse($t->pengingatAktif());
        $this->assertTrue(ActivityLog::where('module', 'smkp')->where('detail', 'like', '%email pengingat dimatikan%')->exists());

        // Calon penerima: auditi perusahaan audit & IUP induknya saja.
        $induk = $this->auditi($this->induk);
        $calon = array_column(app(PengingatTindakLanjut::class)->calonPenerima($this->audit->refresh()), 'email');
        $this->assertContains(strtolower($a1->email), $calon);
        $this->assertContains(strtolower($induk->email), $calon);
        $this->assertNotContains(strtolower($luar->email), $calon);
    }

    public function test_halaman_temuan_memuat_rekap_pic_untuk_semua_dan_penerima_hanya_untuk_auditor(): void
    {
        $a1 = $this->auditi($this->pjp);
        $this->temuan(['penanggung_jawab' => 'Budi  Santoso', 'target_selesai' => '2026-01-10']);
        $this->temuan(['penanggung_jawab' => 'budi santoso', 'status' => 'Closed', 'tanggal_selesai' => '2026-02-01']);
        $this->atur($this->temuan(['penanggung_jawab' => 'Ani']), ['ani@luar.test'], false);
        $this->temuan();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00'));

        $this->actingAs($this->auditor($this->induk))->get("/smkp/{$this->audit->id}/temuan")->assertOk()
            ->assertInertia(fn (Inertia $p) => $p
                ->where('pic.0.label', 'Budi Santoso')->where('pic.0.total', 2)->where('pic.0.terbuka', 1)
                ->where('pic.0.closed', 1)->where('pic.0.lewat', 1)
                ->where('pic.0.penerima', [$a1->email.' (Auditi)'])
                ->where('pic.1.label', 'Ani')->where('pic.1.mati', 1)->where('pic.1.penerima', [])
                ->where('pic.1.email.0.email', 'ani@luar.test')
                ->where('pic.2.kunci', '')->where('pic.2.label', 'PJ belum ditetapkan')
                ->where('pengingatInfo.mode', 'ganti')->where('pengingatInfo.maks', SmkpFinding::MAKS_PENERIMA)
                ->where('pengingatInfo.calon.0.email', strtolower($a1->email))
                ->where('temuan.2.pengingat.aktif', false));

        $this->actingAs($a1)->get("/smkp/{$this->audit->id}/temuan")->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->where('pengingatInfo', null)->where('temuan.0.pengingat', null)
                ->where('pic.0.total', 2)->where('pic.0.penerima', [])->where('pic.1.email', []));
    }

    public function test_email_per_pic_berlaku_untuk_seluruh_temuannya_dan_kirim_pengingat_sekarang(): void
    {
        $this->auditi($this->pjp);
        $b1 = $this->temuan(['penanggung_jawab' => 'Budi Santoso']);
        $b2 = $this->temuan(['penanggung_jawab' => 'budi  santoso', 'status' => 'Closed', 'tanggal_selesai' => '2026-02-01']);
        $this->atur($this->temuan(['penanggung_jawab' => 'Ani']), [], false);
        $this->actingAs($this->auditor($this->induk));
        $url = "/smkp/{$this->audit->id}/temuan";

        $this->post("{$url}/penerima-pic", ['pic' => 'BUDI SANTOSO', 'pengingat_ke' => ['PIC@Luar.test']])
            ->assertSessionHas('ok', fn ($p) => str_contains($p, 'berlaku untuk 2 temuannya'));
        $this->assertSame(['pic@luar.test'], array_column($b1->refresh()->penerimaPengingat(), 'email'));
        $this->assertSame(['pic@luar.test'], array_column($b2->refresh()->penerimaPengingat(), 'email'));
        $this->post("{$url}/penerima-pic", ['pic' => 'Tidak Ada'])->assertSessionHas('galat');

        $this->post("{$url}/pengingat-pic", ['pic' => 'Budi Santoso'])->assertSessionHas('ok', fn ($p) => str_contains($p, '1 email pengingat terkirim untuk 1 temuan PIC Budi Santoso'));
        Mail::assertSent(SuratPengingat::class, 1);
        Mail::assertSent(SuratPengingat::class, function (SuratPengingat $m) use ($b1) {
            $m->assertSeeInHtml('Budi Santoso');

            return $m->hasTo('pic@luar.test') && $m->pic === 'Budi Santoso' && array_column($m->temuan, 'nomor') === [$b1->nomor]
                && $m->temuan[0]['jadwal'] === 'Dikirim auditor' && str_contains($m->envelope()->subject, 'PIC Budi Santoso');
        });
        $this->assertSame(0, SmkpPengingat::count());   // kiriman manual bukan jadwal

        $this->post("{$url}/pengingat-pic", ['pic' => 'Ani'])->assertSessionHas('ok', fn ($p) => str_contains($p, 'dimatikan'));
        Mail::assertSent(SuratPengingat::class, 1);

        // Kosongkan: kembali ke akun auditi.
        $this->post("{$url}/penerima-pic", ['pic' => 'Budi Santoso', 'pengingat_ke' => []])->assertSessionHas('ok', fn ($p) => str_contains($p, 'akun auditi'));
        $this->assertNull($b1->refresh()->penerima_pengingat);

        config(['mail.default' => 'log']);
        $this->post("{$url}/pengingat-pic", ['pic' => 'Budi Santoso'])->assertSessionHas('galat');
        Mail::assertSent(SuratPengingat::class, 1);

        // Auditi tidak dapat memakai rekap PIC.
        $this->actingAs($this->auditi($this->pjp))->post("{$url}/pengingat-pic", ['pic' => 'Budi Santoso'])->assertForbidden();
    }

    public function test_perusahaan_demo_tidak_dikirimi_pengingat_pic(): void
    {
        $this->pjp->forceFill(['demo' => true])->save();
        $this->auditi($this->pjp);
        $this->temuan(['penanggung_jawab' => 'Budi']);

        $this->actingAs($this->auditor($this->induk))->post("/smkp/{$this->audit->id}/temuan/pengingat-pic", ['pic' => 'Budi'])
            ->assertSessionHas('galat', fn ($p) => str_contains($p, 'demo'));
        Mail::assertNothingSent();
    }

    public function test_admin_mengatur_mode_penerima_pilihan_dan_melihat_pengingat_per_temuan(): void
    {
        $t = $this->atur($this->temuan(['penanggung_jawab' => 'Budi']), [['email' => 'pic@luar.test', 'nama' => 'PIC Luar']]);
        $this->temuan();
        $this->actingAs($this->admin());

        $this->post(route('admin.pengingat.simpan'), ['aktif' => 1, 'jadwal' => '2b,1b', 'mode' => 'lain'])->assertSessionHasErrors('mode');
        $this->post(route('admin.pengingat.simpan'), ['aktif' => 1, 'jadwal' => '2b,1b', 'mode' => 'tambah'])->assertSessionHasNoErrors();
        $this->assertSame('tambah', PengingatTindakLanjut::modePilihan());
        // Formulir lama tanpa `mode` tidak mengubahnya.
        $this->post(route('admin.pengingat.simpan'), ['aktif' => 1, 'jadwal' => '1b'])->assertSessionHasNoErrors();
        $this->assertSame('tambah', PengingatTindakLanjut::modePilihan());

        $this->get(route('admin.pengingat'))->assertOk()->assertInertia(fn (Inertia $p) => $p
            ->where('pengingat.mode', 'tambah')->has('pengingat.modePilihan.ganti')
            ->has('perTemuan', 1)->where('perTemuan.0.temuan', $t->nomor)->where('perTemuan.0.pic', 'Budi')
            ->where('perTemuan.0.penerima', ['PIC Luar <pic@luar.test>'])->where('perTemuan.0.aktif', true));
    }
}
