<?php

namespace Tests\Feature;

use App\Mail\PengingatTindakLanjut as SuratPengingat;
use App\Models\{ActivityLog, Pengaturan, SmkpAudit, SmkpFinding, SmkpPengingat};
use App\Services\PengingatTindakLanjut;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Update 98 (DBEST #53/#54): email pengingat dipilih per temuan, sakelar
 * pengingat per temuan, rekap penanggung jawab, dan kirim pengingat seketika
 * untuk satu penanggung jawab.
 */
class PengingatPerTemuanTest extends TestCase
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
            'company_id' => $this->induk->id, 'tahun' => 2026, 'status' => 'berjalan', 'tahap' => 3,
            'ketua_auditor' => 'Ketua Uji', 'hasil' => [],
        ]);
    }

    private function temuan(string $nomor, array $isi = []): SmkpFinding
    {
        return SmkpFinding::withoutGlobalScopes()->create($isi + [
            'audit_id' => $this->audit->id, 'nomor' => $nomor, 'kode_kriteria' => 'II.2.1', 'jenis' => 'minor',
            'uraian' => 'Identifikasi bahaya belum mencakup seluruh area kerja', 'status' => 'Open', 'target_selesai' => '2026-12-15',
        ]);
    }

    private function jalankan(string $tanggal): void
    {
        $this->travelTo(CarbonImmutable::parse($tanggal.' 07:15'));
        $this->artisan('smkp:pengingat-tindak-lanjut')->assertSuccessful();
    }

    public function test_email_pilihan_menggantikan_atau_ditambahkan_ke_akun_auditi(): void
    {
        $auditi = $this->auditi($this->induk);
        $this->temuan('KTS-01', ['penerima_pengingat' => ['pj.tambang@contoh.test']]);
        $this->temuan('KTS-02');

        // Bawaan "ganti": temuan berpilihan hanya ke email pilihannya.
        $this->jalankan('2026-10-15');
        Mail::assertSent(SuratPengingat::class, 2);
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => count($m->to) === 1 && $m->hasTo('pj.tambang@contoh.test')
            && count($m->temuan) === 1 && $m->temuan[0]['nomor'] === 'KTS-01');
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => count($m->to) === 1 && $m->hasTo($auditi->email)
            && count($m->temuan) === 1 && $m->temuan[0]['nomor'] === 'KTS-02');

        // "tambah": email pilihan ditambahkan ke akun auditi, satu email untuk keduanya.
        SmkpPengingat::query()->delete();
        Mail::fake();
        Pengaturan::simpan([PengingatTindakLanjut::KUNCI_PILIHAN => 'tambah']);
        $this->jalankan('2026-10-16');
        Mail::assertSent(SuratPengingat::class, 2);
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => count($m->to) === 2 && $m->hasTo($auditi->email) && $m->hasTo('pj.tambang@contoh.test'));
    }

    public function test_pengingat_temuan_yang_dimatikan_dilewati(): void
    {
        $this->auditi($this->induk);
        $this->temuan('KTS-01', ['pengingat_aktif' => false]);

        $this->jalankan('2026-10-15');
        Mail::assertNothingSent();
        $this->assertSame(0, SmkpPengingat::count());
    }

    public function test_auditor_menyimpan_email_pengingat_dan_validasinya(): void
    {
        $u = $this->auditor($this->induk);
        $t = $this->temuan('KTS-01');
        $url = "/smkp/{$this->audit->id}/temuan/{$t->id}";

        $this->actingAs($u)->put($url, [
            'status' => 'Open', 'penerima_pengingat' => [' PJ.Tambang@Contoh.test ', 'pj.tambang@contoh.test', 'k3@contoh.test'], 'pengingat_aktif' => false,
        ])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame(['pj.tambang@contoh.test', 'k3@contoh.test'], $t->penerima_pengingat);
        $this->assertFalse($t->pengingat_aktif);

        $this->actingAs($u)->put($url, ['status' => 'Open', 'penerima_pengingat' => ['bukan email']])->assertSessionHasErrors('penerima_pengingat.0');
        $this->actingAs($u)->put($url, ['status' => 'Open', 'penerima_pengingat' => array_map(fn ($i) => "u{$i}@contoh.test", range(1, 11))])
            ->assertSessionHasErrors('penerima_pengingat');

        $this->actingAs($u)->put($url, ['status' => 'Open', 'penerima_pengingat' => []])->assertSessionHasNoErrors();
        $this->assertNull($t->refresh()->penerima_pengingat);
    }

    public function test_rekap_penanggung_jawab_dan_kirim_pengingat_seketika(): void
    {
        $auditi = $this->auditi($this->induk);
        $u = $this->auditor($this->induk);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00'));
        $this->temuan('KTS-01', ['penanggung_jawab' => 'Kepala Teknik Tambang']);
        $this->temuan('KTS-02', ['penanggung_jawab' => ' kepala  teknik tambang', 'target_selesai' => '2027-02-01', 'penerima_pengingat' => ['ktt@contoh.test']]);
        $this->temuan('KTS-03', ['penanggung_jawab' => 'Kepala Teknik Tambang', 'status' => 'Closed']);
        $this->temuan('KTS-04', ['pengingat_aktif' => false]);

        $this->actingAs($u)->get("/smkp/{$this->audit->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->where('rekapPic.0.kunci', 'kepala teknik tambang')
            ->where('rekapPic.0.jumlah', 3)->where('rekapPic.0.terbuka', 2)->where('rekapPic.0.lewat', 1)
            ->where('rekapPic.0.terdekat', '2026-12-15')
            ->where('rekapPic.0.penerima', [$auditi->email, 'ktt@contoh.test'])
            ->where('rekapPic.1.kunci', '-')->where('rekapPic.1.nama', 'Belum ditetapkan')->where('rekapPic.1.mati', 1)
            ->where('pengingat.mode', 'ganti')->where('pengingat.calon', fn ($c) => collect($c)->pluck('email')->contains($auditi->email)));

        // Auditi melihat rekap tanpa pilihan penerima.
        $this->actingAs($auditi)->get("/smkp/{$this->audit->id}/temuan")->assertInertia(fn (Inertia $p) => $p
            ->has('rekapPic', 2)->where('pengingat', null));

        $this->actingAs($u)->post("/smkp/{$this->audit->id}/temuan/pengingat-pic", ['pic' => 'kepala teknik tambang'])
            ->assertSessionHas('ok');
        Mail::assertSent(SuratPengingat::class, 2);
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => $m->manual && $m->hasTo('ktt@contoh.test') && $m->temuan[0]['nomor'] === 'KTS-02');
        Mail::assertSent(SuratPengingat::class, fn (SuratPengingat $m) => $m->manual && $m->hasTo($auditi->email) && $m->temuan[0]['nomor'] === 'KTS-01');
        $this->assertSame(0, SmkpPengingat::count(), 'Kiriman manual tidak mengubah jadwal pengingat otomatis.');
        $this->assertTrue(ActivityLog::where('module', 'pengingat')->where('action', 'Kirim pengingat SMKP')->exists());

        // Semua temuan terbuka tanpa PIC dimatikan: tidak ada yang dikirim.
        $this->actingAs($u)->post("/smkp/{$this->audit->id}/temuan/pengingat-pic", ['pic' => '-'])->assertSessionHas('galat');
        Mail::assertSent(SuratPengingat::class, 2);

        // Auditi tidak dapat mengirim pengingat.
        $this->actingAs($auditi)->post("/smkp/{$this->audit->id}/temuan/pengingat-pic", ['pic' => '-'])->assertForbidden();
    }

    public function test_pengingat_setelah_lewat_batas_waktu_tiap_n_hari_paling_banyak_m_kali(): void
    {
        $this->auditi($this->induk);
        $t = $this->temuan('KTS-01', ['target_selesai' => '2026-11-01']);

        // Bawaan mati: target lewat tidak diingatkan.
        $this->jalankan('2026-11-08');
        Mail::assertNothingSent();

        Pengaturan::simpan([PengingatTindakLanjut::KUNCI_LEWAT => json_encode(['aktif' => true, 'tiap' => 7, 'maks' => 2])]);
        $this->jalankan('2026-11-07');
        Mail::assertNothingSent();
        $this->jalankan('2026-11-08');
        Mail::assertSent(SuratPengingat::class, 1);
        Mail::assertSent(SuratPengingat::class, function (SuratPengingat $m) {
            $m->assertSeeInHtml('lewat 7 hari');

            return $m->temuan[0]['jadwal'] === 'Lewat 7 hari' && str_contains($m->envelope()->subject, 'melewati batas waktu');
        });
        // Jadwal sebelum target yang tidak terkirim tidak menyusul setelah target lewat.
        $this->assertSame(['L1'], $t->pengingat()->pluck('jadwal')->all());

        $this->jalankan('2026-11-08');
        Mail::assertSent(SuratPengingat::class, 1);
        $this->jalankan('2026-11-15');
        Mail::assertSent(SuratPengingat::class, 2);
        $this->jalankan('2026-11-22');
        Mail::assertSent(SuratPengingat::class, 2, 'Paling banyak 2 kali.');

        // Temuan ditutup tidak diingatkan lagi.
        $t2 = $this->temuan('KTS-02', ['target_selesai' => '2026-11-20', 'status' => 'Closed']);
        $this->jalankan('2026-11-27');
        Mail::assertSent(SuratPengingat::class, 2);
        $this->assertSame(0, $t2->pengingat()->count());
    }

    public function test_pratinjau_memuat_pengingat_lewat_batas_waktu(): void
    {
        $this->auditi($this->induk);
        $this->temuan('KTS-01', ['target_selesai' => '2026-11-01']);
        Pengaturan::simpan([PengingatTindakLanjut::KUNCI_LEWAT => json_encode(['aktif' => true, 'tiap' => 14, 'maks' => 3])]);
        $this->travelTo(CarbonImmutable::parse('2026-11-10 09:00'));

        $m = app(PengingatTindakLanjut::class)->mendatang();
        $this->assertSame([['2026-11-15', 'Lewat 14 hari'], ['2026-11-29', 'Lewat 28 hari'], ['2026-12-13', 'Lewat 42 hari']],
            array_map(fn ($x) => [$x['tanggal'], $x['jadwal']], $m));
    }

    public function test_admin_menyimpan_mode_email_pilihan(): void
    {
        $this->actingAs($this->admin())->post('/admin/pengingat', ['aktif' => true, 'jadwal' => '2b,1b', 'mode' => 'tambah'])
            ->assertSessionHasNoErrors();
        $this->assertSame('tambah', PengingatTindakLanjut::modePilihan());

        $this->actingAs($this->admin())->post('/admin/pengingat', ['aktif' => true, 'jadwal' => '2b', 'mode' => 'lain'])
            ->assertSessionHasErrors('mode');

        $this->actingAs($this->admin())->post('/admin/pengingat', ['aktif' => true, 'jadwal' => '2b', 'lewat_aktif' => true, 'lewat_tiap' => 14, 'lewat_maks' => 6])
            ->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($p) => str_contains($p, 'tiap 14 hari setelah lewat batas waktu (paling banyak 6 kali)'));
        $this->assertSame(['aktif' => true, 'tiap' => 14, 'maks' => 6], PengingatTindakLanjut::lewat());
        $this->actingAs($this->admin())->post('/admin/pengingat', ['aktif' => true, 'jadwal' => '2b', 'lewat_tiap' => 5])
            ->assertSessionHasErrors('lewat_tiap');
        $this->actingAs($this->admin())->post('/admin/pengingat', ['aktif' => true, 'jadwal' => '2b', 'lewat_maks' => 13])
            ->assertSessionHasErrors('lewat_maks');
    }
}
