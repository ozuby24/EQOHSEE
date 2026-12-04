<?php

namespace Tests\Feature;

use App\Models\{Company, HazardReport, Inspection, InspectionItem, User};
use App\Notifications\BahayaRisikoTinggi;
use App\Support\{Hazard, StatistikBahaya, Waktu};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Notification, Storage};
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Alur Hazard Report v3.0 — isian wajib, tenggat dari risiko, kunci
 * kategori → penyebab, foto wajib saat menutup, kartu WhatsApp, lembar
 * cetak, aksi cepat monitor, peringatan risiko tinggi, dan analitik
 * tambahan (saringan perusahaan, tren jenis, temuan berulang, pengingat
 * KPI, statistik .xlsx).
 *
 * Yang paling mahal bila rusak:
 *
 *   · Tenggat. Laporan tanpa batas akhir tidak pernah tampil terlambat
 *     dan tidak pernah ditagih — dan tidak ada galat yang muncul.
 *   · Penutupan tanpa bukti. Satu-satunya syarat penutupan adalah foto
 *     tindak lanjut; jalan pintas yang melompatinya membuat status
 *     "Closed" tidak berarti apa-apa.
 *   · Peringatan risiko tinggi. Yang gagal terkirim tidak terlihat oleh
 *     siapa pun sampai bahayanya terjadi; yang menggagalkan laporan
 *     karena surelnya gagal lebih buruk lagi.
 */
class HazardAlurTest extends TestCase
{
    use RefreshDatabase;

    private static int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function perusahaan(string $nama = null): Company
    {
        $i = ++self::$n;

        return Company::create(['name' => $nama ?? "PT Alur {$i}", 'code' => "AL{$i}"]);
    }

    private function masuk(?Company $c = null, array $x = []): User
    {
        $u = User::factory()->create(array_merge(['is_admin' => true, 'company_id' => $c?->id], $x));
        $this->actingAs($u);

        return $u;
    }

    /** Isian formulir v3.0 yang lengkap. */
    private function isian(Company $c, array $x = []): array
    {
        return array_merge([
            'pelapor_nama'       => 'Pelapor Contoh',
            'pelapor_nrp'        => 'EMP-0001',
            'pelapor_perusahaan' => 'PT Contoh Pelapor',
            'pelapor_departemen' => 'OHSE',
            'pelapor_jabatan'    => 'Supervisor',
            'company_id'         => $c->id,
            'tanggal'            => '2026-12-01',
            'waktu'              => '07:45',
            'lokasi'             => 'Stockpile',
            'kategori'           => 'Unsafe Condition',
            'risiko'             => 'Sedang',
            'deskripsi'          => 'Tanggul pengaman tergerus di tikungan.',
            'unsafe_condition'   => ['Peralatan Atau Material Rusak'],
            'hirarki'            => 'Rekayasa',
            'rekomendasi'        => 'Bangun ulang tanggul setinggi 3/4 ban.',
        ], $x);
    }

    private function laporan(Company $c, array $x = []): HazardReport
    {
        return HazardReport::create(array_merge([
            'kode'         => 'HR-2026-'.str_pad((string) ++self::$n, 4, '0', STR_PAD_LEFT),
            'company_id'   => $c->id,
            'pelapor_nama' => 'Pelapor Uji',
            'pelapor_jabatan' => 'Supervisor',
            'tanggal'      => Waktu::kini()->toDateString(),
            'lokasi'       => 'Area uji',
            'risiko'       => 'Sedang',
            'kategori'     => 'Unsafe Condition',
            'deskripsi'    => 'Temuan uji coba.',
            'status'       => 'Open',
        ], $x));
    }

    private function gambar(string $nama = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nama, 40, 40);
    }

    /* ═══════════════ formulir ═══════════════ */

    public function test_formulir_membawa_pilihan_v3_dan_risiko_tanpa_bawaan(): void
    {
        $this->masuk($this->perusahaan());

        $this->get(route('hazard.create'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Hazard/Buat')
            ->where('awal.risiko', '')
            ->where('awal.status', 'Open')
            ->has('opsi.lokasiKelompok', 4)
            ->where('opsi.lokasiKelompok.0.grup', 'Mining Area')
            ->has('opsi.tingkat', 3)
            ->where('opsi.tingkat.0.nilai', 'Tinggi')
            ->where('opsi.tingkat.0.level', 'AAA')
            ->where('opsi.tingkat.0.hari', 1)
            ->where('opsi.bagianUnsafe.Unsafe Action', ['action' => true, 'condition' => false])
            ->where('opsi.bagianUnsafe.Near Miss', ['action' => false, 'condition' => false])
            ->has('opsi.jabatan')->has('opsi.departemen')->has('opsi.perusahaanPelapor'));
    }

    public function test_lokasi_yang_pernah_dilaporkan_ikut_menjadi_pilihan(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $this->laporan($c, ['lokasi' => 'Jalan Angkut R-07']);

        $props = $this->get(route('hazard.create'))->viewData('page')['props'];
        $akhir = end($props['opsi']['lokasiKelompok']);

        $this->assertSame('Pernah dilaporkan', $akhir['grup']);
        $this->assertSame(['Jalan Angkut R-07'], $akhir['lokasi']);
    }

    public function test_isian_wajib_v3_ditolak_bila_kosong(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $this->post(route('hazard.store'), [
            'pelapor_nama' => 'Hanya Nama', 'pelapor_jabatan' => 'Operator', 'company_id' => $c->id,
            'tanggal' => '2026-12-01', 'risiko' => 'Rendah', 'kategori' => 'Unsafe Condition', 'deskripsi' => 'x',
        ])->assertSessionHasErrors([
            'pelapor_nrp', 'pelapor_perusahaan', 'pelapor_departemen', 'waktu', 'lokasi', 'hirarki', 'rekomendasi',
        ]);

        $this->assertSame(0, HazardReport::withoutGlobalScopes()->count());
    }

    public function test_kategori_dan_hirarki_harus_dari_daftar_baku(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $this->post(route('hazard.store'), $this->isian($c, ['kategori' => 'Kategori Karangan', 'hirarki' => 'Doa']))
            ->assertSessionHasErrors(['kategori', 'hirarki']);
    }

    public function test_lokasi_lainnya_wajib_disebutkan(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $this->post(route('hazard.store'), $this->isian($c, ['lokasi' => 'Lainnya', 'lokasi_lain' => '']))
            ->assertSessionHasErrors('lokasi_lain');

        $this->post(route('hazard.store'), $this->isian($c, ['lokasi' => 'Lainnya', 'lokasi_lain' => 'Sump Pit 3']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Sump Pit 3', HazardReport::withoutGlobalScopes()->firstOrFail()->lokasi);
    }

    /* ═══════════════ tenggat dari risiko ═══════════════ */

    public function test_batas_akhir_otomatis_dari_tanggal_temuan_dan_risiko(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        foreach (['Tinggi' => '2026-12-02', 'Sedang' => '2026-12-04', 'Rendah' => '2026-12-08'] as $risiko => $harap) {
            $this->post(route('hazard.store'), $this->isian($c, ['risiko' => $risiko, 'deskripsi' => "Uji {$risiko}"]))
                ->assertSessionHasNoErrors();

            $h = HazardReport::withoutGlobalScopes()->where('deskripsi', "Uji {$risiko}")->firstOrFail();
            $this->assertSame($harap, $h->batas_akhir->toDateString(), $risiko);
        }
    }

    public function test_batas_akhir_yang_disepakati_tidak_ditimpa(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $this->post(route('hazard.store'), $this->isian($c, ['risiko' => 'Tinggi', 'batas_akhir' => '2026-12-20']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-20', HazardReport::withoutGlobalScopes()->firstOrFail()->batas_akhir->toDateString());
    }

    public function test_helper_tenggat_dan_kelas(): void
    {
        $this->assertSame('2026-12-31', Hazard::batasAkhir('Tinggi', '2026-12-30')->toDateString());
        $this->assertSame('2027-01-02', Hazard::batasAkhir('Sedang', Carbon::parse('2026-12-30'))->toDateString());
        $this->assertNull(Hazard::batasAkhir('Ngawur', '2026-12-30'));
        $this->assertNull(Hazard::batasAkhir('Tinggi', null));
        $this->assertSame('AAA · diproses 1 × 24 jam', Hazard::sla('Tinggi'));
        $this->assertSame('A · diproses 7 × 24 jam', Hazard::sla('Rendah'));
        $this->assertNull(Hazard::sla(null));
    }

    /* ═══════════════ kategori mengunci penyebab ═══════════════ */

    public function test_centang_penyebab_yang_tidak_sesuai_kategori_dibuang(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $ua = ['Tidak Mengikuti Prosedur'];
        $uc = ['Paparan Debu'];

        $this->post(route('hazard.store'), $this->isian($c, [
            'deskripsi' => 'kondisi', 'kategori' => 'Unsafe Condition', 'unsafe_action' => $ua, 'unsafe_condition' => $uc,
        ]))->assertSessionHasNoErrors();

        $this->post(route('hazard.store'), $this->isian($c, [
            'deskripsi' => 'nearmiss', 'kategori' => 'Near Miss', 'unsafe_action' => $ua, 'unsafe_condition' => $uc,
        ]))->assertSessionHasNoErrors();

        $this->post(route('hazard.store'), $this->isian($c, [
            'deskripsi' => 'gabungan', 'kategori' => 'Unsafe Action & Unsafe Condition', 'unsafe_action' => $ua, 'unsafe_condition' => $uc,
        ]))->assertSessionHasNoErrors();

        $ambil = fn (string $d) => HazardReport::withoutGlobalScopes()->where('deskripsi', $d)->firstOrFail();

        $this->assertSame([], $ambil('kondisi')->unsafe_action_list);
        $this->assertSame($uc, $ambil('kondisi')->unsafe_condition_list);

        $this->assertSame([], $ambil('nearmiss')->unsafe_action_list);
        $this->assertSame([], $ambil('nearmiss')->unsafe_condition_list);

        $this->assertSame($ua, $ambil('gabungan')->unsafe_action_list);
        $this->assertSame($uc, $ambil('gabungan')->unsafe_condition_list);
    }

    /* ═══════════════ status saat melapor & penutupan ═══════════════ */

    public function test_lapor_sebagai_closed_tanpa_foto_tindak_lanjut_ditolak(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $this->post(route('hazard.store'), $this->isian($c, ['status' => 'Closed', 'foto' => [$this->gambar()]]))
            ->assertSessionHasErrors('foto_tindaklanjut');

        $this->assertSame(0, HazardReport::withoutGlobalScopes()->count());

        // Foto temuan yang sudah dikirim TIDAK tertulis ke disk sebelum penolakan.
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_lapor_sebagai_closed_dengan_foto_langsung_tertutup(): void
    {
        $c = $this->perusahaan();
        $u = $this->masuk($c);

        $this->post(route('hazard.store'), $this->isian($c, [
            'status' => 'Closed',
            'catatan_penutupan' => 'Tanggul langsung ditimbun ulang.',
            'foto_tindaklanjut' => [$this->gambar('perbaikan.jpg')],
        ]))->assertSessionHasNoErrors();

        $h = HazardReport::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('Closed', $h->status);
        $this->assertSame($u->id, $h->closed_by);
        $this->assertNotNull($h->closed_at);
        $this->assertCount(1, (array) $h->foto_tindaklanjut);
        Storage::disk('local')->assertExists($h->foto_tindaklanjut[0]);
        $this->assertSame('Tanggul langsung ditimbun ulang.', $h->catatan_penutupan);
    }

    public function test_menutup_lewat_tindak_lanjut_menuntut_foto(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $h = $this->laporan($c);

        $this->post(route('hazard.follow', $h), ['status' => 'Closed'])
            ->assertSessionHasErrors('foto_tindaklanjut');
        $this->assertSame('Open', $h->fresh()->status);

        // Memproses tidak butuh bukti.
        $this->post(route('hazard.follow', $h), ['status' => 'In Progress'])->assertSessionHasNoErrors();
        $this->assertSame('In Progress', $h->fresh()->status);

        $this->post(route('hazard.follow', $h), [
            'status' => 'Closed', 'foto_tindaklanjut' => [$this->gambar()],
        ])->assertSessionHasNoErrors();
        $this->assertSame('Closed', $h->fresh()->status);
    }

    public function test_foto_tindak_lanjut_yang_sudah_ada_cukup_untuk_menutup(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $h = $this->laporan($c, ['status' => 'In Progress', 'foto_tindaklanjut' => ['hazard/lama.jpg']]);

        $this->post(route('hazard.follow', $h), ['status' => 'Closed'])->assertSessionHasNoErrors();
        $this->assertSame('Closed', $h->fresh()->status);
    }

    public function test_dibuka_kembali_menghapus_jejak_penutupan(): void
    {
        $c = $this->perusahaan();
        $u = $this->masuk($c);
        $h = $this->laporan($c, [
            'status' => 'Closed', 'closed_by' => $u->id, 'closed_at' => now(),
            'foto_tindaklanjut' => ['hazard/lama.jpg'],
        ]);

        $this->post(route('hazard.follow', $h), ['status' => 'In Progress'])->assertSessionHasNoErrors();

        $h->refresh();
        $this->assertSame('In Progress', $h->status);
        $this->assertNull($h->closed_by);
        $this->assertNull($h->closed_at);
    }

    /* ═══════════════ kartu WhatsApp & lembar cetak ═══════════════ */

    public function test_teks_wa_berformat_kartu_v3(): void
    {
        $c = $this->perusahaan('PT Tujuan Contoh');
        $this->masuk($c);
        $h = $this->laporan($c, [
            'risiko' => 'Tinggi', 'kategori' => 'Unsafe Action', 'tanggal' => '2026-12-01', 'waktu' => '07:45',
            'pelapor_departemen' => 'OHSE', 'hirarki' => 'Eliminasi', 'rekomendasi' => 'Hentikan pekerjaan.',
            'batas_akhir' => '2026-12-02',
        ]);

        $props = $this->get(route('hazard.show', $h))->assertOk()->viewData('page')['props'];
        $t = $props['wa']['teks'];

        $this->assertStringStartsWith('*HAZARD REPORT* · '.$h->kode, $t);
        $this->assertStringContainsString('Selasa, 1 Desember 2026 / Jam 07.45 '.Waktu::singkatan(), $t);
        $this->assertStringContainsString("AAA (Prgs. 1 x 24 Jam) ✅\nAA (Prgs. 3 x 24 Jam)\n", $t);
        $this->assertStringContainsString("Tindakan Tidak Aman : ✅\nKondisi Tidak Aman :\n", $t);
        $this->assertStringContainsString('*Ditujukan kepada :* PT Tujuan Contoh', $t);
        $this->assertStringContainsString("(Eliminasi)\nHentikan pekerjaan.", $t);
        $this->assertStringContainsString('(wajib dishare di group evident apabila sdh ditindaklanjuti)', $t);
        $this->assertStringContainsString('*Batas akhir perbaikan :* 02/12/2026 · Status Open', $t);
        $this->assertStringContainsString(route('hazard.show', $h), $t);

        $this->assertSame('https://wa.me/?text='.rawurlencode($t), $props['wa']['tautan']);
        $this->assertSame('AAA', $props['r']['level']);
        $this->assertSame('AAA · diproses 1 × 24 jam', $props['r']['sla']);
        $this->assertTrue($props['r']['perluFotoTutup']);
        $this->assertSame(route('hazard.cetak', $h), $props['tautan']['cetak']);
    }

    public function test_lembar_cetak_satu_laporan(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $h = $this->laporan($c, ['risiko' => 'Rendah', 'batas_akhir' => '2026-12-08', 'foto' => ['hazard/temuan.jpg']]);

        $this->get(route('hazard.cetak', $h))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Print/HazardLaporan')
            ->where('r.kode', $h->kode)
            ->where('r.level', 'A')
            ->where('dok.judul', 'LAPORAN BAHAYA (HAZARD REPORT)')
            ->has('r.foto', 1)
            ->where('kembali', route('hazard.show', $h)));
    }

    /* ═══════════════ monitor ═══════════════ */

    public function test_monitor_menghitung_lewat_tenggat_dan_perusahaan_terlapor(): void
    {
        $a = $this->perusahaan();
        $b = $this->perusahaan();
        $this->masuk($a);

        $kemarin = Waktu::kini()->subDay()->toDateString();
        $besok   = Waktu::kini()->addDay()->toDateString();

        $lewat = $this->laporan($a, ['batas_akhir' => $kemarin]);
        $this->laporan($a, ['batas_akhir' => $kemarin, 'status' => 'Closed']);   // sudah tutup: tidak terlambat
        $this->laporan($b, ['batas_akhir' => $besok]);

        $props = $this->get('/hazard')->assertOk()->viewData('page')['props'];

        $this->assertSame(1, $props['stat']['lewat']);
        $this->assertSame(2, $props['stat']['perusahaan']);

        $baris = collect($props['laporan'])->firstWhere('kode', $lewat->kode);
        $this->assertTrue($baris['lewatTenggat']);
        $this->assertSame('AA', $baris['level']);
        $this->assertSame(route('hazard.follow', $lewat), $baris['tindak']);
        $this->assertFalse($baris['adaFotoTindak']);
    }

    public function test_cari_monitor_juga_mencocokkan_departemen(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $this->laporan($c, ['pelapor_departemen' => 'Engineering', 'deskripsi' => 'Milik engineering']);
        $this->laporan($c, ['pelapor_departemen' => 'HRGA', 'deskripsi' => 'Milik HRGA']);

        $props = $this->get('/hazard?q=engineer')->assertOk()->viewData('page')['props'];
        $this->assertSame(['Milik engineering'], array_column($props['laporan'], 'deskripsi'));
    }

    /* ═══════════════ peringatan risiko tinggi ═══════════════ */

    public function test_risiko_tinggi_mengirim_surel_ke_ohse_bukan_ke_pelapornya(): void
    {
        Notification::fake();

        $c = $this->perusahaan();
        $pelapor = $this->masuk($c, ['is_admin' => true]);
        $ohse  = User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse', 'is_admin' => false]);
        $biasa = User::factory()->create(['company_id' => $c->id, 'is_admin' => false]);
        $mati  = User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse', 'active' => false]);
        $lain  = User::factory()->create(['company_id' => $this->perusahaan()->id, 'ohse_role' => 'ohse']);

        $this->post(route('hazard.store'), $this->isian($c, ['risiko' => 'Tinggi']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('ok', fn ($p) => str_contains($p, 'Peringatan risiko tinggi terkirim ke 1 petugas'));

        Notification::assertSentTo($ohse, BahayaRisikoTinggi::class,
            fn ($n) => $n->laporan->risiko === 'Tinggi');
        Notification::assertNotSentTo([$pelapor, $biasa, $mati, $lain], BahayaRisikoTinggi::class);
    }

    public function test_risiko_selain_tinggi_tidak_mengirim_surel(): void
    {
        Notification::fake();

        $c = $this->perusahaan();
        $this->masuk($c);
        User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse']);

        $this->post(route('hazard.store'), $this->isian($c, ['risiko' => 'Sedang']))->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_surel_yang_gagal_tidak_menggagalkan_laporan(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse']);

        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('server surel mati'));

        $this->post(route('hazard.store'), $this->isian($c, ['risiko' => 'Tinggi']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, HazardReport::withoutGlobalScopes()->count());
    }

    public function test_temuan_inspeksi_yang_dinaikkan_bertenggat_dan_memperingatkan(): void
    {
        Notification::fake();

        $c = $this->perusahaan();
        $this->masuk($c);
        $ohse = User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse']);

        $ins = Inspection::withoutGlobalScopes()->create([
            'kode' => 'INS-UJI-1', 'company_id' => $c->id, 'judul' => 'Inspeksi uji',
            'jenis' => 'Harian', 'lokasi' => 'Workshop', 'tanggal' => '2026-12-01', 'status' => 'Selesai',
        ]);
        $item = InspectionItem::create([
            'inspection_id' => $ins->id, 'uraian' => 'APAR', 'kondisi' => 'Tidak Sesuai',
            'risiko' => 'Tinggi', 'temuan' => 'APAR kedaluwarsa', 'order_index' => 1,
        ]);

        $this->post(route('inspeksi.item.angkat', $item))->assertRedirect();

        $h = HazardReport::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('2026-12-02', $h->batas_akhir->toDateString());
        Notification::assertSentTo($ohse, BahayaRisikoTinggi::class);
    }

    public function test_laporan_lapangan_risiko_tinggi_memperingatkan(): void
    {
        Notification::fake();

        $c = $this->perusahaan();
        $u = User::factory()->create(['company_id' => $c->id, 'is_admin' => false]);
        $ohse = User::factory()->create(['company_id' => $c->id, 'ohse_role' => 'ohse']);
        $this->actingAs($u);

        $this->postJson(route('lapangan.lapor.simpan'), [
            'kategori' => 'Unsafe Condition', 'deskripsi' => 'Lereng retak.', 'lokasi' => 'Pit A',
            'kemungkinan' => 4, 'keparahan' => 4,
        ])->assertCreated();

        Notification::assertSentTo($ohse, BahayaRisikoTinggi::class);
    }

    /* ═══════════════ analitik ═══════════════ */

    public function test_analitik_disaring_perusahaan_terlapor_dan_pelapor(): void
    {
        $a = $this->perusahaan();
        $b = $this->perusahaan();
        $this->masuk($a);

        $this->laporan($a, ['pelapor_perusahaan' => 'PT Pelapor Satu']);
        $this->laporan($a, ['pelapor_perusahaan' => 'PT Pelapor Dua']);
        $this->laporan($b, ['pelapor_perusahaan' => 'PT Pelapor Satu']);

        $p = fn (string $q) => $this->get('/hazard/analitik'.$q)->assertOk()->viewData('page')['props'];

        $this->assertSame(3, $p('')['total']);
        $this->assertSame(2, $p('?terlapor='.$a->id)['total']);
        $this->assertSame(2, $p('?pelapor='.urlencode('PT Pelapor Satu'))['total']);
        $this->assertSame(1, $p('?terlapor='.$b->id.'&pelapor='.urlencode('PT Pelapor Satu'))['total']);

        $saring = $p('?terlapor='.$a->id)['saring'];
        $this->assertSame((string) $a->id, $saring['terlapor']);

        // Saringan yang tidak sah diabaikan, bukan diteruskan ke kueri.
        $this->assertSame(3, $p('?terlapor=abc&bulan=bukan-bulan')['total']);

        $props = $p('');
        $judul = array_column($props['sebaran'], 'judul');
        $this->assertContains('Perusahaan terlapor', $judul);
        $this->assertContains('Perusahaan pelapor', $judul);
        $this->assertEqualsCanonicalizing(['PT Pelapor Dua', 'PT Pelapor Satu'], $props['opsiPelapor']);
    }

    public function test_analitik_membawa_tren_jenis_berulang_dan_pengingat(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);

        $kini = Waktu::kini()->toDateString();
        foreach (range(1, 3) as $i) {
            $this->laporan($c, ['lokasi' => 'CPP 62', 'kategori' => 'Unsafe Action', 'tanggal' => $kini,
                                'pelapor_nama' => 'Supervisor Contoh', 'pelapor_jabatan' => 'Supervisor']);
        }
        $this->laporan($c, ['kategori' => 'Hasil Inspeksi', 'tanggal' => $kini]);

        $props = $this->get('/hazard/analitik')->assertOk()->viewData('page')['props'];

        // Enam bulan, enam pita, kategori di luar daftar masuk "Lainnya".
        $this->assertCount(6, $props['trenJenis']);
        $akhir = end($props['trenJenis']);
        $this->assertSame(4, $akhir['total']);
        $pita = array_column($akhir['tumpuk'], 'nilai', 'label');
        $this->assertSame(3, $pita['Unsafe Action']);
        $this->assertSame(1, $pita['Lainnya']);
        $this->assertCount(6, $akhir['tumpuk']);

        $this->assertSame(1, $props['berulang']['pola']);
        $this->assertSame(3, $props['berulang']['terlibat']);
        $this->assertSame(75.0, (float) $props['berulang']['rate']);
        $this->assertSame('CPP 62', $props['berulang']['teratas'][0]['lokasi']);
        $this->assertStringContainsString('CPP 62', $props['berulang']['rekomendasi']);
        $this->assertArrayNotHasKey('semua', $props['berulang']);

        $teks = $props['pengingat']['teks'];
        $this->assertStringStartsWith('*🎯 REMINDER KPI PELAPORAN HAZARD*', $teks);
        $this->assertStringContainsString('Supervisor Contoh (Supervisor): 3/4 (75%) — kurang 1 laporan', $teks);
        $this->assertStringStartsWith('https://wa.me/?text=', $props['pengingat']['tautan']);
        $this->assertStringContainsString('/hazard/analitik/statistik', $props['statistik']);
    }

    public function test_pengingat_kosong_bila_belum_ada_pelapor(): void
    {
        $this->assertSame('', StatistikBahaya::pengingat([], [], 'Desember 2026'));

        $teks = StatistikBahaya::pengingat(
            ['a' => ['nama' => 'Manajer Contoh', 'jabatan' => 'Manager', 'gol' => 'Manager', 'target' => 1, 'aktual' => 2, 'perusahaan' => null]],
            [['nama' => 'Manager', 'orang' => 1, 'target' => 1, 'aktual' => 2, 'tercapai' => 1, 'pct' => 200]],
            'Desember 2026', 'PT Contoh',
        );

        $this->assertStringContainsString("*PT Contoh*\n_Periode: Desember 2026_", $teks);
        $this->assertStringContainsString('✅ Manager: 2/1 (200%) — 1/1 org capai', $teks);
        $this->assertStringContainsString('✅ *Semua pelapor telah mencapai target!*', $teks);
        $this->assertStringContainsString('📊 Total: 1/1 pelapor mencapai target.', $teks);
    }

    public function test_unduh_statistik_xlsx_berisi_seluruh_lembar(): void
    {
        $c = $this->perusahaan();
        $this->masuk($c);
        $this->laporan($c, ['deskripsi' => '=HYPERLINK("http://contoh")', 'risiko' => 'Tinggi']);
        $this->laporan($c, ['status' => 'Closed', 'closed_at' => now()]);

        $jawab = $this->get(route('hazard.analitik.xlsx', ['terlapor' => $c->id]))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $jawab->headers->get('Content-Type'));

        $dasar  = tempnam(sys_get_temp_dir(), 'stat');
        $berkas = $dasar.'.xlsx';
        file_put_contents($berkas, $jawab->streamedContent());
        try {
            $x = IOFactory::load($berkas);
        } finally {
            @unlink($berkas);
            @unlink($dasar);
        }

        $this->assertSame([
            'Ringkasan', 'Status', 'Risiko', 'Kategori', 'Departemen', 'Lokasi', 'Perusahaan Terlapor',
            'Perusahaan Pelapor', 'Hirarki', 'Tren Bulanan', 'Seluruh Pelapor', 'Temuan Berulang',
            'KPI per Golongan', 'Daftar Laporan',
        ], $x->getSheetNames());

        $ringkas = $x->getSheetByName('Ringkasan')->toArray();
        $this->assertSame(['Total laporan', 2], [$ringkas[4][0], (int) $ringkas[4][1]]);
        $this->assertSame($c->name, $ringkas[2][1]);

        // Deskripsi berawalan "=" tersimpan sebagai TEKS, bukan rumus.
        $daftar = $x->getSheetByName('Daftar Laporan');
        $sel = collect(range(2, 3))->map(fn ($r) => $daftar->getCell([14, $r]))
            ->first(fn ($s) => str_starts_with((string) $s->getValue(), '='));
        $this->assertNotNull($sel);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sel->getDataType());
    }
}
