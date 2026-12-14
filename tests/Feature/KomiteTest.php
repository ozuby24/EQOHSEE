<?php

namespace Tests\Feature;

use App\Models\{Company, TindakLanjut, User};
use App\Models\Komite\{Anggota, Hadir, Keputusan, Masukan, P5m, Rapat, Topik};
use App\Support\Komite\Kepatuhan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Komite KP & P5M (Update 63).
 *
 * Yang paling dijaga: notulis tidak dapat mengesahkan notulennya sendiri
 * dan hanya ketua komite aktif (atau admin) yang dapat mengesahkan,
 * keputusan rapat dan masukan P5M yang perlu tindakan menjadi tindak
 * lanjut, notulen tanpa peserta hadir tidak dapat diajukan, dan data
 * perusahaan lain tidak terlihat.
 */
class KomiteTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $notulis;
    private User $ketua;
    private User $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang Komite']);
        $this->notulis = User::factory()->create(['company_id' => $this->c->id]);
        $this->ketua   = User::factory()->create(['company_id' => $this->c->id]);
        $this->lain    = User::factory()->create(['company_id' => $this->c->id]);
    }

    private function susunan(): void
    {
        $this->actingAs($this->notulis);
        $this->post(route('komite.anggota.simpan'), [
            'user_id' => $this->ketua->id, 'peran' => 'ketua', 'unsur' => 'manajemen', 'mulai' => now()->subYear()->toDateString(),
        ])->assertRedirect();
        $this->post(route('komite.anggota.simpan'), [
            'nama' => 'Wakil Pekerja', 'peran' => 'anggota', 'unsur' => 'pekerja', 'mulai' => now()->subYear()->toDateString(),
        ])->assertRedirect();
    }

    private function rapat(): Rapat
    {
        $this->actingAs($this->notulis)->post(route('komite.rapat.simpan'), [
            'jenis' => 'rutin', 'rencana_tanggal' => now()->toDateString(),
        ])->assertRedirect();

        return Rapat::query()->latest('id')->firstOrFail();
    }

    public function test_halaman_utama_modul_terbuka(): void
    {
        $this->actingAs($this->notulis);

        foreach (['komite.index' => 'Komite/Dasbor', 'komite.anggota' => 'Komite/Anggota', 'komite.rapat' => 'Komite/Rapat',
                  'komite.p5m' => 'Komite/P5m', 'komite.p5m.baru' => 'Komite/P5mBaru', 'komite.topik' => 'Komite/Topik',
                  'komite.cetak' => 'Print/KomiteSusunan', 'komite.p5m.cetak' => 'Print/P5mRekap'] as $rute => $komponen) {
            $this->get(route($rute))->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }
    }

    public function test_anggota_mengambil_nama_dari_akun(): void
    {
        $this->susunan();

        $ketua = Anggota::query()->where('peran', 'ketua')->firstOrFail();
        $this->assertSame($this->ketua->name, $ketua->nama);
        $this->assertSame(2, Anggota::query()->aktif()->count());

        $this->post(route('komite.anggota.simpan'), ['peran' => 'anggota', 'unsur' => 'pekerja', 'mulai' => now()->toDateString()])
            ->assertSessionHasErrors('nama');
    }

    public function test_program_rapat_tidak_menggandakan_bulan(): void
    {
        $tahun = now()->year;
        $this->actingAs($this->notulis)->post(route('komite.rapat.program'), ['tahun' => $tahun, 'tanggal' => 10])->assertRedirect();
        $this->assertSame(12, Rapat::query()->count());
        $this->assertSame("RPT/{$tahun}/001", Rapat::query()->orderBy('id')->first()->kode);

        $this->post(route('komite.rapat.program'), ['tahun' => $tahun, 'tanggal' => 10])->assertRedirect();
        $this->assertSame(12, Rapat::query()->count(), 'Bulan yang sudah punya rapat rutin tidak dijadwalkan ulang.');
    }

    public function test_keputusan_menjadi_tindak_lanjut_dan_wajib_pic(): void
    {
        $r = $this->rapat();

        $this->post(route('komite.rapat.keputusan', $r->id), ['uraian' => 'Pasang rambu', 'target' => now()->addWeek()->toDateString()])
            ->assertSessionHasErrors('pic');

        $this->post(route('komite.rapat.keputusan', $r->id), [
            'uraian' => 'Pasang rambu jarak beriring', 'pic' => 'Dept Head Mining', 'target' => now()->addWeek()->toDateString(),
        ])->assertRedirect();

        $k = Keputusan::query()->firstOrFail();
        $this->assertNotNull($k->tindak_lanjut_id);
        $tl = TindakLanjut::query()->findOrFail($k->tindak_lanjut_id);
        $this->assertSame('komite', $tl->modul);
        $this->assertSame('Dept Head Mining', $tl->penanggung_jawab);
        $this->assertSame(Rapat::BERLANGSUNG, $r->fresh()->status);
    }

    public function test_alur_ajukan_dan_sahkan(): void
    {
        $this->susunan();
        $r = $this->rapat();

        $this->actingAs($this->notulis)->patch(route('komite.rapat.notulen.simpan', $r->id), [
            'tanggal' => now()->toDateString(), 'agenda' => ['Kinerja K3'], 'pembahasan' => 'Dua nearmiss di jalan angkut.',
        ])->assertRedirect();

        $this->post(route('komite.rapat.ajukan', $r->id))->assertSessionHas('galat');
        $this->assertSame(Rapat::BERLANGSUNG, $r->fresh()->status, 'Notulen tanpa peserta hadir tidak boleh diajukan.');

        $ketua = Anggota::query()->where('peran', 'ketua')->firstOrFail();
        $this->post(route('komite.rapat.hadir', $r->id), ['hadir' => [
            ['anggota_id' => $ketua->id, 'nama' => $ketua->nama, 'hadir' => true],
            ['anggota_id' => null, 'nama' => 'Tamu', 'hadir' => true, 'keterangan' => 'Tamu'],
        ]])->assertRedirect();
        $this->assertSame(2, Hadir::query()->count());
        $this->assertFalse(Kepatuhan::kuorum($r->fresh()), 'Satu dari dua anggota hadir bukan kuorum.');

        $this->post(route('komite.rapat.ajukan', $r->id))->assertSessionHas('ok');
        $this->assertSame(Rapat::MENUNGGU, $r->fresh()->status);

        $this->patch(route('komite.rapat.notulen.simpan', $r->id), ['tanggal' => now()->toDateString()])->assertStatus(423);
        $this->post(route('komite.rapat.sahkan', $r->id))->assertForbidden();
        $this->actingAs($this->lain)->post(route('komite.rapat.sahkan', $r->id))->assertForbidden();

        $this->actingAs($this->ketua)->post(route('komite.rapat.sahkan', $r->id))->assertRedirect();
        $r->refresh();
        $this->assertSame(Rapat::DISAHKAN, $r->status);
        $this->assertSame($this->ketua->id, $r->disahkan_oleh);

        $this->get(route('komite.rapat.cetak', $r->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Print/KomiteNotulen')->where('draf', false));
    }

    public function test_ketua_yang_juga_notulis_tidak_dapat_mengesahkan(): void
    {
        $this->susunan();
        $this->actingAs($this->ketua)->post(route('komite.rapat.simpan'), ['jenis' => 'khusus', 'rencana_tanggal' => now()->toDateString()]);
        $r = Rapat::query()->firstOrFail();
        $this->patch(route('komite.rapat.notulen.simpan', $r->id), ['tanggal' => now()->toDateString(), 'pembahasan' => 'Isi']);
        $this->post(route('komite.rapat.hadir', $r->id), ['hadir' => [['nama' => 'Peserta', 'hadir' => true]]]);
        $this->post(route('komite.rapat.ajukan', $r->id))->assertSessionHas('ok');

        $this->post(route('komite.rapat.sahkan', $r->id))->assertForbidden();
    }

    public function test_revisi_mengembalikan_ke_notulis(): void
    {
        $this->susunan();
        $r = $this->rapat();
        $this->actingAs($this->notulis);
        $this->patch(route('komite.rapat.notulen.simpan', $r->id), ['tanggal' => now()->toDateString(), 'pembahasan' => 'Isi']);
        $this->post(route('komite.rapat.hadir', $r->id), ['hadir' => [['nama' => 'Peserta', 'hadir' => true]]]);
        $this->post(route('komite.rapat.ajukan', $r->id));

        $this->actingAs($this->ketua)->post(route('komite.rapat.revisi', $r->id), ['catatan' => 'Lengkapi agenda.'])->assertRedirect();
        $r->refresh();
        $this->assertSame(Rapat::BERLANGSUNG, $r->status);
        $this->assertSame('Lengkapi agenda.', $r->catatan_revisi);
    }

    public function test_p5m_menyimpan_hadir_dan_masukan(): void
    {
        $this->actingAs($this->notulis)->post(route('komite.p5m.simpan'), [
            'tanggal' => now()->toDateString(), 'shift' => 'siang', 'regu_nama' => 'Regu A', 'topik' => 'Jarak beriring',
            'hadir' => [['nama' => 'Andi', 'hadir' => true], ['nama' => 'Budi', 'hadir' => false], ['nama' => 'Cahyo', 'hadir' => true]],
            'masukan' => [
                ['uraian' => 'Retakan di tepi jenjang', 'jenis' => 'bahaya', 'perlu_tindakan' => true],
                ['uraian' => 'Usul tambah kipas', 'jenis' => 'usulan', 'perlu_tindakan' => false],
            ],
        ])->assertRedirect();

        $p = P5m::query()->firstOrFail();
        $this->assertSame('P5M/'.now()->year.'/0001', $p->kode);
        $this->assertSame(2, $p->jumlah_hadir);
        $this->assertSame(3, $p->jumlah_regu);
        $this->assertSame(1, TindakLanjut::query()->where('modul', 'komite')->count());
        $this->assertSame('tinggi', Masukan::query()->where('jenis', 'bahaya')->firstOrFail()->tindakLanjut->prioritas);

        $this->get(route('komite.p5m.rincian', $p->id))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->component('Komite/P5mRincian')->where('masukan.0.urlHazard', fn ($u) => str_contains((string) $u, 'deskripsi=')));
    }

    public function test_p5m_tanpa_peserta_ditolak_dan_tanggal_depan_ditolak(): void
    {
        $this->actingAs($this->notulis)->post(route('komite.p5m.simpan'), ['tanggal' => now()->toDateString(), 'topik' => 'Topik'])
            ->assertSessionHasErrors('jumlah_hadir');
        $this->post(route('komite.p5m.simpan'), ['tanggal' => now()->addDay()->toDateString(), 'topik' => 'Topik', 'jumlah_hadir' => 5])
            ->assertSessionHasErrors('tanggal');
        $this->assertSame(0, P5m::query()->count());
    }

    public function test_hanya_pembuat_atau_admin_yang_menghapus_p5m(): void
    {
        $this->actingAs($this->notulis)->post(route('komite.p5m.simpan'), ['tanggal' => now()->toDateString(), 'topik' => 'Topik', 'jumlah_hadir' => 4]);
        $p = P5m::query()->firstOrFail();

        $this->actingAs($this->lain)->delete(route('komite.p5m.hapus', $p->id))->assertForbidden();
        $this->actingAs($this->notulis)->delete(route('komite.p5m.hapus', $p->id))->assertRedirect(route('komite.p5m'));
        $this->assertSame(0, P5m::query()->count());
    }

    public function test_topik_perusahaan_dan_formulir_hazard_terisi(): void
    {
        $this->actingAs($this->notulis)->post(route('komite.topik.simpan'), ['judul' => 'Jarak beriring', 'bulan' => now()->month])->assertRedirect();
        $this->assertSame(1, Topik::query()->count());

        $this->get(route('komite.p5m.baru'))->assertInertia(fn (Assert $p) => $p->where('topik.0.label', 'Jarak beriring'));

        $this->get(route('hazard.create', ['deskripsi' => 'Retakan di tepi jenjang']))
            ->assertInertia(fn (Assert $p) => $p->where('awal.deskripsi', 'Retakan di tepi jenjang'));
    }

    public function test_data_perusahaan_lain_tidak_terlihat(): void
    {
        $r = $this->rapat();
        $orangLain = User::factory()->create(['company_id' => Company::create(['name' => 'Tambang Lain'])->id]);

        $this->actingAs($orangLain)->get(route('komite.rapat'))->assertInertia(fn (Assert $p) => $p->has('rapat', 0));
        $this->get(route('komite.rapat.notulen', $r->id))->assertNotFound();
        $this->post(route('komite.rapat.keputusan', $r->id), ['uraian' => 'x', 'pic' => 'y', 'target' => now()->toDateString()])->assertNotFound();
    }
}
