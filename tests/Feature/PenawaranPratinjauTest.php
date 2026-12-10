<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Pembelian\{Penawaran, Produk};
use App\Models\User;
use App\Support\Pembelian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\MenjalankanTs;
use Tests\TestCase;

/**
 * Pratinjau hitung di layar (resources/js/penawaran.ts) dan hitungan yang
 * tersimpan di peladen (PenawaranHarga, Penawaran::hitungUlang).
 *
 * ── YANG DIJAGA DI SINI ──
 *
 * Penjual menyusun surat sambil melihat angka di layar; yang tercetak dan
 * ditagihkan adalah angka peladen. Keduanya ditulis di dua bahasa oleh dua
 * berkas, dan tidak satu galat pun akan muncul bila keduanya mulai berbeda:
 * penjual menjanjikan satu angka dan calon pembeli menerima kertas dengan
 * angka lain. Maka tiap skenario di sini dikirim ke peladen sungguhan, lalu
 * masukan yang sama dihitung oleh berkas TypeScript-nya yang dijalankan node
 * (lihat MenjalankanTs), dan keduanya harus sama persis, rupiah demi rupiah.
 */
class PenawaranPratinjauTest extends TestCase
{
    use RefreshDatabase, MenjalankanTs;

    private Company $c;

    /** @var array<string,Produk> */
    private array $produk = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->c = Company::create(['name' => 'PT Uji Pratinjau', 'code' => 'UPR']);

        $this->produk['web'] = Produk::create([
            'kode' => 'WEB', 'nama' => 'Paket Website EQOHSEE', 'jenis' => Produk::WEBSITE,
            'harga' => 8_000_000, 'harga_tambahan' => 3_000_000, 'masa_bulan' => 0, 'aktif' => true, 'urutan' => 1,
        ]);
        $this->produk['apl'] = Produk::create([
            'kode' => 'APP1', 'nama' => 'Aplikasi Satu', 'jenis' => Produk::APLIKASI,
            'harga' => 1_500_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 2,
        ]);
        $this->produk['apl2'] = Produk::create([
            'kode' => 'APP2', 'nama' => 'Aplikasi Dua', 'jenis' => Produk::APLIKASI,
            'harga' => 2_000_000, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 3,
        ]);
        $this->produk['srv'] = Produk::create([
            'kode' => 'SRV', 'nama' => 'Server dan Hosting', 'jenis' => Produk::LAYANAN,
            'harga' => 3_000_000, 'harga_cpu' => 500_000, 'harga_ram' => 500_000,
            'masa_bulan' => 12, 'aktif' => true, 'urutan' => 4,
        ]);
        $this->produk['mel'] = Produk::create([
            'kode' => 'MEL', 'nama' => 'Pemeliharaan Tahunan', 'jenis' => Produk::PEMELIHARAAN,
            'harga' => 2_000_000, 'modul_per_blok' => 3, 'masa_bulan' => 12, 'aktif' => true, 'urutan' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['company_id' => $this->c->id, 'is_admin' => true, 'email_verified_at' => now()]);
    }

    /** Kiriman formulir yang sah; $ubah menimpa kuncinya. */
    private function isian(array $ubah = []): array
    {
        return $ubah + [
            'penerima_nama' => 'Budi Santoso', 'perusahaan' => 'PT Tambang Uji',
            'perihal' => 'Penawaran Harga Platform EQOHSEE',
            'tanggal' => '2026-12-10', 'berlaku_sampai' => '2027-01-09',
            'diskon_jenis' => 'persen', 'diskon_persen' => 0, 'diskon_nominal' => 0,
            'ppn_persen' => 0, 'sertakan_pemeliharaan' => false,
            'butir' => [['produk_id' => $this->produk['apl']->id, 'jumlah' => 1]],
        ];
    }

    /** Kirim satu surat; bila ditolak, galatnya menyebut skenario mana. */
    private function kirim(User $admin, array $isian, string $nama): void
    {
        $respons = $this->actingAs($admin)->post(route('pembelian.penawaran.simpan'), $isian);

        try {
            $respons->assertSessionHasNoErrors();
        } catch (\Throwable $e) {
            $this->fail("Skenario '{$nama}' ditolak peladen: ".$e->getMessage());
        }
    }

    private function kelompok(Produk $p): string
    {
        return match ($p->jenis) {
            Produk::WEBSITE       => 'website',
            Produk::APLIKASI      => 'aplikasi',
            Produk::LAYANAN       => 'layanan',
            Produk::PAKET_ANGGOTA => 'langganan',
            default               => 'tambahan',
        };
    }

    /** Katalog seperti yang dikirim peladen ke layar formulir: pasangan [id, produk]. */
    private function katalog(): array
    {
        return Produk::aktif()->whereNot('jenis', Produk::PEMELIHARAAN)->get()->map(fn (Produk $p) => [$p->id, [
            'id' => $p->id, 'nama' => $p->nama, 'keterangan' => $p->keterangan,
            'harga' => (int) $p->harga, 'harga_tambahan' => $p->harga_tambahan,
            'aturan' => $p->aturanServer(), 'masa' => $p->masaBerlaku(), 'kelompok' => $this->kelompok($p),
        ]])->values()->all();
    }

    /**
     * Skenario: kunci `p` menunjuk produk di $this->produk; baris tanpa `p`
     * adalah baris ketikan penjual.
     *
     * @return array<string,array<string,mixed>>
     */
    private function skenario(): array
    {
        return [
            'satu aplikasi tanpa potongan' => [
                'butir' => [['p' => 'apl', 'jumlah' => 1]],
            ],
            'tiga paket website dan aplikasi, diskon pecahan, PPN, pemeliharaan' => [
                'butir' => [['p' => 'web', 'jumlah' => 3], ['p' => 'apl', 'jumlah' => 2]],
                'diskon_persen' => 12.5, 'ppn_persen' => 11, 'sertakan_pemeliharaan' => true,
            ],
            'server berspesifikasi dengan diskon nominal' => [
                'butir' => [['p' => 'srv', 'jumlah' => 2, 'cpu' => 4, 'ram' => 8]],
                'diskon_jenis' => 'nominal', 'diskon_nominal' => 750_000, 'ppn_persen' => 11,
            ],
            'diskon nominal melebihi subtotal' => [
                'butir' => [['p' => 'apl', 'jumlah' => 1]],
                'diskon_jenis' => 'nominal', 'diskon_nominal' => 99_999_999_999, 'ppn_persen' => 11,
            ],
            'harga katalog ditimpa dan baris ketikan' => [
                'butir' => [
                    ['p' => 'apl', 'jumlah' => 2, 'harga' => 900_000],
                    ['nama' => 'Pelatihan pengguna', 'jumlah' => 3, 'harga' => 1_250_000, 'masa_bulan' => 0],
                ],
                'ppn_persen' => 11,
            ],
            'pembulatan setengah rupiah, persen pecahan' => [
                'butir' => [['nama' => 'Jasa', 'jumlah' => 1, 'harga' => 3_333_333, 'masa_bulan' => 0]],
                'diskon_persen' => 33.33, 'ppn_persen' => 11.25,
            ],
            'tepat setengah rupiah dibulatkan ke atas' => [
                'butir' => [['nama' => 'Biaya kecil', 'jumlah' => 1, 'harga' => 4_550, 'masa_bulan' => 0]],
                'ppn_persen' => 11,
            ],
            'angka besar' => [
                'butir' => [['nama' => 'Paket besar', 'jumlah' => 999, 'harga' => 99_999_999_999, 'masa_bulan' => 0]],
                'diskon_persen' => 7.5, 'ppn_persen' => 11,
            ],
            'delapan modul dan kelipatan pemeliharaan' => [
                'butir' => [['p' => 'apl', 'jumlah' => 7], ['p' => 'apl2', 'jumlah' => 1]],
                'sertakan_pemeliharaan' => true, 'ppn_persen' => 11,
            ],
            'satu paket website dengan pemeliharaan' => [
                'butir' => [['p' => 'web', 'jumlah' => 1]],
                'sertakan_pemeliharaan' => true,
            ],
            'pemeliharaan dimatikan' => [
                'butir' => [['p' => 'apl', 'jumlah' => 4]],
                'sertakan_pemeliharaan' => false,
            ],
            'layanan tanpa modul tidak dipelihara' => [
                'butir' => [['p' => 'srv', 'jumlah' => 1, 'cpu' => 2, 'ram' => 4]],
                'sertakan_pemeliharaan' => true,
            ],
        ];
    }

    /** Hasil yang tersimpan di peladen, dalam urutan kunci yang sama dengan yang dicetak layar. */
    private function dariPeladen(Penawaran $p): array
    {
        $p->load('items');
        $otomatis = $p->items->first(fn ($i) => (bool) $i->otomatis);

        return [
            'subtotal' => (int) $p->subtotal, 'diskon' => (int) $p->diskon, 'dpp' => (int) $p->dpp,
            'ppn' => (int) $p->ppn, 'total' => (int) $p->total, 'modul' => $p->jumlahModul(),
            'otomatis' => $otomatis
                ? ['jumlah' => (int) $otomatis->jumlah, 'harga' => (int) $otomatis->harga, 'subtotal' => (int) $otomatis->subtotal]
                : null,
        ];
    }

    #[Test]
    public function pratinjau_layar_sama_dengan_hitungan_peladen_di_setiap_skenario(): void
    {
        $admin = $this->admin();
        $pemeliharaan = $this->produk['mel'];

        $peladen = [];
        $masukan = [];

        foreach ($this->skenario() as $nama => $s) {
            $butir = array_map(function (array $b) {
                $p = isset($b['p']) ? $this->produk[$b['p']] : null;
                unset($b['p']);

                return $p ? ['produk_id' => $p->id] + $b : $b;
            }, $s['butir']);

            $kirim = $this->isian(['butir' => $butir] + array_diff_key($s, ['butir' => 1]));

            $this->kirim($admin, $kirim, $nama);

            $peladen[$nama] = $this->dariPeladen(Penawaran::query()->orderByDesc('id')->firstOrFail());

            $masukan[$nama] = [
                'baris' => array_map(fn (array $b, int $n) => [
                    'kunci' => $n, 'produk_id' => $b['produk_id'] ?? null,
                    'kelompok' => isset($b['produk_id']) ? $this->kelompok(Produk::findOrFail($b['produk_id'])) : null,
                    'nama' => $b['nama'] ?? '', 'keterangan' => '', 'jumlah' => $b['jumlah'],
                    'harga' => $b['harga'] ?? null, 'cpu' => $b['cpu'] ?? 0, 'ram' => $b['ram'] ?? 0,
                    'masa_bulan' => $b['masa_bulan'] ?? 12,
                ], $butir, array_keys($butir)),
                'pemeliharaan' => [
                    'nama' => $pemeliharaan->nama, 'harga' => (int) $pemeliharaan->harga,
                    'modulPerBlok' => (int) ($pemeliharaan->modul_per_blok ?? 1),
                ],
                'modulPaket' => Pembelian::modulPaket(),
                'sertakanPemeliharaan' => (bool) ($kirim['sertakan_pemeliharaan'] ?? false),
                'diskonJenis' => $kirim['diskon_jenis'],
                'diskonPersen' => $kirim['diskon_persen'],
                'diskonNominal' => $kirim['diskon_nominal'],
                'ppnPersen' => $kirim['ppn_persen'],
            ];
        }

        $data = json_encode(['katalog' => $this->katalog(), 'skenario' => $masukan], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $layar = $this->jalankanTs(str_replace('__DATA__', $data, <<<'TS'
import { hitungPratinjau } from './penawaran.ts';

const data = __DATA__;
const katalog = new Map(data.katalog);
const hasil = {};

for (const [nama, m] of Object.entries(data.skenario)) {
  const h = hitungPratinjau({ ...m, katalog });

  hasil[nama] = {
    subtotal: h.subtotal, diskon: h.diskon, dpp: h.dpp, ppn: h.ppn, total: h.total, modul: h.modul,
    otomatis: h.otomatis ? { jumlah: h.otomatis.jumlah, harga: h.otomatis.harga, subtotal: h.otomatis.subtotal } : null,
  };
}

console.log(JSON.stringify(hasil));
TS), ['halamanCetak', 'penawaran', 'hargaBertingkat']);

        foreach ($peladen as $nama => $nilai) {
            $this->assertSame($nilai, $layar[$nama] ?? null,
                "Skenario '{$nama}': angka di layar berbeda dari angka yang tersimpan dan ditagihkan.");
        }

        /* 4.550 x 11% = 500,5 rupiah: setengah dibulatkan ke atas, bukan ke bawah dan bukan genap. */
        $this->assertSame(501, $peladen['tepat setengah rupiah dibulatkan ke atas']['ppn']);

        /* Skenario harus benar-benar menjalankan kedua cabang pemeliharaan,
           supaya kesamaan di atas bukan kesamaan dua nol. */
        $this->assertTrue(collect($peladen)->contains(fn ($h) => $h['otomatis'] !== null), 'Tidak ada skenario dengan baris pemeliharaan.');
        $this->assertTrue(collect($peladen)->contains(fn ($h) => $h['otomatis'] === null), 'Tidak ada skenario tanpa baris pemeliharaan.');
        $this->assertTrue(collect($peladen)->contains(fn ($h) => $h['diskon'] > 0 && $h['ppn'] > 0), 'Tidak ada skenario dengan diskon dan PPN sekaligus.');
    }

    #[Test]
    public function rincian_termin_layar_sama_dengan_termin_peladen(): void
    {
        $admin = $this->admin();

        /* Tiap himpunan memuat harga dasarnya sendiri: sisa pembulatan baru terlihat bila totalnya
           tidak habis dibagi persennya. Total yang kebetulan bulat tidak membedakan "sisa jatuh ke
           termin terakhir" dari "tiap termin dibulatkan sendiri". */
        $set = [
            'dua termin' => ['harga' => 3_333_333, 'ppn' => 11, 'termin' => [
                ['label' => 'Uang muka', 'persen' => 30], ['label' => 'Pelunasan', 'persen' => 70],
            ]],
            'tiga bagian dari seratus rupiah' => ['harga' => 100, 'ppn' => 0, 'termin' => [
                ['label' => 'Tahap 1', 'persen' => 33.33], ['label' => 'Tahap 2', 'persen' => 33.33], ['label' => 'Tahap 3', 'persen' => 33.34],
            ]],
            'sepuluh termin sama besar dengan sisa' => ['harga' => 1_000_003, 'ppn' => 0,
                'termin' => array_map(fn ($n) => ['label' => "Cicilan {$n}", 'persen' => 10], range(1, 10))],
            'satu termin penuh' => ['harga' => 3_333_333, 'ppn' => 11, 'termin' => [['label' => 'Dibayar penuh', 'persen' => 100]]],
            'pecahan terkecil' => ['harga' => 1_000_003, 'ppn' => 0, 'termin' => [
                ['label' => 'Tanda jadi', 'persen' => 0.01], ['label' => 'Sisanya', 'persen' => 99.99],
            ]],
        ];

        $normal = fn (array $r) => array_map(
            fn ($t) => ['label' => (string) $t['label'], 'persen' => (float) $t['persen'], 'nominal' => (int) $t['nominal']],
            $r,
        );

        $peladen = [];
        $masukan = [];

        $adaSisa = false;

        foreach ($set as $nama => $s) {
            $termin = $s['termin'];

            $this->kirim($admin, $this->isian([
                'butir' => [['nama' => 'Jasa', 'jumlah' => 1, 'harga' => $s['harga'], 'masa_bulan' => 0]],
                'ppn_persen' => $s['ppn'], 'termin' => $termin,
            ]), $nama);

            $p = Penawaran::query()->orderByDesc('id')->firstOrFail();
            $rinci = $p->terminRinci();

            $this->assertSame((int) $p->total, array_sum(array_column($rinci, 'nominal')),
                "Skenario '{$nama}': jumlah termin di peladen harus tepat sama dengan total.");

            /* Termin terakhir yang dibulatkan sendiri akan berbeda dari sisanya. */
            $sendiri = intdiv((int) $p->total * (int) round(end($termin)['persen'] * 100) + 5000, 10000);
            $adaSisa = $adaSisa || end($rinci)['nominal'] !== $sendiri;

            $peladen[$nama] = $normal($rinci);
            $masukan[$nama] = ['total' => (int) $p->total, 'termin' => $termin];
        }

        $this->assertTrue($adaSisa, 'Tidak ada skenario yang meninggalkan sisa pembulatan: ujinya tidak membedakan aturan sisa.');

        $layar = $this->jalankanTs(str_replace('__DATA__', json_encode($masukan, JSON_UNESCAPED_UNICODE), <<<'TS'
import { rincianTermin, jumlahTerminBp } from './penawaran.ts';

const data = __DATA__;
const hasil = {};

for (const [nama, m] of Object.entries(data)) {
  hasil[nama] = {
    rinci: rincianTermin(m.total, m.termin),
    bp: jumlahTerminBp(m.termin),
  };
}

console.log(JSON.stringify(hasil));
TS), ['halamanCetak', 'penawaran', 'hargaBertingkat']);

        foreach ($peladen as $nama => $rinci) {
            $this->assertSame($rinci, $normal($layar[$nama]['rinci']),
                "Skenario '{$nama}': nominal termin di layar berbeda dari yang ditagihkan.");

            $this->assertSame(10000, $layar[$nama]['bp'], "Skenario '{$nama}': layar harus menganggap jumlah persen tepat 100.");
        }
    }

    #[Test]
    public function pembulatan_persen_dan_pembagian_basis_poin_sama_dengan_php(): void
    {
        $persen = [0, 0.01, 1, 7.5, 11, 11.25, 12.5, 33.33, 99.99, 100];
        $nilai  = [0, 1, 4_999, 5_000, 5_001, 3_333_333, 99_999_999_999, 99_899_999_999_001];
        $bp     = [0, 1, 1_100, 1_125, 3_333, 7_500, 10_000];

        $kasus = [];
        foreach ($nilai as $n) foreach ($bp as $b) $kasus[] = [$n, $b];

        $hasil = $this->jalankanTs(str_replace(['__PERSEN__', '__KASUS__'], [json_encode($persen), json_encode($kasus)], <<<'TS'
import { persenKeBp, bagiBp } from './penawaran.ts';

const persen = __PERSEN__;
const kasus = __KASUS__;

console.log(JSON.stringify({
  persen: persen.map((p) => persenKeBp(p)),
  bagi: kasus.map(([n, b]) => bagiBp(n, b)),
  tidakSah: [persenKeBp(-5), persenKeBp(null), persenKeBp(undefined), persenKeBp('abc'), persenKeBp('12.5')],
}));
TS), ['halamanCetak', 'penawaran', 'hargaBertingkat']);

        $this->assertSame(
            array_map(fn ($p) => (int) round($p * 100), $persen),
            $hasil['persen'],
            'Persen menjadi basis poin dengan pembulatan yang sama dengan round() di peladen.',
        );

        $this->assertSame(
            array_map(fn (array $k) => intdiv($k[0] * $k[1] + 5000, 10000), $kasus),
            $hasil['bagi'],
            'Pembagian basis poin sama dengan intdiv(x * bp + 5000, 10000) di peladen, termasuk untuk angka besar.',
        );

        $this->assertSame([0, 0, 0, 0, 1250], $hasil['tidakSah'], 'Masukan yang tidak sah dihitung nol, bukan NaN.');
    }
}
