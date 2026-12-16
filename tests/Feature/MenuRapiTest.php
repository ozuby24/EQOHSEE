<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\DataGrup;
use Tests\TestCase;

/**
 * Susunan menu Update 53: Dashboard, Personalia, Administrasi, dan LMS.
 *
 * Yang dijaga di sini adalah keluhan aslinya — halaman yang dibuka dari
 * satu tempat mendarat di bilah samping modul yang salah (paling sering
 * Learning Center), dan halaman admin yang hanya dapat dicapai lewat
 * tombol di dalam halaman lain.
 */
class MenuRapiTest extends TestCase
{
    use RefreshDatabase, DataGrup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanGrup();
    }

    private function biasa(): User
    {
        return User::factory()->create(['company_id' => $this->induk->id, 'email_verified_at' => now()]);
    }

    /** @return array<string,string> label => url */
    private function butir(User $u, string $alamat): array
    {
        $res = $this->actingAs($u)->get($alamat);
        $res->assertOk();

        $hasil = [];
        foreach ($res->viewData('page')['props']['menu']['grup'] as $g) {
            foreach ($g['butir'] as $b) $hasil[$b['label']] = $b['url'];
        }

        return $hasil;
    }

    private function kunci(User $u, string $alamat): string
    {
        $res = $this->actingAs($u)->get($alamat);
        $res->assertOk();

        return $res->viewData('page')['props']['menu']['kunci'];
    }

    public function test_tiap_butir_menu_menunjuk_rute_yang_ada(): void
    {
        $hilang = [];
        foreach (Menu::all() as $kunci => $m) {
            foreach ($m['groups'] as $butir) {
                foreach ($butir as $b) {
                    if (! Route::has($b[1])) $hilang[] = "{$kunci}: {$b[0]} ({$b[1]})";
                }
            }
        }

        $this->assertSame([], $hilang, 'Butir menu menunjuk rute yang tidak ada.');
    }

    /** Halaman situs & akun tidak lagi jatuh ke bilah Learning Center. */
    public function test_halaman_situs_dan_akun_memilih_modul_yang_benar(): void
    {
        $u = $this->biasa();

        $this->assertSame('dasbor', $this->kunci($u, '/news'));
        $this->assertSame('dasbor', $this->kunci($u, '/bantuan'));
        $this->assertSame('personalia', $this->kunci($u, '/profile'));
        $this->assertSame('personalia', $this->kunci($u, '/akun/perangkat'));
        $this->assertSame('personalia', $this->kunci($u, '/akun/dua-faktor'));

        // Learning Center tetap untuk kursus.
        $this->assertSame('lms', $this->kunci($u, '/lms'));
        $this->assertSame('lms', $this->kunci($u, '/courses'));
    }

    public function test_dashboard_dan_personalia_membawa_menu_barunya(): void
    {
        $u = $this->biasa();

        $dasbor = $this->butir($u, '/dashboard');
        $this->assertArrayHasKey('Berita & Pengumuman', $dasbor);
        $this->assertArrayHasKey('Bantuan & Asisten', $dasbor);

        $personalia = $this->butir($u, '/personalia');
        foreach (['Kata Sandi & Akun', 'Verifikasi Dua Langkah', 'Perangkat Saya'] as $l) {
            $this->assertArrayHasKey($l, $personalia);
        }

        // Berita tidak lagi di Learning Center.
        $this->assertArrayNotHasKey('Berita', $this->butir($u, '/lms'));
    }

    public function test_administrasi_memuat_seluruh_halaman_admin(): void
    {
        // Superadmin melihat seluruh butir, termasuk Keamanan, Backup, Superadmin.
        $admin = $this->superadmin();
        $menu = $this->butir($admin, '/admin/system');

        foreach (['Pusat Kendali', 'Kelola Pengguna', 'Kelola Perusahaan', 'Aturan Akses Audit',
                  'Penanda Tangan', 'Penetapan Pemilik', 'Ringkasan Monetisasi', 'Pembayaran & Iklan',
                  'Kupon Promo', 'Iklan & Sponsor', 'Kotak Bantuan Masuk', 'Pengingat Tindak Lanjut',
                  'Diagnosa Sistem', 'Keamanan & Jaringan', 'Integrasi AI'] as $l) {
            $this->assertArrayHasKey($l, $menu, "Butir {$l} tidak ada di Administrasi.");
        }

        /* Setiap halaman GET di bawah /admin tanpa parameter harus punya
           butir — itu inti keluhannya: halaman yang hanya dapat ditemukan
           lewat tombol di dalam halaman lain. Unduhan dan formulir
           (create/edit) dikecualikan: keduanya dibuka dari daftarnya. */
        $alamatMenu = array_map(fn ($u) => parse_url($u, PHP_URL_PATH), array_values($menu));
        $yatim = [];
        foreach (Route::getRoutes() as $r) {
            if (! in_array('GET', $r->methods(), true)) continue;
            $nama = (string) $r->getName();
            if (! str_starts_with($nama, 'admin.')) continue;
            if (str_contains($r->uri(), '{') || str_ends_with($nama, '.create')) continue;

            $jalur = '/'.trim($r->uri(), '/');
            if (! in_array($jalur, $alamatMenu, true)) $yatim[] = $nama;
        }

        $this->assertSame([], $yatim, 'Halaman admin tanpa butir menu: '.implode(', ', $yatim));
    }

    public function test_halaman_admin_berbilah_administrasi(): void
    {
        $admin = $this->superadmin();

        foreach (['/admin/system', '/admin/system/diagnosa', '/admin/ai', '/admin/keamanan',
                  '/admin/pemilik', '/admin/pengingat', '/admin/kupon', '/admin/monetisasi',
                  '/admin/monetisasi/pengaturan', '/admin/iklan', '/admin/akses-audit',
                  '/bantuan/masuk'] as $alamat) {
            $this->assertSame('admin', $this->kunci($admin, $alamat), "{$alamat} tidak bersampul Administrasi.");
        }
    }

    public function test_butir_menyala_tepat_satu_di_subhalaman_admin(): void
    {
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get('/admin/monetisasi/pengaturan')->assertOk();

        $nyala = [];
        foreach ($res->viewData('page')['props']['menu']['grup'] as $g) {
            foreach ($g['butir'] as $b) if ($b['aktif']) $nyala[] = $b['label'];
        }

        $this->assertSame(['Pembayaran & Iklan'], $nyala);
    }

    public function test_bukan_admin_tidak_melihat_administrasi(): void
    {
        $u = $this->biasa();
        $modul = array_column($this->actingAs($u)->get('/dashboard')->viewData('page')['props']['menu']['modul'], 'kunci');

        $this->assertNotContains('admin', $modul);
        $this->actingAs($u)->get('/admin/system')->assertForbidden();
        $this->actingAs($u)->get('/bantuan/masuk')->assertForbidden();
    }

    public function test_butir_ke_modul_lain_diberi_tanda(): void
    {
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get('/smkp')->assertOk();

        $tanda = [];
        foreach ($res->viewData('page')['props']['menu']['grup'] as $g) {
            foreach ($g['butir'] as $b) $tanda[$b['label']] = $b['modulLain'];
        }

        $this->assertSame('Administrasi', $tanda['Aturan Akses Audit']);
        $this->assertNull($tanda['Daftar Audit']);
    }

    public function test_jalur_dipetakan_sama_dengan_alamat_yang_dibuka(): void
    {
        $this->assertSame('dasbor', Menu::modulUntukJalur('/dashboard'));
        $this->assertSame('dasbor', Menu::modulUntukJalur('/news'));
        $this->assertSame('admin', Menu::modulUntukJalur('/bantuan/masuk'));
        $this->assertSame('personalia', Menu::modulUntukJalur('/akun/perangkat'));
        $this->assertSame('hazrep', Menu::modulUntukJalur('/hazard/buat'));
        // Tanpa pola yang cocok: null, bukan cadangan Learning Center.
        $this->assertNull(Menu::modulUntukJalur('/harga'));
    }
}
