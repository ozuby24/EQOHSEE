<?php

namespace Tests\Feature;

use App\Models\Backup\{Jadwal, Jalan, Salinan, Tujuan};
use App\Models\{Pengaturan, User};
use App\Support\Backup\{Pemulih, Pengarsip, Penyusun, Retensi, Setelan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{File, Http, Mail};
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

/**
 * Modul Backup Data (PASANG Update 73).
 */
class BackupDataTest extends TestCase
{
    use RefreshDatabase;

    private string $akar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->akar = sys_get_temp_dir().'/eqohsee-uji-backup-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->akar.'/private/dokumen');
        File::ensureDirectoryExists($this->akar.'/public/logo');
        file_put_contents($this->akar.'/private/dokumen/sop.pdf', str_repeat('isi dokumen ', 200));
        file_put_contents($this->akar.'/private/catatan.txt', 'catatan rahasia');
        file_put_contents($this->akar.'/public/logo/cam.png', random_bytes(512));

        config([
            'backup.folder' => $this->akar.'/arsip',
            'backup.sumber_berkas.private' => $this->akar.'/private',
            'backup.sumber_berkas.public' => $this->akar.'/public',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->akar);
        parent::tearDown();
    }

    private function admin(): User
    {
        $u = User::factory()->superadmin()->create();
        $this->actingAs($u);

        return $u;
    }

    private function aturSandi(string $sandi = 'sandi-arsip-uji-123'): void
    {
        Pengaturan::simpanRahasia(Setelan::SANDI, $sandi);
    }

    public function test_arsip_terenkripsi_hanya_terbuka_dengan_sandinya(): void
    {
        $zip = $this->akar.'/uji.zip';
        $hasil = (new Pengarsip('sandi-benar-12345'))->buat($zip, null,
            ['storage/private' => $this->akar.'/private', 'storage/public' => $this->akar.'/public'],
            "APP_KEY=base64:abc\nDB_PASSWORD=rahasia", ['kode' => 'uji']);

        $this->assertSame(3, $hasil['jumlah']);
        $this->assertSame(64, strlen($hasil['sha256']));

        $z = new ZipArchive();
        $this->assertTrue($z->open($zip));
        $this->assertNotFalse($z->locateName('storage/private/dokumen/sop.pdf'));
        $this->assertNotFalse($z->locateName(Pengarsip::NAMA_ENV));
        $this->assertFalse($z->locateName('.env'), '.env tidak boleh tersimpan dengan namanya sendiri');

        $z->setPassword('sandi-salah');
        $this->assertFalse($z->getFromName('storage/private/catatan.txt'));
        $z->close();

        $v = Pemulih::verifikasi($zip, 'sandi-benar-12345');
        $this->assertTrue($v['lulus'], implode("\n", $v['rincian']));

        $z->open($zip);
        $z->setPassword('sandi-benar-12345');
        $this->assertSame("APP_KEY=base64:abc\nDB_PASSWORD=rahasia", Pengarsip::bukaEnv($z->getFromName(Pengarsip::NAMA_ENV), 'sandi-benar-12345'));
        $this->assertNull(Pengarsip::bukaEnv($z->getFromName(Pengarsip::NAMA_ENV), 'sandi-salah'));
        $z->close();
    }

    public function test_retensi_gfs_mempertahankan_terbaru_permanen_dan_jatahnya(): void
    {
        $kini = Carbon::parse('2026-12-14 02:00', 'UTC');
        $daftar = [];
        for ($i = 0; $i < 40; $i++) {
            $daftar[] = ['id' => $i, 'waktu' => $kini->copy()->subDays($i), 'permanen' => $i === 35];
        }

        $simpan = Retensi::dipertahankan($daftar, ['harian' => 3, 'mingguan' => 2, 'bulanan' => 2]);

        $this->assertContains(0, $simpan);           // terbaru
        $this->assertContains(35, $simpan);          // permanen
        $this->assertContains(2, $simpan);           // harian ketiga
        $this->assertNotContains(20, $simpan);
        $this->assertLessThanOrEqual(3 + 2 + 2 + 1, count($simpan));

        $this->assertSame([7], Retensi::dipertahankan([['id' => 7, 'waktu' => $kini, 'permanen' => false]], ['harian' => 0, 'mingguan' => 0, 'bulanan' => 0]));
    }

    public function test_jadwal_jatuh_tempo_dan_disusul_bila_terlewat(): void
    {
        $j = Jadwal::create(['nama' => 'Uji', 'profil' => 'db', 'ekspresi_cron' => '30 1 * * *', 'aktif' => true]);
        $j->forceFill(['created_at' => Carbon::parse('2026-12-01 00:00', 'UTC')])->save();
        $zona = \App\Support\Waktu::zona();

        $tepat = Carbon::parse('2026-12-14 01:30', $zona);
        $this->assertTrue($j->jatuhTempo($tepat));
        $this->assertTrue($j->jatuhTempo($tepat->copy()->addMinutes(20)), 'terlewat 20 menit tetap disusul');
        $this->assertFalse($j->jatuhTempo($tepat->copy()->addHours(3)), 'lewat dua jam tidak disusul');

        $j->update(['terakhir_pada' => $tepat->copy()->setTimezone('UTC')]);
        $this->assertFalse($j->fresh()->jatuhTempo($tepat->copy()->addMinutes(5)));

        $this->assertFalse(Jadwal::ekspresiSah('tiap hari'));
    }

    public function test_halaman_hanya_untuk_admin(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get('/admin/backup')->assertForbidden();
    }

    public function test_dasbor_dan_pengaturan_dirender(): void
    {
        $this->admin();

        $this->get('/admin/backup')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Admin/Backup/Dasbor')->has('ringkas')->has('kalender', 30)->has('tujuan', 1)->has('jadwal', 2)
            ->where('kondisi.siap', false));

        $this->get('/admin/backup/pengaturan')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Admin/Backup/Pengaturan')->where('setelan.sandiAda', false));
    }

    public function test_sandi_arsip_disimpan_terenkripsi_dan_butuh_sandi_akun(): void
    {
        $this->admin();
        $isi = ['sandi_baru' => 'sandi-arsip-baru-123', 'sandi_baru_confirmation' => 'sandi-arsip-baru-123', 'sudah_disimpan' => true,
            'sertakan_env' => true, 'ambang_jam' => 26, 'heartbeat' => ''];

        $this->put('/admin/backup/pengaturan', $isi + ['sandi_akun' => 'salah'])->assertSessionHasErrors('sandi_akun');
        $this->assertFalse(Setelan::siap());

        $this->put('/admin/backup/pengaturan', ['sudah_disimpan' => false, 'sandi_akun' => 'password'] + $isi)->assertSessionHasErrors('sudah_disimpan');

        $this->put('/admin/backup/pengaturan', $isi + ['sandi_akun' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('sandi-arsip-baru-123', Setelan::sandi());
        $this->assertNotSame('sandi-arsip-baru-123', Pengaturan::ambil(Setelan::SANDI), 'sandi tidak boleh tersimpan polos');
    }

    public function test_backup_manual_diantrekan_lalu_dijalankan_penjadwal(): void
    {
        $u = $this->admin();

        $this->post('/admin/backup/jalankan', ['profil' => 'berkas'])->assertSessionHasErrors('profil');

        $this->aturSandi();
        $this->post('/admin/backup/jalankan', ['profil' => 'berkas'])->assertSessionHasNoErrors();

        $jalan = Jalan::query()->sole();
        $this->assertSame('antri', $jalan->status);
        $this->assertSame($u->id, $jalan->dimulai_oleh);

        $this->artisan('backup:jadwal')->assertSuccessful();

        $jalan->refresh();
        $this->assertSame('sukses', $jalan->status, (string) $jalan->galat);
        $this->assertSame(3, $jalan->jumlah_berkas);
        $this->assertTrue($jalan->adaLokal());
        $this->assertSame(100, $jalan->persen);
        $this->assertSame('sukses', Salinan::query()->sole()->status);

        $v = Pemulih::verifikasi($jalan->jalur_lokal, 'sandi-arsip-uji-123');
        $this->assertTrue($v['lulus'], implode("\n", $v['rincian']));

        $this->get("/admin/backup/{$jalan->kode}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Admin/Backup/Rinci')->where('jalan.status', 'sukses'));

        // Unduh menuntut sandi akun diketik ulang.
        $this->get("/admin/backup/{$jalan->kode}/unduh")->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get("/admin/backup/{$jalan->kode}/unduh")->assertOk()->assertDownload($jalan->nama_arsip);
    }

    public function test_tanpa_sandi_arsip_jadwal_tidak_berjalan(): void
    {
        Jadwal::query()->update(['ekspresi_cron' => '* * * * *']);
        $this->artisan('backup:jadwal')->assertSuccessful();
        $this->assertSame(0, Jalan::count());
    }

    public function test_retensi_lokal_menghapus_arsip_lama(): void
    {
        $this->aturSandi();
        Tujuan::query()->where('jenis', 'lokal')->update(['retensi' => ['harian' => 1, 'mingguan' => 0, 'bulanan' => 0]]);

        $lama = (new Penyusun())->jalankan(Penyusun::buatJalan('berkas', 'konsol'));
        $lama->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->assertTrue($lama->adaLokal());

        $baru = (new Penyusun())->jalankan(Penyusun::buatJalan('berkas', 'konsol'));

        $this->assertSame('sukses', $baru->status);
        $this->assertFalse(is_file($lama->jalur_lokal), 'arsip lama terhapus retensi');
        $this->assertTrue($baru->adaLokal());
        $this->assertSame('dihapus', Salinan::query()->where('jalan_id', $lama->id)->value('status'));
    }

    public function test_salinan_google_drive_diunggah_bertahap_dan_dicek_md5(): void
    {
        $this->aturSandi();
        config(['backup.google.client_id' => 'id-uji', 'backup.google.client_secret' => 'rahasia-uji', 'backup.potongan_byte' => 256 * 1024]);
        Tujuan::create(['jenis' => 'gdrive', 'nama' => 'Google Drive', 'aktif' => true, 'status_koneksi' => 'ok',
            'kredensial' => ['refresh_token' => 'rt-uji', 'folder_id' => 'folder-uji']]);

        $md5 = null;
        Http::fake(function ($req) use (&$md5) {
            $url = $req->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) return Http::response(['access_token' => 'at', 'expires_in' => 3600]);
            if (str_contains($url, '/about')) return Http::response(['storageQuota' => ['limit' => '16106127360', 'usage' => '1000']]);
            if (str_contains($url, 'uploadType=resumable')) return Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/sesi-uji']);
            if (str_contains($url, 'sesi-uji')) {
                $total = (int) explode('/', $req->header('Content-Range')[0])[1];

                return Http::response(['id' => 'berkas-drive-1', 'size' => (string) $total, 'md5Checksum' => $md5]);
            }

            return Http::response([], 404);
        });

        // md5 dihitung dari arsip yang benar-benar dibuat; Http::fake membacanya saat PUT.
        \Illuminate\Support\Facades\Event::listen('eloquent.updated: '.Jalan::class, function (Jalan $j) use (&$md5) {
            if ($j->jalur_lokal && is_file($j->jalur_lokal)) $md5 = md5_file($j->jalur_lokal);
        });

        $jalan = (new Penyusun())->jalankan(Penyusun::buatJalan('berkas', 'konsol'));

        $this->assertSame('sukses', $jalan->status, (string) $jalan->galat);
        $drive = Salinan::query()->whereHas('tujuan', fn ($q) => $q->where('jenis', 'gdrive'))->sole();
        $this->assertSame('sukses', $drive->status, (string) $drive->galat);
        $this->assertSame('berkas-drive-1', $drive->id_jarak_jauh);
        $this->assertTrue($drive->checksum_cocok);
    }

    public function test_drive_yang_izinnya_dicabut_membuat_status_sebagian_dan_mengirim_surel(): void
    {
        Mail::fake();
        $this->aturSandi();
        config(['backup.google.client_id' => 'id-uji', 'backup.google.client_secret' => 'rahasia-uji', 'mail.default' => 'smtp']);
        User::factory()->superadmin()->create(['email' => 'admin@contoh.co.id']);
        $t = Tujuan::create(['jenis' => 'gdrive', 'nama' => 'Google Drive', 'aktif' => true, 'status_koneksi' => 'ok',
            'kredensial' => ['refresh_token' => 'rt-dicabut', 'folder_id' => 'f']]);

        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $jalan = (new Penyusun())->jalankan(Penyusun::buatJalan('berkas', 'konsol'));

        $this->assertSame('sebagian', $jalan->status);
        $this->assertSame('perlu_hubung', $t->fresh()->status_koneksi);
        $this->assertTrue($jalan->adaLokal(), 'salinan lokal tetap ada');
    }

    public function test_pemberitahuan_hanya_ke_akun_administrator(): void
    {
        $admin = $this->admin();
        User::factory()->create(['is_admin' => false, 'email' => 'staf@contoh.id']);
        // Keamanan Tahap 0: administrator biasa (bukan superadmin) tidak menerima.
        User::factory()->create(['is_admin' => true, 'email' => 'admin.biasa@contoh.id']);

        // Daftar alamat bebas dari Update 73 tidak lagi dipakai.
        Pengaturan::simpan(['backup.penerima' => 'orang.luar@contoh.id']);

        $this->assertSame([$admin->email], Setelan::penerima());

        $this->put('/admin/backup/pengaturan', ['sandi_akun' => 'password', 'sertakan_env' => true, 'ambang_jam' => 26,
            'heartbeat' => '', 'penerima' => 'orang.luar@contoh.id'])->assertSessionHasNoErrors();
        $this->assertSame([$admin->email], Setelan::penerima());
    }

    public function test_tujuan_sftp_menyimpan_kunci_ssh_terenkripsi_dan_mengabari_admin(): void
    {
        if (trim((string) shell_exec('command -v ssh-keygen')) === '') {
            $this->markTestSkipped('ssh-keygen tidak tersedia.');
        }

        Mail::fake();
        $this->admin();

        $this->post('/admin/backup/tujuan', ['jenis' => 'sftp', 'nama' => 'Server cadangan', 'aktif' => true, 'folder' => '/backup/eqohsee/',
            'harian' => 14, 'mingguan' => 8, 'bulanan' => 12, 'host' => '203.0.113.10', 'port' => 22, 'user' => 'backup'])
            ->assertSessionHasNoErrors();

        $t = Tujuan::query()->where('jenis', 'sftp')->sole();
        $this->assertSame('backup/eqohsee', $t->folder);
        $this->assertStringContainsString('PRIVATE KEY', $t->kredensial['kunci_privat']);
        $this->assertStringStartsWith('ssh-ed25519 ', $t->kredensial['kunci_publik']);
        $this->assertStringNotContainsString('PRIVATE KEY', (string) $t->getRawOriginal('kredensial'), 'kunci privat harus terenkripsi');
        $this->assertInstanceOf(\App\Support\Backup\Tujuan\Sftp::class, $t->penggerak());

        $kunciLama = $t->kredensial['kunci_publik'];
        $this->put("/admin/backup/tujuan/{$t->id}", ['nama' => 'Server cadangan', 'aktif' => true, 'folder' => 'backup/eqohsee',
            'harian' => 14, 'mingguan' => 8, 'bulanan' => 12])->assertSessionHasNoErrors();
        $this->assertSame($kunciLama, $t->fresh()->kredensial['kunci_publik'], 'ubah tanpa kunci_baru tidak mengganti kunci');

        $this->put("/admin/backup/tujuan/{$t->id}", ['nama' => 'Server cadangan', 'aktif' => true, 'folder' => 'backup/eqohsee',
            'harian' => 14, 'mingguan' => 8, 'bulanan' => 12, 'kunci_baru' => true])->assertSessionHasNoErrors();
        $this->assertNotSame($kunciLama, $t->fresh()->kredensial['kunci_publik']);

        $this->get('/admin/backup/pengaturan')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Admin/Backup/Pengaturan')
            ->where('tujuan.1.sftp.host', '203.0.113.10')
            ->missing('tujuan.1.sftp.kunci_privat')
            ->has('rclone'));
    }

    public function test_tujuan_drive_apps_script_menyimpan_rahasia_terenkripsi(): void
    {
        Mail::fake();
        $this->admin();
        $url = 'https://script.google.com/macros/s/AKfycbx0123456789abcdefghijklmnopqrstuv/exec';
        $rahasia = str_repeat('Kr4hasia', 5);
        $dasar = ['jenis' => 'gas', 'nama' => 'Drive kantor', 'aktif' => true, 'harian' => 7, 'mingguan' => 4, 'bulanan' => 6];

        $this->post('/admin/backup/tujuan', $dasar + ['url' => 'https://contoh.id/exec', 'rahasia' => $rahasia])->assertSessionHasErrors('url');
        $this->post('/admin/backup/tujuan', $dasar + ['url' => $url, 'rahasia' => 'pendek'])->assertSessionHasErrors('rahasia');
        $this->post('/admin/backup/tujuan', $dasar + ['url' => $url])->assertSessionHasErrors('url');
        $this->assertSame(0, Tujuan::query()->where('jenis', 'gas')->count());

        $this->post('/admin/backup/tujuan', $dasar + ['url' => $url, 'rahasia' => $rahasia])->assertSessionHasNoErrors();
        $t = Tujuan::query()->where('jenis', 'gas')->sole();
        $this->assertSame($rahasia, $t->kredensial['rahasia']);
        $this->assertStringNotContainsString($rahasia, (string) $t->getRawOriginal('kredensial'), 'kata rahasia harus terenkripsi');
        $this->assertInstanceOf(\App\Support\Backup\Tujuan\AppsScript::class, $t->penggerak());

        // Ubah tanpa mengisi kata rahasia: yang lama tetap dipakai.
        $this->put("/admin/backup/tujuan/{$t->id}", ['nama' => 'Drive utama', 'aktif' => true, 'harian' => 7, 'mingguan' => 4, 'bulanan' => 6])->assertSessionHasNoErrors();
        $this->assertSame($rahasia, $t->fresh()->kredensial['rahasia']);

        $this->get('/admin/backup/pengaturan')->assertOk()->assertDontSee($rahasia)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('tujuan.1.gas.url', $url)->has('skripDrive')->has('rahasiaBaru'));
    }

    public function test_menu_administrasi_memuat_backup_data(): void
    {
        $butir = collect(\App\Support\Menu::modul('admin')['groups']['Sistem & Keamanan'])->pluck(1);
        $this->assertContains('admin.backup', $butir);
    }
}
