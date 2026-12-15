<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Pjp;
use App\Models\PjpKontrak;
use App\Models\PjpKontrakEvaluasi;
use App\Models\PjpKontrakInspeksi;
use App\Models\PjpKontrakKinerja;
use App\Models\TindakLanjut;
use App\Rules\BukanMasaDepan;
use App\Support\Alur;
use App\Support\CsmsPantau;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * CSMS kontraktor tahap B (Update 80): pemantauan sebuah kontrak selama
 * pekerjaan berjalan (inspeksi lapangan, tindak lanjut temuannya, dan
 * laporan kinerja K3 bulanan) serta evaluasi akhir sesudah kontrak ditutup.
 *
 * Siapa pun yang dapat membuka kontrak boleh menginspeksi, menghentikan
 * pekerjaan dari inspeksi, dan mengisi laporan bulanan. Evaluasi akhir
 * diisi KTT atau admin, sebab rekomendasinya dapat mengubah status PJP.
 */
class PjpKontrakPantauController extends Controller
{
    /* ═══════════ inspeksi lapangan ═══════════ */

    public function inspeksi(PjpKontrak $kontrak)
    {
        $kontrak->load(['pjp', 'inspeksis' => fn ($q) => $q->orderByDesc('waktu')->orderByDesc('id')]);
        $daftar = $kontrak->inspeksis;
        $berikut = CsmsPantau::inspeksiBerikut($kontrak, $daftar->first()?->waktu);
        $tindak = CsmsPantau::tindakLanjut($daftar->pluck('id')->map(fn ($v) => (int) $v)->all());
        $skor = $daftar->pluck('skor')->filter(fn ($v) => $v !== null);

        $sering = [];
        foreach ($daftar as $i) {
            foreach (CsmsPantau::temuan($i->jawaban ?: []) as $k) $sering[$k] = ($sering[$k] ?? 0) + 1;
        }
        arsort($sering);

        return Inertia::render('Pjp/KontrakInspeksi', [
            'judul'    => 'Inspeksi lapangan · '.$kontrak->nomor,
            'subjudul' => $kontrak->judul.' · '.($kontrak->pjp?->nama_perusahaan ?? 'PJP'),

            'kontrak' => PjpKontrakController::ringkasKontrak($kontrak) + [
                'pjKontraktor'  => $kontrak->pj_kontraktor,
                'bolehInspeksi' => in_array($kontrak->status, CsmsPantau::STATUS_INSPEKSI, true),
                'bolehHenti'    => $kontrak->status === 'berjalan',
                'hariInspeksi'  => CsmsPantau::hariInspeksi($kontrak->tingkat_risiko),
                'berikut'       => $kontrak->status === 'berjalan' ? $berikut?->format('d-m-Y') : null,
                'sisaBerikut'   => $kontrak->status === 'berjalan' && $berikut ? Waktu::sisaHari($berikut) : null,
            ],
            'inspeksi' => $daftar->take(100)->map(fn (PjpKontrakInspeksi $i) => $i->toView())->values(),
            'ringkas'  => [
                'jumlah'          => $daftar->count(),
                'rataSkor'        => $skor->isEmpty() ? null : (int) round($skor->avg()),
                'kritis'          => $daftar->where('kritis', true)->count(),
                'henti'           => $daftar->where('hentikan', true)->count(),
                'temuanTerbuka'   => $tindak->whereIn('status', TindakLanjut::TERBUKA)->count(),
                'temuanTerlambat' => $tindak->filter(fn (TindakLanjut $t) => CsmsPantau::terlambat($t))->count(),
            ],
            'tren'   => $daftar->take(12)->reverse()->values()
                ->map(fn (PjpKontrakInspeksi $i) => ['label' => $i->waktu?->format('d/m'), 'skor' => $i->skor]),
            'sering' => collect($sering)->take(6)
                ->map(fn ($n, $k) => ['kode' => $k, 'label' => CsmsPantau::BUTIR[$k][1], 'n' => $n])->values(),
            'tindak' => $this->daftarTindak($tindak),
            'butir'  => collect(CsmsPantau::BUTIR)
                ->map(fn ($b, $k) => ['kode' => $k, 'teks' => $b[0], 'label' => $b[1], 'kritis' => $b[2]])->values(),
            'opsi'   => [
                'zonaMenit'    => Waktu::kini()->utcOffset(),
                'zona'         => Waktu::singkatan(),
                'statusTindak' => TindakLanjut::STATUS,
            ],
            'tautan' => PjpKontrakController::tautanNav() + PjpKontrakController::tautanKontrak($kontrak) + [
                'simpan' => route('pjp.kontrak.inspeksi.simpan', $kontrak),
                'tindak' => route('pjp.kontrak.tindak', ['kontrak' => $kontrak->id, 'tindak' => '__ID__']),
            ],
        ]);
    }

    public function simpanInspeksi(Request $request, PjpKontrak $kontrak)
    {
        $data = $request->validate([
            'waktu'          => ['required', 'date', new BukanMasaDepan()],
            'pemeriksa'      => ['required', 'string', 'max:120'],
            'lokasi'         => ['nullable', 'string', 'max:150'],
            'jumlah_pekerja' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'jawaban'        => ['required', 'array'],
            'jawaban.*'      => ['required', Rule::in(CsmsPantau::JAWAB)],
            'temuan'         => ['nullable', 'string', 'max:2000'],
            'koreksi'        => ['nullable', 'string', 'max:2000'],
            'hentikan'       => ['nullable', 'boolean'],
        ]);

        if (!in_array($kontrak->status, CsmsPantau::STATUS_INSPEKSI, true)) {
            throw ValidationException::withMessages(['waktu' => 'Inspeksi lapangan dicatat sejak mobilisasi sampai kontrak ditutup.']);
        }

        $jawaban = array_intersect_key($data['jawaban'], CsmsPantau::BUTIR);
        if (count($jawaban) !== count(CsmsPantau::BUTIR)) {
            throw ValidationException::withMessages(['jawaban' => 'Semua butir harus dinilai: baik, temuan, atau tidak berlaku.']);
        }

        $temuan = CsmsPantau::temuan($jawaban);
        $kritis = CsmsPantau::kritis($jawaban);
        $henti = (bool) ($data['hentikan'] ?? false);

        if (($temuan !== [] || $henti) && blank($data['temuan'] ?? null)) {
            throw ValidationException::withMessages(['temuan' => 'Uraikan temuannya: siapa, di mana, dan apa yang perlu diperbaiki.']);
        }
        if ($henti && $kontrak->status !== 'berjalan') {
            throw ValidationException::withMessages(['hentikan' => 'Hanya pekerjaan yang sedang berjalan yang dapat dihentikan.']);
        }
        if ($kritis !== [] && !$henti && blank($data['koreksi'] ?? null)) {
            throw ValidationException::withMessages(['koreksi' => 'Ada temuan kritis ('.CsmsPantau::masalah($kritis)
                .'): tulis koreksi yang langsung dilakukan di tempat, atau hentikan pekerjaan.']);
        }

        $waktu = Waktu::isian($data['waktu']);
        $i = PjpKontrakInspeksi::create([
            'company_id'     => $kontrak->company_id,
            'pjp_kontrak_id' => $kontrak->id,
            'user_id'        => $request->user()?->id,
            'waktu'          => $waktu,
            'pemeriksa'      => $data['pemeriksa'],
            'lokasi'         => $data['lokasi'] ?? null,
            'jumlah_pekerja' => $data['jumlah_pekerja'] ?? null,
            'jawaban'        => $jawaban,
            'skor'           => CsmsPantau::skor($jawaban),
            'jumlah_temuan'  => count($temuan),
            'kritis'         => $kritis !== [],
            'temuan'         => $data['temuan'] ?? null,
            'koreksi'        => $data['koreksi'] ?? null,
            'hentikan'       => $henti,
        ]);

        $pesan = 'Inspeksi tercatat'.($i->skor !== null ? " dengan skor {$i->skor}" : '').'.';

        if ($henti) {
            $kontrak->forceFill([
                'status'            => 'dihentikan',
                'dihentikan_pada'   => now(),
                'dihentikan_oleh'   => $request->user()?->id,
                'dihentikan_alasan' => 'Inspeksi lapangan '.$waktu->format('d-m-Y H:i').': '
                    .($kritis !== [] ? 'temuan kritis '.CsmsPantau::masalah($kritis).'. ' : '').$data['temuan'],
            ])->save();
            $pesan .= ' Pekerjaan dihentikan; KTT atau admin yang dapat melanjutkannya.';
            ActivityLog::write('Hentikan pekerjaan kontrak PJP', "{$kontrak->nomor} dari inspeksi lapangan", 'pjp');
        }

        if ($temuan !== []) {
            $koreksi = filled($data['koreksi'] ?? null) ? "\nKoreksi di tempat: ".$data['koreksi'] : '';
            TindakLanjut::create([
                'company_id'       => $kontrak->company_id,
                'user_id'          => $request->user()?->id,
                'modul'            => 'pjp',
                'sumber_type'      => PjpKontrakInspeksi::class,
                'sumber_id'        => $i->id,
                'kode_pemicu'      => 'csms-inspeksi-'.$i->id,
                'judul'            => mb_strimwidth("Temuan inspeksi {$kontrak->nomor}: ".CsmsPantau::masalah($temuan), 0, 200, '…'),
                'kategori'         => 'CSMS kontraktor',
                'prioritas'        => $kritis !== [] ? 'tinggi' : 'sedang',
                'status'           => 'rencana',
                'penanggung_jawab' => $kontrak->pj_kontraktor ?: $kontrak->pjp?->nama_perusahaan,
                'target_selesai'   => Waktu::kini()->addDays($kritis !== [] ? CsmsPantau::TENGGAT_KRITIS : CsmsPantau::TENGGAT_BIASA)->toDateString(),
                'uraian'           => $data['temuan'].$koreksi,
            ]);
            $pesan .= ' Temuannya dibuatkan tindak lanjut.';
        }

        ActivityLog::write('Inspeksi lapangan kontraktor', "{$kontrak->nomor}: skor ".($i->skor ?? '-'), 'pjp');

        return back()->with('ok', $pesan);
    }

    /** Status tindak lanjut temuan inspeksi kontrak ini. */
    public function ubahTindak(Request $request, PjpKontrak $kontrak, TindakLanjut $tindak)
    {
        abort_unless(
            $tindak->sumber_type === PjpKontrakInspeksi::class
                && PjpKontrakInspeksi::query()->where('pjp_kontrak_id', $kontrak->id)->whereKey($tindak->sumber_id)->exists(),
            404,
        );

        $status = $request->validate(['status' => ['required', Rule::in(TindakLanjut::STATUS)]])['status'];

        $tindak->update([
            'status'       => $status,
            'selesai_pada' => $status === 'selesai' ? Waktu::kini()->toDateString() : null,
        ]);

        ActivityLog::write('Tindak lanjut temuan kontrak PJP', "{$kontrak->nomor}: {$tindak->judul} ({$status})", 'pjp');

        return back()->with('ok', 'Status tindak lanjut diperbarui.');
    }

    /* ═══════════ kinerja K3 bulanan ═══════════ */

    public function kinerja(PjpKontrak $kontrak)
    {
        $kontrak->load(['pjp', 'kinerjas' => fn ($q) => $q->orderBy('periode'), 'inspeksis']);

        $rentang = CsmsPantau::bulanKontrak($kontrak);
        $wajib = array_flip(CsmsPantau::bulanWajib($kontrak));
        $ada = $kontrak->kinerjas->keyBy(fn (PjpKontrakKinerja $r) => $r->periode?->format('Y-m-01'));
        $inspeksiBulan = $kontrak->inspeksis->groupBy(fn (PjpKontrakInspeksi $i) => $i->waktu?->format('Y-m-01'));

        $bulan = [];
        foreach ($rentang as $b) {
            $r = $ada->get($b);
            $m = $r ? CsmsPantau::metrik([$r]) : null;
            $ins = $inspeksiBulan->get($b, collect());
            $skorIns = $ins->pluck('skor')->filter(fn ($v) => $v !== null);

            $bulan[] = [
                'periode'         => $b,
                'nilai'           => substr($b, 0, 7),
                'label'           => CsmsPantau::namaBulan($b),
                'batas'           => CsmsPantau::batasLapor(Carbon::parse($b))->format('d-m-Y'),
                'wajib'           => isset($wajib[$b]),
                'ada'             => $r !== null,
                'tepat'           => $r?->tepatWaktu(),
                'dilaporkan'      => $r?->dilaporkan_pada?->format('d-m-Y H:i'),
                'data'            => $r ? $r->only(['jumlah_pekerja', 'jam_kerja', ...PjpKontrakKinerja::CACAH, 'pelatihan_jam', 'catatan']) : null,
                'kasus'           => $m['kasus'] ?? null,
                'fr'              => $m['fr'] ?? null,
                'sr'              => $m['sr'] ?? null,
                'realisasi'       => $m['realisasi'] ?? null,
                'inspeksiPemberi' => $ins->count(),
                'skorPemberi'     => $skorIns->isEmpty() ? null : (int) round($skorIns->avg()),
            ];
        }

        $kumulatif = CsmsPantau::metrik($kontrak->kinerjas);
        $tren = array_slice($bulan, -12);

        return Inertia::render('Pjp/KontrakKinerja', [
            'judul'    => 'Kinerja K3 bulanan · '.$kontrak->nomor,
            'subjudul' => $kontrak->judul.' · '.($kontrak->pjp?->nama_perusahaan ?? 'PJP'),

            'kontrak'   => PjpKontrakController::ringkasKontrak($kontrak) + ['bolehIsi' => $rentang !== []],
            'bulan'     => array_reverse($bulan),
            'kumulatif' => $kumulatif + [
                'bulanWajib'  => count($wajib),
                'bulanKurang' => count(array_filter(array_keys($wajib), fn ($b) => !$ada->has($b))),
                'tepat'       => $kontrak->kinerjas->filter(fn (PjpKontrakKinerja $r) => $r->tepatWaktu())->count(),
            ],
            'tren' => [
                'label' => array_map(fn ($b) => Carbon::parse($b['periode'])->translatedFormat('M y'), $tren),
                'jam'   => array_map(fn ($b) => $b['data']['jam_kerja'] ?? null, $tren),
                'kasus' => array_map(fn ($b) => $b['kasus'], $tren),
                'fr'    => array_map(fn ($b) => $b['fr'], $tren),
            ],
            'opsi' => [
                'bulan'        => array_map(fn ($b) => ['nilai' => substr($b, 0, 7), 'label' => CsmsPantau::namaBulan($b)], array_reverse($rentang)),
                'batasTanggal' => \App\Models\PjpLaporan::BATAS_TANGGAL_LAPORAN,
            ],
            'tautan' => PjpKontrakController::tautanNav() + PjpKontrakController::tautanKontrak($kontrak) + [
                'simpan' => route('pjp.kontrak.kinerja.simpan', $kontrak),
            ],
        ]);
    }

    public function simpanKinerja(Request $request, PjpKontrak $kontrak)
    {
        $cacah = fn (int $maks) => ['nullable', 'integer', 'min:0', 'max:'.$maks];
        $data = $request->validate([
            'periode'            => ['required', 'date_format:Y-m'],
            'jumlah_pekerja'     => ['required', 'integer', 'min:0', 'max:5000'],
            'jam_kerja'          => ['required', 'numeric', 'min:0', 'max:10000000'],
            'kecelakaan_ringan'  => $cacah(999),
            'kecelakaan_berat'   => $cacah(999),
            'kecelakaan_mati'    => $cacah(999),
            'hari_hilang'        => $cacah(999999),
            'p3k'                => $cacah(9999),
            'nyaris'             => $cacah(9999),
            'kerusakan'          => $cacah(9999),
            'inspeksi_rencana'   => $cacah(9999),
            'inspeksi_realisasi' => $cacah(9999),
            'observasi'          => $cacah(9999),
            'toolbox'            => $cacah(9999),
            'pelatihan_jam'      => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'catatan'            => ['nullable', 'string', 'max:2000'],
        ]);

        $rentang = CsmsPantau::bulanKontrak($kontrak);
        if ($rentang === []) {
            throw ValidationException::withMessages(['periode' => 'Laporan kinerja bulanan dimulai sesudah izin mulai kerja terbit.']);
        }
        $periode = $data['periode'].'-01';
        if (!in_array($periode, $rentang, true)) {
            throw ValidationException::withMessages(['periode' => 'Bulan ini di luar masa kerja kontrak ('
                .CsmsPantau::namaBulan($rentang[0]).' sampai '.CsmsPantau::namaBulan(end($rentang)).').']);
        }

        $pekerja = (int) $data['jumlah_pekerja'];
        $jam = (float) $data['jam_kerja'];
        if ($pekerja === 0 && $jam > 0) {
            throw ValidationException::withMessages(['jumlah_pekerja' => 'Isi jumlah pekerja bulan ini.']);
        }
        if ($pekerja > 0 && $jam <= 0) {
            throw ValidationException::withMessages(['jam_kerja' => 'Isi jam kerja bulan ini: jumlah hadir kali jam per gilir, ditambah lembur.']);
        }
        $maksJam = $pekerja * 24 * Carbon::parse($periode)->daysInMonth;
        if ($jam > $maksJam) {
            throw ValidationException::withMessages(['jam_kerja' => 'Jam kerja melebihi '.CsmsPantau::angka($maksJam, 0)
                ." jam ({$pekerja} pekerja kali 24 jam sebulan penuh). Periksa angkanya."]);
        }

        $isi = ['jumlah_pekerja' => $pekerja, 'jam_kerja' => $jam, 'pelatihan_jam' => (float) ($data['pelatihan_jam'] ?? 0), 'catatan' => $data['catatan'] ?? null];
        foreach (PjpKontrakKinerja::CACAH as $kolom) {
            if ($kolom !== 'jumlah_pekerja') $isi[$kolom] = (int) ($data[$kolom] ?? 0);
        }

        if (($isi['kecelakaan_berat'] + $isi['kecelakaan_mati']) > 0 && blank($isi['catatan'])) {
            throw ValidationException::withMessages(['catatan' => 'Kecelakaan berat atau mati wajib diuraikan: tanggal, korban, dan nomor laporan kecelakaannya.']);
        }

        $r = PjpKontrakKinerja::query()->where('pjp_kontrak_id', $kontrak->id)->whereDate('periode', $periode)->first();
        if ($r) {
            $r->update($isi + ['user_id' => $request->user()?->id]);
            $pesan = 'Laporan '.CsmsPantau::namaBulan($periode).' diperbarui.';
        } else {
            $r = PjpKontrakKinerja::create($isi + [
                'company_id'      => $kontrak->company_id,
                'pjp_kontrak_id'  => $kontrak->id,
                'user_id'         => $request->user()?->id,
                'periode'         => Waktu::tanggal($periode),
                'dilaporkan_pada' => now(),
            ]);
            $pesan = 'Laporan '.CsmsPantau::namaBulan($periode).' tercatat'
                .($r->tepatWaktu() ? '.' : ', terlambat dari batas '.CsmsPantau::batasLapor(Carbon::parse($periode))->format('d-m-Y').'.');
        }

        ActivityLog::write('Kinerja K3 bulanan kontrak PJP', "{$kontrak->nomor} ".CsmsPantau::namaBulan($periode), 'pjp');

        return back()->with('ok', $pesan);
    }

    /* ═══════════ evaluasi akhir ═══════════ */

    public function evaluasi(Request $request, PjpKontrak $kontrak)
    {
        $kontrak->load(['pjp', 'kinerjas', 'inspeksis', 'evaluasi']);
        $m = CsmsPantau::metrik($kontrak->kinerjas);
        $skor = $kontrak->inspeksis->pluck('skor')->filter(fn ($v) => $v !== null);

        return Inertia::render('Pjp/KontrakEvaluasi', [
            'judul'    => 'Evaluasi akhir · '.$kontrak->nomor,
            'subjudul' => $kontrak->judul.' · '.($kontrak->pjp?->nama_perusahaan ?? 'PJP'),

            'kontrak'   => PjpKontrakController::ringkasKontrak($kontrak) + [
                'selesaiPada' => $kontrak->selesai_pada?->format('d-m-Y'),
                'selesaiIsi'  => $kontrak->selesai_pada?->format('Y-m-d'),
            ],
            'pjp'       => [
                'nama'        => $kontrak->pjp?->nama_perusahaan,
                'status'      => $kontrak->pjp?->status,
                'statusLabel' => Pjp::STATUS[$kontrak->pjp?->status ?? ''] ?? $kontrak->pjp?->status,
            ],
            'evaluasi'  => $kontrak->evaluasi
                ? $kontrak->evaluasi->ringkas() + ['tanggalIsi' => $kontrak->evaluasi->tanggal?->format('Y-m-d')]
                : null,
            'usulan'    => CsmsPantau::usulan($kontrak),
            'ringkas'   => [
                'jam'       => $m['jam'],
                'bulan'     => $m['bulan'],
                'kasus'     => $m['kasus'],
                'mati'      => $m['mati'],
                'fr'        => $m['fr'],
                'sr'        => $m['sr'],
                'inspeksi'  => $kontrak->inspeksis->count(),
                'rataSkor'  => $skor->isEmpty() ? null : (int) round($skor->avg()),
            ],
            'opsi'      => [
                'aspek'       => collect(CsmsPantau::ASPEK)->map(fn ($a, $k) => ['kunci' => $k, 'label' => $a[0], 'bobot' => $a[1], 'ket' => $a[2]])->values(),
                'peringkat'   => collect(CsmsPantau::PERINGKAT)->map(fn ($p, $k) => ['kunci' => $k, 'label' => $p[0], 'batas' => $p[1]])->values(),
                'rekomendasi' => CsmsPantau::REKOMENDASI,
                'zonaMenit'   => Waktu::kini()->utcOffset(),
            ],
            'bolehIsi'  => $kontrak->status === 'selesai' && Alur::peninjau($request->user()),
            'tautan'     => PjpKontrakController::tautanNav() + PjpKontrakController::tautanKontrak($kontrak) + [
                'simpan' => route('pjp.kontrak.evaluasi.simpan', $kontrak),
                'pjp'    => $kontrak->pjp ? route('pjp.detail', $kontrak->pjp) : route('pjp.daftar'),
            ],
        ]);
    }

    public function simpanEvaluasi(Request $request, PjpKontrak $kontrak)
    {
        abort_unless(Alur::peninjau($request->user()), 403, 'Evaluasi akhir kontrak diisi oleh KTT atau admin.');

        $nilai = ['required', 'integer', 'min:0', 'max:100'];
        $data = $request->validate([
            'tanggal'         => ['required', 'date', new BukanMasaDepan()],
            'evaluator'       => ['required', 'string', 'max:120'],
            'skor_kecelakaan' => $nilai,
            'skor_inspeksi'   => $nilai,
            'skor_temuan'     => $nilai,
            'skor_pelaporan'  => $nilai,
            'skor_kepatuhan'  => $nilai,
            'rekomendasi'     => ['required', Rule::in(array_keys(CsmsPantau::REKOMENDASI))],
            'kekuatan'        => ['nullable', 'string', 'max:2000'],
            'perbaikan'       => ['nullable', 'string', 'max:2000'],
        ]);

        if ($kontrak->status !== 'selesai') {
            throw ValidationException::withMessages(['tanggal' => 'Evaluasi akhir diisi sesudah kontrak ditutup sebagai selesai.']);
        }
        $ditutup = CsmsPantau::hari(Waktu::lokal($kontrak->selesai_pada));
        if ($ditutup !== null && CsmsPantau::hari($data['tanggal'])->lt($ditutup)) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal evaluasi tidak boleh sebelum kontrak ditutup ('.$ditutup->format('d-m-Y').').']);
        }

        $kontrak->load(['pjp', 'kinerjas']);
        $total = CsmsPantau::total([
            'kecelakaan' => $data['skor_kecelakaan'], 'inspeksi' => $data['skor_inspeksi'], 'temuan' => $data['skor_temuan'],
            'pelaporan' => $data['skor_pelaporan'], 'kepatuhan' => $data['skor_kepatuhan'],
        ]);
        $mati = CsmsPantau::metrik($kontrak->kinerjas)['mati'];

        if (!in_array($data['rekomendasi'], CsmsPantau::rekomendasiBoleh($total, $mati), true)) {
            throw ValidationException::withMessages(['rekomendasi' => $mati > 0
                ? 'Kontrak ini memakan korban jiwa: rekomendasinya paling tinggi "dapat dipakai lagi dengan perbaikan".'
                : 'Total '.CsmsPantau::angka($total, 1).' berperingkat Kurang: rekomendasinya paling tinggi "dapat dipakai lagi dengan perbaikan".']);
        }
        if ($data['rekomendasi'] !== 'lanjut' && blank($data['perbaikan'] ?? null)) {
            throw ValidationException::withMessages(['perbaikan' => 'Tulis perbaikan yang dituntut dari kontraktor sebelum dipakai lagi.']);
        }

        PjpKontrakEvaluasi::query()->updateOrCreate(
            ['pjp_kontrak_id' => $kontrak->id],
            [
                'company_id'      => $kontrak->company_id,
                'user_id'         => $request->user()?->id,
                'tanggal'         => Waktu::tanggal($data['tanggal']),
                'evaluator'       => $data['evaluator'],
                'skor_kecelakaan' => $data['skor_kecelakaan'],
                'skor_inspeksi'   => $data['skor_inspeksi'],
                'skor_temuan'     => $data['skor_temuan'],
                'skor_pelaporan'  => $data['skor_pelaporan'],
                'skor_kepatuhan'  => $data['skor_kepatuhan'],
                'rekomendasi'     => $data['rekomendasi'],
                'kekuatan'        => $data['kekuatan'] ?? null,
                'perbaikan'       => $data['perbaikan'] ?? null,
            ],
        );

        $pesan = 'Evaluasi akhir tersimpan: total '.CsmsPantau::angka($total, 1).' ('
            .CsmsPantau::PERINGKAT[CsmsPantau::peringkat($total)][0].'), '.mb_strtolower(CsmsPantau::REKOMENDASI[$data['rekomendasi']]).'.';

        $pjp = $kontrak->pjp;
        if ($data['rekomendasi'] === 'tidak' && $pjp && $pjp->status === 'aktif') {
            $pjp->update(['status' => 'perlu_tindak_lanjut']);
            ActivityLog::write('Status PJP diubah', "{$pjp->nama_perusahaan}: perlu tindak lanjut (evaluasi akhir {$kontrak->nomor})", 'pjp');
            $pesan .= ' Status PJP kini Perlu Tindak Lanjut.';
        }

        ActivityLog::write('Evaluasi akhir kontrak PJP', "{$kontrak->nomor}: ".CsmsPantau::angka($total, 1), 'pjp');

        return back()->with('ok', $pesan);
    }

    /* ═══════════ bantu ═══════════ */

    /** @param \Illuminate\Support\Collection<int,TindakLanjut> $tindak */
    private function daftarTindak($tindak): array
    {
        return $tindak
            ->sortBy([
                fn (TindakLanjut $a, TindakLanjut $b) => (in_array($a->status, TindakLanjut::TERBUKA, true) ? 0 : 1)
                    <=> (in_array($b->status, TindakLanjut::TERBUKA, true) ? 0 : 1),
                fn (TindakLanjut $a, TindakLanjut $b) => (string) $a->target_selesai?->toDateString() <=> (string) $b->target_selesai?->toDateString(),
            ])
            ->values()
            ->map(fn (TindakLanjut $t) => [
                'id'              => $t->id,
                'judul'           => $t->judul,
                'prioritas'       => $t->prioritas,
                'status'          => $t->status,
                'penanggungJawab' => $t->penanggung_jawab,
                'target'          => $t->target_selesai?->format('d-m-Y'),
                'selesai'         => $t->selesai_pada?->format('d-m-Y'),
                'terlambat'       => CsmsPantau::terlambat($t),
                'uraian'          => $t->uraian,
            ])
            ->all();
    }
}
