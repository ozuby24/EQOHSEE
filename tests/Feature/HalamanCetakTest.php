<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\MenjalankanTs;
use Tests\TestCase;

/**
 * Pembagi halaman dokumen cetak (resources/js/halamanCetak.ts) dan geometri
 * kop (resources/js/kopCetak.ts).
 *
 * ── YANG DIJAGA DI SINI ──
 *
 * Kwitansi dan surat penawaran digambar sebagai lembar A4 tetap, dan isinya
 * dibagi ke lembar-lembar itu dari PERKIRAAN tinggi. Perkiraan yang salah
 * tidak menimbulkan galat apa pun: isi lembar terpotong di kertas, atau satu
 * halaman hampir kosong. Dua hal yang tidak boleh terjadi:
 *
 * Blok hilang atau berganti urutan. Satu butir harga yang lenyap dari kertas
 * membuat total di bawahnya tidak cocok dengan jumlah baris di atasnya.
 *
 * Judul bagian tertinggal sendirian di dasar satu lembar, sementara isinya
 * di lembar berikutnya.
 *
 * Berkas TypeScript-nya dijalankan sungguhan oleh node (lihat MenjalankanTs);
 * rumus yang dibaca ulang oleh uji hanya menguji dirinya sendiri.
 */
class HalamanCetakTest extends TestCase
{
    use MenjalankanTs;

    private const NBSP = "\u{00A0}";

    /**
     * Bagi $blok (ekspresi JS) memakai $aturan (ekspresi JS); kembalikan data
     * tiap blok per lembar.
     *
     * @return list<list<mixed>>
     */
    private function bagi(string $blok, string $aturan): array
    {
        return $this->jalankanTs(
            "import { bagiHalaman } from './halamanCetak.ts';\n"
            ."const blok = {$blok};\n"
            ."const h = bagiHalaman(blok, {$aturan});\n"
            ."console.log(JSON.stringify(h.map((s) => s.map((b) => b.data))));\n",
            ['halamanCetak'],
        );
    }

    /* ═══════════════════ pembagian lembar ═══════════════════ */

    #[Test]
    public function blok_dibagi_berurutan_dan_tidak_ada_yang_hilang(): void
    {
        $h = $this->bagi('Array.from({ length: 12 }, (_, i) => ({ tinggi: 20, data: i }))', '{ kapasitas: () => 100 }');

        $this->assertSame([[0, 1, 2, 3, 4], [5, 6, 7, 8, 9], [10, 11]], $h);
    }

    #[Test]
    public function kapasitas_dihitung_per_lembar_karena_lembar_pertama_memuat_kop_penuh(): void
    {
        $h = $this->bagi(
            'Array.from({ length: 12 }, (_, i) => ({ tinggi: 20, data: i }))',
            '{ kapasitas: (n) => (n === 0 ? 50 : 100) }',
        );

        $this->assertSame([[0, 1], [2, 3, 4, 5, 6], [7, 8, 9, 10, 11]], $h);
    }

    #[Test]
    public function judul_bagian_tidak_tertinggal_sendirian_di_dasar_lembar(): void
    {
        $h = $this->bagi(
            "[{ tinggi: 10, data: 'a' }, { tinggi: 10, data: 'b' }, { tinggi: 20, tahan: true, data: 'judul' }, { tinggi: 20, data: 'isi' }]",
            '{ kapasitas: () => 50 }',
        );

        $this->assertSame([['a', 'b'], ['judul', 'isi']], $h,
            'Judul dan butir pertamanya pindah bersama. Tanpa "tahan", judul tinggal di lembar pertama.');
    }

    #[Test]
    public function beberapa_blok_tahan_berantai_sampai_blok_biasa(): void
    {
        $h = $this->bagi(
            "[{ tinggi: 10, data: 'a' }, { tinggi: 20, tahan: true, data: 'j1' }, { tinggi: 10, tahan: true, data: 'j2' }, { tinggi: 20, data: 'isi' }]",
            '{ kapasitas: () => 50 }',
        );

        $this->assertSame([['a'], ['j1', 'j2', 'isi']], $h);
    }

    #[Test]
    public function blok_baru_memulai_lembar_tetapi_tidak_pernah_menyisakan_lembar_kosong(): void
    {
        $this->assertSame(
            [['a'], ['b', 'c']],
            $this->bagi("[{ tinggi: 10, data: 'a' }, { tinggi: 10, baru: true, data: 'b' }, { tinggi: 10, data: 'c' }]", '{ kapasitas: () => 100 }'),
        );

        $this->assertSame(
            [['a']],
            $this->bagi("[{ tinggi: 10, baru: true, data: 'a' }]", '{ kapasitas: () => 100 }'),
            'Blok pertama yang meminta lembar baru tidak boleh meninggalkan lembar kosong di depannya.',
        );
    }

    #[Test]
    public function beban_lembar_ikut_dihitung(): void
    {
        /* Kepala tabel yang diulang di tiap lembar memakan ruang, dan ruang itu
           milik lembar, bukan milik blok mana pun. */
        $h = $this->bagi(
            'Array.from({ length: 3 }, (_, i) => ({ tinggi: 20, data: i }))',
            '{ kapasitas: () => 50, beban: (isi) => (isi.length ? 15 : 0) }',
        );

        $this->assertSame([[0], [1], [2]], $h);
    }

    #[Test]
    public function kesatuan_yang_lebih_tinggi_dari_lembar_ditempatkan_sendirian_dan_tidak_dibuang(): void
    {
        $this->assertSame(
            [['a'], ['h', 'i']],
            $this->bagi("[{ tinggi: 10, data: 'a' }, { tinggi: 40, tahan: true, data: 'h' }, { tinggi: 40, data: 'i' }]", '{ kapasitas: () => 50 }'),
        );

        $this->assertSame(
            [['x']],
            $this->bagi("[{ tinggi: 90, data: 'x' }]", '{ kapasitas: () => 50 }'),
            'Tidak ada yang lebih baik yang dapat dilakukan; komponen lembar melaporkan luapannya ke layar.',
        );
    }

    #[Test]
    public function tanpa_blok_tetap_satu_lembar_dan_blok_tahan_terakhir_tetap_dipakai(): void
    {
        $this->assertSame([[]], $this->bagi('[]', '{ kapasitas: () => 50 }'));
        $this->assertSame([['x']], $this->bagi("[{ tinggi: 10, tahan: true, data: 'x' }]", '{ kapasitas: () => 50 }'));
    }

    #[Test]
    public function selisih_pecahan_biner_tidak_memecah_lembar_yang_sebenarnya_muat(): void
    {
        /* 0,1 + 0,2 bernilai 0,30000000000000004 di mesin. Tanpa toleransi,
           dua blok yang tepat muat dipindah ke dua lembar. */
        $h = $this->bagi("[{ tinggi: 0.1, data: 'a' }, { tinggi: 0.2, data: 'b' }]", '{ kapasitas: () => 0.3 }');

        $this->assertSame([['a', 'b']], $h);
    }

    /* ═══════════════════ perkiraan teks ═══════════════════ */

    #[Test]
    public function jumlah_baris_memakai_pembungkusan_kata_sungguhan(): void
    {
        $k = $this->jalankanTs(<<<'TS'
import { jumlahBaris } from './halamanCetak.ts';
console.log(JSON.stringify({
  kosong: [jumlahBaris(null, 10), jumlahBaris(undefined, 10), jumlahBaris('', 10)],
  satuBaris: jumlahBaris('satu dua tiga', 20),
  membungkus: jumlahBaris('aaaa bbbb cccc', 9),
  kataPanjangDipecah: jumlahBaris('x'.repeat(25), 10),
  barisKosongDihitung: jumlahBaris('a\n\nb', 10),
  barisBaruDipisah: [jumlahBaris('ab cd\nef gh', 5), jumlahBaris('ab cd\nef gh', 4)],
  spasiTakPutus: [jumlahBaris('aa bb cc dd', 5), jumlahBaris('aa bb cc dd', 5)],
  crlf: jumlahBaris('a\r\nb', 10),
}));
TS, ['halamanCetak']);

        $this->assertSame([0, 0, 0], $k['kosong'], 'Teks kosong tidak menggambar baris.');
        $this->assertSame(1, $k['satuBaris']);
        $this->assertSame(2, $k['membungkus'], 'Kata tidak dipotong di tengah; ia pindah ke baris berikutnya.');
        $this->assertSame(3, $k['kataPanjangDipecah'], 'Kata yang lebih panjang dari barisnya dipecah.');
        $this->assertSame(3, $k['barisKosongDihitung'], 'Baris kosong menggambar sebuah baris kosong.');
        $this->assertSame([2, 4], $k['barisBaruDipisah']);
        $this->assertSame([2, 3], $k['spasiTakPutus'], 'Spasi tak-putus mengikat dua kata menjadi satu; ia bukan tempat memutus baris.');
        $this->assertSame(2, $k['crlf']);
    }

    #[Test]
    public function pembulatan_tinggi_selalu_ke_atas_pada_sepersepuluh_milimeter(): void
    {
        $k = $this->jalankanTs(<<<'TS'
import { atas } from './halamanCetak.ts';
console.log(JSON.stringify([atas(1.01), atas(1.1), atas(0), atas(5.04), atas(2.3), atas(0.0001)]));
TS, ['halamanCetak']);

        $this->assertSame([1.1, 1.1, 0, 5.1, 2.3, 0.1], $k,
            'Perkiraan yang membulat ke bawah adalah perkiraan yang meluap; nilai yang sudah bulat tidak dinaikkan.');
    }

    #[Test]
    public function rupiah_perkalian_dan_satuan_diikat_dengan_spasi_tak_putus(): void
    {
        $n = self::NBSP;

        $k = $this->jalankanTs(<<<'TS'
import { ikatSatuan } from './halamanCetak.ts';
console.log(JSON.stringify({
  rp: ikatSatuan('Rp 12.000.000 per tahun'),
  kali: ikatSatuan('1 × Rp 3.000.000'),
  baris: ikatSatuan('Rp 5\nRp 6'),
  satuan: ikatSatuan('4 vCPU, 8 GB, 12 bulan'),
  kosong: [ikatSatuan(null), ikatSatuan(undefined), ikatSatuan('')],
  tanpaAngka: ikatSatuan('Rp saja, dan tahun lalu'),
}));
TS, ['halamanCetak']);

        $this->assertSame("Rp{$n}12.000.000 per tahun", $k['rp'], '"Rp" tidak tertinggal di ujung satu baris dan angkanya di awal baris berikutnya.');
        $this->assertSame("1{$n}×{$n}Rp{$n}3.000.000", $k['kali'], '"1 × Rp 3.000.000" tidak terbelah di tengah.');
        $this->assertSame("Rp{$n}5\nRp{$n}6", $k['baris'], 'Baris baru tetap baris baru.');
        $this->assertSame("4{$n}vCPU, 8{$n}GB, 12{$n}bulan", $k['satuan']);
        $this->assertSame(['', '', ''], $k['kosong']);
        $this->assertSame('Rp saja, dan tahun lalu', $k['tanpaAngka'], 'Spasi yang tidak berada di antara angka dan satuannya dibiarkan.');
    }

    /* ═══════════════════ kop ═══════════════════ */

    #[Test]
    public function kontak_kosong_tidak_digambar_dan_tinggi_kop_mengikuti_isinya(): void
    {
        $k = $this->jalankanTs(<<<'TS'
import { butirKop, alamatKop, tinggiKopPenuh, kakiKontak, KOP, TINGGI_KOP_RINGKAS } from './kopCetak.ts';

const kosong = tinggiKopPenuh(null);

console.log(JSON.stringify({
  butirNull: butirKop(null),
  label: butirKop({ situs: 'eqohsee.id', email: null, whatsapp: '+6281214407991' }).map((b) => b.label),
  semua: butirKop({ situs: 'a', email: 'b', whatsapp: '0812' }).map((b) => b.label),
  alamat: alamatKop({ alamat: 'Jl. A No. 1\n  Sidoarjo ' }),
  alamatNull: alamatKop(null),
  kosong,
  tanpaIsi: KOP.atas + KOP.barisAtas + KOP.bawah,
  denganKontak: tinggiKopPenuh({ email: 'a@b.c' }),
  alamatSatuBaris: tinggiKopPenuh({ alamat: 'Jl. Contoh No. 1' }),
  alamatTigaBaris: tinggiKopPenuh({ alamat: 'kata '.repeat(40) }),
  ringkas: TINGGI_KOP_RINGKAS,
  kaki: kakiKontak({ email: 'a@b.c', situs: 'eqohsee.id' }),
  kakiKosong: kakiKontak(null),
}));
TS, ['halamanCetak', 'penawaran', 'hargaBertingkat', 'kopCetak']);

        $this->assertSame([], $k['butirNull']);
        $this->assertSame(['Situs', 'WhatsApp'], $k['label'], 'Surel yang kosong tidak dicetak sebagai baris kosong.');
        $this->assertSame(['Situs', 'Surel', 'WhatsApp'], $k['semua']);
        $this->assertSame('Jl. A No. 1, Sidoarjo', $k['alamat'], 'Alamat berbaris banyak dijadikan satu baris: kop punya tinggi pasti.');
        $this->assertSame('', $k['alamatNull']);

        $this->assertEqualsWithDelta($k['tanpaIsi'], $k['kosong'], 0.1, 'Kop tanpa kontak dan alamat hanya setinggi barisnya.');
        $this->assertGreaterThan($k['kosong'], $k['denganKontak']);
        $this->assertGreaterThan($k['kosong'], $k['alamatSatuBaris']);
        $this->assertGreaterThan($k['alamatSatuBaris'], $k['alamatTigaBaris'], 'Alamat yang membungkus menambah tinggi kop.');
        $this->assertLessThan($k['kosong'], $k['ringkas'], 'Kop halaman lanjutan lebih rendah dari kop penuh.');

        $this->assertSame('a@b.c   ·   eqohsee.id', $k['kaki']);
        $this->assertSame('', $k['kakiKosong']);
    }
}
