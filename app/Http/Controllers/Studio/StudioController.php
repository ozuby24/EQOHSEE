<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, Company, Document};
use App\Models\Studio\{Bagian, Dokumen, Saran};
use App\Services\Asisten\EkstrakTeks;
use App\Support\KopDokumen;
use App\Support\KreditAi;
use App\Support\RisikoLapangan;
use App\Support\Studio\{AsistenStudio, Kelengkapan, Penomoran, Template};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Studio Dokumen — penyusun SOP, IK, IBPR, dan JSEA berbantuan AI.
 *
 * Alur satu arah: draf → diajukan → diperiksa → terbit. AI hanya bekerja
 * di tahap draf dan hanya mengusulkan; mulai dari pengajuan, setiap
 * keputusan diambil orang. Penyusun tidak dapat memaraf atau mengesahkan
 * dokumennya sendiri.
 */
class StudioController extends Controller
{
    /* ═══════════ daftar ═══════════ */

    public function index(Request $request)
    {
        $f = [
            'q'      => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), Dokumen::STATUS, true) ? $request->query('status') : '',
            'jenis'  => Template::ada($request->query('jenis')) ? $request->query('jenis') : '',
        ];

        $hitung = Dokumen::query()->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');

        $daftar = Dokumen::query()
            ->with('penyusun:id,name')
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->when($f['jenis'] !== '', fn ($q) => $q->where('jenis', $f['jenis']))
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%'.$f['q'].'%';
                $q->where(fn ($w) => $w->where('judul', 'like', $like)->orWhere('kode', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->paginate(20)->withQueryString();

        return Inertia::render('Studio/Index', [
            'judul'    => 'Studio Dokumen',
            'subjudul' => 'SOP, Instruksi Kerja, IBPR, dan JSEA berbantuan AI',
            'f'        => $f,
            'stat'     => [
                'draf'     => (int) ($hitung[Dokumen::DRAF] ?? 0),
                'menunggu' => (int) (($hitung[Dokumen::DIAJUKAN] ?? 0) + ($hitung[Dokumen::DIPERIKSA] ?? 0)),
                'terbit'   => (int) ($hitung[Dokumen::TERBIT] ?? 0),
            ],
            'kredit'   => KreditAi::ringkas($request->user()),
            'opsi'     => [
                'jenis'  => Template::pilihan(),
                'status' => array_map(fn ($s) => ['nilai' => $s, 'label' => Dokumen::LABEL_STATUS[$s]], Dokumen::STATUS),
            ],
            'dokumen'  => collect($daftar->items())->map(fn (Dokumen $d) => [
                'id'          => $d->id,
                'kode'        => $d->kode,
                'judul'       => $d->judul,
                'jenis'       => $d->template()['singkat'],
                'status'      => $d->status,
                'labelStatus' => Dokumen::LABEL_STATUS[$d->status] ?? $d->status,
                'revisi'      => $d->labelRevisi(),
                'departemen'  => $d->departemen,
                'penyusun'    => $d->penyusun?->name,
                'skor'        => $d->skor_lengkap,
                'diubah'      => $d->updated_at?->translatedFormat('d M Y H:i'),
                'url'         => route('studio.edit', $d->id),
            ])->all(),
            'halaman'  => [
                'akhir'  => $daftar->lastPage(),
                'tautan' => collect($daftar->linkCollection())->map(fn ($t) => [
                    'url' => $t['url'], 'label' => $t['label'], 'aktif' => $t['active'],
                ])->all(),
            ],
            'tautan'   => [
                'daftar' => route('studio.index'),
                'buat'   => route('studio.buat'),
                'unggah' => route('studio.unggah'),
            ],
        ]);
    }

    /* ═══════════ buat baru ═══════════ */

    public function buat(Request $request)
    {
        $jenis = Template::ada($request->query('jenis')) ? $request->query('jenis') : 'sop';

        return Inertia::render('Studio/Buat', [
            'judul'    => 'Buat Dokumen Baru',
            'subjudul' => 'Isi bekal singkat, AI menyusun kerangkanya, Anda yang memutuskan isinya',
            'jenisAwal' => $jenis,
            'opsi'     => ['jenis' => Template::pilihan()],
            'kredit'   => KreditAi::ringkas($request->user()),
            'biaya'    => AsistenStudio::BIAYA['kerangka'],
            'tautan'   => ['simpan' => route('studio.simpan'), 'daftar' => route('studio.index')],
        ]);
    }

    public function simpan(Request $request)
    {
        $v = $request->validate([
            'jenis'      => ['required', Rule::in(Template::JENIS)],
            'judul'      => ['required', 'string', 'max:200'],
            'departemen' => ['nullable', 'string', 'max:120'],
            'area'       => ['nullable', 'string', 'max:160'],
            'pekerjaan'  => ['nullable', 'string', 'max:1500'],
            'alat'       => ['nullable', 'string', 'max:1500'],
            'pihak'      => ['nullable', 'string', 'max:1500'],
            'catatan'    => ['nullable', 'string', 'max:1500'],
            'pakai_ai'   => ['boolean'],
        ]);

        $u = $request->user();
        $d = $this->buatDraf($v['jenis'], $v['judul'], $v['departemen'] ?? null, $v['area'] ?? null, [
            'pekerjaan' => $v['pekerjaan'] ?? null, 'alat' => $v['alat'] ?? null,
            'pihak' => $v['pihak'] ?? null, 'catatan' => $v['catatan'] ?? null,
        ]);

        ActivityLog::write('Buat draf dokumen', $d->kode.' — '.$d->judul, 'studio');

        if ($request->boolean('pakai_ai')) {
            $d->load('bagian', 'company');
            $r = AsistenStudio::kerangka($d, $u);

            return redirect()->route('studio.edit', $d->id)->with($r['ok'] ? 'ok' : 'galat',
                $r['ok'] ? 'Draf dibuat. '.$r['pesan'] : 'Draf dibuat tanpa kerangka AI: '.$r['pesan']);
        }

        return redirect()->route('studio.edit', $d->id)->with('ok', 'Draf dibuat. Isi tiap bagian, atau minta saran AI per bagian.');
    }

    /* ═══════════ unggah dan analisa ═══════════ */

    public function unggah(Request $request)
    {
        return Inertia::render('Studio/Unggah', [
            'judul'    => 'Unggah dan Perbaiki',
            'subjudul' => 'AI memetakan dokumen lama ke format baku dan mengusulkan perbaikannya',
            'opsi'     => ['jenis' => Template::pilihan()],
            'kredit'   => KreditAi::ringkas($request->user()),
            'biaya'    => AsistenStudio::BIAYA['analisa'],
            'tautan'   => ['simpan' => route('studio.unggah.simpan'), 'daftar' => route('studio.index')],
        ]);
    }

    public function unggahSimpan(Request $request)
    {
        $v = $request->validate([
            'jenis'      => ['required', Rule::in(Template::JENIS)],
            'judul'      => ['nullable', 'string', 'max:200'],
            'departemen' => ['nullable', 'string', 'max:120'],
            'berkas'     => ['required', 'file', 'max:20480', 'mimes:pdf,docx,txt'],
        ]);

        $file = $request->file('berkas');
        $ext = strtolower($file->getClientOriginalExtension());
        $nama = mb_substr($file->getClientOriginalName(), 0, 200);
        $judul = trim((string) ($v['judul'] ?? '')) ?: (pathinfo($nama, PATHINFO_FILENAME) ?: 'Dokumen unggahan');

        $d = $this->buatDraf($v['jenis'], $judul, $v['departemen'] ?? null, null, []);
        $jalur = $file->store('studio/'.($d->company_id ?: 'umum'), 'local');
        $d->update(['berkas_asal' => $jalur, 'nama_berkas_asal' => $nama]);

        ActivityLog::write('Unggah dokumen untuk dianalisa', $d->kode.' — '.$nama, 'studio');

        $teks = $ext === 'pdf' ? null : EkstrakTeks::dari($file->getRealPath(), $ext);
        $pdf = $ext === 'pdf' ? base64_encode((string) file_get_contents($file->getRealPath())) : null;

        if ($teks === null && $pdf === null) {
            return redirect()->route('studio.edit', $d->id)->with('galat', 'Berkas tersimpan, tetapi isinya tidak dapat dibaca. Isi bagian secara manual.');
        }

        $d->load('bagian', 'company');
        $r = AsistenStudio::analisa($d, $request->user(), ['teks' => $teks, 'pdf' => $pdf, 'nama' => $nama]);

        return redirect()->route('studio.edit', $d->id)->with($r['ok'] ? 'ok' : 'galat',
            $r['ok'] ? $r['pesan'] : 'Berkas tersimpan, tetapi analisa AI gagal: '.$r['pesan']);
    }

    /* ═══════════ editor ═══════════ */

    public function edit(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        $d->load(['bagian', 'induk:id,kode,judul', 'turunan:id,induk_id,kode,judul,jenis,status',
                  'penyusun:id,name,position', 'pemeriksa:id,name,position', 'pengesah:id,name,position', 'register:id,kode']);

        $u = $request->user();
        $t = $d->template();
        $isi = $d->bagian->keyBy('kunci');
        $periksa = Kelengkapan::periksa($d);

        $saran = Saran::query()->where('dokumen_id', $d->id)->where('status', Saran::BARU)->latest('id')->get();

        $bagian = array_map(fn ($b) => [
            'kunci'    => $b['kunci'],
            'huruf'    => $b['huruf'],
            'judul'    => $b['judul'],
            'tipe'     => $b['tipe'],
            'wajib'    => $b['wajib'],
            'petunjuk' => $b['petunjuk'],
            'kolom'    => array_map(fn ($k) => [
                'kunci' => $k['kunci'], 'label' => $k['label'],
                'pilihan' => $k['pilihan'] ?? null, 'angka' => !empty($k['angka']),
            ], $b['kolom'] ?? []),
            'teks'     => (string) ($isi[$b['kunci']]->teks ?? ''),
            'baris'    => array_values((array) ($isi[$b['kunci']]->baris ?? [])),
            'asal'     => $isi[$b['kunci']]->asal ?? null,
            'lengkap'  => $periksa['lengkap'][$b['kunci']] ?? false,
            'saran'    => $saran->where('bagian_kunci', $b['kunci'])->values()->map(fn (Saran $s) => [
                'id'        => $s->id,
                'aksi'      => $s->aksi,
                'teks'      => $s->usulan_teks,
                'baris'     => $s->usulan_baris ?? [],
                'alasan'    => $s->alasan,
                'perluCek'  => $s->perlu_cek ?? [],
                'dibuat'    => $s->created_at?->translatedFormat('d M H:i'),
                'urlTerima' => route('studio.saran', ['saran' => $s->id, 'putusan' => 'terima']),
                'urlTolak'  => route('studio.saran', ['saran' => $s->id, 'putusan' => 'tolak']),
            ])->all(),
            'urlSimpan' => route('studio.bagian', ['dok' => $d->id, 'kunci' => $b['kunci']]),
        ], $t['bagian']);

        $bukanPenyusun = $u && $u->id !== $d->user_id;

        return Inertia::render('Studio/Editor', [
            'judul'    => $d->kode,
            'subjudul' => $d->judul,
            'd' => [
                'id'          => $d->id,
                'kode'        => $d->kode,
                'judul'       => $d->judul,
                'jenis'       => $d->jenis,
                'labelJenis'  => $t['label'],
                'status'      => $d->status,
                'labelStatus' => Dokumen::LABEL_STATUS[$d->status] ?? $d->status,
                'revisi'      => $d->labelRevisi(),
                'departemen'  => $d->departemen,
                'area'        => $d->area,
                'pengesahLabel' => $t['pengesah'],
                'penyusun'    => $d->penyusun?->name,
                'pemeriksa'   => $d->pemeriksa?->name,
                'pengesah'    => $d->pengesah?->name,
                'catatanRevisi' => $d->catatan_revisi,
                'berkasAsal'  => $d->nama_berkas_asal,
                'analisa'     => $d->analisa_ringkasan || $d->analisa_temuan ? [
                    'ringkasan' => $d->analisa_ringkasan,
                    'temuan'    => array_values((array) ($d->analisa_temuan ?? [])),
                ] : null,
                'induk'       => $d->induk ? ['kode' => $d->induk->kode, 'judul' => $d->induk->judul, 'url' => route('studio.edit', $d->induk->id)] : null,
                'turunan'     => $d->turunan->map(fn (Dokumen $x) => [
                    'kode' => $x->kode, 'judul' => $x->judul, 'status' => Dokumen::LABEL_STATUS[$x->status] ?? $x->status,
                    'url' => route('studio.edit', $x->id),
                ])->all(),
                'register'    => $d->register ? route('dokumen.show', $d->register->id) : null,
            ],
            'bagian'  => $bagian,
            'periksa' => $periksa,
            'kredit'  => KreditAi::ringkas($u),
            'aksiAi'  => array_map(fn ($k, $l) => ['kunci' => $k, 'label' => $l, 'biaya' => AsistenStudio::BIAYA[$k]],
                array_keys(AsistenStudio::AKSI), AsistenStudio::AKSI),
            'biayaKerangka' => AsistenStudio::BIAYA['kerangka'],
            'risiko'  => RisikoLapangan::untukLayar(),
            'boleh'   => [
                'sunting' => $d->dapatDisunting(),
                'ajukan'  => $d->status === Dokumen::DRAF && $periksa['bolehAjukan'],
                'paraf'   => $d->status === Dokumen::DIAJUKAN && $bukanPenyusun,
                'sahkan'  => $d->status === Dokumen::DIPERIKSA && $bukanPenyusun,
                'revisi'  => in_array($d->status, [Dokumen::DIAJUKAN, Dokumen::DIPERIKSA], true) && $bukanPenyusun,
                'revisiBaru' => $d->status === Dokumen::TERBIT,
                'turunan' => $d->jenis === 'sop' || $d->jenis === 'ibpr',
                'hapus'   => $d->status === Dokumen::DRAF,
            ],
            'tautan' => [
                'daftar'     => route('studio.index'),
                'ai'         => route('studio.ai', $d->id),
                'terimaSemua' => route('studio.saran.semua', $d->id),
                'ajukan'     => route('studio.ajukan', $d->id),
                'paraf'      => route('studio.paraf', $d->id),
                'sahkan'     => route('studio.sahkan', $d->id),
                'revisi'     => route('studio.revisi', $d->id),
                'revisiBaru' => route('studio.revisi-baru', $d->id),
                'turunan'    => route('studio.turunan', $d->id),
                'cetak'      => route('studio.cetak', $d->id),
                'hapus'      => route('studio.hapus', $d->id),
            ],
        ]);
    }

    public function simpanBagian(Request $request, int $dok, string $kunci)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->dapatDisunting(), 423, 'Dokumen ini sedang ditinjau atau sudah terbit dan tidak dapat diubah.');

        $tpl = Template::bagian($d->jenis, $kunci);
        abort_unless($tpl, 404);

        $request->validate([
            'teks'  => ['nullable', 'string', 'max:20000'],
            'baris' => ['nullable', 'array', 'max:120'],
        ]);

        $this->tulisBagian($d, $tpl, $request->input('teks'), $request->input('baris'), 'manual');

        return back(303)->with('ok', $tpl['judul'].' tersimpan.');
    }

    /* ═══════════ AI ═══════════ */

    public function ai(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->dapatDisunting(), 423, 'Saran AI hanya untuk draf.');

        $v = $request->validate([
            'aksi'    => ['required', Rule::in(array_merge(['kerangka'], array_keys(AsistenStudio::AKSI)))],
            'kunci'   => ['nullable', 'string', 'max:40'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $d->load('bagian', 'company', 'induk');
        $u = $request->user();

        $r = $v['aksi'] === 'kerangka'
            ? AsistenStudio::kerangka($d, $u)
            : AsistenStudio::saranBagian($d, $u, (string) ($v['kunci'] ?? ''), $v['aksi'], (string) ($v['catatan'] ?? ''));

        return back(303)->with($r['ok'] ? 'ok' : 'galat', $r['pesan']);
    }

    public function saran(Request $request, int $saran, string $putusan)
    {
        abort_unless(in_array($putusan, ['terima', 'tolak'], true), 404);

        $s = Saran::query()->findOrFail($saran);
        $d = $this->dokumen($s->dokumen_id);
        abort_unless($d->dapatDisunting(), 423, 'Dokumen ini tidak lagi berstatus draf.');
        abort_unless($s->status === Saran::BARU, 409, 'Usulan ini sudah diputuskan.');

        if ($putusan === 'terima') {
            $tpl = Template::bagian($d->jenis, $s->bagian_kunci);
            abort_unless($tpl, 404);
            $this->tulisBagian($d, $tpl, $s->usulan_teks, $s->usulan_baris, 'ai');
        }

        $s->update(['status' => $putusan === 'terima' ? Saran::DITERIMA : Saran::DITOLAK]);

        return back(303)->with('ok', $putusan === 'terima' ? 'Usulan diterima. Periksa dan sesuaikan isinya.' : 'Usulan ditolak.');
    }

    /** Terima usulan terbaru tiap bagian yang masih KOSONG. */
    public function terimaSemua(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->dapatDisunting(), 423);
        $d->load('bagian');

        $isi = $d->bagian->keyBy('kunci');
        $n = 0;

        foreach (Saran::query()->where('dokumen_id', $d->id)->where('status', Saran::BARU)->latest('id')->get()->unique('bagian_kunci') as $s) {
            $b = $isi[$s->bagian_kunci] ?? null;
            if ($b && !$b->kosong()) continue;
            $tpl = Template::bagian($d->jenis, $s->bagian_kunci);
            if (!$tpl) continue;

            $this->tulisBagian($d, $tpl, $s->usulan_teks, $s->usulan_baris, 'ai');
            $s->update(['status' => Saran::DITERIMA]);
            $n++;
        }

        return back(303)->with('ok', $n ? "{$n} bagian kosong diisi dari usulan AI. Baca dan sesuaikan sebelum diajukan."
                                         : 'Tidak ada bagian kosong yang punya usulan.');
    }

    /* ═══════════ persetujuan ═══════════ */

    public function ajukan(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->status === Dokumen::DRAF, 409, 'Hanya draf yang dapat diajukan.');

        $d->load('bagian');
        $p = Kelengkapan::periksa($d);
        $d->update(['skor_lengkap' => $p['skor']]);

        if (!$p['bolehAjukan']) {
            return back(303)->with('galat', 'Belum dapat diajukan: masih ada temuan kritis di periksa kelengkapan.');
        }

        $d->update([
            'status' => Dokumen::DIAJUKAN, 'diajukan_oleh' => $request->user()->id, 'diajukan_pada' => now(),
            'catatan_revisi' => null,
        ]);
        ActivityLog::write('Ajukan dokumen', $d->kode.' — '.$d->judul, 'studio');

        return back(303)->with('ok', 'Dokumen diajukan ke pemeriksa.');
    }

    public function paraf(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->status === Dokumen::DIAJUKAN, 409, 'Dokumen ini tidak sedang menunggu pemeriksa.');
        abort_if($request->user()->id === $d->user_id, 403, 'Penyusun tidak dapat memeriksa dokumennya sendiri.');

        $d->update(['status' => Dokumen::DIPERIKSA, 'diperiksa_oleh' => $request->user()->id, 'diperiksa_pada' => now()]);
        ActivityLog::write('Paraf pemeriksa dokumen', $d->kode, 'studio');

        return back(303)->with('ok', 'Diparaf. Dokumen menunggu pengesahan '.$d->template()['pengesah'].'.');
    }

    public function sahkan(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->status === Dokumen::DIPERIKSA, 409, 'Dokumen ini belum diperiksa.');
        abort_if($request->user()->id === $d->user_id, 403, 'Penyusun tidak dapat mengesahkan dokumennya sendiri.');

        DB::transaction(function () use ($d, $request) {
            $d->load('bagian');
            $t = $d->template();
            $u = $request->user();
            $kini = now();

            $tujuan = (string) ($d->bagian->firstWhere('kunci', 'tujuan')?->teks
                ?? $d->bagian->firstWhere('kunci', 'lingkup')?->teks
                ?? $d->bagian->firstWhere('kunci', 'pekerjaan')?->teks ?? '');

            $nilai = [
                'judul'           => $d->judul,
                'jenis'           => $t['jenisRegister'],
                'departemen'      => $d->departemen,
                'revisi'          => $d->revisi,
                'status'          => 'berlaku',
                'tanggal_terbit'  => $kini->toDateString(),
                'tanggal_berlaku' => $kini->toDateString(),
                'tanggal_tinjau'  => $kini->copy()->addYears(2)->toDateString(),
                'ringkasan'       => mb_substr(trim($tujuan), 0, 1000) ?: null,
                'acuan'           => 'Disusun di Studio Dokumen ('.$t['singkat'].')',
                'disetujui_oleh'  => $u->name,
            ];

            $reg = $d->document_id ? Document::query()->find($d->document_id) : null;
            if ($reg) {
                $reg->update($nilai);
            } else {
                $reg = Document::create($nilai + ['kode' => $d->kode, 'company_id' => $d->company_id, 'user_id' => $d->user_id]);
            }

            $reg->revisions()->create([
                'revisi'              => $d->revisi,
                'ringkasan_perubahan' => $d->revisi === 0 ? 'Penerbitan awal dari Studio Dokumen.' : 'Revisi dari Studio Dokumen.',
                'tanggal'             => $kini->toDateString(),
                'oleh'                => $u->name,
            ]);

            // Terbitan sebelumnya dengan nomor register yang sama ditarik.
            Dokumen::query()->where('document_id', $reg->id)->where('status', Dokumen::TERBIT)
                ->whereKeyNot($d->id)->update(['status' => Dokumen::DITARIK]);

            $d->update([
                'status' => Dokumen::TERBIT, 'disahkan_oleh' => $u->id, 'disahkan_pada' => $kini,
                'document_id' => $reg->id, 'tanggal_tinjau' => $kini->copy()->addYears(2)->toDateString(),
            ]);
        });

        ActivityLog::write('Sahkan dan terbitkan dokumen', $d->kode.' — '.$d->judul, 'studio');

        return back(303)->with('ok', 'Disahkan dan terbit di register ISO & Dokumen.');
    }

    public function revisi(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless(in_array($d->status, [Dokumen::DIAJUKAN, Dokumen::DIPERIKSA], true), 409, 'Dokumen ini tidak sedang ditinjau.');
        abort_if($request->user()->id === $d->user_id, 403, 'Penyusun menarik dokumennya lewat pemeriksa.');

        $v = $request->validate(['catatan' => ['required', 'string', 'max:3000']]);

        $d->update([
            'status' => Dokumen::DRAF, 'catatan_revisi' => $v['catatan'],
            'diperiksa_oleh' => null, 'diperiksa_pada' => null,
        ]);
        ActivityLog::write('Minta revisi dokumen', $d->kode, 'studio');

        return back(303)->with('ok', 'Dikembalikan ke penyusun dengan catatan revisi.');
    }

    /** Buka revisi berikutnya dari dokumen yang sudah terbit. */
    public function revisiBaru(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->status === Dokumen::TERBIT, 409, 'Revisi baru dibuka dari dokumen yang sudah terbit.');
        $d->load('bagian');

        $baru = DB::transaction(function () use ($d) {
            $baru = Dokumen::create([
                'company_id' => $d->company_id, 'user_id' => auth()->id(), 'jenis' => $d->jenis, 'kode' => $d->kode,
                'judul' => $d->judul, 'departemen' => $d->departemen, 'area' => $d->area, 'revisi' => $d->revisi + 1,
                'status' => Dokumen::DRAF, 'bekal' => $d->bekal, 'induk_id' => $d->induk_id, 'document_id' => $d->document_id,
            ]);
            foreach ($d->bagian as $b) {
                Bagian::create([
                    'company_id' => $d->company_id, 'dokumen_id' => $baru->id, 'kunci' => $b->kunci, 'urutan' => $b->urutan,
                    'teks' => $b->teks, 'baris' => $b->baris, 'asal' => $b->asal, 'diubah_oleh' => auth()->id(),
                ]);
            }

            return $baru;
        });

        ActivityLog::write('Buka revisi dokumen', $baru->kode.' '.$baru->labelRevisi(), 'studio');

        return redirect()->route('studio.edit', $baru->id)->with('ok', 'Draf '.$baru->labelRevisi().' dibuka dari terbitan sebelumnya.');
    }

    /** SOP → JSEA (langkah prosedur jadi baris), atau IBPR → JSEA (aktivitas jadi langkah). */
    public function turunan(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless(in_array($d->jenis, ['sop', 'ibpr'], true), 422, 'Turunan JSEA hanya dari SOP atau IBPR.');
        $d->load('bagian');

        if ($d->jenis === 'sop') {
            $langkah = collect((array) ($d->bagian->firstWhere('kunci', 'prosedur')?->baris ?? []))
                ->map(fn ($r) => ['langkah' => (string) ($r['aktivitas'] ?? ''), 'bahaya' => '', 'lingkungan' => '',
                                  'pengendalian' => '', 'pj' => (string) ($r['pic'] ?? '')]);
        } else {
            $langkah = collect((array) ($d->bagian->firstWhere('kunci', 'risiko')?->baris ?? []))
                ->map(fn ($r) => ['langkah' => (string) ($r['aktivitas'] ?? ''), 'bahaya' => (string) ($r['bahaya'] ?? ''),
                                  'lingkungan' => '', 'pengendalian' => (string) ($r['pengendalian'] ?? ''), 'pj' => (string) ($r['pic'] ?? '')]);
        }

        $baru = $this->buatDraf('jsea', 'JSEA '.$d->judul, $d->departemen, $d->area, $d->bekal ?? [], $d->id);
        $tpl = Template::bagian('jsea', 'langkah');
        $this->tulisBagian($baru, $tpl, null, $langkah->values()->all(), 'impor');

        ActivityLog::write('Buat JSEA turunan', $baru->kode.' dari '.$d->kode, 'studio');

        return redirect()->route('studio.edit', $baru->id)
            ->with('ok', 'Draf JSEA dibuat dari '.$d->kode.'. Pakai "Lengkapi" di Analisis per Langkah untuk mengisi bahaya dan pengendaliannya.');
    }

    public function hapus(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        abort_unless($d->status === Dokumen::DRAF, 409, 'Hanya draf yang dapat dihapus.');

        if ($d->berkas_asal) Storage::disk('local')->delete($d->berkas_asal);
        ActivityLog::write('Hapus draf dokumen', $d->kode.' — '.$d->judul, 'studio');
        $d->delete();

        return redirect()->route('studio.index')->with('ok', 'Draf dihapus.');
    }

    /* ═══════════ cetak ═══════════ */

    public function cetak(Request $request, int $dok)
    {
        $d = $this->dokumen($dok);
        $d->load(['bagian', 'company', 'penyusun:id,name,position', 'pemeriksa:id,name,position', 'pengesah:id,name,position']);
        $t = $d->template();
        $isi = $d->bagian->keyBy('kunci');

        $kop = KopDokumen::cetak('studio-'.$d->jenis, $d->company ?? $this->perusahaanKop($request));
        $kop = array_merge($kop, [
            'jenis'  => $t['kop'],
            'judul'  => mb_strtoupper($d->judul),
            'nomor'  => $d->kode,
            'revisi' => str_pad((string) $d->revisi, 2, '0', STR_PAD_LEFT),
            'terbit' => $d->disahkan_pada?->translatedFormat('d F Y') ?? $kop['terbit'],
            'setuju' => $d->disahkan_pada?->translatedFormat('d F Y') ?? $kop['setuju'],
        ]);

        $orang = fn ($p, $peran, $kapan) => ['peran' => $peran, 'nama' => $p?->name, 'jabatan' => $p?->position, 'tanggal' => $kapan?->translatedFormat('d M Y')];

        return Inertia::render('Print/Studio', [
            'dok'     => $kop,
            'draf'    => $d->status !== Dokumen::TERBIT,
            'judulDokumen' => $d->judul,
            'label'   => $t['label'],
            'bagian'  => array_map(function ($b) use ($isi, $d) {
                $baris = array_values((array) ($isi[$b['kunci']]->baris ?? []));
                if ($d->jenis === 'ibpr' && $b['kunci'] === 'risiko') {
                    $baris = array_map(fn ($r) => $r + [
                        'tingkat_awal' => $this->tingkat($r['k_awal'] ?? null, $r['p_awal'] ?? null),
                        'tingkat_sisa' => $this->tingkat($r['k_sisa'] ?? null, $r['p_sisa'] ?? null),
                    ], $baris);
                }

                return [
                    'kunci' => $b['kunci'], 'huruf' => $b['huruf'], 'judul' => $b['judul'], 'tipe' => $b['tipe'],
                    'kolom' => array_map(fn ($k) => ['kunci' => $k['kunci'], 'label' => $k['label']], $b['kolom'] ?? []),
                    'teks'  => (string) ($isi[$b['kunci']]->teks ?? ''),
                    'baris' => $baris,
                ];
            }, $t['bagian']),
            'pengesahan' => [
                $orang($d->penyusun, 'Disusun oleh', $d->diajukan_pada),
                $orang($d->pemeriksa, 'Diperiksa oleh', $d->diperiksa_pada),
                $orang($d->pengesah, 'Disahkan oleh ('.$t['pengesah'].')', $d->disahkan_pada),
            ],
            'kembali' => route('studio.edit', $d->id),
        ]);
    }

    /* ═══════════ bantu ═══════════ */

    private function dokumen(int $id): Dokumen
    {
        return Dokumen::query()->findOrFail($id);
    }

    private function buatDraf(string $jenis, string $judul, ?string $departemen, ?string $area, array $bekal, ?int $induk = null): Dokumen
    {
        $u = auth()->user();
        $companyId = $u?->isAdmin() ? (\App\Support\Perusahaan::terpilih($u) ?? $u->company_id) : $u?->company_id;
        $c = $companyId ? Company::withoutGlobalScopes()->find($companyId) : null;

        return DB::transaction(function () use ($jenis, $judul, $departemen, $area, $bekal, $induk, $u, $c) {
            $d = Dokumen::create([
                'company_id' => $c?->id, 'user_id' => $u?->id, 'jenis' => $jenis,
                'kode' => Penomoran::berikut($jenis, $c), 'judul' => $judul,
                'departemen' => $departemen, 'area' => $area, 'revisi' => 0, 'status' => Dokumen::DRAF,
                'bekal' => array_filter($bekal, fn ($v) => filled($v)) ?: null, 'induk_id' => $induk,
            ]);

            foreach (Template::jenis($jenis)['bagian'] as $i => $b) {
                Bagian::create(['company_id' => $c?->id, 'dokumen_id' => $d->id, 'kunci' => $b['kunci'], 'urutan' => $i]);
            }

            return $d;
        });
    }

    private function tulisBagian(Dokumen $d, array $tpl, mixed $teks, mixed $baris, string $asal): void
    {
        $nilai = $tpl['tipe'] === 'tabel'
            ? ['teks' => null, 'baris' => Template::rapikanBaris($tpl, $baris)]
            : ['teks' => mb_substr(trim((string) $teks), 0, 20000) ?: null, 'baris' => null];

        Bagian::query()->updateOrCreate(
            ['dokumen_id' => $d->id, 'kunci' => $tpl['kunci']],
            $nilai + ['company_id' => $d->company_id, 'asal' => $asal, 'diubah_oleh' => auth()->id()],
        );

        $d->touch();
    }

    private function tingkat(mixed $k, mixed $p): ?string
    {
        $k = (int) $k;
        $p = (int) $p;
        if ($k < 1 || $p < 1) return null;

        return RisikoLapangan::PITA[RisikoLapangan::pita($k, $p)]['nama'].' ('.RisikoLapangan::skor($k, $p).')';
    }
}
