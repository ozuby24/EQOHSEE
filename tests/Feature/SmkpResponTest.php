<?php

namespace Tests\Feature;

use App\Models\SmkpAudit;
use App\Support\{Smkp, SmkpAutosimpan, SmkpRespon, SmkpTtd};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Respon Manajemen audit SMKP (port DBEST #24): teks bawaan dari data audit,
 * simpanan hanya bagian yang diubah, penanda tangan auditi saja (PJO pada
 * IUJP, KTT atau PTL pada IUP), izin sunting, cetak surat, dan simpan otomatis.
 */
class SmkpResponTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
    }

    private function audit($c = null, array $isi = []): SmkpAudit
    {
        return SmkpAudit::withoutGlobalScopes()->create([
            'company_id' => ($c ?? $this->induk)->id, 'tahun' => 2026, 'status' => 'berjalan', 'tahap' => 3,
            'ketua_auditor' => 'Ketua Uji', 'tanggal_mulai' => '2026-06-03', 'tanggal_selesai' => '2026-06-05',
        ] + $isi);
    }

    public function test_teks_bawaan_disusun_dari_data_audit(): void
    {
        $this->induk->update(['ktt' => 'Bambang Uji']);
        $a = $this->audit();
        $b = SmkpRespon::bawaan($a->fresh());

        $this->assertStringContainsString('Pada tanggal 03 Juni 2026 sampai dengan 05 Juni 2026 PT Induk Uji telah melaksanakan', $b['pembuka']);
        // Belum ada butir dinilai: pengantar tidak menyebut nilai capaian.
        $this->assertStringStartsWith('Terhadap proses dan hasil Audit Internal SMKP Minerba tersebut', $b['pengantar']);
        $this->assertCount(3, $b['butir']);
        $this->assertSame(['Yth. Direksi PT Induk Uji; dan', 'Arsip.'], $b['tembusan']);
        $this->assertSame(['Bambang Uji', SmkpTtd::KTT], [$b['nama'], $b['jabatan']]);

        // Setelah dinilai: pengantar memuat persentase capaian; elemen temuan terbanyak disebut.
        $sub = Smkp::elemen()[0]['sub'][0];
        $butir = Smkp::butirSub($sub)[0];
        $a->update(['hasil' => [$butir['kode'] => ['v' => (int) $butir['maks']]]]);
        $a->findings()->create(['kode_kriteria' => 'I.1', 'jenis' => 'minor', 'uraian' => 'Uji', 'status' => 'Open']);
        $b = SmkpRespon::bawaan($a->fresh());
        $this->assertMatchesRegularExpression('/yang mana pencapaiannya adalah \d{1,3},\d{2}%, maka respon Manajemen PT Induk Uji/', $b['pengantar']);
        $this->assertStringContainsString('khususnya dalam '.Smkp::elemen()[0]['nama'], $b['butir'][1]);
    }

    public function test_penanda_tangan_hanya_auditi_pjo_ktt_atau_ptl(): void
    {
        $this->pjp->update(['pjo' => 'Pjo Uji']);
        $this->assertSame(['kunci' => 'pjo', 'jabatan' => SmkpTtd::PJO, 'nama' => 'Pjo Uji'], SmkpRespon::penandaTangan($this->audit($this->pjp)->fresh()));
        $this->assertSame('ktt', SmkpRespon::penandaTangan($this->audit()->fresh())['kunci']);

        // Pemegang IUP khusus pengolahan dan/atau pemurnian: PTL.
        $this->sister->update(['izin_type' => 'IUP Operasi Produksi khusus Pengolahan dan/atau Pemurnian', 'ktt' => 'Ptl Uji']);
        $this->assertSame(['kunci' => 'ktt', 'jabatan' => SmkpTtd::PTL, 'nama' => 'Ptl Uji'], SmkpRespon::penandaTangan($this->audit($this->sister)->fresh()));
    }

    public function test_simpan_hanya_menyimpan_bagian_yang_diubah(): void
    {
        $this->induk->update(['ktt' => 'Bambang Uji']);
        $a = $this->audit();
        $b = SmkpRespon::bawaan($a->fresh());

        $this->actingAs($this->auditor())->post("/smkp/{$a->id}/respon", [
            // Pembuka sama dengan bawaan meski spasinya berbeda: tetap mengikuti teks bawaan.
            'pembuka' => str_replace('. ', ".  \n", $b['pembuka']),
            'pengantar' => $b['pengantar'],
            'butir' => $b['butir'],
            'penutup' => 'Demikian tanggapan kami.',
            'nama' => $b['nama'], 'jabatan' => $b['jabatan'],
            'tempat' => 'Ternate', 'tanggal' => '2026-06-20',
            'tembusan' => [], 'tembusan_ada' => true,
        ])->assertRedirect("/smkp/{$a->id}/respon")->assertSessionHas('ok', 'Respon Manajemen tersimpan.');

        $r = $a->fresh()->respon;
        $this->assertSame(['', '', 'Demikian tanggapan kami.', '', ''], [$r['pembuka'], $r['pengantar'], $r['penutup'], $r['nama'], $r['jabatan']]);
        $this->assertSame([[], []], [$r['butir'], $r['tembusan']]);
        $this->assertTrue($r['tanpa_tembusan']);

        $i = SmkpRespon::isian($a->fresh());
        $this->assertSame([], $i['tembusan']);
        $this->assertSame(['pembuka', 'pengantar', 'nama', 'jabatan', 'butir'], $i['otomatis']);
        $this->assertSame(['Ternate', '2026-06-20', true], [$i['tempat'], $i['tanggal'], $i['disimpan']]);
        $this->assertSame(['Tersimpan', true], SmkpRespon::status($a->fresh()));

        // Nama penanda tangan berganti di profil: surat ikut berganti karena bagian itu tidak diubah.
        $this->induk->update(['ktt' => 'Citra Uji']);
        $this->assertSame('Citra Uji', SmkpRespon::isian($a->fresh())['nama']);
    }

    public function test_validasi_dan_izin_sunting(): void
    {
        $a = $this->audit();
        $this->actingAs($this->auditor())->post("/smkp/{$a->id}/respon", ['tanggal' => '20-06-2026', 'butir' => array_fill(0, 16, 'x')])
            ->assertSessionHasErrors(['tanggal', 'butir']);

        // Auditi perusahaan itu boleh mengisi tanggapan manajemennya.
        $this->actingAs($this->auditi($this->induk))->post("/smkp/{$a->id}/respon", ['penutup' => 'Tanggapan auditi.'])
            ->assertRedirect("/smkp/{$a->id}/respon");
        $this->assertSame('Tanggapan auditi.', $a->fresh()->respon['penutup']);

        // Auditi perusahaan lain tidak melihat audit ini.
        $this->actingAs($this->auditi($this->sister))->get("/smkp/{$a->id}/respon")->assertNotFound();
        $this->actingAs($this->auditi($this->sister))->post("/smkp/{$a->id}/respon", ['penutup' => 'x'])->assertNotFound();
    }

    public function test_halaman_isian_dan_cetak_surat(): void
    {
        $this->pjp->update(['pjo' => 'Pjo Uji', 'address' => "Jl. Contoh No. 1\nKota Uji", 'theme_color' => '#0f766e']);
        $a = $this->audit($this->pjp);
        $u = $this->auditor($this->pjp);

        $this->actingAs($u)->get("/smkp/{$a->id}/respon")->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->component('Smkp/Respon')
                ->where('penanda.kunci', 'pjo')
                ->where('isian.nama', 'Pjo Uji')
                ->where('isian.disimpan', false)
                ->where('status', ['teks' => 'Teks bawaan, belum ditinjau', 'siap' => false])
                ->where('judul.0', 'Respon Manajemen PT Jasa Uji')
                ->has('saran.evaluasi')->has('saran.temuan')
                ->where('bisaSunting', true));

        $this->actingAs($u)->get("/smkp/{$a->id}/respon/cetak")->assertOk()
            ->assertInertia(fn (Inertia $p) => $p->component('Print/Smkp/ResponManajemen')
                ->where('pihak.kunci', 'pjo')
                ->where('pihak.jabatan', SmkpTtd::PJO)
                ->where('pihak.tempat', '……………, ……………………')
                ->where('kaki', [
                    ['t' => 'PT Jasa Uji', 'tebal' => true, 'warna' => '#0F766E'],
                    ['t' => 'Jl. Contoh No. 1', 'warna' => '#64748B'],
                    ['t' => 'Kota Uji', 'warna' => '#64748B'],
                ])
                ->where('kurang', [])
                ->has('isi.butir', 3)->has('isi.tembusan', 2));
    }

    public function test_simpan_otomatis_menjawab_json(): void
    {
        $a = $this->audit();
        $versi = SmkpAutosimpan::versi($a->fresh(), 'respon');

        $this->actingAs($this->auditor())->postJson("/smkp/{$a->id}/respon", ['penutup' => 'Otomatis.', '_versi' => $versi, '_sunting' => 'tabA'], ['X-Autosimpan' => '1'])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('Otomatis.', $a->fresh()->respon['penutup']);
        $this->assertNotSame($versi, SmkpAutosimpan::versi($a->fresh(), 'respon'));
    }
}
