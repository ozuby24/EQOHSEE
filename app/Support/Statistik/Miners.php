<?php

namespace App\Support\Statistik;

use App\Models\Statistik\Laporan;
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bundel laporan berkala MINERS ESDM satu bulan — satu berkas .xlsx,
 * satu lembar per formulir (Permen ESDM 10/2023, Kepdirjen 185/2019):
 * III-i, V-i, VI-i, VII-i, VIII-i, IX-i, X-i/XI-i, XII-i, XIII-i.
 *
 * Teks isian pengguna ditulis sebagai TEKS eksplisit, tidak pernah
 * sebagai rumus: nama korban yang diawali "=" tidak boleh menjadi rumus
 * di komputer petugas yang membuka bundelnya. Diagnosis tidak ikut —
 * Form XIII-i memuat golongan ICD-10 dan indikator saja.
 */
final class Miners
{
    public static function unduh(Mesin $m, string $ym, string $perusahaan): StreamedResponse
    {
        $x = self::susun($m, $ym, $perusahaan);
        $nama = 'MINERS-'.$ym.'-'.preg_replace('/[^A-Za-z0-9]+/', '-', $perusahaan);

        return response()->streamDownload(function () use ($x) {
            (new Xlsx($x))->save('php://output');
        }, $nama.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function susun(Mesin $m, string $ym, string $perusahaan): Spreadsheet
    {
        [$a, $z] = Regulasi::bulan($ym);
        $d = $a->toDateString();
        $s = $z->toDateString();
        $bulan = $m->bulan($ym);
        $ytd = $m->rentang($a->format('Y').'-01', $ym);
        $kumulatif = Mesin::akumulasi($ytd);
        $korban = $m->korban($s)->filter(fn ($k) => Mesin::kasus($k) && $k->bulan === $ym)->values();
        $insiden = $m->insiden($d, $s);
        $laporan = $m->l->pusat ? Laporan::withoutGlobalScopes()->where('company_id', $m->l->pusat)
            ->where('jenis', Laporan::BULANAN)->where('periode', $ym)->first() : null;

        $x = new Spreadsheet();
        $x->getProperties()->setCreator('EQOHSEE · OHSEC Statistik')->setTitle('Laporan MINERS '.$ym);

        self::lembar($x->getActiveSheet(), 'Ringkasan', ['Butir', 'Nilai'], [
            ['Perusahaan', $perusahaan], ['Periode', $ym], ['Status data', ($bulan['dikunci'] ?? false) ? 'Dikunci (potret)' : 'Belum dikunci'],
            ['Disahkan KTT', Waktu::lokal($laporan?->disahkan_pada)?->format('Y-m-d H:i') ?? '—'], ['Nomor bukti lapor MINERS', $laporan?->no_bukti ?? '—'],
            ['Jam kerja bulan ini', $bulan['jam']], ['Tenaga kerja rata-rata', $bulan['pekerja']],
            ['Kasus kecelakaan tambang', $bulan['jumlah_kasus']], ['FR bulan ini', $bulan['fr']], ['SR bulan ini', $bulan['sr']],
            ['Jam kerja kumulatif tahun berjalan', $kumulatif['jam']], ['FR kumulatif', $kumulatif['fr']], ['SR kumulatif', $kumulatif['sr']],
            ['Dibuat', Waktu::kini()->format('Y-m-d H:i').' '.Waktu::singkatan()],
        ]);

        self::lembar($x->createSheet(), 'Form III-i Pemberitahuan', ['No. Insiden', 'Tanggal', 'Waktu', 'Judul', 'Lokasi', 'Perusahaan', 'Wajib Lapor', 'Tenggat 2×24 jam', 'Dilaporkan ke KaIT'],
            $insiden->filter(fn ($i) => $i->kt || $i->regulasi === 'kejadian_berbahaya')->map(fn ($i) => [
                $i->no_insiden, $i->tanggal, $i->waktu_kejadian, $i->judul, $i->lokasi ?: $i->lokasi_rinci, $i->perusahaan,
                $i->kt ? 'Kecelakaan tambang' : 'Kejadian berbahaya', self::tenggatKait($i), self::waktu($i->dilaporkan_kait_pada) ?: 'BELUM',
            ])->values()->all());

        self::lembar($x->createSheet(), 'Form V-i Kecelakaan', ['No.', 'Tanggal', 'No. Insiden', 'Uraian', 'Nama Korban', 'Jabatan', 'Perusahaan', 'Bagian Tubuh', 'Keparahan', 'Hari Hilang', 'Pembebanan', 'Kembali Bertugas'],
            $korban->values()->map(fn ($k, $i) => [$i + 1, $k->tanggal, $k->no, $k->judul, $k->nama, $k->jabatan, $k->perusahaan, $k->bagian_tubuh,
                Regulasi::LABEL_KEPARAHAN[$k->keparahan] ?? $k->keparahan, $k->hari, $k->beban, $k->kembali ?? ($k->meninggal ? '—' : 'Belum')])->all());

        $per = $bulan['per_perusahaan'] ?? [];
        $perYtd = [];
        foreach ($ytd as $b) foreach ($b['per_perusahaan'] ?? [] as $n => $p) $perYtd[$n] = ($perYtd[$n] ?? 0) + $p['jam'];

        self::lembar($x->createSheet(), 'Form VI-i Tenaga Kerja', ['Perusahaan', 'Tenaga Kerja Rata-rata Harian'],
            [...array_map(fn ($n, $p) => [$n, $p['pekerja']], array_keys($per), $per), ['JUMLAH', $bulan['pekerja']]]);

        self::lembar($x->createSheet(), 'Form VII-i Jam Kerja', ['Perusahaan', 'Jam Kerja Bulan Ini', 'Jam Kerja Kumulatif'],
            [...array_map(fn ($n, $p) => [$n, $p['jam'], round($perYtd[$n] ?? 0, 2)], array_keys($per), $per), ['JUMLAH', $bulan['jam'], $kumulatif['jam']]]);

        $baris = [];
        $jam = 0; $kasus = 0; $hari = 0;
        foreach ($ytd as $ym2 => $b) {
            $jam += $b['jam']; $kasus += $b['jumlah_kasus']; $hari += $b['hari_sr'];
            $baris[] = [$ym2, $b['jam'], $b['kasus']['ringan'], $b['kasus']['berat'], $b['kasus']['mati'], $b['hari_aktual'], $b['carry_over'], $b['beban'],
                $b['fr'], $b['sr'], round($jam, 2), Regulasi::fr($kasus, $jam), Regulasi::sr($hari, $jam)];
        }
        self::lembar($x->createSheet(), 'Form VIII-i FR SR', ['Bulan', 'Jam Kerja', 'Ringan', 'Berat', 'Mati', 'Hari Hilang Aktual', 'Termasuk Carry-over', 'Pembebanan', 'FR', 'SR', 'Jam Kumulatif', 'FR Kumulatif', 'SR Kumulatif'], $baris);

        self::lembar($x->createSheet(), 'Form IX-i Biaya', ['No. Insiden', 'Tanggal', 'Judul', 'Perusahaan', 'Biaya Langsung (Rp)', 'Biaya Tidak Langsung (Rp)', 'Total (Rp)'],
            $insiden->filter(fn ($i) => $i->kt || $i->biaya_langsung || $i->biaya_tidak_langsung)->map(fn ($i) => [
                $i->no_insiden, $i->tanggal, $i->judul, $i->perusahaan, (float) $i->biaya_langsung, (float) $i->biaya_tidak_langsung,
                (float) $i->biaya_langsung + (float) $i->biaya_tidak_langsung,
            ])->values()->all());

        self::lembar($x->createSheet(), 'Form X-XI Kejadian Berbahaya', ['No. Insiden', 'Tanggal', 'Judul', 'Jenis', 'Lokasi', 'Perusahaan', 'Dilaporkan ke KaIT'],
            $insiden->where('kategori', 'berbahaya')->map(fn ($i) => [$i->no_insiden, $i->tanggal, $i->judul, $i->jenis_nama, $i->lokasi ?: $i->lokasi_rinci,
                $i->perusahaan, self::waktu($i->dilaporkan_kait_pada) ?: 'BELUM'])->values()->all());

        $kompetensi = $m->l->tabel('stat_kompetensi', 'k')->orderBy('k.perusahaan')->orderBy('k.pekerja')
            ->get(['k.pekerja', 'k.nrp', 'k.perusahaan', 'k.company_id', 'k.jenis', 'k.nomor', 'k.berlaku_sampai', 'k.penerbit']);
        self::lembar($x->createSheet(), 'Form XII-i Kompetensi', ['Nama', 'NRP', 'Perusahaan', 'Jenis', 'Nomor', 'Berlaku Sampai', 'Status per Akhir Bulan', 'Penerbit'],
            $kompetensi->map(fn ($r) => [$r->pekerja, $r->nrp, $m->l->namaEfektif($r->perusahaan, $r->company_id), $r->jenis, $r->nomor,
                substr((string) $r->berlaku_sampai, 0, 10), Regulasi::masaBerlaku($r->berlaku_sampai, $z) ?? '—', $r->penerbit])->all());

        $k = $bulan['kesehatan'];
        $icd = $m->l->tabel('stat_absen_sakit', 'a')->where('a.asal', 'penyakit')->where('a.mulai', '<=', $s.' 23:59:59')->where('a.selesai', '>=', $d)
            ->get(['a.golongan_icd', 'a.nrp'])->groupBy(fn ($r) => $r->golongan_icd ?: 'Tidak dikodekan')
            ->map(fn ($g, $kode) => [$kode, $g->count(), $g->pluck('nrp')->unique()->count()])->values()->all();
        self::lembar($x->createSheet(), 'Form XIII-i Kesehatan', ['Indikator / Golongan ICD-10', 'Nilai', 'Pekerja'], [
            ['Jumlah tenaga kerja', $k['tenaga'], null], ['Pekerja layak kerja (MCU)', $k['layak'], null],
            ['Rasio Kelayakan Kerja (%)', $k['rasio_kelayakan'], null], ['Pekerja sakit (bukan kecelakaan)', $k['sakit'], null],
            ['Hari kerja hilang karena sakit', $k['hari_sakit'], null], ['Jumlah spell', $k['spell'], null],
            ['CMR (%)', $k['cmr'], null], ['MFR', $k['mfr'], null], ['SSR', $k['ssr'], null], ['ASR', $k['asr'], null],
            ['Kasus PAK', $k['pak'], null], ['FR PAK', $k['fr_pak'], null], ['KAPTK', $k['kaptk'], null],
            [], ['ABSENSI SAKIT PER GOLONGAN ICD-10', 'Absensi', 'Pekerja'], ...$icd,
        ]);

        $x->setActiveSheetIndex(0);

        return $x;
    }

    /** Kolom waktu Investigasi (jam dinding tambang apa adanya) → 'Y-m-d H:i'. */
    private static function waktu(mixed $v): ?string
    {
        return $v ? substr((string) $v, 0, 16) : null;
    }

    /** Batas pemberitahuan KaIT 2 × 24 jam sejak kejadian, jam tambang — sama dengan Command Center SLA. */
    private static function tenggatKait(object $i): string
    {
        return CarbonImmutable::parse($i->tanggal.' '.($i->waktu_kejadian ?: '00:00:00'), Waktu::zona())->addHours(48)->format('Y-m-d H:i');
    }

    /** Tulis satu lembar: judul tebal, nilai teks sebagai teks eksplisit. */
    private static function lembar(Worksheet $w, string $judul, array $kepala, array $baris): void
    {
        $w->setTitle(mb_substr($judul, 0, 31));
        foreach (array_values($kepala) as $c => $v) {
            $w->setCellValueExplicit([$c + 1, 1], $v, DataType::TYPE_STRING);
        }
        $w->getStyle([1, 1, max(1, count($kepala)), 1])->getFont()->setBold(true);

        foreach (array_values($baris) as $r => $sel) {
            foreach (array_values($sel) as $c => $v) {
                if ($v === null || $v === '') continue;
                if (is_int($v) || is_float($v)) $w->setCellValue([$c + 1, $r + 2], $v);
                else $w->setCellValueExplicit([$c + 1, $r + 2], (string) $v, DataType::TYPE_STRING);
            }
        }

        foreach (range(1, max(1, count($kepala))) as $c) $w->getColumnDimensionByColumn($c)->setAutoSize(true);
    }
}
