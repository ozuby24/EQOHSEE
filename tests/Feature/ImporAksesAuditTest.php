<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, AksesAudit, User};
use App\Support\ImporAksesAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Inertia;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Impor akun massal Aturan Akses Audit (port DBEST #24): urai daftar
 * tempel, cocokkan perusahaan, pratinjau tanpa menulis, lalu jalankan.
 */
class ImporAksesAuditTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    public function test_urai_daftar_mengambil_email_per_perusahaan_dan_peran(): void
    {
        $e = ImporAksesAudit::urai("PT Jasa Uji\n- Auditor : satu@contoh.test / sandi123\n- Auditee :\n  dua@contoh.test, tiga@contoh.test\n\nPT Induk Uji\nAuditee - empat@contoh.test\nlima@contoh.test\nAuditor\n");

        $this->assertSame(['satu', 'dua', 'tiga', 'empat', 'lima'], array_map(fn ($x) => strstr($x['email'], '@', true), $e));
        $this->assertSame(['auditor', 'pengunggah', 'pengunggah', 'pengunggah', 'pengunggah'], array_column($e, 'peran'));
        $this->assertSame('PT Jasa Uji', $e[0]['label']);
        $this->assertSame('PT Induk Uji', $e[3]['label']);
        $this->assertNull($e[0]['galat']);

        // Tanpa perusahaan atau tanpa peran: entri ditandai galat.
        $g = ImporAksesAudit::urai("enam@contoh.test\nPT Jasa Uji\ntujuh@contoh.test");
        $this->assertSame('Nama perusahaan belum disebut sebelum e-mail ini.', $g[0]['galat']);
        $this->assertStringContainsString('Peran', $g[1]['galat']);
    }

    public function test_cocokkan_kode_nama_singkatan_dan_singkatan_longgar(): void
    {
        $d = [
            ['kunci' => 1, 'nama' => 'PT Gemilang Sinergi Baru', 'kode' => 'XY'],
            ['kunci' => 2, 'nama' => 'PT Dwimakmur Primatamas', 'kode' => ''],
            ['kunci' => 3, 'nama' => 'PT Demo Tambang Nusantara', 'kode' => 'DTN'],
        ];
        $this->assertSame([1], ImporAksesAudit::cocokkan('XY', $d));
        $this->assertSame([1], ImporAksesAudit::cocokkan('PT GSB', $d));
        $this->assertSame([2], ImporAksesAudit::cocokkan('Dwimakmur', $d));
        $this->assertSame([2], ImporAksesAudit::cocokkan('DMP', $d));
        $this->assertSame([3], ImporAksesAudit::cocokkan('pt. dtn', $d));
        $this->assertSame([], ImporAksesAudit::cocokkan('Lain Sekali', $d));
        $this->assertSame('Budi Santoso', ImporAksesAudit::namaDariEmail('budi.santoso@contoh.test'));
    }

    public function test_pratinjau_tidak_menulis_apa_pun(): void
    {
        $this->siapkanGrup();
        $jumlahAkun = User::count();

        $this->actingAs($this->admin())->post('/admin/akses-audit/impor', [
            'daftar' => "PT Jasa Uji\nAuditee: baru@contoh.test", 'langkah' => 'pratinjau',
        ])->assertRedirect('/admin/akses-audit');

        $this->assertSame($jumlahAkun + 1, User::count()); // hanya admin penguji
        $this->assertSame(0, AksesAudit::count());

        $this->get('/admin/akses-audit')->assertInertia(fn (Inertia $p) => $p
            ->where('impor.tahap', 'pratinjau')
            ->where('impor.baris.0.status', 'buat')
            ->where('impor.kelompok.0.pilih', $this->pjp->id));
    }

    public function test_jalankan_membuat_akun_dan_penugasan_serta_melewati_yang_tidak_boleh(): void
    {
        $this->siapkanGrup();
        $adm = $this->admin();
        $lama = $this->auditor($this->induk);
        $bukanAuditor = $this->auditi($this->induk);
        $pengunggahJu = $this->auditi($this->pjp);
        AksesAudit::create(['company_id' => $this->pjp->id, 'user_id' => $pengunggahJu->id, 'peran' => AksesAudit::PENGUNGGAH]);

        $daftar = "PT Jasa Uji\n"
            ."Auditor: {$lama->email}, auditor.baru@contoh.test, {$bukanAuditor->email}, {$adm->email}, {$pengunggahJu->email}\n"
            ."Auditee: auditi.baru@contoh.test\n"
            ."PT Tidak Terdaftar\nAuditee: hilang@contoh.test\n";

        // Akun baru tanpa sandi ditolak.
        $this->actingAs($adm)->post('/admin/akses-audit/impor', ['daftar' => $daftar, 'langkah' => 'jalankan'])
            ->assertSessionHasErrors('sandi');
        $this->assertSame(0, User::where('email', 'auditor.baru@contoh.test')->count());

        $this->post('/admin/akses-audit/impor', ['daftar' => $daftar, 'langkah' => 'jalankan', 'sandi' => 'SandiAwal123'])
            ->assertRedirect('/admin/akses-audit')->assertSessionHas('ok');

        $baru = User::where('email', 'auditor.baru@contoh.test')->firstOrFail();
        $this->assertSame(User::ROLE_AUDITOR, $baru->audit_role);
        $this->assertNull($baru->company_id);
        $this->assertFalse((bool) $baru->is_admin);
        $this->assertSame('Auditor Baru', $baru->name);
        $this->assertTrue(Hash::check('SandiAwal123', $baru->password));

        $auditiBaru = User::where('email', 'auditi.baru@contoh.test')->firstOrFail();
        $this->assertSame(User::ROLE_AUDITI, $auditiBaru->audit_role);
        $this->assertSame($this->pjp->id, (int) $auditiBaru->company_id);

        $peran = fn (User $u) => AksesAudit::where('company_id', $this->pjp->id)->where('user_id', $u->id)->value('peran');
        $this->assertSame('auditor', $peran($lama));
        $this->assertSame('auditor', $peran($baru));
        $this->assertSame('pengunggah', $peran($auditiBaru));
        $this->assertNull($peran($bukanAuditor));
        $this->assertNull($peran($adm));
        $this->assertSame('pengunggah', $peran($pengunggahJu)); // independensi: tidak menjadi auditor
        $this->assertSame(0, User::where('email', 'hilang@contoh.test')->count());

        // Jejak "Buat pengguna" per akun baru, dikenali Perisai Akun.
        $this->assertSame(1, ActivityLog::where('action', 'Buat pengguna')->where('detail', 'like', '%(auditor.baru@contoh.test)%')->count());

        $this->get('/admin/akses-audit')->assertInertia(fn (Inertia $p) => $p
            ->where('impor.tahap', 'hasil')
            ->where('impor.jumlah.dibuat', 2)
            ->where('impor.jumlah.ditetapkan', 3)
            ->where('impor.jumlah.dilewati', 4));
    }

    public function test_kuota_auditi_dan_perusahaan_yang_dipilih_admin(): void
    {
        $this->siapkanGrup();
        $adm = $this->admin();
        for ($i = 0; $i < User::MAKS_AUDITI - 1; $i++) $this->auditi($this->pjp);

        $daftar = "Kontraktor JU\nAuditee: a1@contoh.test, a2@contoh.test";
        $r = $this->actingAs($adm)->post('/admin/akses-audit/impor', [
            'daftar' => $daftar, 'langkah' => 'jalankan', 'sandi' => 'SandiAwal123',
            'peta' => [ImporAksesAudit::kunciLabel('Kontraktor JU') => $this->pjp->id],
        ]);
        $r->assertRedirect('/admin/akses-audit');

        $this->assertSame(1, User::where('email', 'a1@contoh.test')->count());
        $this->assertSame(0, User::where('email', 'a2@contoh.test')->count());
        $this->assertSame(User::MAKS_AUDITI, User::where('company_id', $this->pjp->id)->where('audit_role', User::ROLE_AUDITI)->count());
    }

    public function test_hanya_administrator(): void
    {
        $this->siapkanGrup();
        $this->actingAs($this->auditor())->post('/admin/akses-audit/impor', ['daftar' => "PT Jasa Uji\nAuditee: x@contoh.test", 'langkah' => 'pratinjau'])
            ->assertForbidden();
    }
}
