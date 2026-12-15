<?php

namespace App\Support;

use App\Models\Miners\InduksiOrang;
use App\Models\Miners\McuOrang;
use App\Models\Miners\Pekerja;
use App\Models\Pjp;
use App\Models\PjpKontrak;
use Illuminate\Support\Carbon;

/**
 * Aturan CSMS kontraktor (Update 79): penilaian risiko pekerjaan, kelayakan
 * PJP untuk tingkat risiko itu, dan syarat pra-kerja sebelum izin mulai
 * kerja diterbitkan.
 *
 * Acuan:
 * · Kepmen ESDM 1827 K/30/MEM/2018 Lampiran I bagian C — KTT memastikan
 *   setiap perusahaan jasa pertambangan di bawahnya memenuhi kewajibannya
 *   dan mengawasi penerapan SMKP yang dilaksanakan PJP.
 * · Kepdirjen Minerba 185.K/37.04/DJB/2019 — prakualifikasi SMKP PJP; skor
 *   dan kategorinya dihitung Pjp::smkpScore().
 * · Permenakertrans PER.08/MEN/VII/2010 — APD sesuai bahaya, disediakan
 *   cuma-cuma oleh pengusaha.
 *
 * Kelayakan PJP dibaca dari Pjp::kategoriRisiko(), bukan dari ambang yang
 * ditulis ulang di sini: kategori itu memang menyatakan tingkat risiko
 * pekerjaan yang layak dipercayakan kepada PJP tersebut. Dua salinan ambang
 * akan berselisih begitu salah satunya diubah, dan yang terlihat hanyalah
 * PJP yang "Tinggi" di halaman Persyaratan tetapi ditolak di sini.
 */
final class Csms
{
    public const TINGKAT = [
        'rendah' => 'Rendah',
        'sedang' => 'Sedang',
        'tinggi' => 'Tinggi',
        'kritis' => 'Kritis',
    ];

    private const PERINGKAT = ['rendah' => 1, 'sedang' => 2, 'tinggi' => 3, 'kritis' => 4];

    /** Urutan kategori Pjp::kategoriRisiko(), dari skor terendah. */
    private const PERINGKAT_KATEGORI = ['Sangat Rendah' => 0, 'Rendah' => 1, 'Sedang' => 2, 'Tinggi' => 3, 'Kritis' => 4];

    public const STATUS = [
        'rencana'    => 'Rencana',
        'mobilisasi' => 'Mobilisasi',
        'berjalan'   => 'Berjalan',
        'dihentikan' => 'Dihentikan',
        'selesai'    => 'Selesai',
    ];

    /** Status yang masih menuntut pengawasan pemberi kerja. */
    public const AKTIF = ['rencana', 'mobilisasi', 'berjalan', 'dihentikan'];

    /** Status sebelum izin mulai kerja terbit. */
    public const PRA_KERJA = ['rencana', 'mobilisasi'];

    /**
     * Faktor bahaya pekerjaan: [label, bobot 1–4].
     *
     * Bobot 4 untuk kegiatan yang satu kesalahannya dapat menewaskan banyak
     * orang sekaligus, 3 untuk kegiatan yang lazim memerlukan izin kerja
     * khusus atau pengawasan langsung, 2 untuk bahaya operasi tambang
     * sehari-hari, 1 untuk bahaya kesehatan dan ergonomi.
     */
    public const FAKTOR = [
        'bawah_tanah'    => ['Tambang bawah tanah', 4],
        'peledakan'      => ['Peledakan atau penanganan bahan peledak', 4],
        'ketinggian'     => ['Bekerja di ketinggian 1,8 m atau lebih', 3],
        'ruang_terbatas' => ['Masuk ruang terbatas', 3],
        'listrik'        => ['Listrik tegangan menengah atau tinggi', 3],
        'angkat'         => ['Pengangkatan kritis (crane, rigging)', 3],
        'air'            => ['Bekerja di atas atau dekat air (sump, kolam, sungai)', 3],
        'lereng'         => ['Dekat lereng, highwall, atau timbunan labil', 3],
        'alat_berat'     => ['Mengoperasikan alat berat atau kendaraan tambang', 2],
        'jalan_tambang'  => ['Melintas jalan tambang aktif', 2],
        'panas'          => ['Pekerjaan panas (las, potong, gerinda)', 2],
        'b3'             => ['Menangani bahan kimia atau B3', 2],
        'tekanan'        => ['Bejana atau sistem bertekanan', 2],
        'bising_debu'    => ['Bising, debu, atau getaran', 1],
        'manual'         => ['Angkat angkut manual', 1],
        'malam'          => ['Kerja malam atau gilir panjang', 1],
    ];

    /**
     * Syarat pra-kerja: [label, keterangan, tingkat minimal, sumber otomatis, faktor pemicu].
     *
     * Butir wajib bila tingkat risiko kontrak mencapai tingkat minimalnya,
     * ATAU bila salah satu faktor pemicunya dipilih: pekerjaan panas
     * berisiko "sedang" tetap butuh izin kerja panas. Butir bersumber
     * otomatis dibaca dari Miners bila kontrak menunjuk subkontraktornya.
     */
    public const SYARAT = [
        'rapat_awal' => ['Rapat pra-kerja (kick-off) dilaksanakan',
            'Lingkup, bahaya utama, aturan tambang, dan jalur komunikasi disampaikan dan dicatat dalam notulen.', 'rendah', null, []],
        'ibpr' => ['IBPR atau JSA pekerjaan disetujui',
            'Identifikasi bahaya dan penilaian risiko untuk lingkup kontrak ini, bukan dokumen umum perusahaan.', 'rendah', null, []],
        'pengawas' => ['Pengawas K3 kontraktor ditunjuk',
            'Nama pengawas operasional di lapangan dan kompetensinya; untuk kegiatan pertambangan termasuk PJO yang disahkan.', 'rendah', null, []],
        'induksi' => ['Seluruh pekerja lulus induksi K3',
            'Diperiksa otomatis dari Miners bila kontrak menunjuk subkontraktor.', 'rendah', 'induksi', []],
        'mcu' => ['Seluruh pekerja punya MCU berlaku dan layak',
            'Diperiksa otomatis dari Miners bila kontrak menunjuk subkontraktor.', 'rendah', 'mcu', []],
        'apd' => ['APD sesuai bahaya tersedia untuk seluruh pekerja',
            'Permenakertrans PER.08/MEN/VII/2010: sesuai SNI dan disediakan cuma-cuma.', 'rendah', null, []],
        'bpjs' => ['Kepesertaan BPJS Ketenagakerjaan atau asuransi berlaku',
            'Isi tanggal berakhirnya polis atau masa iuran supaya habisnya diingatkan.', 'rendah', null, []],
        'rencana_k3' => ['Rencana K3 kontrak (HSE plan) disetujui',
            'Program, sumber daya, inspeksi, pelaporan, dan sasaran K3 selama kontrak.', 'sedang', null, []],
        'kompetensi' => ['Sertifikat kompetensi dan SIMPER sesuai pekerjaan',
            'Operator, juru ledak, teknisi listrik, rigger, juru las, dan sebagainya.', 'sedang', null,
            ['alat_berat', 'peledakan', 'listrik', 'angkat', 'panas']],
        'peralatan' => ['Peralatan dan kendaraan lolos inspeksi kelayakan',
            'Commissioning atau sertifikat kelayakan alat sebelum masuk area kerja.', 'sedang', null,
            ['alat_berat', 'angkat', 'tekanan']],
        'tanggap_darurat' => ['Prosedur tanggap darurat pekerjaan disepakati',
            'Titik kumpul, jalur evakuasi, kontak ERT, dan sarana P3K di lokasi kerja.', 'tinggi', null,
            ['ruang_terbatas', 'air', 'bawah_tanah']],
        'izin_kerja' => ['Izin kerja khusus untuk kegiatan berbahaya disiapkan',
            'Ketinggian, ruang terbatas, pekerjaan panas, dan isolasi energi (LOTO).', 'tinggi', null,
            ['ketinggian', 'ruang_terbatas', 'panas', 'listrik']],
    ];

    public const STATUS_SYARAT = [
        'belum'         => 'Belum',
        'terpenuhi'     => 'Terpenuhi',
        'tidak_berlaku' => 'Tidak berlaku',
    ];

    /** Hari sebelum masa berlaku syarat habis untuk mulai diingatkan. */
    public const HARI_INGAT = 14;

    /** Hari sebelum jadwal mulai untuk mengingatkan syarat yang belum lengkap. */
    public const HARI_MULAI = 7;

    /* ══════════════ penilaian risiko ══════════════ */

    /**
     * Tingkat risiko dari faktor bahaya.
     *
     * Ditentukan oleh bahaya TERBERAT, lalu dinaikkan bila bahaya beratnya
     * bertumpuk: tiga kegiatan berizin khusus dalam satu kontrak sama
     * gentingnya dengan satu kegiatan bobot 4, sebab kegagalan yang satu
     * mudah merambat ke yang lain di lokasi yang sama.
     *
     * @param  list<string>  $faktor
     */
    public static function tingkat(array $faktor): string
    {
        $bobot = array_map(fn (string $k) => self::FAKTOR[$k][1] ?? 0, array_values(array_unique($faktor)));
        $maks  = $bobot === [] ? 0 : max($bobot);
        $tiga  = count(array_filter($bobot, fn (int $b) => $b >= 3));
        $dua   = count(array_filter($bobot, fn (int $b) => $b >= 2));

        return match (true) {
            $maks >= 4 || $tiga >= 3 => 'kritis',
            $maks === 3 || $dua >= 3 => 'tinggi',
            $maks === 2              => 'sedang',
            default                  => 'rendah',
        };
    }

    /**
     * Tingkat yang dipakai: hasil hitung, boleh DINAIKKAN penilai, tidak
     * pernah diturunkan. Penilai yang tahu lokasi kerjanya lebih buruk dari
     * daftar faktor boleh mengetatkan; melonggarkan berarti menghapus syarat
     * yang justru dibuat untuk pekerjaan itu.
     *
     * @param  list<string>  $faktor
     */
    public static function tingkatAkhir(array $faktor, ?string $pilihan): string
    {
        $hitung = self::tingkat($faktor);

        if ($pilihan === null || !isset(self::PERINGKAT[$pilihan])) return $hitung;

        return self::PERINGKAT[$pilihan] > self::PERINGKAT[$hitung] ? $pilihan : $hitung;
    }

    public static function peringkat(string $tingkat): int
    {
        return self::PERINGKAT[$tingkat] ?? 0;
    }

    /** Skor prakualifikasi PJP cukup untuk pekerjaan setingkat ini? */
    public static function layak(float $persen, string $tingkat): bool
    {
        return (self::PERINGKAT_KATEGORI[Pjp::kategoriRisiko($persen)] ?? 0) >= self::peringkat($tingkat);
    }

    /** Tingkat risiko tertinggi yang layak dipercayakan pada skor ini; null bila tidak satu pun. */
    public static function tingkatMaks(float $persen): ?string
    {
        $maks = null;
        foreach (array_keys(self::TINGKAT) as $t) {
            if (self::layak($persen, $t)) $maks = $t;
        }

        return $maks;
    }

    /**
     * Butir syarat yang wajib bagi kontrak setingkat ini dengan faktor ini.
     *
     * @param  list<string>  $faktor
     * @return list<string>
     */
    public static function syaratWajib(string $tingkat, array $faktor): array
    {
        $wajib = [];

        foreach (self::SYARAT as $kunci => [, , $minimal, , $pemicu]) {
            if (self::peringkat($tingkat) >= self::peringkat($minimal) || array_intersect($pemicu, $faktor) !== []) {
                $wajib[] = $kunci;
            }
        }

        return $wajib;
    }

    /* ══════════════ tenaga kerja dari Miners ══════════════ */

    /**
     * Kesiapan pekerja aktif sebuah subkontraktor menurut Miners: induksi
     * yang sah dan belum kedaluwarsa, serta MCU yang berlaku dan hasilnya
     * layak. Tiga kueri untuk seluruh orangnya, bukan tiga per orang.
     *
     * @return array{jumlah:int, siap:int, tanpaInduksi:int, tanpaMcu:int,
     *   baris: list<array{id:int, nama:string, jabatan:?string, induksi:bool, induksiKet:string,
     *   mcu:bool, mcuKet:string, siap:bool, catatan:list<string>}>}
     */
    public static function tenagaKerja(int $subkontraktorId): array
    {
        $pekerja = Pekerja::query()
            ->where('subkontraktor_id', $subkontraktorId)
            ->where('status', 'aktif')
            ->with('jabatan:id,nama')
            ->orderBy('nama')
            ->get(['id', 'nama', 'jabatan_id', 'company_id']);

        if ($pekerja->isEmpty()) {
            return ['jumlah' => 0, 'siap' => 0, 'tanpaInduksi' => 0, 'tanpaMcu' => 0, 'baris' => []];
        }

        $ids = $pekerja->pluck('id');
        $hari = Waktu::kini()->toDateString();

        $mcu = McuOrang::query()
            ->whereIn('pekerja_id', $ids)
            ->where('aktif', true)
            ->whereDate('berlaku_sampai', '>=', $hari)
            ->with('hasil')
            ->orderByDesc('berlaku_sampai')
            ->get()
            ->groupBy('pekerja_id');

        $induksi = InduksiOrang::query()
            ->whereIn('pekerja_id', $ids)
            ->where('status', '!=', 'gagal')
            ->whereHas('induksi', fn ($q) => $q->where('status', 'selesai'))
            ->with('induksi:id,status')
            ->orderByDesc('tanggal_induksi')->orderByDesc('id')
            ->get()
            ->groupBy('pekerja_id');

        $baris = [];
        foreach ($pekerja as $p) {
            $catatan = [];

            /** @var InduksiOrang|null $i */
            $i = $induksi->get($p->id)?->first();
            $induksiOk = $i !== null && $i->sah() && !$i->kedaluwarsa();
            $induksiKet = match (true) {
                $i === null       => 'Belum induksi',
                !$i->sah()        => 'Induksi belum sah',
                $i->kedaluwarsa() => 'Induksi kedaluwarsa '.$i->berlaku_sampai?->format('d-m-Y'),
                default           => 'Induksi '.($i->tanggal_induksi?->format('d-m-Y') ?? 'sah'),
            };
            if (!$induksiOk) $catatan[] = $induksiKet;

            $daftar = $mcu->get($p->id);
            /** @var McuOrang|null $m */
            $m = $daftar?->first(fn (McuOrang $x) => $x->layak()) ?? $daftar?->first();
            $mcuOk = $m !== null && $m->layak();
            $sisa = $m ? $m->sisaHari() : null;
            $mcuKet = match (true) {
                $m === null => 'MCU tidak berlaku',
                !$mcuOk     => 'Hasil MCU belum layak',
                default     => 'MCU berlaku s.d. '.$m->berlaku_sampai?->format('d-m-Y'),
            };
            if (!$mcuOk) $catatan[] = $mcuKet;
            elseif ($sisa !== null && $sisa <= McuOrang::HARI_PERINGATAN) $catatan[] = "MCU habis {$sisa} hari lagi";

            $baris[] = [
                'id'         => (int) $p->id,
                'nama'       => (string) $p->nama,
                'jabatan'    => $p->jabatan?->nama,
                'induksi'    => $induksiOk,
                'induksiKet' => $induksiKet,
                'mcu'        => $mcuOk,
                'mcuKet'     => $mcuKet,
                'siap'       => $induksiOk && $mcuOk,
                'catatan'    => $catatan,
            ];
        }

        return [
            'jumlah'       => count($baris),
            'siap'         => count(array_filter($baris, fn ($b) => $b['siap'])),
            'tanpaInduksi' => count(array_filter($baris, fn ($b) => !$b['induksi'])),
            'tanpaMcu'     => count(array_filter($baris, fn ($b) => !$b['mcu'])),
            'baris'        => $baris,
        ];
    }

    /* ══════════════ syarat pra-kerja ══════════════ */

    /**
     * Seluruh butir syarat sebuah kontrak, digabung dengan yang sudah
     * diperiksa. Butir otomatis membaca $tenaga bila kontrak menunjuk
     * subkontraktor Miners; selain itu diisi tangan seperti butir lain.
     *
     * @param  array<string,mixed>|null  $tenaga  hasil tenagaKerja()
     * @return list<array<string,mixed>>
     */
    public static function syarat(PjpKontrak $k, ?array $tenaga): array
    {
        $faktor = $k->faktorTerpilih();
        $wajib = self::syaratWajib($k->tingkat_risiko, $faktor);
        $simpan = $k->relationLoaded('syarats') ? $k->syarats : $k->syarats()->get();
        $simpan = $simpan->keyBy('kunci');

        $hasil = [];
        foreach (self::SYARAT as $kunci => [$label, $ket, , $sumber]) {
            $r = $simpan->get($kunci);
            $otomatis = $sumber !== null && $k->mnr_subkontraktor_id !== null;

            if ($otomatis) {
                $jumlah = (int) ($tenaga['jumlah'] ?? 0);
                $kurang = (int) ($tenaga[$sumber === 'induksi' ? 'tanpaInduksi' : 'tanpaMcu'] ?? 0);
                $status = $jumlah > 0 && $kurang === 0 ? 'terpenuhi' : 'belum';
                $bukti = $jumlah === 0
                    ? 'Belum ada pekerja aktif di subkontraktor ini pada Miners'
                    : ($jumlah - $kurang).' dari '.$jumlah.' pekerja';
                $berlaku = null;
            } else {
                $status = $r?->status ?? 'belum';
                $bukti = $r?->bukti;
                $berlaku = $r?->berlaku_sampai;
            }

            $sisa = $berlaku ? Waktu::sisaHari($berlaku) : null;

            $hasil[] = [
                'kunci'          => $kunci,
                'label'          => $label,
                'ket'            => $ket,
                'wajib'          => in_array($kunci, $wajib, true),
                'otomatis'       => $otomatis,
                'status'         => $status,
                'statusLabel'    => self::STATUS_SYARAT[$status] ?? $status,
                'bukti'          => $bukti,
                'berlaku_sampai' => $berlaku?->format('Y-m-d'),
                'sisaHari'       => $sisa,
                'kedaluwarsa'    => $status === 'terpenuhi' && $sisa !== null && $sisa < 0,
                'catatan'        => $otomatis ? null : $r?->catatan,
                'diperiksa'      => $otomatis ? null : $r?->diperiksa_pada?->format('d-m-Y H:i'),
                'pemeriksa'      => $otomatis ? null : $r?->pemeriksa?->name,
            ];
        }

        return $hasil;
    }

    /**
     * Boleh tidaknya izin mulai kerja diterbitkan, beserta seluruh
     * alasannya. Seluruh alasan dikumpulkan, bukan berhenti di yang
     * pertama: pemberi kerja perlu daftar lengkap untuk ditagihkan ke
     * kontraktor sekali jalan, bukan satu per satu.
     *
     * @param  list<array<string,mixed>>  $syarat  hasil syarat()
     * @param  array{persentase:float|int, kategori_risiko:string}  $skor  Pjp::smkpScore()
     * @param  array{total:int, lengkap:int}  $legalitas  Pjp::smkpLegalitasStatus()
     * @return array{boleh:bool, alasan:list<string>}
     */
    public static function gerbang(PjpKontrak $k, array $syarat, array $skor, array $legalitas): array
    {
        $alasan = [];
        $pjp = $k->pjp;

        if ($pjp?->status === 'tidak_aktif') {
            $alasan[] = 'PJP berstatus Tidak Aktif.';
        }

        $persen = (float) $skor['persentase'];
        if (!self::layak($persen, $k->tingkat_risiko)) {
            $alasan[] = 'Skor prakualifikasi PJP '.self::persen($persen).' (kategori '.$skor['kategori_risiko']
                .') belum cukup untuk pekerjaan berisiko '.self::TINGKAT[$k->tingkat_risiko].'.';
        }

        if ($legalitas['total'] > 0 && $legalitas['lengkap'] < $legalitas['total']) {
            $alasan[] = "Dokumen legalitas PJP belum lengkap ({$legalitas['lengkap']} dari {$legalitas['total']}).";
        }

        foreach ($syarat as $s) {
            if (!$s['wajib']) continue;

            if ($s['status'] !== 'terpenuhi') {
                $alasan[] = 'Belum terpenuhi: '.$s['label'].($s['otomatis'] && $s['bukti'] ? " ({$s['bukti']})." : '.');
            } elseif ($s['kedaluwarsa']) {
                $alasan[] = $s['label'].' kedaluwarsa sejak '.self::tgl($s['berlaku_sampai']).'.';
            }
        }

        return ['boleh' => $alasan === [], 'alasan' => $alasan];
    }

    /** Skor dan legalitas sebuah PJP, sekali hitung per PJP. */
    public static function nilaiPjp(?Pjp $pjp): array
    {
        if (!$pjp) {
            return ['skor' => ['persentase' => 0.0, 'kategori_risiko' => Pjp::kategoriRisiko(0)], 'legalitas' => ['total' => 0, 'lengkap' => 0]];
        }

        return ['skor' => $pjp->smkpScore(), 'legalitas' => $pjp->smkpLegalitasStatus()];
    }

    /** Tanggal Y-m-d dalam bentuk yang dibaca orang: 30-09-2026. */
    public static function tgl(?string $ymd): string
    {
        return $ymd ? Carbon::parse($ymd)->format('d-m-Y') : '-';
    }

    public static function persen(float $v): string
    {
        return str_replace('.', ',', (string) round($v, 1)).'%';
    }
}
