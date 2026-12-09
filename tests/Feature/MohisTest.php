<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use App\Models\Mohis as M;
use App\Models\Statistik\{Mcu as StatMcu, Pak as StatPak, Periode};
use App\Notifications\TindakLanjutMohis;
use App\Support\DataContoh;
use App\Support\Mohis\{Impor, Katalog, Prioritas, Registri, Sinkron};
use App\Support\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Notification};
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * MOHIS — alur kerja kesehatan kerja tambang lewat HTTP.
 *
 * Yang dijaga: hak per peran dan penolakan yang tercatat di jejak; input
 * MCU dengan nilai mentah di samping nilai baku, tugas URGENT bertenggat
 * SLA, dan surel dokter tanpa isi klinis; koreksi yang menyimpan nilai
 * lama lalu menghitung ulang; review prioritas tinggi yang hanya ditutup
 * dokter; kelayakan bertanda tangan yang mengisi Rekam MCU OHSEC
 * Statistik — amandemen memperbarui baris yang sama, kunci periode
 * dihormati; PAK tujuh langkah ke register PAK; impor lewat pratinjau
 * yang tidak diterapkan dua kali; jejak berantai hash; pengaturan yang
 * hanya membuka butir sesuai hak; peran klinis yang hanya diberikan
 * administrator; lingkup perusahaan; dan seluruh halaman dengan data
 * contoh.
 *
 * Waktu uji: 9 Desember 2026 pukul 09.00 WITA.
 */
class MohisTest extends TestCase
{
    use RefreshDatabase;

    private Company $c;

    /** Pria 52 tahun, perokok aktif, sindrom metabolik lengkap — RAHMA Critical. GDP dalam mmol/L. */
    private const BERAT = [
        'TD_SIS' => '150', 'TD_DIA' => '95', 'TINGGI' => '170', 'BERAT' => '82', 'LP' => '98', 'TG' => '180', 'HDL' => '35',
        'GDP' => ['5,8', 'mmol/L'], 'MEROKOK' => 'AKTIF', 'AKTIVITAS' => 'RINGAN', 'DM' => 'TIDAK',
    ];

    /** Pria 45 tahun dengan obesitas sentral ringan — RAHMA Medium (2×2). */
    private const SEDANG = [
        'TD_SIS' => '128', 'TD_DIA' => '82', 'TINGGI' => '170', 'BERAT' => '78', 'LP' => '92', 'TG' => '120', 'HDL' => '45',
        'GDP' => '95', 'MEROKOK' => 'TIDAK', 'AKTIVITAS' => 'RINGAN', 'DM' => 'TIDAK',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 01:00:00');
        $this->c = Company::create(['name' => 'PT Tambang Uji']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengguna(?string $peran, array $lain = []): User
    {
        return User::factory()->create($lain + ['company_id' => $this->c->id, 'mohis_role' => $peran]);
    }

    private function pekerja(array $lain = []): M\Pekerja
    {
        return M\Pekerja::withoutGlobalScopes()->create($lain + [
            'company_id' => $this->c->id, 'kode' => 'UJI-001', 'nama' => 'Pekerja Uji Satu', 'jenis_kelamin' => 'Laki-laki',
            'tanggal_lahir' => '1974-05-10', 'perusahaan' => 'PT Mitra Uji', 'site' => 'Site Uji', 'departemen' => 'Hauling',
            'jabatan' => 'Operator Dump Truck', 'kritis' => 'Ya', 'status' => 'Aktif',
        ]);
    }

    /** Isian observasi formulir: 'KODE' => nilai, atau 'KODE' => [nilai, satuan]. */
    private function isian(array $nilai): array
    {
        return array_map(fn ($v) => is_array($v) ? ['nilai' => $v[0], 'satuan' => $v[1]] : ['nilai' => $v], $nilai);
    }

    private function periksa(M\Pekerja $w, array $nilai, string $tanggal = '2026-12-08')
    {
        return $this->post('/mohis/pemeriksaan', ['pekerja_id' => $w->id, 'tanggal' => $tanggal, 'jenis' => 'Berkala',
            'klinik' => 'Klinik Site Uji', 'observasi' => $this->isian($nilai)]);
    }

    /** CSV berkepala templat MOHIS. */
    private function csv(array $baris): string
    {
        $isi = implode(',', Impor::TEMPLAT)."\n";
        foreach ($baris as $b) $isi .= implode(',', array_map(fn ($k) => $b[$k] ?? '', Impor::TEMPLAT))."\n";

        return $isi;
    }

    /* ═══════════ akses ═══════════ */

    public function test_akses_mengikuti_peran_dan_setiap_penolakan_tercatat(): void
    {
        $w = $this->pekerja();

        // Tanpa peran MOHIS tidak ada pintu sama sekali.
        $this->actingAs($this->pengguna(null))->get('/mohis')->assertForbidden();

        // HR diarahkan ke kelayakan; rekam klinis tertutup dan penolakannya tercatat.
        $hr = $this->pengguna('hr');
        $this->actingAs($hr)->get('/mohis')->assertRedirect(route('mohis.kelayakan'));
        $this->get('/mohis/kelayakan')->assertOk();
        $this->get('/mohis/antrean')->assertForbidden();
        $this->get('/mohis/pekerja/'.$w->id)->assertForbidden();
        $tolak = M\Jejak::withoutGlobalScopes()->where('aksi', 'akses_ditolak')->where('user_id', $hr->id)->orderBy('id')->get();
        $this->assertSame(['Butuh hak klinis · GET /mohis/antrean', 'Butuh hak klinis · GET /mohis/pekerja/'.$w->id], $tolak->pluck('ringkasan')->all());
        $this->assertSame('hr', $tolak[0]->peran);

        // Manajemen: dasbor agregat saja.
        $this->actingAs($this->pengguna('eksekutif'))->get('/mohis')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Mohis/Dasbor'));
        $this->get('/mohis/kohort')->assertForbidden();
        $this->get('/mohis/kelayakan')->assertForbidden();

        // Paramedis: rekam klinis dan input, tetapi tidak menandatangani kelayakan atau membuka pengaturan.
        $this->actingAs($this->pengguna('paramedis'))->get('/mohis/antrean')->assertOk();
        $this->get('/mohis/pemeriksaan/baru')->assertOk();
        $this->post('/mohis/kelayakan', ['pekerja_id' => $w->id, 'status' => M\Keputusan::FIT])->assertForbidden();
        $this->get('/mohis/pengaturan')->assertForbidden();

        // HSE: surveilans pajanan, tanpa rekam klinis.
        $this->actingAs($this->pengguna('hse'))->get('/mohis')->assertOk();
        $this->get('/mohis/surveilans')->assertOk();
        $this->get('/mohis/pekerja/'.$w->id)->assertForbidden();

        $this->assertSame(8, M\Jejak::withoutGlobalScopes()->where('aksi', 'akses_ditolak')->count());
        $this->assertSame(0, M\Keputusan::withoutGlobalScopes()->count());
    }

    /* ═══════════ input & koreksi ═══════════ */

    public function test_input_mcu_membakukan_satuan_menilai_dan_membuka_tugas_urgent(): void
    {
        Notification::fake();
        $dokter = $this->pengguna('dokter', ['name' => 'dr. Uji Dokter']);
        $w = $this->pekerja();

        $this->actingAs($this->pengguna('paramedis'));
        $this->periksa($w, self::BERAT)->assertSessionHasNoErrors()->assertRedirect();

        $p = M\Pemeriksaan::withoutGlobalScopes()->sole();
        $this->assertSame([Prioritas::URGENT, 52, 'manual'], [$p->prioritas, $p->usia, $p->sumber]);

        // Nilai mentah dan satuannya tetap tersimpan di samping nilai baku.
        $gdp = M\Observasi::withoutGlobalScopes()->where('kode', 'GDP')->sole();
        $this->assertSame(['5,8', 'mmol/L', 'mg/dL'], [$gdp->nilai_mentah, $gdp->satuan_mentah, $gdp->satuan]);
        $this->assertEqualsWithDelta(104.49, (float) $gdp->nilai, 0.01);

        $rahma = M\Skor::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->where('kode', 'RAHMA')->sole();
        $this->assertSame(['Critical', Registri::versi('RAHMA')], [$rahma->kategori, $rahma->versi]);

        // Tugas URGENT bertenggat 48 jam sejak dihitung; dokter diberi tahu tanpa isi klinis.
        $t = M\TindakLanjut::withoutGlobalScopes()->sole();
        $this->assertSame([Prioritas::URGENT, M\TindakLanjut::TERBUKA, '2026-12-11 01:00:00'], [$t->prioritas, $t->status, $t->tenggat->toDateTimeString()]);
        Notification::assertSentTo($dokter, TindakLanjutMohis::class, function (TindakLanjutMohis $n) {
            $teks = $n->isi['subjek'].' '.implode(' ', $n->isi['baris']);
            $this->assertStringContainsString('UJI-001', $teks);
            $this->assertStringContainsString('11/12/2026 09:00 WITA', $teks, 'tenggat dalam jam setempat');
            foreach (['Critical', 'RAHMA', 'metabolik', '150', 'Pekerja Uji Satu'] as $rahasia) {
                $this->assertStringNotContainsString($rahasia, $teks);
            }

            return true;
        });
        $this->assertSame(1, M\Jejak::withoutGlobalScopes()->where('aksi', 'periksa')->count());

        // Tanggal masa depan, pemeriksaan ganda, diastolik ≥ sistolik, satuan tanpa aturan, isian kosong.
        $this->periksa($w, ['TD_SIS' => '120'], '2026-12-10')->assertSessionHasErrors('tanggal');
        $this->periksa($w, ['TD_SIS' => '120'])->assertSessionHasErrors('tanggal');
        $this->periksa($w, ['TD_SIS' => '120', 'TD_DIA' => '125'], '2026-12-01')->assertSessionHasErrors('observasi.TD_DIA.nilai');
        $this->periksa($w, ['TG' => ['1.5', 'g/L']], '2026-12-01')->assertSessionHasErrors('observasi.TG.nilai');
        $this->periksa($w, [], '2026-12-01')->assertSessionHasErrors('observasi');
        $this->assertSame(1, M\Pemeriksaan::withoutGlobalScopes()->count());
    }

    public function test_koreksi_menyimpan_nilai_lama_lalu_menghitung_ulang(): void
    {
        $w = $this->pekerja(['kode' => 'UJI-002', 'tanggal_lahir' => '1981-03-02', 'kritis' => 'Tidak']);
        $this->actingAs($this->pengguna('paramedis'));
        $this->periksa($w, self::SEDANG)->assertSessionHasNoErrors();
        $p = M\Pemeriksaan::withoutGlobalScopes()->sole();
        $t = M\TindakLanjut::withoutGlobalScopes()->sole();
        $this->assertSame([Prioritas::TINJAU, Prioritas::TINJAU, '2027-01-08 01:00:00'], [$p->prioritas, $t->prioritas, $t->tenggat->toDateTimeString()]);

        $lp = M\Observasi::withoutGlobalScopes()->where('kode', 'LP')->sole();
        $koreksi = fn (int $id, array $isi) => $this->post('/mohis/observasi/'.$id.'/koreksi', $isi);
        $koreksi($lp->id, ['nilai' => '85', 'alasan' => 'abc'])->assertSessionHasErrors('alasan');
        $koreksi($lp->id, ['nilai' => '92', 'alasan' => 'Pita ukur terbaca salah'])->assertSessionHasErrors('nilai');
        $koreksi($lp->id, ['nilai' => '85', 'alasan' => 'Pita ukur terbaca salah'])->assertSessionHasNoErrors();

        // Baris lama tetap ada sebagai riwayat; baris baru menunjuk ke sana.
        $this->assertFalse($lp->refresh()->aktif);
        $baru = M\Observasi::withoutGlobalScopes()->where('kode', 'LP')->where('aktif', true)->sole();
        $this->assertSame([$lp->id, 'Pita ukur terbaca salah', 85.0], [$baru->koreksi_dari, $baru->alasan_koreksi, (float) $baru->nilai]);

        // Dihitung ulang: RAHMA turun ke Low dan tugas tinjau dibatalkan otomatis.
        $this->assertSame('Low', M\Skor::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->where('kode', 'RAHMA')->value('kategori'));
        $this->assertSame(Prioritas::RENDAH, $p->refresh()->prioritas);
        $this->assertSame(M\TindakLanjut::BATAL, $t->refresh()->status);
        $this->assertStringStartsWith('Dibatalkan otomatis', $t->catatan);

        // Baris yang sudah dikoreksi tidak dikoreksi dua kali.
        $koreksi($lp->id, ['nilai' => '80', 'alasan' => 'Koreksi kedua'])->assertSessionHasErrors('nilai');

        // Observasi yang menyusul: STOP-BANG 6 pada jabatan tidak kritis → tugas tinjau baru.
        $tambah = ['kode' => 'STOP_BANG', 'nilai' => '6', 'alasan' => 'Kuesioner diserahkan menyusul'];
        $this->post('/mohis/pemeriksaan/'.$p->id.'/observasi', $tambah)->assertSessionHasNoErrors();
        $this->post('/mohis/pemeriksaan/'.$p->id.'/observasi', $tambah)->assertSessionHasErrors('kode');
        $this->assertSame([M\TindakLanjut::BATAL, M\TindakLanjut::TERBUKA], M\TindakLanjut::withoutGlobalScopes()->orderBy('id')->pluck('status')->all());
        $this->assertSame(2, M\Jejak::withoutGlobalScopes()->where('aksi', 'koreksi')->count());
    }

    public function test_review_tinggi_dan_segera_hanya_ditutup_dokter(): void
    {
        Notification::fake();
        $dokter = $this->pengguna('dokter', ['name' => 'dr. Uji Dokter']);
        $w = $this->pekerja();
        $this->actingAs($this->pengguna('paramedis'));
        $this->periksa($w, self::BERAT)->assertSessionHasNoErrors();
        $t = M\TindakLanjut::withoutGlobalScopes()->sole();

        $this->put('/mohis/antrean/'.$t->id, ['status' => M\TindakLanjut::BATAL])->assertSessionHasErrors('catatan');
        $this->put('/mohis/antrean/'.$t->id, ['status' => M\TindakLanjut::SELESAI])->assertForbidden();
        $this->put('/mohis/antrean/'.$t->id, ['status' => M\TindakLanjut::DIJADWALKAN, 'catatan' => 'Konsul dokter Kamis pagi'])->assertSessionHasNoErrors();
        $this->assertSame([M\TindakLanjut::DIJADWALKAN, null], [$t->refresh()->status, $t->selesai_pada]);

        Carbon::setTestNow('2026-12-10 03:00:00');
        $this->actingAs($dokter)->put('/mohis/antrean/'.$t->id, ['status' => M\TindakLanjut::SELESAI, 'catatan' => 'Sudah dikonsulkan'])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame([M\TindakLanjut::SELESAI, $dokter->id, '2026-12-10 03:00:00'], [$t->status, $t->selesai_oleh, $t->selesai_pada->toDateTimeString()]);
        $this->put('/mohis/antrean/'.$t->id, ['status' => M\TindakLanjut::DIJADWALKAN])->assertSessionHasErrors('status');

        // Hitung ulang tidak membuka lagi review yang sudah selesai.
        $this->post('/mohis/pemeriksaan/'.$t->pemeriksaan_id.'/hitung')->assertSessionHasNoErrors();
        $this->assertSame(1, M\TindakLanjut::withoutGlobalScopes()->count());

        $this->get('/mohis/antrean')->assertOk()->assertInertia(fn (Assert $p) => $p->where('kepatuhan', ['selesai' => 1, 'tepat' => 1]));
    }

    /* ═══════════ kelayakan & OHSEC Statistik ═══════════ */

    public function test_kelayakan_ditandatangani_dokter_dan_amandemen_memperbarui_rekam_mcu_yang_sama(): void
    {
        Notification::fake();
        $dokter = $this->pengguna('dokter', ['name' => 'dr. Uji Dokter']);
        $w = $this->pekerja();
        $this->actingAs($dokter);
        $this->periksa($w, self::BERAT)->assertSessionHasNoErrors();
        $p = M\Pemeriksaan::withoutGlobalScopes()->sole();
        $tanda = ['pekerja_id' => $w->id, 'pemeriksaan_id' => $p->id, 'status' => M\Keputusan::TERBATAS,
            'catatan_klinis' => 'Hipertensi derajat 2; kontrol ulang tiga bulan.'];
        $batas = ['pembatasan' => 'Tidak mengoperasikan unit pada shift malam'];

        $this->post('/mohis/kelayakan', $tanda)->assertSessionHasErrors('pembatasan');
        $this->post('/mohis/kelayakan', $tanda + $batas + ['berlaku_sampai' => '2026-11-30'])->assertSessionHasErrors('berlaku_sampai');
        $this->post('/mohis/kelayakan', $tanda + $batas)->assertSessionHasNoErrors();

        // Masa berlaku bawaan: tanggal pemeriksaan + interval MCU; catatan klinis terenkripsi.
        $k = M\Keputusan::withoutGlobalScopes()->sole();
        $this->assertSame([1, true, '2027-12-08', 'dr. Uji Dokter', Sinkron::TERKIRIM],
            [$k->versi, $k->aktif, $k->berlaku_sampai->toDateString(), $k->penanda_tangan, $k->sinkron]);
        $this->assertStringNotContainsString('Hipertensi', (string) DB::table('mohis_keputusan')->value('catatan_klinis'));

        // Rekam MCU OHSEC Statistik: hasil dan pembatasan non-medis, tanpa catatan klinis.
        $mcu = StatMcu::withoutGlobalScopes()->sole();
        $this->assertSame(['mohis:mcu:'.$p->id, 'Fit Terbatas', $batas['pembatasan'], 'UJI-001'], [$mcu->asal_ref, $mcu->hasil, $mcu->pembatasan, $mcu->nrp]);
        $this->assertStringNotContainsString('Hipertensi', json_encode($mcu->getAttributes()));

        // Satu pemeriksaan, satu keputusan berjalan.
        $this->post('/mohis/kelayakan', $tanda + ['pembatasan' => 'Pembatasan lain'])->assertSessionHasErrors('pemeriksaan_id');

        // Amandemen: versi baru, versi lama tersimpan; baris Statistik yang sama diperbarui.
        $this->post('/mohis/kelayakan/'.$k->id.'/amandemen', ['status' => M\Keputusan::FIT])->assertSessionHasErrors('alasan');
        $this->post('/mohis/kelayakan/'.$k->id.'/amandemen', ['status' => M\Keputusan::FIT, 'alasan' => 'Tekanan darah terkontrol pada kontrol ulang'])
            ->assertSessionHasNoErrors();
        $v2 = M\Keputusan::withoutGlobalScopes()->where('aktif', true)->sole();
        $this->assertSame([2, $k->id, M\Keputusan::FIT], [$v2->versi, $v2->menggantikan_id, $v2->status]);
        $this->assertFalse($k->refresh()->aktif);
        $mcu = StatMcu::withoutGlobalScopes()->sole();
        $this->assertSame(['Fit', null], [$mcu->hasil, $mcu->pembatasan]);
        $this->post('/mohis/kelayakan/'.$k->id.'/amandemen', ['status' => M\Keputusan::FIT, 'alasan' => 'Amandemen versi lama'])->assertSessionHasErrors('status');

        // Kunci keras periode Statistik menahan pengiriman.
        Periode::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'bulan' => '2026-12', 'kunci' => Periode::KERAS]);
        $this->post('/mohis/kelayakan/'.$v2->id.'/amandemen', ['status' => M\Keputusan::SEMENTARA, 'alasan' => 'Keluhan nyeri dada saat bekerja'])
            ->assertSessionHasNoErrors();
        $v3 = M\Keputusan::withoutGlobalScopes()->where('aktif', true)->sole();
        $this->assertSame(Sinkron::TERTAHAN, $v3->sinkron);
        $this->assertSame('Fit', StatMcu::withoutGlobalScopes()->sole()->hasil, 'periode berkunci keras tidak berubah');

        // Kunci lunak hanya ditembus HSE pemegang hak verifikasi Statistik.
        Periode::withoutGlobalScopes()->where('bulan', '2026-12')->update(['kunci' => Periode::LUNAK]);
        $this->post('/mohis/kelayakan/'.$v3->id.'/sinkron')->assertSessionHas('galat');
        $this->actingAs($this->pengguna('hse', ['statistik_role' => 'hse']))->post('/mohis/kelayakan/'.$v3->id.'/sinkron')->assertSessionHas('ok');
        $this->assertSame(['Unfit Sementara', Sinkron::TERKIRIM], [StatMcu::withoutGlobalScopes()->sole()->hasil, $v3->refresh()->sinkron]);

        // HR: status dan pembatasan saja — tanpa catatan klinis dan tanpa antrean tanda tangan.
        $this->actingAs($this->pengguna('hr'))->get('/mohis/kelayakan')->assertOk()->assertInertia(fn (Assert $pg) => $pg
            ->where('klinis', false)->where('menunggu', [])
            ->where('baris.0.keputusan.status', M\Keputusan::SEMENTARA)
            ->missing('baris.0.keputusan.catatan_klinis'));
    }

    /* ═══════════ PAK ═══════════ */

    public function test_pak_tujuh_langkah_dan_register_pak_statistik(): void
    {
        $dokter = $this->pengguna('dokter', ['name' => 'dr. Uji Dokter']);
        $paramedis = $this->pengguna('paramedis');
        $w = $this->pekerja();
        $bising = M\Pajanan::withoutGlobalScopes()->create(['company_id' => $this->c->id, 'tanggal' => '2026-10-14', 'seg' => 'SEG Hauling',
            'departemen' => 'Hauling', 'lokasi' => 'Kabin dump truck', 'agen' => 'Bising', 'nilai' => 92, 'satuan' => 'dBA', 'nab' => 85,
            'rasio' => 5.04, 'metode' => 'Dosimetri personal 8 jam']);
        $buka = ['tanggal' => '2026-12-01', 'pekerja_id' => $w->id, 'diagnosis' => 'Gangguan pendengaran sensorineural bilateral'];

        $this->actingAs($paramedis);
        $this->post('/mohis/pak', $buka + ['icd10' => 'XYZ'])->assertSessionHasErrors('icd10');
        $this->post('/mohis/pak', $buka + ['icd10' => 'h83.3', 'kelompok' => M\Pak::KELOMPOK[1]])->assertSessionHasNoErrors();
        $pak = M\Pak::withoutGlobalScopes()->sole();
        $this->assertSame(['PAK-2026-001', 'H83.3', 'draf', 1], [$pak->nomor, $pak->icd10, $pak->status, $pak->langkah_selesai]);
        $this->assertStringNotContainsString('sensorineural', (string) DB::table('mohis_pak')->value('diagnosis'), 'diagnosis terenkripsi');

        // Keputusan final butuh langkah 1–6 lengkap, dan hanya dokter yang menetapkan.
        $pakPasti = ['keputusan' => M\Pak::PAK, 'dasar' => 'Takik 4 kHz bilateral dengan pajanan bising di atas NAB'];
        $this->actingAs($dokter)->post('/mohis/pak/'.$pak->id.'/tetapkan', $pakPasti)->assertSessionHasErrors('keputusan');
        $this->actingAs($paramedis)->post('/mohis/pak/'.$pak->id.'/tetapkan', ['keputusan' => M\Pak::RUJUK, 'dasar' => 'Rujuk spesialis okupasi'])->assertForbidden();

        $ubah = $buka + ['icd10' => 'H83.3', 'kelompok' => M\Pak::KELOMPOK[1], 'pajanan_ukur' => [$bising->id],
            'pajanan_uraian' => 'Operator dump truck sembilan tahun', 'pajanan_cukup' => 'tidak',
            'langkah' => [3 => 'Pola takik sesuai pajanan bising', 4 => 'Dosis harian sekitar lima kali NAB', 5 => 'Tanpa riwayat obat ototoksik', 6 => 'Tanpa hobi menembak']];
        $this->put('/mohis/pak/'.$pak->id, $ubah)->assertSessionHasNoErrors();
        $this->assertSame(6, $pak->refresh()->langkah_selesai);
        $this->assertSame('Bising', $pak->pajanan['ukur'][0]['agen']);

        // Langkah 4 menyatakan pajanan tidak cukup: tidak dapat ditetapkan PAK.
        $this->actingAs($dokter)->post('/mohis/pak/'.$pak->id.'/tetapkan', $pakPasti)->assertSessionHasErrors('keputusan');
        $this->actingAs($paramedis)->put('/mohis/pak/'.$pak->id, ['pajanan_cukup' => 'cukup'] + $ubah)->assertSessionHasNoErrors();
        $this->actingAs($dokter)->post('/mohis/pak/'.$pak->id.'/tetapkan', $pakPasti)->assertSessionHasNoErrors();

        $pak->refresh();
        $this->assertSame(['ditetapkan', M\Pak::PAK, 7, 'dr. Uji Dokter', Sinkron::TERKIRIM], [$pak->status, $pak->keputusan, $pak->langkah_selesai, $pak->penetap, $pak->sinkron]);
        $s = StatPak::withoutGlobalScopes()->sole();
        $this->assertSame(['mohis:pak:'.$pak->id, 'ditetapkan', 'H83.3', 'Bising', 'UJI-001'], [$s->asal_ref, $s->status, $s->golongan_icd, $s->paparan, $s->nrp]);

        // Kasus yang sudah ditetapkan terkunci; dibuka kembali oleh dokter, register turun ke dugaan.
        $this->actingAs($paramedis)->put('/mohis/pak/'.$pak->id, $ubah)->assertSessionHas('galat');
        $this->actingAs($dokter)->post('/mohis/pak/'.$pak->id.'/buka', ['alasan' => 'Audiogram ulang menunjukkan perbaikan'])->assertSessionHasNoErrors();
        $this->assertSame(['draf', null], [$pak->refresh()->status, $pak->keputusan]);
        $this->assertSame('dugaan', StatPak::withoutGlobalScopes()->sole()->status);

        // Nomor kasus berikutnya berurutan per tahun.
        $this->actingAs($paramedis)->post('/mohis/pak', ['tanggal' => '2026-12-02', 'pekerja_id' => $w->id, 'diagnosis' => 'Dermatitis kontak iritan'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['PAK-2026-001', 'PAK-2026-002'], M\Pak::withoutGlobalScopes()->orderBy('id')->pluck('nomor')->all());
    }

    /* ═══════════ impor ═══════════ */

    public function test_impor_mcu_lewat_pratinjau_dan_berkas_yang_sama_tidak_diterapkan_dua_kali(): void
    {
        $this->actingAs($this->pengguna('paramedis'));
        $sah = ['employee_code' => 'IMP-001', 'display_name' => 'Pekerja Impor Satu', 'department' => 'Geologi', 'job_role' => 'Geolog',
            'safety_critical' => 'false', 'exam_date' => '2026-11-20', 'sex_for_model' => 'F', 'age_years' => '31', 'bp_sys_mmhg' => '116',
            'bp_dia_mmhg' => '74', 'height_cm' => '160', 'weight_kg' => '55', 'waist_cm' => '73', 'smoking_status' => 'NEVER',
            'dm_diagnosis' => 'false', 'physical_activity_jcs' => 'MODERATE', 'triglycerides_mgdl' => '98', 'hdl_mgdl' => '62',
            'fpg_mgdl' => '4.8', 'fpg_unit' => 'mmol/L'];
        $isi = $this->csv([
            $sah,
            ['employee_code' => 'IMP-002', 'exam_date' => '2026-12-20'] + $sah,
            ['employee_code' => 'IMP-003', 'sex_for_model' => 'X'] + $sah,
            ['employee_code' => ''] + $sah,
            ['employee_code' => 'IMP-005', 'fpg_unit' => 'g/L'] + $sah,
        ]);

        $this->post('/mohis/impor', ['berkas' => UploadedFile::fake()->createWithContent('mcu-november.csv', $isi)])->assertSessionHas('ok');
        $b = M\Impor::withoutGlobalScopes()->sole();
        $this->assertSame([M\Impor::PRATINJAU, 5, 1, 4], [$b->status, $b->baris, $b->diterima, $b->ditolak]);
        $this->assertSame(0, M\Pemeriksaan::withoutGlobalScopes()->count(), 'pratinjau belum menulis rekam klinis');
        $galat = collect($b->ringkasan['ditolak'])->pluck('galat')->flatten()->implode(' | ');
        foreach (['di masa depan', 'sex_for_model', 'employee_code kosong', 'g/L'] as $sebab) $this->assertStringContainsString($sebab, $galat);

        $this->post('/mohis/impor/'.$b->id.'/terapkan')->assertSessionHasNoErrors();
        $this->assertSame([M\Impor::DITERAPKAN, null], [$b->refresh()->status, $b->data]);
        $p = M\Pemeriksaan::withoutGlobalScopes()->sole();
        $this->assertSame(['impor', $b->id, '2026-11-20'], [$p->sumber, $p->impor_id, $p->tanggal->toDateString()]);
        $w = M\Pekerja::withoutGlobalScopes()->sole();
        $this->assertSame(['IMP-001', 'Perempuan', 'Tidak'], [$w->kode, $w->jenis_kelamin, $w->kritis]);
        $this->assertEqualsWithDelta(86.48, (float) M\Observasi::withoutGlobalScopes()->where('kode', 'GDP')->value('nilai'), 0.01);
        $this->assertSame('Low', M\Skor::withoutGlobalScopes()->where('pemeriksaan_id', $p->id)->where('kode', 'RAHMA')->value('kategori'));

        // Berkas yang sama persis: pratinjau memberi tahu, penerapan ditolak.
        $this->post('/mohis/impor', ['berkas' => UploadedFile::fake()->createWithContent('mcu-november-lagi.csv', $isi)]);
        $ulang = M\Impor::withoutGlobalScopes()->latest('id')->first();
        $this->assertTrue($ulang->ringkasan['pernah']);
        $this->post('/mohis/impor/'.$ulang->id.'/terapkan')->assertSessionHasErrors('berkas');
        $this->post('/mohis/impor/'.$ulang->id.'/batal')->assertSessionHas('ok');
        $this->assertSame([M\Impor::DIBATALKAN, null], [$ulang->refresh()->status, $ulang->data]);
        $this->post('/mohis/impor/'.$ulang->id.'/terapkan')->assertSessionHasErrors('berkas');

        // Berkas Excel yang belum disimpan sebagai CSV, dan kolom wajib yang hilang.
        $this->post('/mohis/impor', ['berkas' => UploadedFile::fake()->createWithContent('mcu.csv', "PK\0\0xlsx")])->assertSessionHasErrors('berkas');
        $this->post('/mohis/impor', ['berkas' => UploadedFile::fake()->createWithContent('format-lama.csv', "nama,tanggal\nA,2026-11-01\n")])->assertSessionHas('galat');
        $lama = M\Impor::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame(['employee_code', 'exam_date'], $lama->ringkasan['kolom_kurang']);
        $this->post('/mohis/impor/'.$lama->id.'/terapkan')->assertSessionHasErrors('berkas');
        $this->assertSame(1, M\Pemeriksaan::withoutGlobalScopes()->count());
    }

    /* ═══════════ jejak, pengaturan, peran, lingkup ═══════════ */

    public function test_jejak_audit_berantai_menolak_suntingan_dan_menunjukkan_baris_yang_diubah(): void
    {
        $w = $this->pekerja();
        $this->actingAs($this->pengguna('dokter'));
        foreach (['review_klinis', 'kelayakan', 'pak'] as $tujuan) $this->get('/mohis/pekerja/'.$w->id.'?tujuan='.$tujuan)->assertOk();

        $baris = M\Jejak::withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame(['review_klinis', 'kelayakan', 'pak'], $baris->pluck('tujuan')->all());
        $this->assertSame($baris[0]->hash, $baris[1]->hash_sebelum);
        $this->assertSame(['baris' => 3, 'utuh' => true, 'putus_di' => null], M\Jejak::periksa($this->c->id));

        // Model menolak disunting dan dihapus.
        $tengah = $baris[1];
        $tengah->ringkasan = 'Rekam disunting';
        $this->assertFalse($tengah->save());
        $this->assertFalse($baris[2]->delete());
        $this->assertSame(3, M\Jejak::withoutGlobalScopes()->count());

        // Suntingan langsung di basis data memutus rantai tepat di barisnya.
        DB::table('mohis_jejak')->where('id', $tengah->id)->update(['ringkasan' => 'Rekam UJI-001 (disunting di basis data)']);
        $this->assertSame(['baris' => 2, 'utuh' => false, 'putus_di' => $tengah->id], M\Jejak::periksa($this->c->id));
        $this->get('/mohis/jejak')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('rantai.0.utuh', false)->where('rantai.0.putus_di', $tengah->id));
    }

    public function test_pengaturan_hanya_membuka_butir_sesuai_hak_dan_batas_aman_terkunci(): void
    {
        $dokter = $this->pengguna('dokter', ['name' => 'dr. Uji Dokter']);
        $pengelola = $this->pengguna('pengelola');

        $butir = fn (array $d, string $k) => collect($d)->firstWhere('kunci', $k)['boleh'];
        $this->actingAs($dokter)->get('/mohis/pengaturan')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('diatur', fn ($d) => $butir($d->all(), 'sla_urgent_jam') === true && $butir($d->all(), 'ambang_supresi') === false)
            ->where('terkunci', fn ($t) => count($t) >= 5));

        // Dokter: butir klinis; butir pengelola yang ikut terkirim diabaikan.
        $klinis = ['kebijakan_rentang' => 'clamp', 'sla_urgent_jam' => 24, 'sla_tinggi_hari' => 5, 'sla_tinjau_hari' => 30];
        $this->put('/mohis/pengaturan', ['sla_urgent_jam' => 72] + $klinis)->assertSessionHasErrors('sla_urgent_jam');
        $this->put('/mohis/pengaturan', ['sla_tinjau_hari' => 3] + $klinis)->assertSessionHasErrors('sla_tinjau_hari');
        $this->put('/mohis/pengaturan', $klinis + ['ambang_supresi' => 20, 'sinkron_statistik' => false])->assertSessionHasNoErrors();
        $s = M\Setelan::withoutGlobalScopes()->sole();
        $this->assertSame(['clamp', 24, 5, 5, true, 'dr. Uji Dokter'],
            [$s->kebijakan_rentang, $s->sla_urgent_jam, $s->sla_tinggi_hari, $s->ambang_supresi, $s->sinkron_statistik, $s->kebijakan_penetap]);

        // Pengelola: butir non-klinis; ambang supresi tidak dapat diturunkan di bawah 5.
        $umum = ['ambang_supresi' => 8, 'interval_mcu_bulan' => 6, 'pengingat_hari' => 45, 'sinkron_statistik' => true, 'satuan_tampil' => 'mmol/L'];
        $this->actingAs($pengelola)->put('/mohis/pengaturan', ['ambang_supresi' => 3] + $umum)->assertSessionHasErrors('ambang_supresi');
        $this->put('/mohis/pengaturan', ['interval_mcu_bulan' => 24] + $umum)->assertSessionHasErrors('interval_mcu_bulan');
        $this->put('/mohis/pengaturan', $umum + ['kebijakan_rentang' => 'tidak_dihitung', 'sla_urgent_jam' => 48])->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame([8, 6, 45, 'mmol/L', 'clamp', 24],
            [$s->ambang_supresi, $s->interval_mcu_bulan, $s->pengingat_hari, $s->satuan_tampil, $s->kebijakan_rentang, $s->sla_urgent_jam]);

        $this->actingAs($this->pengguna('paramedis'))->put('/mohis/pengaturan', $umum)->assertForbidden();
        $this->assertSame(2, M\Jejak::withoutGlobalScopes()->where('aksi', 'setelan')->count());

        // SLA baru berlaku untuk perhitungan berikutnya.
        Notification::fake();
        $this->actingAs($dokter);
        $this->periksa($this->pekerja(), self::BERAT)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-10 01:00:00', M\TindakLanjut::withoutGlobalScopes()->sole()->tenggat->toDateTimeString());
    }

    public function test_peran_klinis_hanya_diberikan_dan_dicabut_administrator(): void
    {
        $pengelola = $this->pengguna('pengelola');
        $staf = $this->pengguna(null);

        $this->actingAs($pengelola);
        $this->put('/mohis/pengguna/'.$staf->id, ['peran' => 'dokter'])->assertSessionHas('galat');
        $this->put('/mohis/pengguna/'.$pengelola->id, ['peran' => 'eksekutif'])->assertSessionHas('galat');
        $this->put('/mohis/pengguna/'.$staf->id, ['peran' => 'hr'])->assertSessionHas('ok');
        $this->assertSame(['hr', 'pengelola'], [$staf->refresh()->mohis_role, $pengelola->refresh()->mohis_role]);

        $admin = User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true]);
        $this->actingAs($admin)->put('/mohis/pengguna/'.$staf->id, ['peran' => 'dokter'])->assertSessionHas('ok');
        $this->assertSame('dokter', $staf->refresh()->mohis_role);

        // Pengelola juga tidak dapat mencabut peran dokter.
        $this->actingAs($pengelola)->put('/mohis/pengguna/'.$staf->id, ['peran' => 'hr'])->assertSessionHas('galat');
        $this->assertSame('dokter', $staf->refresh()->mohis_role);

        $this->assertSame(['akses_ditolak', 'akses_ditolak', 'peran', 'peran', 'akses_ditolak'],
            M\Jejak::withoutGlobalScopes()->orderBy('id')->pluck('aksi')->all());
    }

    public function test_rekam_perusahaan_lain_tidak_terbuka(): void
    {
        $lain = Company::create(['name' => 'PT Lain Uji']);
        $asing = $this->pekerja(['company_id' => $lain->id, 'kode' => 'LAIN-001']);
        $tugas = M\TindakLanjut::withoutGlobalScopes()->create(['company_id' => $lain->id, 'pekerja_id' => $asing->id,
            'prioritas' => Prioritas::TINJAU, 'jenis' => Prioritas::TUGAS[Prioritas::TINJAU], 'tenggat' => '2026-12-20 00:00:00', 'status' => M\TindakLanjut::TERBUKA]);

        $this->actingAs($this->pengguna('dokter'));
        $this->get('/mohis/pekerja/'.$asing->id)->assertNotFound();
        $this->periksa($asing, ['TD_SIS' => '120'])->assertSessionHasErrors('pekerja_id');
        $this->put('/mohis/antrean/'.$tugas->id, ['status' => M\TindakLanjut::SELESAI])->assertNotFound();
        $this->post('/mohis/kelayakan', ['pekerja_id' => $asing->id, 'status' => M\Keputusan::FIT])->assertSessionHasErrors('pekerja_id');

        $this->assertSame(0, M\Pemeriksaan::withoutGlobalScopes()->count());
        $this->assertSame(0, M\Keputusan::withoutGlobalScopes()->count());
        $this->assertSame(M\TindakLanjut::TERBUKA, $tugas->refresh()->status);
    }

    /* ═══════════ halaman dengan data contoh ═══════════ */

    public function test_semua_halaman_terbuka_dengan_data_contoh(): void
    {
        Notification::fake();
        $c = Company::create(['name' => 'PT Contoh MOHIS', 'demo' => true]);
        $admin = User::factory()->create(['company_id' => $c->id, 'is_admin' => true]);
        User::factory()->create(['company_id' => $c->id]);
        $hasil = DataContoh::muat($c, $admin);
        $this->assertGreaterThan(3000, $hasil['dibuat']['MOHIS'] ?? 0);

        $q = fn (string $kelas) => $kelas::withoutGlobalScopes()->where('company_id', $c->id);

        // Cerita demo: temuan URGENT yang masih berjalan, sinkron yang tertahan kunci periode, PAK di tiap tahap.
        $urgent = $q(M\TindakLanjut::class)->where('prioritas', Prioritas::URGENT)->whereIn('status', M\TindakLanjut::BERJALAN)->first();
        $this->assertNotNull($urgent);
        $this->assertGreaterThan(0, $q(M\Keputusan::class)->where('aktif', true)->where('sinkron', Sinkron::TERTAHAN)->count());
        $this->assertEqualsCanonicalizing(['ditetapkan', 'draf', 'dirujuk'], $q(M\Pak::class)->distinct()->pluck('status')->all());
        $this->assertTrue(M\Jejak::periksa($c->id)['utuh'], 'rantai jejak data contoh utuh');

        // Tidak ada yang tercatat di masa depan, dan setiap pemeriksaan sudah dinilai.
        foreach ([M\Pemeriksaan::class, M\Observasi::class, M\Skor::class, M\TindakLanjut::class, M\Keputusan::class, M\Pak::class, M\Jejak::class, M\Impor::class] as $kelas) {
            $this->assertSame(0, $q($kelas)->where('created_at', '>', now())->count(), class_basename($kelas).' tercatat di masa depan');
        }
        $this->assertSame(0, $q(M\Pemeriksaan::class)->where('tanggal', '>', Waktu::kini()->toDateString())->count());
        $this->assertSame(0, $q(M\Pemeriksaan::class)->whereNull('dihitung_pada')->count());
        $this->assertSame(0, $q(M\TindakLanjut::class)->where('status', M\TindakLanjut::SELESAI)->where('selesai_pada', '>', now())->count());

        $this->actingAs($admin);
        $pak = $q(M\Pak::class)->first();
        $halaman = [
            '/mohis' => 'Mohis/Dasbor', '/mohis/kohort' => 'Mohis/Kohort', '/mohis/antrean' => 'Mohis/Antrean',
            '/mohis/pekerja/'.$urgent->pekerja_id => 'Mohis/Profil', '/mohis/pemeriksaan/baru' => 'Mohis/Periksa',
            '/mohis/kalkulator?TD_SIS=150&TD_DIA=95&jk=L&usia=52' => 'Mohis/Kalkulator', '/mohis/kelayakan' => 'Mohis/Kelayakan',
            '/mohis/pak' => 'Mohis/Pak', '/mohis/pak/'.$pak->id => 'Mohis/PakRinci', '/mohis/surveilans' => 'Mohis/Surveilans',
            '/mohis/impor' => 'Mohis/Impor', '/mohis/pengaturan' => 'Mohis/Pengaturan', '/mohis/jejak' => 'Mohis/Jejak',
            '/mohis/log' => 'Aplikasi/Log', '/mohis/pengguna' => 'Aplikasi/Pengguna',
        ];
        foreach ($halaman as $url => $komponen) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }
        foreach (Katalog::semua() as $kunci => $mod) {
            $this->get('/mohis/'.$mod['slug'])->assertOk()->assertInertia(fn (Assert $p) => $p->component('Aplikasi/Modul')
                ->where('modul.kunci', $kunci)->where('aplikasi.kunci', 'mohis'));
        }
        $this->get('/mohis/jejak')->assertInertia(fn (Assert $p) => $p->where('rantai.0.utuh', true));
        $this->get('/mohis/impor/templat')->assertOk();

        // Deret grafik dasbor harus larik, bukan objek berkunci.
        $this->get('/mohis')->assertInertia(fn (Assert $p) => $p
            ->where('dasbor.tren', fn ($s) => array_is_list($s->all()))
            ->where('dasbor.disupresi', false));

        // Manajemen hanya melihat angka agregat: tidak satu pun nama pekerja ikut terkirim.
        $eksekutif = User::factory()->create(['company_id' => $c->id, 'mohis_role' => 'eksekutif']);
        $props = json_encode($this->actingAs($eksekutif)->get('/mohis')->assertOk()->viewData('page')['props']);
        foreach ($q(M\Pekerja::class)->pluck('nama') as $nama) {
            $this->assertStringNotContainsString($nama, $props, 'nama pekerja terbuka di dasbor manajemen');
        }
    }

    /* ═══════════ dasbor gabungan & data contoh MOHIS saja ═══════════ */

    public function test_administrator_tanpa_perusahaan_melihat_gabungan_lalu_memilih_dari_kartunya(): void
    {
        $contoh = Company::create(['name' => 'PT Contoh Dasbor', 'demo' => true]);
        $this->pekerja();
        $admin = User::factory()->create(['company_id' => null, 'is_admin' => true]);

        $this->actingAs($admin)->get('/mohis')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Mohis/Dasbor')
            ->where('perusahaan', null)->where('namaPerusahaan', 'Semua perusahaan')
            ->where('gabungan.jumlah', 2)->where('gabungan.berisi', 1)->where('gabungan.lainnya', 0)->where('gabungan.adaContoh', true)
            // Yang berisi data lebih dulu, lalu perusahaan contoh.
            ->where('gabungan.perusahaan.0.id', $this->c->id)->where('gabungan.perusahaan.0.pekerja', 1)->where('gabungan.perusahaan.0.contoh', false)
            ->where('gabungan.perusahaan.1.id', $contoh->id)->where('gabungan.perusahaan.1.pekerja', 0)->where('gabungan.perusahaan.1.contoh', true)
            ->where('tautanContoh', '/admin/system#data-contoh')->where('perusahaanContoh', false));

        // Kartu perusahaan hanya membawa jumlah: nama pekerja tidak ikut.
        $kartu = json_encode($this->get('/mohis')->viewData('page')['props']['gabungan']);
        $this->assertStringNotContainsString('Pekerja Uji Satu', $kartu);

        // Kartu memindahkan perusahaan yang dilihat, sama dengan menu kanan atas.
        $this->post('/perusahaan-dilihat', ['perusahaan' => $contoh->id])->assertRedirect();
        $this->get('/mohis')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('perusahaan', $contoh->id)->where('namaPerusahaan', 'PT Contoh Dasbor')
            ->where('gabungan', null)->where('perusahaanContoh', true));

        // Selain administrator: tanpa kartu gabungan dan tanpa tautan ke Admin › Sistem.
        $this->actingAs($this->pengguna('dokter'))->get('/mohis')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('namaPerusahaan', 'PT Tambang Uji')->where('gabungan', null)
            ->where('tautanContoh', null)->where('perusahaanContoh', false));
    }

    public function test_mohis_contoh_mengisi_perusahaan_contoh_saja_tanpa_menyentuh_modul_lain(): void
    {
        Notification::fake();
        $kosong = Company::create(['name' => 'PT Contoh Kosong', 'demo' => true]);
        User::factory()->create(['company_id' => $kosong->id, 'is_admin' => true]);
        User::factory()->create(['company_id' => $kosong->id]);
        $berisi = Company::create(['name' => 'PT Contoh Berisi', 'demo' => true]);
        $lama = $this->pekerja(['company_id' => $berisi->id, 'kode' => 'LAMA-001']);
        $nyata = $this->pekerja();

        // Isi Statistik milik perusahaan contoh itu sendiri, dimuat sebelum MOHIS ada:
        // satu Rekam MCU, periode yang sudah dikunci keras berpotret, dan kunci lunak.
        $mcuStatistik = StatMcu::withoutGlobalScopes()->create(['company_id' => $kosong->id, 'pekerja' => 'Pekerja Statistik',
            'nrp' => 'ST-01', 'tanggal' => '2026-08-03', 'hasil' => 'Fit', 'jenis' => 'Berkala']);
        $keras = Periode::withoutGlobalScopes()->create(['company_id' => $kosong->id, 'bulan' => '2026-10', 'kunci' => Periode::KERAS,
            'dikunci_pada' => '2026-11-04 02:00:00', 'potret' => ['jam' => 64436, 'kesehatan' => ['tenaga' => 1, 'pak' => 0]]]);
        $lunak = Periode::withoutGlobalScopes()->create(['company_id' => $kosong->id, 'bulan' => '2026-11', 'kunci' => Periode::LUNAK,
            'dikunci_pada' => '2026-12-01 00:00:00']);

        $this->artisan('mohis:contoh')->assertSuccessful();

        $pekerja = fn (Company $c) => M\Pekerja::withoutGlobalScopes()->where('company_id', $c->id)->count();
        $this->assertSame(52, $pekerja($kosong));
        $this->assertSame(1, $pekerja($berisi), 'perusahaan contoh yang sudah berisi dilewati tanpa --ulang');
        $this->assertSame(1, $pekerja($this->c), 'perusahaan sungguhan tidak pernah tersentuh');
        $this->assertTrue(M\Pekerja::withoutGlobalScopes()->whereKey($nyata->id)->exists());

        // Statistik: baris miliknya sendiri utuh, kunci kembali seperti semula.
        $this->assertTrue(StatMcu::withoutGlobalScopes()->whereKey($mcuStatistik->id)->exists());
        $this->assertSame(Periode::KERAS, $keras->refresh()->kunci);
        $this->assertSame(Periode::LUNAK, $lunak->refresh()->kunci);
        $this->assertSame(64436, $keras->potret['jam'], 'potret kunci keras di luar indikator kesehatan tidak berubah');
        $this->assertGreaterThan(1, $keras->potret['kesehatan']['tenaga'], 'indikator kesehatan potret dihitung ulang dengan Rekam MCU dari MOHIS');

        // Urutan pemuatan penuh: yang ditandatangani sebelum kunci terkirim ke bulan terkunci,
        // yang sesudahnya tertahan.
        $mohis = fn () => StatMcu::withoutGlobalScopes()->where('company_id', $kosong->id)->where('asal_ref', 'like', 'mohis:%');
        $this->assertGreaterThan(0, $mohis()->whereBetween('tanggal', ['2026-10-01', '2026-10-31'])->count());
        $this->assertGreaterThan(0, M\Keputusan::withoutGlobalScopes()->where('company_id', $kosong->id)->where('sinkron', Sinkron::TERTAHAN)->count());
        $this->assertTrue(M\Jejak::periksa($kosong->id)['utuh']);

        // --ulang memuat ulang perusahaan yang diminta saja, dan baris lamanya dibuang.
        $kirim = $mohis()->count();
        $this->artisan('mohis:contoh', ['--perusahaan' => [$berisi->id], '--ulang' => true])->assertSuccessful();
        $this->assertSame(52, $pekerja($berisi));
        $this->assertFalse(M\Pekerja::withoutGlobalScopes()->whereKey($lama->id)->exists());
        $this->assertSame($kirim, $mohis()->count(), 'perusahaan contoh lain tidak ikut dimuat ulang');

        // Perusahaan sungguhan tidak dapat diminta.
        $this->artisan('mohis:contoh', ['--perusahaan' => [$this->c->id], '--ulang' => true])
            ->expectsOutputToContain('Tidak ada perusahaan contoh dengan ID itu')->assertSuccessful();
        $this->assertSame(1, $pekerja($this->c));
    }
}
