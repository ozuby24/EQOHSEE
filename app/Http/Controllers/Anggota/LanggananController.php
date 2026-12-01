<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Anggota\{Langganan, Paket, Riwayat};
use App\Models\Pembelian\Pesanan;
use App\Support\Anggota\{DaftarHarga, Hak, Katalog, Prorata, Siklus, Tagihan, Workspace};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Halaman Langganan workspace (FSD §13): paket, periode, modul pilihan, add-on, tagihan, riwayat. */
class LanggananController extends Controller
{
    use AlihBayar;

    private const PERISTIWA = [
        'uji_coba' => 'Uji coba dimulai', 'beli' => 'Langganan dibeli', 'perpanjang' => 'Diperpanjang',
        'upgrade' => 'Upgrade', 'downgrade_dijadwalkan' => 'Perubahan paket dijadwalkan', 'downgrade' => 'Paket diubah',
        'tenggang' => 'Masuk masa tenggang', 'terbatas' => 'Masuk masa terbatas', 'berhenti' => 'Berhenti — kembali Bronze',
        'pulih' => 'Dipulihkan', 'ubah_admin' => 'Diubah admin', 'modul' => 'Modul audit diganti', 'tambahan' => 'Add-on dibeli',
        'otomatis' => 'Perpanjangan otomatis diubah',
    ];

    private const JENIS = [
        Pesanan::LANGGANAN_BARU => 'Langganan baru', Pesanan::PERPANJANGAN => 'Perpanjangan',
        Pesanan::UPGRADE => 'Upgrade', Pesanan::TAMBAHAN => 'Add-on',
    ];

    public function index(Request $request)
    {
        /* Server dedicated memakai lisensi, bukan langganan Cloud — arahkan
           ke halaman Pembelian (lisensi & tagihan) alih-alih 404. */
        if (! Hak::cloud()) {
            return redirect()->route('pembelian.katalog')
                ->with('galat', 'Server ini memakai lisensi dedicated — tidak ada langganan Cloud yang perlu dikelola.');
        }

        $u = $request->user();
        $c = $u->company;
        $workspace = $c && ! $c->demo;
        $l = $workspace ? Langganan::hidupUntuk($c->id) : null;
        $paket = Paket::query()->pluck('nama', 'id');

        return Inertia::render('Langganan/Index', [
            'judul'     => 'Langganan',
            'subjudul'  => $workspace ? $c->name : 'Paket Bronze — perusahaan demo',
            'ringkas'   => Hak::ringkas($u),
            'workspace' => $workspace,
            'pemilik'   => Workspace::pemilik($u),
            'perusahaan' => $c ? ['nama' => $c->name, 'izin' => $c->izin_type, 'demo' => (bool) $c->demo] : null,
            'langganan' => $l ? [
                'paket' => $l->paket->kode, 'nama' => $l->paket->nama, 'lencana' => $l->paket->lencana,
                'siklus' => $l->siklus, 'status' => $l->status, 'statusLabel' => $l->label(),
                'mulai' => $l->mulai->toDateString(), 'berakhir' => $l->berakhir->toDateString(),
                'sisaHari' => $l->sisaHari(),
                'tenggangSampai' => $l->tenggang_sampai?->toDateString(),
                'terbatasSampai' => $l->terbatas_sampai?->toDateString(),
                'otomatis' => (bool) $l->perpanjang_otomatis,
                'berikutnya' => $l->paket_berikutnya_id ? [
                    'nama' => $paket[$l->paket_berikutnya_id] ?? '', 'siklus' => $l->siklus_berikutnya ?: $l->siklus,
                ] : null,
            ] : null,
            'modul' => $l ? $l->modul()->where('sumber', 'pilihan')->whereNull('berakhir')->get()->map(fn ($m) => [
                'kunci' => $m->modul, 'nama' => Katalog::AUDIT[$m->modul] ?? $m->modul,
                'dikunciSampai' => $m->dikunci_sampai?->toDateString(),
                'bolehGanti' => ! $m->dikunci_sampai || ! $m->dikunci_sampai->isFuture(),
            ])->values() : [],
            'modulAudit' => DaftarHarga::modulAudit(),
            'tambahanAktif' => $l ? $l->tambahan()->get()->filter->berlaku()->map(fn ($t) => [
                'kode' => $t->kode, 'nama' => Katalog::PAKET_TAMBAHAN[$t->kode]['nama'] ?? Katalog::TAMBAHAN_LAIN[$t->kode]['nama'] ?? $t->kode,
                'mulai' => $t->mulai->toDateString(),
            ])->values() : [],
            'tambahanDijual' => $this->tambahanDijual($l),
            'paket' => DaftarHarga::paket(),
            'tagihan' => $workspace ? Pesanan::query()->where('company_id', $c->id)
                ->where('jenis_tagihan', '!=', Pesanan::BELI)->latest('id')->limit(20)->get()
                ->map(fn (Pesanan $p) => [
                    'nomor' => $p->no_pesanan, 'jenis' => self::JENIS[$p->jenis_tagihan] ?? $p->jenis_tagihan,
                    'total' => (int) $p->total, 'status' => $p->keadaan(), 'statusLabel' => $p->keadaanLabel(),
                    'tanggal' => $p->created_at?->toDateString(),
                    'periode' => $p->periode_mulai ? $p->periode_mulai->toDateString().' – '.$p->periode_akhir?->toDateString() : null,
                    'bayar' => $p->bolehDibayar() ? route('pembelian.bayar', $p->token) : null,
                    'faktur' => route('bayar.faktur', $p->token),
                ])->values() : [],
            'riwayat' => $workspace ? Riwayat::query()->where('company_id', $c->id)->latest('id')->limit(15)->get()
                ->map(fn (Riwayat $r) => [
                    'peristiwa' => self::PERISTIWA[$r->peristiwa] ?? $r->peristiwa,
                    'tanggal' => $r->created_at?->toDateTimeString(),
                    'paket' => $r->paket_baru_id ? ($paket[$r->paket_baru_id] ?? null) : null,
                    'oleh' => $r->oleh,
                ])->values() : [],
            'ujiCoba' => ['pernah' => Workspace::pernahUjiCoba($u), 'hari' => (int) config('anggota.uji_coba_hari', 14)],
            'tautan' => [
                'harga' => route('harga'), 'workspace' => route('workspace.baru'),
                'tambahan' => route('langganan.tambahan'), 'modul' => route('langganan.modul'),
                'otomatis' => route('langganan.otomatis'), 'perpanjang' => route('langganan.perpanjang'),
                'batalTurun' => route('langganan.batal-turun'),
                'tim' => route('workspace.tim'),
                'tagihan' => route('langganan.tagihan'),
            ],
        ]);
    }

    /**
     * Tagihan milik akun ini (PASANG Update 34) — Dashboard → Akun & langganan.
     *
     * Yang tampil: seluruh tagihan WORKSPACE-nya (langganan, perpanjangan,
     * add-on, pembelian website) dan tagihan yang ia pesan sendiri. Tidak
     * pernah menurut perusahaan demo: perusahaan demo dipakai bersama semua
     * pendaftar yang belum ber-workspace, jadi "tagihan perusahaan demo"
     * berarti tagihan semua orang — persis kebocoran yang ditutup di sini.
     */
    public function tagihan(Request $request)
    {
        // Server dedicated: daftar tagihan ada di pilar Pembelian.
        if (! Hak::cloud()) return redirect()->route('pembelian.daftar');

        $u = $request->user();
        $c = $u->company;
        $workspace = $c && ! $c->demo;

        $baris = Pesanan::query()->with('items:id,pesanan_id,nama')
            ->where(function ($q) use ($u, $c, $workspace) {
                $q->where('dibuat_oleh', $u->id);
                if ($workspace) $q->orWhere('company_id', $c->id);
            })
            ->latest('id')->limit(100)->get();

        $belum = $baris->filter(fn (Pesanan $p) => $p->bolehDibayar());
        $lunas = $baris->where('status', Pesanan::LUNAS);

        return Inertia::render('Langganan/Tagihan', [
            'judul'    => 'Tagihan',
            'subjudul' => $workspace ? $c->name : 'Akun Anda',
            'workspace' => $workspace,
            'ringkas' => [
                'belum' => ['jumlah' => $belum->count(), 'nilai' => (int) $belum->sum('total')],
                'lunas' => ['jumlah' => $lunas->count(), 'nilai' => (int) $lunas->sum('total')],
            ],
            'tagihan' => $baris->map(fn (Pesanan $p) => [
                'nomor'   => $p->no_pesanan ?? '#'.$p->id,
                'jenis'   => self::JENIS[$p->jenis_tagihan] ?? 'Pembelian',
                'butir'   => $p->items->pluck('nama')->take(3)->implode(', '),
                'total'   => (int) $p->total,
                'status'  => $p->keadaan(),
                'statusLabel' => $p->keadaanLabel(),
                'tanggal' => $p->created_at?->toDateString(),
                'periode' => $p->periode_mulai ? $p->periode_mulai->toDateString().' – '.$p->periode_akhir?->toDateString() : null,
                'tenggat' => $p->bolehDibayar() ? $p->kedaluwarsa_pada?->toDateString() : null,
                'bayar'   => $p->bolehDibayar() ? route('pembelian.bayar', $p->token) : null,
                'faktur'  => route('bayar.faktur', $p->token),
            ])->values(),
            'tautan' => ['langganan' => route('langganan'), 'harga' => route('harga')],
        ]);
    }

    public function tambahan(Request $request)
    {
        $data = $request->validate(['kode' => ['required', Rule::in(['PAKET_SAFETY', 'PAKET_ESG'])]]);
        [$u, $l] = $this->milikPemilik($request);
        if (! $l instanceof Langganan) return $l;

        if (! in_array($l->status, [Langganan::AKTIF, Langganan::TENGGANG], true)) {
            return back()->with('galat', 'Add-on dapat dibeli setelah langganan berbayar aktif.');
        }
        if (! in_array($l->paket->kode, Katalog::BOLEH_TAMBAHAN_PAKET, true)) {
            return back()->with('galat', 'Paket Safety dan Paket ESG tersedia untuk Gold dan Diamond.');
        }
        if ($l->tambahan()->where('kode', $data['kode'])->get()->contains->berlaku()) {
            return back()->with('galat', 'Add-on ini sudah aktif.');
        }

        try {
            return $this->keBayar(Tagihan::tambahan($l, $u, $data['kode']), 'Add-on '.Katalog::PAKET_TAMBAHAN[$data['kode']]['nama'].'.');
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('galat', 'Add-on belum dapat dibeli saat ini — hubungi admin EQOHSEE.');
        }
    }

    public function modul(Request $request)
    {
        $data = $request->validate([
            'dari' => ['required', Rule::in(array_keys(Katalog::AUDIT))],
            'ke'   => ['required', Rule::in(array_keys(Katalog::AUDIT)), 'different:dari'],
        ]);
        [$u, $l] = $this->milikPemilik($request);
        if (! $l instanceof Langganan) return $l;

        $galat = Siklus::gantiModul($l, $data['dari'], $data['ke'], $u);
        // Modul baru dapat menuntut peran lain (KO → pengawas) — Update 31.
        if (! $galat && $l->company) \App\Support\Anggota\PeranWorkspace::selaraskan($l->company);

        return $galat ? back()->with('galat', $galat)
            : back()->with('sukses', 'Modul audit diganti ke '.Katalog::AUDIT[$data['ke']].'.');
    }

    public function otomatis(Request $request)
    {
        $data = $request->validate(['aktif' => ['required', 'boolean']]);
        [$u, $l] = $this->milikPemilik($request);
        if (! $l instanceof Langganan) return $l;

        $l->update(['perpanjang_otomatis' => (bool) $data['aktif']]);
        Riwayat::catat($l, 'otomatis', ['user_id' => $u->id, 'oleh' => 'user', 'data' => ['aktif' => (bool) $data['aktif']]]);

        return back()->with('sukses', $data['aktif']
            ? 'Tagihan perpanjangan akan terbit otomatis '.config('anggota.tagih_sebelum_hari', 14).' hari sebelum periode berakhir.'
            : 'Perpanjangan otomatis dimatikan. Langganan berhenti di akhir periode bila tidak diperpanjang.');
    }

    public function perpanjang(Request $request)
    {
        [$u, $l] = $this->milikPemilik($request);
        if (! $l instanceof Langganan) return $l;

        if (! in_array($l->status, [Langganan::AKTIF, Langganan::TENGGANG, Langganan::TERBATAS], true) || $l->siklus === 'kontrak') {
            return back()->with('galat', 'Langganan ini tidak diperpanjang lewat tagihan — pilih paket di halaman harga.');
        }

        $p = Tagihan::perpanjangan($l);
        if (! $p) return back()->with('galat', 'Tagihan perpanjangan belum dapat diterbitkan — hubungi admin EQOHSEE.');
        if ($p->status === Pesanan::LUNAS) return back()->with('sukses', 'Periode berikutnya sudah dibayar.');

        return $this->keBayar($p, 'Perpanjangan '.$l->paket->nama.'.');
    }

    public function batalTurun(Request $request)
    {
        [$u, $l] = $this->milikPemilik($request);
        if (! $l instanceof Langganan) return $l;

        $l->update(['paket_berikutnya_id' => null, 'siklus_berikutnya' => null]);
        Riwayat::catat($l, 'downgrade_dijadwalkan', ['user_id' => $u->id, 'oleh' => 'user', 'data' => ['dibatalkan' => true]]);

        // Tagihan perpanjangan yang sudah terbit dengan paket lama diterbitkan ulang.
        Pesanan::query()->where('langganan_id', $l->id)->where('jenis_tagihan', Pesanan::PERPANJANGAN)
            ->where('status', Pesanan::MENUNGGU_BAYAR)->eachById(fn ($p) => $p->forceFill(['status' => Pesanan::BATAL])->save());

        return back()->with('sukses', 'Perubahan paket dibatalkan. Paket sekarang diperpanjang seperti biasa.');
    }

    /** @return array{0:mixed,1:mixed} [user, Langganan|tanggapan penolakan] */
    private function milikPemilik(Request $request): array
    {
        abort_unless(Hak::cloud(), 404);

        $u = $request->user();
        if (! Workspace::pemilik($u) || ! $u->company || $u->company->demo) {
            return [$u, back()->with('galat', 'Hanya pemilik workspace yang dapat mengubah langganan.')];
        }

        $l = Langganan::hidupUntuk($u->company_id);
        if (! $l) return [$u, back()->with('galat', 'Workspace ini belum berlangganan — pilih paket di halaman harga.')];

        return [$u, $l];
    }

    /** @return list<array<string,mixed>> */
    private function tambahanDijual(?Langganan $l): array
    {
        $aktif = $l ? $l->tambahan()->get()->filter->berlaku()->pluck('kode')->all() : [];
        $boleh = $l && in_array($l->status, [Langganan::AKTIF, Langganan::TENGGANG], true)
            && in_array($l->paket->kode, Katalog::BOLEH_TAMBAHAN_PAKET, true);
        $hari = $l ? Prorata::hari($l->mulai, $l->berakhir) : null;

        return collect(DaftarHarga::tambahan())->map(function ($t) use ($aktif, $boleh, $l, $hari) {
            $penuh = $t['harga'] * ($l ? (Tagihan::KALI_TAMBAHAN[$l->siklus] ?? 1) : 1);

            return $t + [
                'aktif' => in_array($t['kode'], $aktif, true),
                'boleh' => $boleh && $t['tersedia'] && ! in_array($t['kode'], $aktif, true),
                'perkiraan' => $boleh && $hari ? (int) ceil($penuh * $hari['sisa'] / max(1, $hari['total'])) : null,
            ];
        })->values()->all();
    }
}
