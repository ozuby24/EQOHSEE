<?php

namespace App\Support\Mohis;

use App\Models\Mohis\{Impor as Berkas, Observasi as Obs, Pekerja, Pemeriksaan};
use App\Support\Waktu;
use Illuminate\Support\Facades\DB;

/**
 * Impor MCU dari CSV templat MOHIS (kolom templat RAHMA v2).
 *
 * Dua tahap. PRATINJAU membaca, menormalkan satuan, memvalidasi, dan
 * menghitung skor SECARA MURNI tanpa menyentuh rekam klinis — baris
 * bersatuan tanpa aturan konversi ditolak dengan alasannya (ST-06),
 * input skor yang hilang tampil sebagai daftar, bukan nol. TERAPKAN
 * baru menulis pekerja, pemeriksaan, observasi, dan skor dalam satu
 * transaksi; berkas yang sama tidak dapat diterapkan dua kali, dan
 * pemeriksaan yang sudah ada (pekerja + tanggal + jenis) dilewati.
 */
final class Impor
{
    public const MAKS_BARIS = 2000;

    /** Kolom templat → kode observasi [, kolom satuan opsional]. */
    public const KOLOM_OBSERVASI = [
        'bp_sys_mmhg' => ['TD_SIS'], 'bp_dia_mmhg' => ['TD_DIA'], 'on_antihypertensive' => ['TERAPI_HT'], 'on_lipid_therapy' => ['TERAPI_LIPID'],
        'height_cm' => ['TINGGI'], 'weight_kg' => ['BERAT'], 'waist_cm' => ['LP'],
        'smoking_status' => ['MEROKOK'], 'dm_diagnosis' => ['DM'], 'physical_activity_jcs' => ['AKTIVITAS'],
        'triglycerides_mgdl' => ['TG', 'tg_unit'], 'hdl_mgdl' => ['HDL', 'hdl_unit'], 'fpg_mgdl' => ['GDP', 'fpg_unit'], 'hba1c_pct' => ['HBA1C', 'hba1c_unit'],
        'alt_ul' => ['ALT'], 'ast_ul' => ['AST'], 'platelets_10e9l' => ['TROMBOSIT'],
        'creatinine_mgdl' => ['KREATININ', 'creatinine_unit'], 'uacr_mg_g' => ['UACR', 'uacr_unit'],
        'stop_bang_total' => ['STOP_BANG'], 'ess_total' => ['ESS'],
        'fev1_pct_pred' => ['FEV1_PRED'], 'fev1_z' => ['FEV1_Z'], 'fvc_z' => ['FVC_Z'], 'fev1_fvc_z' => ['RASIO_Z'], 'spiro_grade' => ['SPIRO_MUTU'],
        'audio_4khz_max_db' => ['AUD_4K_MAKS'],
    ];

    /** Kolom templat yang diunduh pengguna (urutan blueprint + kolom opsional MOHIS). */
    public const TEMPLAT = [
        'employee_code', 'display_name', 'organization_code', 'site_code', 'department', 'job_role', 'safety_critical', 'exam_date',
        'sex_for_model', 'age_years', 'bp_sys_mmhg', 'bp_dia_mmhg', 'on_antihypertensive', 'height_cm', 'weight_kg', 'waist_cm',
        'smoking_status', 'dm_diagnosis', 'physical_activity_jcs', 'triglycerides_mgdl', 'hdl_mgdl', 'fpg_mgdl', 'alt_ul', 'ast_ul',
        'platelets_10e9l', 'creatinine_mgdl', 'uacr_mg_g', 'stop_bang_total', 'ess_total', 'fev1_pct_pred', 'audio_4khz_max_db',
        'fev1_z', 'fvc_z', 'fev1_fvc_z', 'spiro_grade', 'fpg_unit',
    ];

    /** Contoh baris templat — sintetis, tanpa nama orang sungguhan. */
    public const CONTOH = [
        ['CONTOH-001', 'Pekerja Contoh A', 'KONTRAKTOR-1', 'SITE-A', 'Hauling', 'Operator Dump Truck', 'true', '2026-11-10', 'M', '52', '154', '96', 'true', '169', '89', '103',
            'SMOKER', 'true', 'NONE', '235', '34', '152', '58', '64', '178', '1.18', '42', '6', '13', '84', '45', '-1.1', '-0.6', '-1.2', 'A', 'mg/dL'],
        ['CONTOH-002', 'Pekerja Contoh B', 'KONTRAKTOR-1', 'SITE-A', 'Geologi', 'Geolog', 'false', '2026-11-11', 'F', '31', '116', '74', 'false', '160', '55', '73',
            'NEVER', 'false', 'MODERATE', '98', '62', '4.8', '18', '20', '275', '0.68', '6', '1', '4', '102', '15', '0.2', '0.1', '0.3', 'B', 'mmol/L'],
    ];

    /**
     * Pecah CSV menjadi [kepala, baris]; pemisah koma atau titik koma
     * (ekspor Excel berlokal Indonesia), BOM dibuang. Dibaca dengan
     * fgetcsv, bukan dipecah per baris: sel bertanda kutip boleh memuat
     * baris baru — catatan klinik sering begitu.
     */
    public static function baca(string $isi): array
    {
        $isi = preg_replace("/\r\n?/", "\n", (string) preg_replace('/^\xEF\xBB\xBF/', '', $isi));
        $pertama = strtok($isi, "\n");
        if ($pertama === false || trim($pertama) === '') return [[], []];
        $pemisah = substr_count($pertama, ';') > substr_count($pertama, ',') ? ';' : ',';

        $f = fopen('php://temp', 'r+');
        fwrite($f, $isi);
        rewind($f);

        $kepala = null;
        $data = [];
        while (($sel = fgetcsv($f, null, $pemisah, '"', '')) !== false) {
            if (count(array_filter($sel, fn ($v) => trim((string) $v) !== '')) === 0) continue; // baris kosong
            if ($kepala === null) {
                $kepala = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $sel);
                continue;
            }
            $data[] = array_combine($kepala, array_pad(array_slice(array_map(fn ($v) => (string) $v, $sel), 0, count($kepala)), count($kepala), ''));
        }
        fclose($f);

        return [$kepala ?? [], $data];
    }

    private static function potong(?string $v, int $n): ?string
    {
        return $v === null ? null : mb_substr($v, 0, $n);
    }

    private static function bool(?string $v): ?string
    {
        return $v === null || trim($v) === '' ? null : Observasi::pilihanBaku('DM', $v);
    }

    private static function tanggal(string $v): ?string
    {
        $v = trim($v);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $f) {
            $t = \DateTimeImmutable::createFromFormat('!'.$f, $v);
            if ($t && $t->format($f) === $v) return $t->format('Y-m-d');
        }

        return null;
    }

    /**
     * Normalkan dan periksa satu baris. Tidak menyentuh basis data.
     *
     * @return array{ok: bool, galat: list<string>, data: array<string, mixed>}
     */
    public static function periksaBaris(array $r, int $nomor, ?string $hariIni = null, string $kebijakan = Rahma::KEBIJAKAN_TIDAK_DIHITUNG): array
    {
        $hariIni ??= Waktu::kini()->toDateString();
        $galat = [];
        $v = fn (string $k) => isset($r[$k]) && trim((string) $r[$k]) !== '' ? trim((string) $r[$k]) : null;

        $kode = $v('employee_code');
        if ($kode === null) $galat[] = 'employee_code kosong.';
        $tanggal = $v('exam_date') !== null ? self::tanggal($v('exam_date')) : null;
        if ($tanggal === null) $galat[] = 'exam_date kosong atau bukan tanggal (YYYY-MM-DD).';
        elseif ($tanggal > $hariIni) $galat[] = "exam_date {$tanggal} di masa depan.";

        $jk = match (mb_strtoupper((string) $v('sex_for_model'))) { 'M', 'L', 'MALE', 'LAKI-LAKI' => 'L', 'F', 'P', 'FEMALE', 'PEREMPUAN' => 'P', default => null };
        if ($v('sex_for_model') !== null && $jk === null) $galat[] = 'sex_for_model harus M atau F.';
        $usia = $v('age_years');
        if ($usia !== null && (!ctype_digit($usia) || (int) $usia < 15 || (int) $usia > 80)) {
            $galat[] = 'age_years harus bilangan bulat 15–80.';
            $usia = null;
        }
        $kritis = self::bool($v('safety_critical'));
        if ($v('safety_critical') !== null && $kritis === null) $galat[] = 'safety_critical harus true/false.';

        $obs = [];
        foreach (self::KOLOM_OBSERVASI as $kolom => $peta) {
            $mentah = $v($kolom);
            if ($mentah === null) continue;
            $satuan = isset($peta[1]) ? $v($peta[1]) : null;
            $n = Observasi::baku($peta[0], $mentah, $satuan);
            if (!$n['ok']) {
                $galat[] = $n['galat'];
                continue;
            }
            $obs[$peta[0]] = ['nilai' => $n['nilai'], 'teks' => $n['teks'], 'satuan' => $n['satuan'], 'mentah' => $mentah,
                'satuan_mentah' => $satuan ?? (Observasi::definisi($peta[0])['s'] ?? null)];
        }

        $data = [
            'nomor' => $nomor, 'kode' => $kode ? mb_strtoupper(mb_substr($kode, 0, 40)) : null,
            'nama' => mb_substr((string) ($v('display_name') ?? $v('synthetic_display_name') ?? $v('name') ?? $v('nama') ?? ''), 0, 150),
            'perusahaan' => self::potong($v('organization_code'), 150), 'site' => self::potong($v('site_code'), 100),
            'departemen' => self::potong($v('department'), 100), 'jabatan' => self::potong($v('job_role'), 120),
            'kritis' => $kritis === null ? null : ($kritis === Observasi::YA ? 'Ya' : 'Tidak'),
            'tanggal' => $tanggal, 'jk' => $jk, 'usia' => $usia !== null ? (int) $usia : null,
            'jenis' => in_array($v('exam_type'), Pemeriksaan::JENIS, true) ? $v('exam_type') : 'Berkala',
            'klinik' => self::potong($v('clinic'), 150), 'observasi' => $obs,
        ];

        if ($galat === []) {
            $x = array_map(fn ($o) => $o['teks'] ?? $o['nilai'], $obs);
            $h = Penilai::nilai($x, ['jk' => $jk, 'usia' => $data['usia'], 'kritis' => $data['kritis'] === 'Ya', 'kebijakan' => $kebijakan]);
            $data['pratinjau'] = [
                'rahma' => $h['RAHMA']['kategori'] ?? null, 'rahma_status' => $h['RAHMA']['status'] ?? null,
                'hilang' => $h['RAHMA']['rincian']['hilang'] ?? [], 'peringatan' => $h['RAHMA']['rincian']['peringatan'] ?? [],
                'prioritas' => Prioritas::tertinggi(array_map(fn ($r) => Hasil::memicu($r) ? $r['prioritas'] : null, $h)),
            ];
        }

        return ['ok' => $galat === [], 'galat' => $galat, 'data' => $data];
    }

    /** Pratinjau berkas → baris Impor berstatus pratinjau. */
    public static function pratinjau(string $namaBerkas, string $isi, ?int $c, ?int $user, string $kebijakan): Berkas
    {
        [$kepala, $baris] = self::baca($isi);
        $wajib = ['employee_code', 'exam_date'];
        $kurang = array_values(array_diff($wajib, $kepala));
        $hariIni = Waktu::kini()->toDateString();

        $diterima = [];
        $ditolak = [];
        if ($kurang === []) {
            foreach (array_slice($baris, 0, self::MAKS_BARIS) as $i => $r) {
                $h = self::periksaBaris($r, $i + 2, $hariIni, $kebijakan);
                if ($h['ok']) $diterima[] = $h['data'];
                else $ditolak[] = ['nomor' => $i + 2, 'kode' => $h['data']['kode'], 'galat' => $h['galat']];
            }
        }

        $sidik = hash('sha256', $isi);
        $pernah = Berkas::withoutGlobalScopes()->where('company_id', $c)->where('sidik', $sidik)->where('status', Berkas::DITERAPKAN)->exists();

        $kategori = array_count_values(array_filter(array_map(fn ($d) => $d['pratinjau']['rahma'] ?? null, $diterima)));
        $prioritas = array_count_values(array_filter(array_map(fn ($d) => $d['pratinjau']['prioritas'] ?? null, $diterima)));

        return Berkas::create([
            'company_id' => $c, 'user_id' => $user, 'nama_berkas' => mb_substr($namaBerkas, 0, 190), 'sidik' => $sidik,
            'baris' => count($baris), 'diterima' => count($diterima), 'ditolak' => count($ditolak) + max(0, count($baris) - self::MAKS_BARIS),
            'status' => Berkas::PRATINJAU,
            'ringkasan' => [
                'kolom_kurang' => $kurang, 'kolom_dikenal' => array_values(array_intersect($kepala, array_merge(self::TEMPLAT, ['synthetic_display_name', 'name', 'nama', 'exam_type', 'clinic', 'on_lipid_therapy', 'hba1c_pct', 'tg_unit', 'hdl_unit', 'hba1c_unit', 'creatinine_unit', 'uacr_unit']))),
                'kolom_asing' => array_values(array_diff($kepala, array_merge(self::TEMPLAT, ['synthetic_display_name', 'name', 'nama', 'exam_type', 'clinic', 'on_lipid_therapy', 'hba1c_pct', 'tg_unit', 'hdl_unit', 'hba1c_unit', 'creatinine_unit', 'uacr_unit']))),
                'ditolak' => array_slice($ditolak, 0, 200), 'kategori' => $kategori, 'prioritas' => $prioritas, 'pernah' => $pernah,
                'contoh' => array_map(fn ($d) => ['nomor' => $d['nomor'], 'kode' => $d['kode'], 'tanggal' => $d['tanggal'], 'departemen' => $d['departemen'],
                    'rahma' => $d['pratinjau']['rahma'] ?? null, 'status' => $d['pratinjau']['rahma_status'] ?? null,
                    'hilang' => $d['pratinjau']['hilang'] ?? [], 'prioritas' => $d['pratinjau']['prioritas'] ?? null], array_slice($diterima, 0, 60)),
                'terlalu_banyak' => count($baris) > self::MAKS_BARIS,
            ],
            'data' => $diterima,
        ]);
    }

    /**
     * Terapkan pratinjau. Mengembalikan pemeriksaan yang dibuat, dilewati
     * (sudah ada), dan tugas URGENT yang lahir — pemanggil yang mengirim
     * pemberitahuannya, sesudah transaksi selesai.
     *
     * @return array{dibuat: int, dilewati: int, pekerja_baru: int, urgent: list<\App\Models\Mohis\TindakLanjut>}
     */
    public static function terapkan(Berkas $b, ?\DateTimeInterface $pada = null): array
    {
        $pada = ($pada ? \Illuminate\Support\Carbon::instance($pada) : now())->setTimezone(config('app.timezone'));
        $hasil = ['dibuat' => 0, 'dilewati' => 0, 'pekerja_baru' => 0, 'urgent' => []];

        DB::transaction(function () use ($b, $pada, &$hasil) {
            foreach ($b->data ?? [] as $d) {
                $w = Pekerja::withoutGlobalScopes()->where('company_id', $b->company_id)->where('kode', $d['kode'])->first();
                if (!$w) {
                    $w = Pekerja::create([
                        'company_id' => $b->company_id, 'user_id' => $b->user_id, 'kode' => $d['kode'], 'nama' => $d['nama'] !== '' ? $d['nama'] : $d['kode'],
                        'jenis_kelamin' => ['L' => 'Laki-laki', 'P' => 'Perempuan'][$d['jk']] ?? null,
                        'perusahaan' => $d['perusahaan'], 'site' => $d['site'], 'departemen' => $d['departemen'] ?? 'Tanpa departemen',
                        'jabatan' => $d['jabatan'], 'kritis' => $d['kritis'] ?? 'Tidak', 'status' => 'Aktif',
                    ]);
                    $hasil['pekerja_baru']++;
                } else {
                    // Penugasan kerja mengikuti berkas terbaru; identitas yang sudah ada tidak dikosongkan.
                    $w->forceFill(array_filter([
                        'departemen' => $d['departemen'], 'jabatan' => $d['jabatan'], 'site' => $d['site'], 'kritis' => $d['kritis'],
                        'jenis_kelamin' => $w->jenis_kelamin ?: (['L' => 'Laki-laki', 'P' => 'Perempuan'][$d['jk']] ?? null),
                    ], fn ($x) => $x !== null && $x !== ''))->save();
                }

                // Aturan yang sama dengan input manual: satu pekerja, satu tanggal, satu jenis pemeriksaan.
                $ada = Pemeriksaan::withoutGlobalScopes()->where('pekerja_id', $w->id)->where('tanggal', $d['tanggal'])->where('jenis', $d['jenis'])->exists();
                if ($ada) {
                    $hasil['dilewati']++;
                    continue;
                }

                $p = Pemeriksaan::create([
                    'company_id' => $b->company_id, 'user_id' => $b->user_id, 'pekerja_id' => $w->id, 'impor_id' => $b->id,
                    'tanggal' => $d['tanggal'], 'jenis' => $d['jenis'], 'klinik' => $d['klinik'], 'sumber' => 'impor', 'usia' => $d['usia'],
                ]);
                foreach ($d['observasi'] as $kode => $o) {
                    Obs::create([
                        'company_id' => $b->company_id, 'user_id' => $b->user_id, 'pemeriksaan_id' => $p->id, 'kode' => $kode,
                        'nilai' => $o['nilai'], 'teks' => $o['teks'], 'nilai_mentah' => mb_substr((string) $o['mentah'], 0, 60),
                        'satuan_mentah' => $o['satuan_mentah'], 'satuan' => $o['satuan'], 'aktif' => true,
                    ]);
                }
                $r = Penilai::hitung($p, $pada);
                if ($r['naik'] && $r['tugas']) $hasil['urgent'][] = $r['tugas'];
                $hasil['dibuat']++;
            }

            $b->forceFill(['status' => Berkas::DITERAPKAN, 'diterapkan_pada' => $pada, 'data' => null,
                'ringkasan' => ($b->ringkasan ?? []) + ['hasil' => collect($hasil)->except('urgent')->all()]])->save();
        });

        return $hasil;
    }
}
