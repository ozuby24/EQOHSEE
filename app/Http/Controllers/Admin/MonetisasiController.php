<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Anggota\{Langganan, Paket, Riwayat};
use App\Models\Company;
use App\Models\Pembelian\{Pesanan, Webhook};
use App\Support\Anggota\{Hak, Metrik, Siklus};
use App\Support\Gerbang\{Gerbang, Midtrans};
use App\Support\Iklan\Jaringan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Monetization Center dasar (FSD §14): pendapatan berulang, langganan, tagihan, webhook, iklan. */
class MonetisasiController extends Controller
{
    public function index()
    {
        $paket = Paket::query()->pluck('nama', 'id');

        return Inertia::render('Admin/Monetisasi', [
            'judul'    => 'Monetisasi',
            'subjudul' => 'Pendapatan berulang, langganan, tagihan, dan iklan EQOHSEE Cloud',
            'mode'     => [
                'cloud' => Hak::cloud(),
                /* Gateway yang dipilih, dan yang benar-benar dipakai checkout:
                   pilihan otomatis yang belum lengkap kuncinya jatuh ke manual. */
                'gerbang' => Gerbang::kode(),
                'gerbangAktif' => Gerbang::aktif()?->kode() ?? Gerbang::MANUAL,
                'gerbangLabel' => Gerbang::LABEL[Gerbang::aktif()?->kode() ?? Gerbang::MANUAL],
                'produksi' => Midtrans::produksi(),
                'adsense' => Jaringan::adsenseSiap(),
                'monetag' => Jaringan::monetagSiap(),
                'iklan' => (bool) config('anggota.iklan.pembuka_modul'),
                'paketTerbit' => Paket::query()->count() > 0,
            ],
            'ringkasan' => Metrik::ringkasan(),
            'sebaran'   => Metrik::sebaran(),
            'iklan'     => Metrik::iklan(),
            'langganan' => Langganan::query()->with(['company:id,name', 'paket:id,kode,nama'])
                ->whereIn('status', Langganan::HIDUP)->orderBy('berakhir')->limit(50)->get()
                ->map(fn (Langganan $l) => [
                    'perusahaan' => $l->company?->name, 'paket' => $l->paket?->nama, 'kode' => $l->paket?->kode,
                    'siklus' => $l->siklus, 'status' => $l->status, 'statusLabel' => $l->label(),
                    'berakhir' => $l->berakhir->toDateString(), 'otomatis' => (bool) $l->perpanjang_otomatis,
                ])->values(),
            'tagihan' => Pesanan::query()->with('company:id,name')->where('jenis_tagihan', '!=', Pesanan::BELI)
                ->latest('id')->limit(20)->get()->map(fn (Pesanan $p) => [
                    'nomor' => $p->no_pesanan, 'perusahaan' => $p->company?->name ?? $p->pembeli_perusahaan,
                    'jenis' => $p->jenis_tagihan, 'total' => (int) $p->total, 'status' => $p->keadaan(),
                    'statusLabel' => $p->keadaanLabel(), 'gerbang' => $p->gerbang,
                    'tanggal' => $p->created_at?->toDateString(),
                    'url' => route('pembelian.tagihan', $p->id),
                ])->values(),
            'webhook' => Webhook::query()->latest('id')->limit(15)->get()->map(fn (Webhook $w) => [
                'gerbang' => $w->gerbang, 'ref' => $w->ref_gerbang, 'status' => $w->status_proses,
                'hasil' => $w->hasil, 'sah' => (bool) $w->tanda_tangan_sah,
                'waktu' => $w->diterima_pada?->toDateTimeString(),
            ])->values(),
            'riwayat' => Riwayat::query()->with(['langganan.company:id,name', 'company:id,name'])->latest('id')->limit(15)->get()
                ->map(fn (Riwayat $r) => [
                    'perusahaan' => $r->langganan?->company?->name ?? $r->company?->name, 'peristiwa' => $r->peristiwa,
                    'paket' => $r->paket_baru_id ? ($paket[$r->paket_baru_id] ?? null) : null,
                    'oleh' => $r->oleh, 'waktu' => $r->created_at?->toDateTimeString(),
                ])->values(),
            'pilihan' => [
                'perusahaan' => Company::query()->where('demo', false)->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['nilai' => $c->id, 'label' => $c->name])->values(),
                'paket' => Paket::query()->orderBy('urutan')->where('kode', '!=', Paket::BRONZE)->get(['kode', 'nama'])
                    ->map(fn ($p) => ['nilai' => $p->kode, 'label' => $p->nama])->values(),
            ],
            'tautan' => ['berikan' => route('admin.monetisasi.berikan'), 'tagihan' => route('pembelian.daftar'),
                'produk' => route('pembelian.produk'), 'iklan' => route('admin.iklan'),
                'pengaturan' => route('admin.monetisasi.pengaturan'), 'kupon' => route('admin.kupon')],
        ]);
    }

    /** Berikan paket tanpa tagihan (kontrak VVIP, pelanggan lama, kompensasi) — dicatat dengan alasan. */
    public function berikan(Request $request)
    {
        $data = $request->validate([
            /* Lewat closure, bukan ->where('demo', false): nilai boolean pada
               aturan exists diserialkan menjadi teks kosong dan tidak pernah cocok. */
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where(fn ($q) => $q->where('demo', false))],
            'paket'      => ['required', Rule::in(['SILVER', 'GOLD', 'DIAMOND', 'VVIP'])],
            'siklus'     => ['required', Rule::in(['bulanan', 'tahunan', 'kontrak'])],
            'sampai'     => ['required', 'date', 'after:today'],
            'alasan'     => ['required', 'string', 'min:5', 'max:255'],
        ], [], ['company_id' => 'perusahaan', 'sampai' => 'berlaku sampai']);

        $paket = Paket::kode($data['paket']);
        if (! $paket) return back()->with('galat', 'Paket belum diterbitkan — jalankan php artisan anggota:paket.');

        $c = Company::query()->findOrFail($data['company_id']);
        Siklus::berikan($c, $paket, $data['siklus'], Carbon::parse($data['sampai'])->startOfDay(), $request->user(), $data['alasan']);

        return back()->with('sukses', "{$c->name} kini {$paket->nama} sampai ".Carbon::parse($data['sampai'])->translatedFormat('j F Y').'.');
    }
}
