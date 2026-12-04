<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Investigasi\{Insiden, InsidenOrang};
use App\Models\Statistik as S;
use App\Support\DataContoh;
use App\Support\Investigasi\NomorInvestigasi;
use App\Support\Statistik\{Kepatuhan, Mesin, Regulasi};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use App\Notifications\PemberitahuanMiners;
use Illuminate\Support\Facades\{DB, Notification};
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * OHSEC Statistik — statistik keselamatan, kesehatan kerja, dan
 * compliance pertambangan.
 *
 * Yang dijaga: rumus regulasi terhadap contoh resminya (FR, SR,
 * keparahan, pembebanan cacat, enam indikator kesehatan, rapor IUJP);
 * hari hilang yang terbelah dua bulan (carry-over); jam kerja yang baru
 * menjadi pembagi FR/SR sesudah disetujui KTT; pagar kelelahan; kunci
 * periode lunak/keras dengan potret yang tidak ikut berubah; berita acara
 * revisi; spell sakit (menerus menyatu, terputus terpisah, ditautkan
 * dokter); diagnosis yang terenkripsi dan hanya terbaca pemegang hak
 * medis; serta lingkup perusahaan yang tidak bocor.
 *
 * Waktu uji: 20 April 2026 pukul 10.00 WITA.
 */
class StatistikTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-04-20 02:00:00');
        $this->c = Company::create(['name' => 'PT Tambang Uji']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran, ?Company $c = null): User
    {
        return User::factory()->create(['company_id' => ($c ?? $this->c)->id, 'statistik_role' => $peran]);
    }

    /** Insiden yang memenuhi kelima kriteria kecelakaan tambang. */
    private function insiden(string $tanggal, ?Company $c = null): Insiden
    {
        return Insiden::withoutGlobalScopes()->create([
            'company_id' => ($c ?? $this->c)->id,
            'no_insiden' => NomorInvestigasi::terbitkan(NomorInvestigasi::INSIDEN, (int) substr($tanggal, 0, 4)),
            'judul' => 'Kejadian uji '.$tanggal, 'tanggal_kejadian' => $tanggal, 'waktu_kejadian' => '10:00:00',
            'k1_benar_terjadi' => true, 'k2_mencederai_pekerja' => true, 'k3_akibat_kegiatan' => true,
            'k4_jam_kerja' => true, 'k5_wilayah_usaha' => true, 'dilaporkan_kait_pada' => $tanggal.' 12:00:00',
        ]);
    }

    private function korban(Insiden $i, string $nama, array $lain = []): InsidenOrang
    {
        return $i->orang()->create($lain + ['nama' => $nama, 'jabatan' => 'Operator', 'perusahaan' => 'PT Mitra Uji', 'peran' => 'korban']);
    }

    /** Satu baris jam kerja langsung ke tabelnya. */
    private function jam(string $tanggal, float $jam, string $status = S\Manpower::DISETUJUI, array $lain = []): S\Manpower
    {
        return S\Manpower::withoutGlobalScopes()->create($lain + [
            'company_id' => $this->c->id, 'tanggal' => $tanggal, 'perusahaan' => 'PT Mitra Uji', 'area' => 'Pit Uji',
            'kategori' => 'Operator', 'shift' => 'Siang', 'hadir' => 10, 'durasi_shift' => 12,
            'jam_reguler' => $jam, 'jam_total' => $jam, 'status' => $status,
        ]);
    }

    private function baris(array $lain = []): array
    {
        return $lain + ['area' => 'Pit A', 'kategori' => 'Operator', 'shift' => 'Siang', 'hadir' => 10];
    }

    /* ═══════════ rumus murni ═══════════ */

    public function test_rumus_regulasi_sesuai_contoh_resmi(): void
    {
        // FR & SR per sejuta jam kerja.
        $this->assertSame(2.0, Regulasi::fr(2, 1_000_000));
        $this->assertSame(0.0, Regulasi::fr(1, 0));
        $this->assertSame(300.0, Regulasi::sr(150, 500_000));

        // Kejadian 25 Maret, kembali 10 April: 26 Maret s.d. 9 April = 15 hari, 6 di Maret + 9 di April.
        $mulai = CarbonImmutable::parse('2026-03-26');
        $kembali = CarbonImmutable::parse('2026-04-10');
        $this->assertSame(15, Regulasi::hariHilang($mulai, $kembali));
        $this->assertSame(['2026-03' => 6, '2026-04' => 9], Regulasi::hariPerBulan($mulai, $kembali));
        // Belum kembali: dihitung sampai hari ini, inklusif.
        $this->assertSame(['2026-04' => 6], Regulasi::hariPerBulan(CarbonImmutable::parse('2026-04-15'), null, CarbonImmutable::parse('2026-04-20')));

        // Keparahan deterministik.
        $this->assertSame(Regulasi::MATI, Regulasi::keparahan(true, 0));
        $this->assertSame(Regulasi::BERAT, Regulasi::keparahan(false, 21));
        $this->assertSame(Regulasi::RINGAN, Regulasi::keparahan(false, 20));
        $this->assertSame(Regulasi::BERAT, Regulasi::keparahan(false, 3, false, ['patah_tulang_kritis' => true]));
        $this->assertSame(Regulasi::BERAT, Regulasi::keparahan(false, 0, true));
        $this->assertSame(Regulasi::NON_KT, Regulasi::keparahan(false, 1));

        // Pembebanan cacat tetap — dibatasi 6.000 hari.
        $this->assertSame(6000, Regulasi::bebanCacat(['mata_1', 'lengan_atas_siku']));
        $this->assertSame(150, Regulasi::bebanCacat(['telunjuk_ujung', 'kelingking_ujung']));
        $this->assertSame(6000, Regulasi::pembebanan(true, false, []));
        $this->assertSame(0, Regulasi::pembebanan(false, true, []), 'cacat tetap tanpa jenis tidak ditebak 6.000 hari');

        // Jam kerja: hadir × durasi + lembur − izin.
        $this->assertSame(['reguler' => 120.0, 'total' => 122.0], Regulasi::jamKerja(10, 12, 4, 2));
        $this->assertSame(['reguler' => 0.0, 'total' => 0.0], Regulasi::jamKerja(0, 12, 0, 5));

        // Enam indikator kesehatan Kepdirjen 185/2019.
        $this->assertSame(90.0, Regulasi::rasioKelayakan(45, 50));
        $this->assertSame(5.0, Regulasi::cmr(3, 60));
        $this->assertSame(2.0, Regulasi::mfr(2, 1_000_000));
        $this->assertSame(5_000_000.0, Regulasi::ssr(10, 2));
        $this->assertSame(0.0, Regulasi::ssr(10, 0));
        $this->assertSame(20.0, Regulasi::asr(10, 500_000));
        $this->assertSame(5000.0, Regulasi::frPak(1, 200));

        // Rapor IUJP: 0,25·80 + 0,30·90 + 0,25·70 + 0,20·50 = 74,5 → merah.
        $skor = Regulasi::skorIujp(['manpower' => 80, 'capa' => 90, 'mcu' => 70, 'program' => 50]);
        $this->assertSame(74.5, $skor);
        $this->assertSame('merah', Regulasi::warnaIujp($skor));
        $this->assertSame('kuning', Regulasi::warnaIujp(80));
        $this->assertSame('hijau', Regulasi::warnaIujp(95));
        $this->assertSame('merah', Regulasi::warnaIujp(95, 1), 'CAPA kritis lewat > 7 hari memerahkan rapor apa pun skornya');

        // Masa berlaku: H-0 sudah kedaluwarsa.
        $hari = CarbonImmutable::parse('2026-04-20');
        $this->assertSame('Kedaluwarsa', Regulasi::masaBerlaku('2026-04-20', $hari));
        $this->assertSame('Segera Habis', Regulasi::masaBerlaku('2026-05-30', $hari));
        $this->assertSame('Berlaku', Regulasi::masaBerlaku('2026-08-01', $hari));
    }

    /* ═══════════ keselamatan ═══════════ */

    public function test_fr_sr_membagi_hari_hilang_per_bulan_dan_membebankan_kematian(): void
    {
        $hse = $this->pengguna('hse');

        // Ringan: 25 Maret, kembali 10 April — 6 hari Maret, 9 hari carry-over ke April.
        $andi = $this->korban($this->insiden('2026-03-25'), 'Andi');
        $this->actingAs($hse)->put('/statistik/korban/'.$andi->id, ['mulai_hilang' => '2026-03-26', 'kembali_bertugas' => '2026-04-10'])
            ->assertSessionHasNoErrors();

        // Mati: dibebani 6.000 hari pada bulan kejadian, tanpa hari aktual.
        $bayu = $this->korban($this->insiden('2026-04-02'), 'Bayu');
        $this->put('/statistik/korban/'.$bayu->id, ['meninggal' => true])->assertSessionHasNoErrors();

        // Cacat tetap ujung telunjuk: Berat apa pun lamanya, dibebani 100 hari.
        $candra = $this->korban($this->insiden('2026-04-05'), 'Candra');
        $this->put('/statistik/korban/'.$candra->id, ['mulai_hilang' => '2026-04-06', 'kembali_bertugas' => '2026-04-08'])
            ->assertSessionHasNoErrors();
        $this->put('/statistik/korban/'.$candra->id, ['mulai_hilang' => '2026-04-06', 'kembali_bertugas' => '2026-04-08', 'cacat_tetap' => true])
            ->assertSessionHasErrors('beban_cacat');
        $this->put('/statistik/korban/'.$candra->id, ['mulai_hilang' => '2026-04-06', 'kembali_bertugas' => '2026-04-08',
            'cacat_tetap' => true, 'beban_cacat' => ['telunjuk_ujung']])->assertSessionHasNoErrors();

        // Satu hari hilang tanpa lapisan statistik: P3K/MTI — bukan kasus FR.
        $this->korban($this->insiden('2026-04-12'), 'Dedi', ['hari_hilang' => 1]);

        // Hari pertama hilang tidak boleh sebelum kejadian.
        $this->put('/statistik/korban/'.$andi->id, ['mulai_hilang' => '2026-03-20'])->assertSessionHasErrors('mulai_hilang');

        // Hanya jam kerja DISETUJUI yang menjadi pembagi.
        $this->jam('2026-03-10', 100_000);
        $this->jam('2026-04-05', 200_000);
        $this->jam('2026-04-06', 999_999, S\Manpower::DRAF);
        $this->jam('2026-04-07', 888_888, S\Manpower::DIVERIFIKASI);

        $r = Mesin::untuk($this->c->id)->rentang('2026-03', '2026-04');
        $maret = $r['2026-03'];
        $april = $r['2026-04'];

        $this->assertSame(100_000.0, $maret['jam']);
        $this->assertSame(['ringan' => 1, 'berat' => 0, 'mati' => 0], $maret['kasus']);
        $this->assertSame(6, $maret['hari_aktual']);
        $this->assertSame(10.0, $maret['fr']);
        $this->assertSame(60.0, $maret['sr']);

        $this->assertSame(200_000.0, $april['jam']);
        $this->assertSame(['ringan' => 0, 'berat' => 1, 'mati' => 1], $april['kasus']);
        $this->assertSame(11, $april['hari_aktual'], '9 hari carry-over Andi + 2 hari Candra');
        $this->assertSame(9, $april['carry_over']);
        $this->assertSame(6100, $april['beban']);
        $this->assertSame(10.0, $april['fr']);
        $this->assertSame(30555.0, $april['sr']);
        $this->assertSame(1, $april['piramida']['mati']);
        $this->assertSame(1, $april['piramida']['berat']);
        $this->assertSame(1, $april['piramida']['fa_mti']);

        $ytd = Mesin::akumulasi($r);
        $this->assertSame(3, $ytd['jumlah_kasus']);
        $this->assertSame(10.0, $ytd['fr']);
        $this->assertSame(20390.0, $ytd['sr']);
    }

    public function test_kategori_insiden_ditetapkan_hse_bukan_admin(): void
    {
        $i = $this->insiden('2026-04-10');
        $this->korban($i, 'Edo');

        $this->actingAs($this->pengguna('admin'))->put('/statistik/kecelakaan/'.$i->id, ['kategori' => 'berat'])->assertForbidden();

        $hse = $this->pengguna('hse');
        $this->actingAs($hse)->put('/statistik/kecelakaan/'.$i->id, ['kategori' => 'ringan', 'hipo' => true, 'area' => 'Pit Uji',
            'biaya_langsung' => 1_000_000, 'verifikasi' => true])->assertSessionHasNoErrors();

        $k = S\Kejadian::withoutGlobalScopes()->where('insiden_id', $i->id)->firstOrFail();
        $this->assertSame('ringan', $k->kategori);
        $this->assertTrue($k->hipo);
        $this->assertSame($hse->id, (int) $k->diverifikasi_oleh);
        $this->assertTrue(S\Jejak::withoutGlobalScopes()->where('objek', 'kejadian')->where('aksi', 'verifikasi')->exists());
    }

    /* ═══════════ jam kerja harian ═══════════ */

    public function test_jam_kerja_berjenjang_dan_pagar_kelelahan(): void
    {
        $admin = $this->pengguna('admin');
        $hse = $this->pengguna('hse');
        $ktt = $this->pengguna('ktt');

        $this->actingAs($admin)->post('/statistik/manpower', ['tanggal' => '2026-04-19', 'perusahaan' => 'PT Mitra Uji', 'ajukan' => true,
            'baris' => [$this->baris(['jam_lembur' => 4, 'jam_izin' => 2])]])->assertSessionHasNoErrors();
        $b = S\Manpower::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(S\Manpower::DIAJUKAN, $b->status);
        $this->assertSame(12.0, $b->durasi_shift);
        $this->assertSame(120.0, $b->jam_reguler);
        $this->assertSame(122.0, $b->jam_total);

        // Pagar kelelahan: 16 jam per orang melewati batas 14 jam tanpa alasan darurat.
        $lelah = ['tanggal' => '2026-04-19', 'baris' => [$this->baris(['kategori' => 'Pengawas', 'shift' => 'Malam', 'hadir' => 1, 'jam_lembur' => 4])]];
        $this->post('/statistik/manpower', $lelah)->assertSessionHasErrors('baris.0.alasan_darurat');
        $lelah['baris'][0]['alasan_darurat'] = 'Evakuasi unit yang amblas di ramp';
        $this->post('/statistik/manpower', $lelah)->assertSessionHasNoErrors();

        // Tanggal yang belum terjadi dan baris kembar ditolak.
        $this->post('/statistik/manpower', ['tanggal' => '2026-04-21', 'baris' => [$this->baris()]])->assertSessionHasErrors('tanggal');
        $this->post('/statistik/manpower', ['tanggal' => '2026-04-18', 'baris' => [$this->baris(), $this->baris()]])->assertSessionHasErrors('baris.1.area');

        // Admin tidak memverifikasi; HSE memverifikasi; jam belum masuk pembagi sebelum KTT menyetujui.
        $this->post('/statistik/manpower/putuskan', ['id' => [$b->id], 'aksi' => 'verifikasi'])->assertForbidden();
        $this->actingAs($hse)->post('/statistik/manpower/putuskan', ['id' => [$b->id], 'aksi' => 'verifikasi'])->assertSessionHasNoErrors();
        $this->assertSame(S\Manpower::DIVERIFIKASI, $b->refresh()->status);
        $this->assertSame(0.0, Mesin::untuk($this->c->id)->bulan('2026-04')['jam']);
        $this->post('/statistik/manpower/putuskan', ['id' => [$b->id], 'aksi' => 'tolak'])->assertSessionHasErrors('catatan');

        $this->actingAs($ktt)->post('/statistik/manpower/putuskan', ['id' => [$b->id], 'aksi' => 'setujui'])->assertSessionHasNoErrors();
        $this->assertSame(S\Manpower::DISETUJUI, $b->refresh()->status);
        $this->assertSame($ktt->id, (int) $b->disetujui_oleh);
        $this->assertSame(122.0, Mesin::untuk($this->c->id)->bulan('2026-04')['jam']);

        // Baris yang sudah disetujui tidak dapat ditimpa penginput.
        $this->actingAs($admin)->post('/statistik/manpower', ['tanggal' => '2026-04-19', 'perusahaan' => 'PT Mitra Uji',
            'baris' => [$this->baris(['hadir' => 99])]])->assertSessionHasErrors('baris.0.hadir');
        $this->assertSame(10, $b->refresh()->hadir);

        // KTT membukanya kembali dengan alasan; jejaknya lengkap.
        $this->actingAs($ktt)->post('/statistik/manpower/putuskan', ['id' => [$b->id], 'aksi' => 'buka', 'catatan' => 'Hadir tertulis ganda'])
            ->assertSessionHasNoErrors();
        $this->assertSame(S\Manpower::DIAJUKAN, $b->refresh()->status);
        $this->assertSame(['ajukan', 'verifikasi', 'setujui', 'buka'],
            S\Jejak::withoutGlobalScopes()->where('objek', 'manpower')->where('objek_id', $b->id)->orderBy('id')->pluck('aksi')->all());

        // Pagar mingguan dihitung per hari lalu dijumlah: kru siang (10 orang) dan malam (8 orang)
        // masing-masing 12 jam selama 6 hari = 72 jam per orang — bukan 144, karena orang shift
        // siang tidak ikut bekerja di shift malam. Staf non-shift 8 jam × 7 hari = 56, di bawah 60.
        foreach (range(6, 11) as $h) {
            foreach (['Siang' => 10, 'Malam' => 8] as $shift => $orang) {
                $this->jam(sprintf('2026-04-%02d', $h), $orang * 12, S\Manpower::DISETUJUI,
                    ['perusahaan' => 'PT Hauling Uji', 'area' => 'Jalan Hauling', 'shift' => $shift, 'hadir' => $orang]);
            }
        }
        foreach (range(5, 11) as $h) {
            $this->jam(sprintf('2026-04-%02d', $h), 40, S\Manpower::DISETUJUI,
                ['perusahaan' => 'PT Hauling Uji', 'area' => 'Kantor', 'kategori' => 'Staf', 'shift' => 'Non-shift', 'hadir' => 5, 'durasi_shift' => 8]);
        }
        $this->get('/statistik/manpower?tanggal=2026-04-11')->assertInertia(fn (Assert $p) => $p->where('kelelahan', fn ($k) => collect($k)
            ->map(fn ($r) => [$r['area'], (float) $r['jam_orang'], $r['hari']])->values()->all() === [['Jalan Hauling', 72.0, 6]]));
    }

    /* ═══════════ periode ═══════════ */

    public function test_kunci_periode_potret_dan_berita_acara_revisi(): void
    {
        $admin = $this->pengguna('admin');
        $hse = $this->pengguna('hse');
        $ktt = $this->pengguna('ktt');
        $this->jam('2026-03-10', 1000);
        $maret = ['tanggal' => '2026-03-15', 'baris' => [$this->baris()]];

        $this->actingAs($hse)->post('/statistik/periode/2026-03/kunci', ['tingkat' => 'lunak'])->assertSessionHasNoErrors();
        $this->assertSame(S\Periode::LUNAK, S\Periode::withoutGlobalScopes()->where('bulan', '2026-03')->value('kunci'));

        // Kunci lunak: hanya HSE yang masih boleh menyunting.
        $this->actingAs($admin)->post('/statistik/manpower', $maret)->assertSessionHasErrors('tanggal');
        $this->actingAs($hse)->post('/statistik/manpower', $maret)->assertSessionHasNoErrors();

        // Kunci keras hanya KTT, dan bulan berjalan tidak dapat dikunci.
        $this->post('/statistik/periode/2026-03/kunci', ['tingkat' => 'keras'])->assertForbidden();
        $this->actingAs($ktt)->post('/statistik/periode/2026-04/kunci', ['tingkat' => 'lunak'])->assertSessionHasErrors('tingkat');
        $this->post('/statistik/periode/2026-03/kunci', ['tingkat' => 'keras'])->assertSessionHasNoErrors();
        $p = S\Periode::withoutGlobalScopes()->where('bulan', '2026-03')->firstOrFail();
        $this->assertSame(S\Periode::KERAS, $p->kunci);
        $this->assertSame(1000, (int) $p->potret['jam'], 'draf HSE tidak ikut potret');

        // Angka bulan berkunci keras dibaca dari potretnya, bukan dari data hidup.
        $this->jam('2026-03-11', 500);
        $this->assertSame(1000, (int) Mesin::untuk($this->c->id)->bulan('2026-03')['jam']);
        $this->assertTrue(Mesin::untuk($this->c->id)->bulan('2026-03')['dikunci']);
        $this->assertSame(1500.0, Mesin::untuk($this->c->id)->bulan('2026-03', true)['jam']);

        // Kunci keras menutup penyuntingan untuk semua orang.
        $this->actingAs($hse)->post('/statistik/manpower', $maret)->assertSessionHasErrors('tanggal');

        // Berita acara revisi: alasan wajib dan hanya satu yang menunggu.
        $this->post('/statistik/periode/2026-03/buka', ['alasan' => 'terlalu pendek'])->assertSessionHasErrors('alasan');
        $alasan = ['alasan' => 'Jam lembur tanggal 11 tercatat ganda pada laporan harian.'];
        $this->post('/statistik/periode/2026-03/buka', $alasan)->assertSessionHasNoErrors();
        $this->post('/statistik/periode/2026-03/buka', $alasan)->assertSessionHasErrors('alasan');
        $r = S\BukaKunci::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('menunggu', $r->status);

        $this->actingAs($admin)->post('/statistik/periode/buka/'.$r->id, ['aksi' => 'setujui'])->assertForbidden();
        $this->actingAs($ktt)->post('/statistik/periode/buka/'.$r->id, ['aksi' => 'tolak'])->assertSessionHasErrors('catatan');
        $this->post('/statistik/periode/buka/'.$r->id, ['aksi' => 'setujui'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $r->refresh()->status);
        $p->refresh();
        $this->assertSame(S\Periode::LUNAK, $p->kunci);
        $this->assertNull($p->potret);
        $this->assertSame(1500.0, Mesin::untuk($this->c->id)->bulan('2026-03')['jam'], 'potret dilepas — angka hidup terbaca lagi');
    }

    public function test_pengesahan_dan_nomor_bukti_menutup_sla_laporan_bulanan(): void
    {
        $hse = $this->pengguna('hse');
        $ktt = $this->pengguna('ktt');
        $objek = fn () => collect(Kepatuhan::untuk($this->c->id)->butir())->pluck('objek');

        $this->assertContains('bulanan:2026-03', $objek());

        $this->actingAs($hse)->post('/statistik/laporan', ['jenis' => 'bulanan', 'periode' => '2026-03', 'aksi' => 'sahkan'])->assertForbidden();
        $this->post('/statistik/laporan', ['jenis' => 'bulanan', 'periode' => '2026-03', 'aksi' => 'bukti', 'no_bukti' => 'MNR-01'])
            ->assertSessionHasErrors('no_bukti');
        $this->post('/statistik/laporan', ['jenis' => 'bulanan', 'periode' => '2026-04', 'aksi' => 'sahkan'])->assertSessionHasErrors('periode');

        $this->actingAs($ktt)->post('/statistik/laporan', ['jenis' => 'bulanan', 'periode' => '2026-03', 'aksi' => 'sahkan'])->assertSessionHasNoErrors();
        $this->assertSame(S\Periode::KERAS, S\Periode::withoutGlobalScopes()->where('bulan', '2026-03')->value('kunci'), 'pengesahan mengunci keras');
        $this->assertContains('bulanan:2026-03', $objek(), 'SLA baru selesai saat nomor bukti lapor dicatat');

        $this->actingAs($hse)->post('/statistik/laporan', ['jenis' => 'bulanan', 'periode' => '2026-03', 'aksi' => 'bukti', 'no_bukti' => 'MNR-01'])
            ->assertSessionHasNoErrors();
        $this->assertNotContains('bulanan:2026-03', $objek());
        $this->assertSame('MNR-01', S\Laporan::withoutGlobalScopes()->where('periode', '2026-03')->value('no_bukti'));
    }

    public function test_lapor_kait_menutup_tenggat_dua_kali_dua_puluh_empat_jam(): void
    {
        // Kejadian 19 April 10.00 WITA; "kini" 20 April 10.00 WITA — 24 jam berjalan, sisa 24 jam.
        $i = $this->insiden('2026-04-19');
        $this->korban($i, 'Fajar');
        $i->update(['dilaporkan_kait_pada' => null]);
        $butir = fn () => collect(Kepatuhan::untuk($this->c->id)->butir())->firstWhere('objek', 'insiden:'.$i->id);

        $this->assertSame(['T+24', '2026-04-21 10:00', 24.0], [$butir()['tahap'], $butir()['tenggat'], (float) $butir()['sisa_jam']],
            'batas 2 × 24 jam dari jam tambang (FSD kait_notification_deadline_at), bukan tenggat_lapor Investigasi');

        // Admin tidak mencatat pemberitahuan; waktu yang belum terjadi atau sebelum tanggal kejadian ditolak.
        $url = "/statistik/kecelakaan/{$i->id}/lapor-kait";
        $this->actingAs($this->pengguna('admin'))->put($url, ['dilaporkan_kait_pada' => '2026-04-19T15:30'])->assertForbidden();
        $this->actingAs($this->pengguna('hse'))->put($url, ['dilaporkan_kait_pada' => '2026-04-20T11:00'])->assertSessionHasErrors('dilaporkan_kait_pada');
        $this->put($url, ['dilaporkan_kait_pada' => '2026-04-18T23:00'])->assertSessionHasErrors('dilaporkan_kait_pada');

        $this->put($url, ['dilaporkan_kait_pada' => '2026-04-19T15:30'])->assertSessionHasNoErrors();
        // Jam dinding tambang apa adanya, seperti tenggat_lapor dari Triase — dan tampil tanpa digeser.
        $this->assertSame('2026-04-19 15:30:00', $i->refresh()->getRawOriginal('dilaporkan_kait_pada'));
        $this->assertNull($butir(), 'tenggat tertutup setelah pemberitahuan dicatat');
        $this->get('/statistik/kecelakaan?bulan=2026-04')->assertInertia(fn (Assert $p) => $p
            ->where('insiden', fn ($d) => collect($d)->firstWhere('id', $i->id)['dilaporkan'] === '2026-04-19 15:30'));
        $this->assertTrue(S\Jejak::withoutGlobalScopes()->where('objek', 'kejadian')->where('objek_id', $i->id)->where('aksi', 'lapor_kait')->exists());

        // KTT boleh mengosongkan catatan yang salah; tenggatnya terbuka kembali.
        $this->actingAs($this->pengguna('ktt'))->put($url, ['dilaporkan_kait_pada' => null])->assertSessionHasNoErrors();
        $this->assertNull($i->refresh()->dilaporkan_kait_pada);
        $this->assertSame('T+24', $butir()['tahap']);
    }

    /* ═══════════ kesehatan ═══════════ */

    public function test_spell_menerus_menyatu_terputus_terpisah_dan_ditautkan_dokter(): void
    {
        $admin = $this->pengguna('admin');
        $dokter = $this->pengguna('dokter');
        $absen = fn (array $isi) => $isi + ['pekerja' => 'Dodi', 'nrp' => 'nrp-01', 'asal' => 'penyakit', 'golongan_icd' => 'J00-J99'];

        $this->actingAs($admin)->post('/statistik/kesehatan/absen', $absen(['mulai' => '2026-04-01', 'selesai' => '2026-04-02', 'diagnosis' => 'tulisan admin']))
            ->assertSessionHasNoErrors();
        $a1 = S\AbsenSakit::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('NRP-01', $a1->nrp);
        $this->assertSame(2, $a1->hari);
        $this->assertNull($a1->diagnosis, 'tanpa hak medis diagnosis tidak ditulis');

        // Bersambung: satu spell.
        $this->post('/statistik/kesehatan/absen', $absen(['mulai' => '2026-04-03', 'selesai' => '2026-04-04']))->assertSessionHasNoErrors();
        $this->assertSame(1, S\Spell::withoutGlobalScopes()->count());
        $spell = S\Spell::withoutGlobalScopes()->firstOrFail();
        $this->assertSame([4, 2], [$spell->hari_hilang, $spell->jumlah_absen]);

        // Terputus (sudah masuk kerja): spell baru.
        $this->post('/statistik/kesehatan/absen', $absen(['mulai' => '2026-04-10', 'selesai' => '2026-04-11']))->assertSessionHasNoErrors();
        $a3 = S\AbsenSakit::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(2, S\Spell::withoutGlobalScopes()->count());

        // Absensi pemulihan kecelakaan tidak pernah ber-spell.
        $this->post('/statistik/kesehatan/absen', ['pekerja' => 'Eko', 'nrp' => 'NRP-02', 'asal' => 'kecelakaan',
            'mulai' => '2026-04-05', 'selesai' => '2026-04-07'])->assertSessionHasNoErrors();
        $this->assertNull(S\AbsenSakit::withoutGlobalScopes()->where('nrp', 'NRP-02')->value('spell_id'));

        // Hanya dokter yang menautkan, dan alasannya tercatat.
        $tautan = ['spell_id' => $spell->id, 'alasan' => 'Kekambuhan episode ISPA yang sama'];
        $this->post('/statistik/kesehatan/absen/'.$a3->id.'/gabung', $tautan)->assertForbidden();
        $this->actingAs($dokter)->post('/statistik/kesehatan/absen/'.$a3->id.'/gabung', $tautan)->assertSessionHasNoErrors();
        $this->assertSame(1, S\Spell::withoutGlobalScopes()->count());
        $spell->refresh();
        $this->assertSame([6, 3, $dokter->id], [$spell->hari_hilang, $spell->jumlah_absen, (int) $spell->digabung_oleh]);
        $this->assertTrue(S\Jejak::withoutGlobalScopes()->where('objek', 'spell')->where('aksi', 'gabung')->exists());

        $k = Mesin::untuk($this->c->id)->bulan('2026-04')['kesehatan'];
        $this->assertSame([1, 1, 6], [$k['sakit'], $k['spell'], $k['hari_sakit']], 'kecelakaan tidak masuk indikator sakit');

        // Diagnosis dari dokter tersimpan terenkripsi dan hanya terbaca pemegang hak medis.
        $this->post('/statistik/kesehatan/absen', ['pekerja' => 'Fajar', 'nrp' => 'NRP-03', 'asal' => 'penyakit', 'golongan_icd' => 'A00-B99',
            'mulai' => '2026-04-15', 'selesai' => '2026-04-15', 'diagnosis' => 'Demam berdarah dengue'])->assertSessionHasNoErrors();
        $fajar = S\AbsenSakit::withoutGlobalScopes()->where('nrp', 'NRP-03')->firstOrFail();
        $this->assertSame('Demam berdarah dengue', $fajar->diagnosis);
        $this->assertStringNotContainsString('Demam', (string) DB::table('stat_absen_sakit')->where('id', $fajar->id)->value('diagnosis'));

        $this->get('/statistik/kesehatan?bulan=2026-04')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Statistik/Kesehatan')
            ->where('medis', true)->where('absen', fn ($daftar) => collect($daftar)->firstWhere('nrp', 'NRP-03')['diagnosis'] === 'Demam berdarah dengue')
            ->where('indikator.kini.spell', 2)->where('indikator.kini.hari_sakit', 7));
        $this->actingAs($admin)->get('/statistik/kesehatan?bulan=2026-04')->assertOk()->assertInertia(fn (Assert $p) => $p->where('medis', false)
            ->where('absen', fn ($daftar) => collect($daftar)->every(fn ($x) => $x['diagnosis'] === null)));

        // Dokter melepaskannya kembali.
        $this->actingAs($dokter)->post('/statistik/kesehatan/absen/'.$a3->id.'/pisah', ['alasan' => 'Episode berbeda setelah ditinjau ulang'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, S\Spell::withoutGlobalScopes()->where('nrp', 'NRP-01')->count());
    }

    public function test_pemantau_sla_hanya_memantau_perusahaan_pemakai_dan_sekali_per_tahap(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $hse = $this->pengguna('hse');
        $lain = Company::create(['name' => 'PT Tidak Memakai']);
        $kttLain = User::factory()->create(['company_id' => $lain->id, 'lms_role' => 'ktt']);
        $demo = Company::create(['name' => 'PT Contoh Bersama', 'demo' => true]);
        $hseDemo = User::factory()->create(['company_id' => $demo->id, 'statistik_role' => 'hse']);

        $this->artisan('statistik:pantau')->assertSuccessful();

        $this->assertSame([$this->c->id], S\Peringatan::withoutGlobalScopes()->distinct()->pluck('company_id')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue(S\Peringatan::withoutGlobalScopes()->where('objek', 'bulanan:2026-03')->where('tahap', 'terlambat')->exists());
        Notification::assertSentTo($hse, PemberitahuanMiners::class);
        Notification::assertNothingSentTo([$kttLain, $hseDemo]);

        $n = S\Peringatan::withoutGlobalScopes()->count();
        $this->artisan('statistik:pantau')->assertSuccessful();
        $this->assertSame($n, S\Peringatan::withoutGlobalScopes()->count(), 'tahap yang sama tidak dikirim ulang');
    }

    /* ═══════════ rapor IUJP ═══════════ */

    public function test_rapor_iujp_menilai_empat_komponen(): void
    {
        S\Perusahaan::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'nama' => 'PT Mitra Uji', 'jenis' => 'IUJP', 'status' => 'Aktif']);
        S\Perusahaan::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'nama' => 'PT Tambang Uji', 'jenis' => 'IUP', 'status' => 'Aktif']);

        // 19 hari wajib lapor (1–19 April); dua diajukan sesudah pukul 09.00 hari berikutnya.
        for ($d = 1; $d <= 19; $d++) {
            $tgl = CarbonImmutable::parse('2026-04-'.sprintf('%02d', $d), 'Asia/Makassar');
            $jam = in_array($d, [6, 13], true) ? 14 : 7;
            $this->jam($tgl->toDateString(), 120, S\Manpower::DISETUJUI, ['diajukan_pada' => $tgl->addDay()->setTime($jam, 0)->utc()]);
        }
        foreach ([['NRP-1', 'Fit', '2027-01-01'], ['NRP-2', 'Fit dengan Catatan', '2027-02-01']] as [$nrp, $hasil, $sampai]) {
            S\Mcu::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'pekerja' => $nrp, 'nrp' => $nrp, 'perusahaan' => 'PT Mitra Uji',
                'tanggal' => '2026-02-01', 'hasil' => $hasil, 'berlaku_sampai' => $sampai]);
        }
        foreach ([['NRP-1', '2027-06-01'], ['NRP-2', '2026-04-25']] as [$nrp, $sampai]) {
            S\Kompetensi::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'pekerja' => $nrp, 'nrp' => $nrp, 'perusahaan' => 'PT Mitra Uji',
                'jenis' => 'KIMPER/SIMPER', 'berlaku_sampai' => $sampai]);
        }
        S\Program::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'periode' => '2026-04-01', 'perusahaan' => 'PT Mitra Uji',
            'jenis' => 'Safety Talk', 'rencana' => 10, 'realisasi' => 8]);

        $rapor = Kepatuhan::untuk($this->c->id)->rapor('2026-04');
        $this->assertSame(['PT Mitra Uji'], array_column($rapor, 'nama'), 'pemegang IUP tidak dinilai sebagai IUJP');
        $m = $rapor[0];
        // Manpower 17/19; CAPA tanpa tenggat = 100; MCU 2/2 & lisensi 1/2 (habis sebelum akhir bulan) = 75; program 8/10.
        $this->assertSame(['manpower' => 89.5, 'capa' => 100.0, 'mcu' => 75.0, 'program' => 80.0], $m['komponen']);
        $this->assertSame([17, 19], [$m['rincian']['hari_tepat'], $m['rincian']['hari_wajib']]);
        $this->assertSame(87.1, $m['skor']);
        $this->assertSame('kuning', $m['warna']);

        $this->actingAs($this->pengguna('pemantau'))->get('/statistik/rapor-iujp?bulan=2026-04')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Statistik/Rapor')->where('rapor.0.nama', 'PT Mitra Uji')->where('rapor.0.warna', 'kuning'));
    }

    /* ═══════════ lingkup perusahaan ═══════════ */

    public function test_lingkup_perusahaan_tidak_bocor_dan_admin_memilih_lewat_kueri(): void
    {
        $lain = Company::create(['name' => 'PT Lain Uji']);
        $anak = Company::create(['name' => 'PT Kontraktor Anak', 'parent_id' => $this->c->id]);

        $this->jam('2026-04-10', 100);
        $milikLain = $this->jam('2026-04-10', 700, S\Manpower::DIAJUKAN, ['company_id' => $lain->id]);
        $this->jam('2026-04-10', 50, S\Manpower::DISETUJUI, ['company_id' => $anak->id, 'perusahaan' => '']);

        // Induk membaca dirinya dan anaknya; anak dan perusahaan lain tidak membaca induk.
        $this->assertSame(150.0, Mesin::untuk($this->c->id)->bulan('2026-04')['jam']);
        $this->assertSame(50.0, Mesin::untuk($anak->id)->bulan('2026-04')['jam']);
        $this->assertSame(0.0, Mesin::untuk($lain->id)->bulan('2026-04')['jam']);
        $this->assertArrayHasKey('PT Kontraktor Anak', Mesin::untuk($this->c->id)->bulan('2026-04')['per_perusahaan'], 'baris akun anak bernama akunnya');

        // KTT perusahaan ini tidak dapat menyetujui baris perusahaan lain.
        $this->actingAs($this->pengguna('ktt'))->post('/statistik/manpower/putuskan', ['id' => [$milikLain->id], 'aksi' => 'setujui'])->assertNotFound();
        $this->assertSame(S\Manpower::DIAJUKAN, $milikLain->refresh()->status);

        // Administrator: nama kontraktor berawalan angka di badan formulir TIDAK dibaca sebagai id perusahaan.
        $admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
        $nama = $lain->id.' Putra Mining';
        $this->actingAs($admin)->post('/statistik/manpower', ['tanggal' => '2026-04-11', 'perusahaan' => $nama, 'baris' => [$this->baris()]])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->c->id, (int) S\Manpower::withoutGlobalScopes()->where('perusahaan', $nama)->value('company_id'));

        // Perusahaan yang dilihat administrator dipilih lewat kueri.
        $this->post('/statistik/manpower?perusahaan='.$lain->id, ['tanggal' => '2026-04-12', 'perusahaan' => 'PT Mitra Lain', 'baris' => [$this->baris()]])
            ->assertSessionHasNoErrors();
        $this->assertSame($lain->id, (int) S\Manpower::withoutGlobalScopes()->where('perusahaan', 'PT Mitra Lain')->value('company_id'));
    }

    /* ═══════════ halaman dengan data contoh ═══════════ */

    public function test_semua_halaman_terbuka_dengan_data_contoh(): void
    {
        $c = Company::create(['name' => 'PT Contoh Statistik', 'demo' => true]);
        $admin = User::factory()->create(['company_id' => $c->id, 'is_admin' => true]);
        User::factory()->create(['company_id' => $c->id]);
        $hasil = DataContoh::muat($c, $admin);
        $this->assertGreaterThan(500, $hasil['dibuat']['OHSEC Statistik'] ?? 0);

        // Korban kecelakaan berat 22 Maret kembali 12 April: 9 hari di Maret, 11 hari carry-over di April.
        $m = Mesin::untuk($c->id);
        $berat = $m->korban('2026-04-30')->firstWhere('nama', 'Agus Setiawan');
        $this->assertSame([Regulasi::BERAT, ['2026-03' => 9, '2026-04' => 11]], [$berat->keparahan, $berat->per_bulan]);
        $this->assertTrue($m->bulan('2026-02')['dikunci'], 'dua bulan lalu dikunci keras dengan potret');
        $this->assertGreaterThan(0, $m->bulan('2026-03')['jam']);
        $this->assertGreaterThan(0, $m->bulan('2026-04')['kesehatan']['spell']);

        $this->actingAs($admin);
        $halaman = [
            '/statistik' => 'Statistik/Dasbor', '/statistik/manpower' => 'Statistik/Manpower', '/statistik/kecelakaan' => 'Statistik/Kecelakaan',
            '/statistik/akar-masalah' => 'Statistik/AkarMasalah', '/statistik/kesehatan' => 'Statistik/Kesehatan',
            '/statistik/kesehatan?tab=pak' => 'Statistik/Kesehatan', '/statistik/kepatuhan' => 'Statistik/Kepatuhan',
            '/statistik/rapor-iujp' => 'Statistik/Rapor', '/statistik/periode' => 'Statistik/Periode', '/statistik/log' => 'Aplikasi/Log',
            '/statistik/pengguna' => 'Aplikasi/Pengguna',
        ];
        foreach ($halaman as $url => $komponen) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }
        foreach (\App\Support\Statistik\Katalog::semua() as $kunci => $mod) {
            $this->get('/statistik/'.$mod['slug'])->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')
                ->where('modul.kunci', $kunci)->where('aplikasi.kunci', 'statistik'));
        }

        // Deret grafik harus larik: array_map menjaga kunci 'YYYY-MM' sehingga terkirim sebagai
        // objek, dan Garis.vue lalu gagal di nilai.every() — dasbor tampil tanpa grafik kesehatan.
        $this->get('/statistik')->assertInertia(fn (Assert $p) => $p
            ->where('dasbor.seri', fn ($s) => collect($s)->every(fn ($v) => is_array($v) && array_is_list($v))));

        $this->get('/statistik/kepatuhan')->assertInertia(fn (Assert $p) => $p
            ->where('butir', fn ($b) => collect($b)->contains('aturan', 'manpower') && collect($b)->contains('aturan', 'kaptk')));
        $this->get('/statistik/rapor-iujp?bulan=2026-03')->assertInertia(fn (Assert $p) => $p
            ->where('rapor', fn ($r) => collect($r)->pluck('nama')->contains('CV Bengkel Contoh Tiga')));

        $unduh = $this->get('/statistik/miners/2026-02');
        $unduh->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $unduh->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $unduh->streamedContent());
    }
}
