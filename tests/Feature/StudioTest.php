<?php

namespace Tests\Feature;

use App\Models\{AiKreditPakai, Company, Document, User};
use App\Models\Studio\{Bagian, Dokumen, Saran};
use App\Support\{Ai, AiPenyedia};
use App\Support\Studio\{Kelengkapan, Template};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Studio Dokumen (Update 58).
 *
 * Yang paling dijaga: usulan AI tidak pernah langsung menjadi isi,
 * dokumen dengan temuan kritis tidak dapat diajukan, penyusun tidak
 * dapat memeriksa atau mengesahkan dokumennya sendiri, pengesahan
 * menulis ke register ISO & Dokumen, kredit AI dipotong hanya bila AI
 * berhasil, dan draf perusahaan lain tidak terlihat.
 */
class StudioTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;
    private User $penyusun;
    private User $pemeriksa;
    private User $pengesah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'Tambang Studio']);
        $this->penyusun  = User::factory()->create(['company_id' => $this->c->id]);
        $this->pemeriksa = User::factory()->create(['company_id' => $this->c->id]);
        $this->pengesah  = User::factory()->create(['company_id' => $this->c->id]);
    }

    private function buat(string $jenis = 'jsea', string $judul = 'Penggantian ban HD785'): Dokumen
    {
        $this->actingAs($this->penyusun)->post(route('studio.simpan'), [
            'jenis' => $jenis, 'judul' => $judul, 'departemen' => 'Mining Operation', 'pakai_ai' => false,
        ])->assertRedirect();

        return Dokumen::query()->latest('id')->firstOrFail();
    }

    private function isiJsea(Dokumen $d): void
    {
        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'pekerjaan']), ['teks' => 'Ganti ban belakang HD785 di workshop.'])->assertRedirect();
        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'apd']), ['teks' => 'Helm, sepatu keselamatan, sarung tangan, kacamata.'])->assertRedirect();
        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'langkah']), ['baris' => [
            ['langkah' => 'Parkir unit dan pasang LOTO', 'bahaya' => 'Unit bergerak', 'lingkungan' => '', 'pengendalian' => 'Pasang LOTO dan ganjal roda', 'pj' => 'Mekanik'],
        ]])->assertRedirect();
    }

    private function aiGemini(): void
    {
        Ai::simpanKunci(AiPenyedia::GEMINI, 'kunci-uji-gemini-123456');
        Ai::simpanPengaturan(AiPenyedia::GEMINI, 'gemini-flash-latest', null);
    }

    private function jawabGemini(array $isi): array
    {
        return ['candidates' => [[
            'content' => ['parts' => [['text' => json_encode($isi, JSON_UNESCAPED_UNICODE)]]],
            'finishReason' => 'STOP',
        ]]];
    }

    public function test_draf_baru_berisi_bagian_template_dan_bernomor(): void
    {
        $d = $this->buat('sop', 'Pengoperasian Settling Pond');

        $this->assertSame(Dokumen::DRAF, $d->status);
        $this->assertSame($this->c->id, $d->company_id);
        $this->assertStringStartsWith('SOP/', $d->kode);
        $this->assertSame(
            array_column(Template::semua()['sop']['bagian'], 'kunci'),
            Bagian::query()->where('dokumen_id', $d->id)->orderBy('urutan')->pluck('kunci')->all(),
        );

        $this->get(route('studio.edit', $d->id))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Studio/Editor')
            ->where('d.kode', $d->kode)
            ->where('boleh.ajukan', false)
            ->has('bagian', count(Template::semua()['sop']['bagian'])));
    }

    public function test_temuan_kritis_menahan_pengajuan(): void
    {
        $d = $this->buat('jsea');

        $this->post(route('studio.ajukan', $d->id))->assertRedirect()->assertSessionHas('galat');
        $this->assertSame(Dokumen::DRAF, $d->fresh()->status);

        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'langkah']), ['baris' => [
            ['langkah' => 'Angkat ban', 'bahaya' => '', 'lingkungan' => '', 'pengendalian' => '', 'pj' => ''],
        ]]);
        $p = Kelengkapan::periksa($d->fresh()->load('bagian'));
        $this->assertFalse($p['bolehAjukan']);
        $this->assertTrue(collect($p['temuan'])->contains(fn ($t) => str_contains($t['uraian'], 'belum punya bahaya')));
    }

    public function test_alur_ajukan_paraf_sahkan_menulis_register(): void
    {
        $d = $this->buat('jsea');
        $this->isiJsea($d);

        $this->post(route('studio.ajukan', $d->id))->assertSessionHas('ok');
        $this->assertSame(Dokumen::DIAJUKAN, $d->fresh()->status);

        // Isi terkunci selama ditinjau.
        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'pekerjaan']), ['teks' => 'ubah'])->assertStatus(423);

        // Penyusun tidak dapat memeriksa dokumennya sendiri.
        $this->post(route('studio.paraf', $d->id))->assertForbidden();

        $this->actingAs($this->pemeriksa)->post(route('studio.paraf', $d->id))->assertSessionHas('ok');
        $this->assertSame(Dokumen::DIPERIKSA, $d->fresh()->status);

        $this->actingAs($this->penyusun)->post(route('studio.sahkan', $d->id))->assertForbidden();

        $this->actingAs($this->pengesah)->post(route('studio.sahkan', $d->id))->assertSessionHas('ok');

        $d->refresh();
        $this->assertSame(Dokumen::TERBIT, $d->status);
        $this->assertNotNull($d->document_id);

        $reg = Document::query()->findOrFail($d->document_id);
        $this->assertSame($d->kode, $reg->kode);
        $this->assertSame($this->c->id, $reg->company_id);
        $this->assertNotNull($reg->tanggal_tinjau);

        $this->get(route('studio.cetak', $d->id))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Print/Studio')
            ->where('draf', false)
            ->has('dok')
            ->where('pengesahan.0.nama', $this->penyusun->name));
    }

    public function test_pemeriksa_dapat_mengembalikan_dengan_catatan(): void
    {
        $d = $this->buat('jsea');
        $this->isiJsea($d);
        $this->post(route('studio.ajukan', $d->id));

        $this->actingAs($this->pemeriksa)->post(route('studio.revisi', $d->id), ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->post(route('studio.revisi', $d->id), ['catatan' => 'Tambahkan langkah pemeriksaan tekanan ban.'])->assertSessionHas('ok');

        $d->refresh();
        $this->assertSame(Dokumen::DRAF, $d->status);
        $this->assertSame('Tambahkan langkah pemeriksaan tekanan ban.', $d->catatan_revisi);
    }

    public function test_usulan_ai_menunggu_keputusan_dan_kredit_tercatat(): void
    {
        $this->aiGemini();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->jawabGemini([
            'teks' => 'Mengganti ban belakang HD785 di workshop Pit 2 oleh tim mekanik.',
            'alasan' => 'Menyebut lokasi dan pelaksana.',
            'perlu_cek' => ['Pastikan nama workshop benar.'],
        ]))]);

        $d = $this->buat('jsea');

        $this->post(route('studio.ai', $d->id), ['aksi' => 'lengkapi', 'kunci' => 'pekerjaan'])->assertSessionHas('ok');

        $s = Saran::query()->where('dokumen_id', $d->id)->firstOrFail();
        $this->assertSame(Saran::BARU, $s->status);
        $this->assertSame(['Pastikan nama workshop benar.'], $s->perlu_cek);

        // Belum menjadi isi sebelum diterima.
        $this->assertTrue(Bagian::query()->where('dokumen_id', $d->id)->where('kunci', 'pekerjaan')->firstOrFail()->kosong());

        $this->assertSame(1, (int) AiKreditPakai::query()->where('modul', 'studio')->sum('kredit'));

        $this->post(route('studio.saran', ['saran' => $s->id, 'putusan' => 'terima']))->assertSessionHas('ok');

        $b = Bagian::query()->where('dokumen_id', $d->id)->where('kunci', 'pekerjaan')->firstOrFail();
        $this->assertSame('Mengganti ban belakang HD785 di workshop Pit 2 oleh tim mekanik.', $b->teks);
        $this->assertSame('ai', $b->asal);
        $this->assertSame(Saran::DITERIMA, $s->fresh()->status);
    }

    public function test_jawaban_ai_gagal_tidak_memotong_kredit(): void
    {
        $this->aiGemini();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->jawabGemini(['teks' => '']))]);

        $d = $this->buat('jsea');

        $this->post(route('studio.ai', $d->id), ['aksi' => 'lengkapi', 'kunci' => 'pekerjaan'])->assertSessionHas('galat');

        $this->assertSame(0, Saran::query()->count());
        $this->assertSame(0, AiKreditPakai::query()->count());
    }

    public function test_tanpa_ai_aktif_draf_tetap_dapat_dibuat(): void
    {
        $this->actingAs($this->penyusun)->post(route('studio.simpan'), [
            'jenis' => 'ik', 'judul' => 'Pengisian bahan bakar', 'pakai_ai' => true,
        ])->assertRedirect()->assertSessionHas('galat');

        $this->assertSame(1, Dokumen::query()->count());
    }

    public function test_draf_perusahaan_lain_tidak_terlihat(): void
    {
        $d = $this->buat('jsea');

        $lain = Company::create(['name' => 'Tambang Lain']);
        $orang = User::factory()->create(['company_id' => $lain->id]);

        $this->actingAs($orang)->get(route('studio.edit', $d->id))->assertNotFound();
        $this->get(route('studio.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Studio/Index')
            ->has('dokumen', 0));
    }

    public function test_turunan_sop_menjadi_draf_jsea(): void
    {
        $d = $this->buat('sop', 'Pengoperasian Settling Pond');
        $this->patch(route('studio.bagian', ['dok' => $d->id, 'kunci' => 'prosedur']), ['baris' => [
            ['aktivitas' => 'Periksa level air', 'penjelasan' => '', 'dokumen' => '', 'pic' => 'Supervisor'],
        ]]);

        $this->post(route('studio.turunan', $d->id))->assertRedirect();

        $j = Dokumen::query()->where('induk_id', $d->id)->firstOrFail();
        $this->assertSame('jsea', $j->jenis);
        $langkah = Bagian::query()->where('dokumen_id', $j->id)->where('kunci', 'langkah')->firstOrFail();
        $this->assertSame('Periksa level air', $langkah->baris[0]['langkah']);
        $this->assertSame('Supervisor', $langkah->baris[0]['pj']);
    }
}
