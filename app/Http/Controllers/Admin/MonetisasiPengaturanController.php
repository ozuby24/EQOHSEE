<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, Pengaturan};
use App\Support\Anggota\Hak;
use App\Support\Gerbang\{Gerbang, Midtrans, Xendit};
use App\Support\Iklan\Jaringan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Monetisasi → Pengaturan (PASANG Update 29): gateway pembayaran beserta
 * kuncinya, Google AdSense, dan Monetag — diisi dari layar, bukan dari
 * .env di server. Yang paling berkepentingan menyalakan pembayaran justru
 * yang paling tidak punya akses SSH.
 *
 * Kunci rahasia disimpan terenkripsi APP_KEY (Pengaturan::simpanRahasia),
 * tidak pernah dikirim kembali ke peramban — hanya empat karakter
 * terakhirnya — dan tidak pernah masuk log aktivitas. Kolom kunci yang
 * dikosongkan berarti "biarkan yang sudah ada", bukan "hapus": menyamakan
 * keduanya membuat setiap penyuntingan lain tanpa sengaja mematikan
 * pembayaran.
 */
class MonetisasiPengaturanController extends Controller
{
    /** Kunci rahasia per gateway: nama isian → kunci app_settings (tanpa awalan bayar.). */
    private const RAHASIA = [
        'midtrans_server_key'   => 'midtrans.server_key',
        'xendit_secret_key'     => 'xendit.secret_key',
        'xendit_callback_token' => 'xendit.callback_token',
    ];

    /** Cadangan .env untuk tiap rahasia. */
    private const CADANGAN = [
        'midtrans_server_key'   => 'anggota.midtrans.server_key',
        'xendit_secret_key'     => 'anggota.xendit.secret_key',
        'xendit_callback_token' => 'anggota.xendit.callback_token',
    ];

    public function index(Request $request)
    {
        $p = Jaringan::pengaturan();

        return Inertia::render('Admin/MonetisasiPengaturan', [
            'judul'    => 'Pengaturan Monetisasi',
            'subjudul' => 'Gateway pembayaran, Google AdSense, dan Monetag — tanpa menyunting .env',

            'mode' => [
                'cloud' => Hak::cloud(),
                'host'  => $request->getHost(),
            ],

            'bayar' => [
                'gerbang'  => Gerbang::kode(),
                'pilihan'  => collect(Gerbang::LABEL)->map(fn ($label, $kode) => ['nilai' => $kode, 'label' => $label])->values(),
                'siap'     => [
                    Gerbang::MIDTRANS => (new Midtrans())->siap(),
                    Gerbang::XENDIT   => (new Xendit())->siap(),
                ],
                'aktif'    => Gerbang::aktif()?->kode() ?? Gerbang::MANUAL,
                'produksi' => Midtrans::produksi(),
                'kunci'    => collect(self::RAHASIA)->map(fn ($kunci, $isian) => $this->keadaanKunci($isian))->all(),
                'webhook'  => [
                    Gerbang::MIDTRANS => route('bayar.webhook', Gerbang::MIDTRANS),
                    Gerbang::XENDIT   => route('bayar.webhook', Gerbang::XENDIT),
                ],
            ],

            'adsense' => [
                'aktif'   => $p['adsense']['aktif'],
                'client'  => $p['adsense']['client'],
                'slot'    => $p['adsense']['slot'],
                'domain'  => implode(', ', $p['adsense']['domain']),
                'publik'  => $p['adsense']['publik'],
                'npa'     => $p['adsense']['npa'],
                'adsTxt'  => $p['adsense']['adsTxt'],
                'siap'    => Jaringan::adsenseSiap($request),
                'hostCocok' => Jaringan::hostDiizinkan($request),
                'clientSah' => Jaringan::clientSah($p['adsense']['client']),
                'adsTxtUrl' => url('/ads.txt'),
                'isiAdsTxt' => Jaringan::adsTxt(),
            ],

            'monetag' => [
                'aktif'   => $p['monetag']['aktif'],
                'tautan'  => $p['monetag']['tautan'],
                'tempat'  => $p['monetag']['tempat'],
                'judul'   => $p['monetag']['judul'],
                'uraian'  => $p['monetag']['uraian'],
                'siap'    => Jaringan::monetagSiap(),
                'pilihanTempat' => collect(Jaringan::TEMPAT_MONETAG)->map(fn ($label, $kode) => ['nilai' => $kode, 'label' => $label])->values(),
                'klik'    => Jaringan::rekapKlik(),
            ],

            'tautan' => [
                'bayar'      => route('admin.monetisasi.pengaturan.bayar'),
                'iklan'      => route('admin.monetisasi.pengaturan.iklan'),
                'monetisasi' => route('admin.monetisasi'),
                'sponsor'    => route('admin.iklan'),
            ],
        ]);
    }

    /** Simpan pilihan gateway dan kuncinya. */
    public function bayar(Request $request)
    {
        $data = $request->validate([
            'gerbang'               => ['required', Rule::in(Gerbang::PILIHAN)],
            'produksi'              => ['boolean'],
            'midtrans_server_key'   => ['nullable', 'string', 'min:10', 'max:200', 'regex:/^\S+$/'],
            'xendit_secret_key'     => ['nullable', 'string', 'min:10', 'max:200', 'regex:/^\S+$/'],
            'xendit_callback_token' => ['nullable', 'string', 'min:10', 'max:200', 'regex:/^\S+$/'],
            'hapus'                 => ['array'],
            'hapus.*'               => [Rule::in(array_keys(self::RAHASIA))],
        ], [
            '*.regex' => 'Kunci tidak boleh mengandung spasi — periksa salinannya.',
        ]);

        foreach (self::RAHASIA as $isian => $kunci) {
            if (in_array($isian, $data['hapus'] ?? [], true)) {
                Pengaturan::simpanRahasia('bayar.'.$kunci, null);
            } elseif (filled($data[$isian] ?? null)) {
                Pengaturan::simpanRahasia('bayar.'.$kunci, trim($data[$isian]));
            }
        }

        Pengaturan::simpan([
            'bayar.gerbang'           => $data['gerbang'],
            'bayar.midtrans.produksi' => $request->boolean('produksi') ? '1' : '0',
        ]);

        /* Gateway otomatis yang dipilih tetapi belum lengkap kuncinya
           TIDAK dipakai: checkout jatuh ke manual, bukan ke galat di depan
           pelanggan. Admin perlu tahu itu sekarang, bukan dari keluhan. */
        $g = Gerbang::untuk($data['gerbang']);
        $pesan = 'Pengaturan pembayaran disimpan.';
        if ($g && ! $g->siap()) {
            $pesan .= ' '.Gerbang::LABEL[$data['gerbang']].' belum lengkap kuncinya — checkout memakai pembayaran manual sampai kuncinya diisi.';
        }

        ActivityLog::write('Ubah pengaturan pembayaran', Gerbang::LABEL[$data['gerbang']], 'sistem');

        return back()->with('ok', $pesan);
    }

    /** Simpan pengaturan Google AdSense dan Monetag. */
    public function iklan(Request $request)
    {
        $data = $request->validate([
            'adsense_aktif'   => ['boolean'],
            'adsense_client'  => ['nullable', 'string', 'regex:/^ca-pub-\d{10,20}$/'],
            'adsense_slot'    => ['nullable', 'string', 'regex:/^\d{6,20}$/'],
            'adsense_domain'  => ['nullable', 'string', 'max:500'],
            'adsense_publik'  => ['boolean'],
            'adsense_npa'     => ['boolean'],
            'adsense_ads_txt' => ['nullable', 'string', 'max:5000'],
            'monetag_aktif'   => ['boolean'],
            'monetag_tautan'  => ['nullable', 'string', 'max:1000', function ($atribut, $nilai, $gagal) {
                if (filled($nilai) && ! Jaringan::tautanSah($nilai)) $gagal('Direct Link harus alamat https:// yang lengkap.');
            }],
            'monetag_tempat'   => ['array'],
            'monetag_tempat.*' => [Rule::in(array_keys(Jaringan::TEMPAT_MONETAG))],
            'monetag_judul'    => ['nullable', 'string', 'max:80'],
            'monetag_uraian'   => ['nullable', 'string', 'max:200'],
        ], [
            'adsense_client.regex' => 'Kode penerbit berbentuk ca-pub- diikuti 16 angka, seperti pada kode AdSense Anda.',
            'adsense_slot.regex'   => 'Nomor unit iklan hanya berisi angka (data-ad-slot pada kode unit iklan).',
        ]);

        /* ads.txt: hanya baris berbentuk "domain, id, DIRECT|RESELLER[, tag]"
           atau komentar. Baris lain akan membuat pemeriksa ads.txt menolak
           SELURUH berkasnya, termasuk baris Google. */
        $baris = [];
        foreach (preg_split('/\R/', (string) ($data['adsense_ads_txt'] ?? '')) ?: [] as $b) {
            $b = trim($b);
            if ($b === '') continue;
            if (! str_starts_with($b, '#') && ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,},\s*[\w.-]+,\s*(DIRECT|RESELLER)\b(,\s*[\w.-]+)?\s*(#.*)?$/i', $b)) {
                return back()->withErrors(['adsense_ads_txt' => "Baris ads.txt tidak sah: \"$b\". Bentuknya: domain, id penerbit, DIRECT atau RESELLER, id otoritas."])->withInput();
            }
            $baris[] = $b;
        }

        Pengaturan::simpan([
            'iklan.adsense.aktif'   => $request->boolean('adsense_aktif') ? '1' : '0',
            'iklan.adsense.client'  => trim((string) ($data['adsense_client'] ?? '')),
            'iklan.adsense.slot'    => trim((string) ($data['adsense_slot'] ?? '')),
            'iklan.adsense.domain'  => implode(', ', Jaringan::daftarDomain((string) ($data['adsense_domain'] ?? ''))),
            'iklan.adsense.publik'  => $request->boolean('adsense_publik') ? '1' : '0',
            'iklan.adsense.npa'     => $request->boolean('adsense_npa') ? '1' : '0',
            'iklan.adsense.ads_txt' => implode("\n", $baris),
            'iklan.monetag.aktif'   => $request->boolean('monetag_aktif') ? '1' : '0',
            'iklan.monetag.tautan'  => trim((string) ($data['monetag_tautan'] ?? '')),
            'iklan.monetag.tempat'  => implode(',', $data['monetag_tempat'] ?? []),
            'iklan.monetag.judul'   => trim((string) ($data['monetag_judul'] ?? '')),
            'iklan.monetag.uraian'  => trim((string) ($data['monetag_uraian'] ?? '')),
        ]);

        Jaringan::lupakan();

        ActivityLog::write('Ubah pengaturan iklan',
            'AdSense '.($request->boolean('adsense_aktif') ? 'menyala' : 'mati').' · Monetag '.($request->boolean('monetag_aktif') ? 'menyala' : 'mati'),
            'sistem');

        $pesan = 'Pengaturan iklan disimpan.';
        if ($request->boolean('adsense_aktif') && ! Jaringan::hostDiizinkan($request)) {
            $pesan .= ' Catatan: domain '.$request->getHost().' tidak ada di daftar domain AdSense, jadi skrip iklan tidak dimuat di sini.';
        }

        return back()->with('ok', $pesan);
    }

    /** @return array{terpasang:bool, ekor:?string, dariEnv:bool} */
    private function keadaanKunci(string $isian): array
    {
        $dariAdmin = Pengaturan::rahasia('bayar.'.self::RAHASIA[$isian]);
        $dariEnv = (string) config(self::CADANGAN[$isian], '');
        $nilai = $dariAdmin ?: $dariEnv;

        return [
            'terpasang' => $nilai !== '',
            'ekor'      => $nilai !== '' ? substr($nilai, -4) : null,
            'dariEnv'   => ! $dariAdmin && $dariEnv !== '',
        ];
    }
}
