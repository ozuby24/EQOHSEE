<?php

namespace App\Support\Demo;

use App\Models\Company;
use App\Models\Demo\{Akun, Tautan};
use App\Models\User;
use App\Support\Anggota\{Hak, Katalog, Workspace};
use App\Support\DataContoh;
use App\Support\Waktu;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Support\Str;

/**
 * Akun demo lewat tautan pendaftaran sekali pakai (PASANG Update 52).
 *
 * Satu tempat untuk seluruh daur hidupnya:
 *
 *  - daftar():      tautan → perusahaan sandbox + akun + baris prospek.
 *                   Token dikunci (lockForUpdate) sehingga dua kiriman
 *                   serentak dengan tautan yang sama tidak membuat dua akun.
 *  - isiContoh():   muat data contoh ke sandbox supaya modulnya berisi.
 *  - fitur():       di mode Cloud, akun demo yang masih berlaku membuka
 *                   SEMUA modul (setara VVIP) — dibaca Hak.
 *  - habis():       sesudah berakhir, akun ditolak di pintu masuk dan
 *                   dikeluarkan pada permintaan berikutnya (PastikanAktif).
 *  - nonaktifkan(), bersihkan(): dijalankan `demo:rapikan`.
 *
 * Akun demo TIDAK PERNAH administrator platform dan tidak pernah berada di
 * perusahaan pelanggan: ia pemilik sandbox-nya sendiri, jadi data
 * pelanggan lain tidak terjangkau (MilikPerusahaan, Terlihat).
 */
final class AkunDemo
{
    /**
     * Peran tertinggi non-admin di tiap modul — "akses semua modul" berarti
     * juga dapat mengisi, menyetujui, dan melihat semua halaman modul itu,
     * bukan hanya membukanya. Aman karena seluruh datanya sandbox.
     */
    public const PERAN = [
        'lms_role'       => 'ktt',
        'audit_role'     => User::ROLE_AUDITOR,
        'ko_role'        => 'pengawas',
        'ohse_role'      => 'ohse',
        'energi_role'    => 'manajer_energi',
        'meranti_role'   => 'data_master',
        'propertia_role' => 'pengelola',
        'crocolie_role'  => 'pemilik',
        'statistik_role' => 'hse',
        'mohis_role'     => 'dokter',
    ];

    /** Bidang usaha pada formulir pendaftaran. */
    public const BIDANG_USAHA = [
        'Pertambangan (pemegang IUP/IUPK)',
        'Jasa pertambangan (IUJP)',
        'Minyak dan gas',
        'Konstruksi',
        'Manufaktur',
        'Energi dan kelistrikan',
        'Perkebunan dan kehutanan',
        'Konsultan HSE',
        'Lainnya',
    ];

    /* ───────────────────────── status akun ───────────────────────── */

    /** Akun demo yang masih berlaku. */
    public static function aktif(?User $u): bool
    {
        $b = $u?->demo_berakhir_at;

        return $b !== null && $b->isFuture();
    }

    /** Akun demo yang masa berlakunya sudah lewat. */
    public static function habis(?User $u): bool
    {
        $b = $u?->demo_berakhir_at;

        return $b !== null && ! $b->isFuture();
    }

    public static function pesanHabis(?User $u): string
    {
        $kapan = $u?->demo_berakhir_at ? ' pada '.self::tanggal($u->demo_berakhir_at) : '';

        return 'Masa akun demo Anda sudah berakhir'.$kapan.'. Hubungi tim EQOHSEE untuk melanjutkan dengan paket berlangganan.';
    }

    /** "15 Desember 2026 pukul 10.30 WITA" */
    public static function tanggal(CarbonInterface $t): string
    {
        $w = $t->copy()->setTimezone(Waktu::zona())->locale('id');
        $zona = match (Waktu::zona()) {
            'Asia/Jakarta', 'Asia/Pontianak' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => $w->format('T'),
        };

        return $w->translatedFormat('j F Y').' pukul '.$w->format('H.i').' '.$zona;
    }

    /**
     * Matriks hak akun demo di mode Cloud: seluruh modul paket VVIP, dengan
     * tiga batas yang tetap dijaga karena berbiaya atau dapat disalahgunakan
     * — kredit asisten AI, kursi pengguna (tanpa undangan tim), dan
     * penyimpanan.
     *
     * @return array<string,string>
     */
    public static function fitur(): array
    {
        $f = Katalog::paket()['VVIP']['fitur'];
        foreach (Katalog::MODUL_MENU as $kunci) $f[$kunci] = '1';
        foreach (Katalog::PAKET_TAMBAHAN as $p) {
            foreach ($p['kunci'] as $k) $f[$k] = '1';
        }

        return array_merge($f, [
            'iklan.tampil'         => '0',
            'iklan.pembuka_modul'  => '0',
            'kuota.pengguna'       => '1',
            'kuota.iup'            => '1',
            'kuota.iujp'           => '3',
            'kuota.penyimpanan_mb' => '500',
            'ai.kredit_bulanan'    => (string) max(0, (int) config('demo.ai_kredit', 20)),
        ]);
    }

    /* ───────────────────────── pendaftaran ───────────────────────── */

    /**
     * Pakai tautan: buat sandbox, akun, dan baris prospek dalam satu
     * transaksi. null bila tautannya sudah tidak berlaku saat dikunci
     * (dipakai kiriman lain sepersekian detik lebih dulu, dicabut, atau
     * kedaluwarsa).
     *
     * @param  array{nama_perusahaan:string, bidang_usaha:string, nama_pic:string, jabatan:string,
     *               email:string, kontak:string, modul_diminati?:?array, kebutuhan?:?string, password:string}  $d
     */
    public static function daftar(Tautan $tautan, array $d): ?Akun
    {
        return DB::transaction(function () use ($tautan, $d) {
            $t = Tautan::query()->whereKey($tautan->id)->lockForUpdate()->first();
            if (! $t || ! $t->berlaku()) return null;

            $berakhir = now()->addDays(max(1, (int) $t->lama_hari));

            $c = new Company([
                'name'             => trim($d['nama_perusahaan']),
                'code'             => Workspace::kode($d['nama_perusahaan']),
                'kategori'         => 'induk',
                'izin_type'        => 'IUP Operasi Produksi',
                'commodity'        => 'Batubara',
                'location'         => 'Lokasi contoh (akun demo)',
                'risk_class'       => 'Sedang',
                'workers_employee' => 120,
                'workers_sub'      => 240,
                'ktt'              => trim($d['nama_pic']),
                'pic_name'         => trim($d['nama_pic']),
                'demo'             => false,
            ]);
            $c->forceFill(['sandbox_demo' => true])->save();

            $u = new User([
                'name'       => trim($d['nama_pic']),
                'email'      => strtolower(trim($d['email'])),
                'password'   => $d['password'],
                'position'   => trim($d['jabatan']),
                'department' => 'HSE',
                'phone'      => trim($d['kontak']),
                'whatsapp'   => trim($d['kontak']),
                'company_id' => $c->id,
                'is_admin'   => false,
                'active'     => true,
            ]);
            /* Surelnya tidak diverifikasi dengan kode: tautannya sendiri
               diserahkan admin langsung kepada prospek, sekali pakai. */
            $u->forceFill(self::PERAN + [
                'demo_berakhir_at'  => $berakhir,
                'email_verified_at' => now(),
            ])->save();

            $c->forceFill(['pemilik_user_id' => $u->id])->save();

            $akun = Akun::create([
                'tautan_id'       => $t->id,
                'user_id'         => $u->id,
                'company_id'      => $c->id,
                'nama_perusahaan' => trim($d['nama_perusahaan']),
                'bidang_usaha'    => $d['bidang_usaha'],
                'nama_pic'        => trim($d['nama_pic']),
                'jabatan'         => trim($d['jabatan']),
                'email'           => strtolower(trim($d['email'])),
                'kontak'          => trim($d['kontak']),
                'modul_diminati'  => array_values($d['modul_diminati'] ?? []) ?: null,
                'kebutuhan'       => isset($d['kebutuhan']) && trim((string) $d['kebutuhan']) !== '' ? trim($d['kebutuhan']) : null,
                'berakhir_pada'   => $berakhir,
                'status_contoh'   => config('demo.isi_contoh') ? null : Akun::CONTOH_MATI,
            ]);

            $t->forceFill(['dipakai_pada' => now()])->save();

            Hak::lupakan();

            return $akun;
        });
    }

    /**
     * Muat data contoh ke sandbox. DataContoh hanya mau mengisi perusahaan
     * bertanda `demo` — penjaga yang mencegah data sungguhan terbuang — jadi
     * tandanya dipasang selama pemuatan lalu dilepas lagi, di dalam satu
     * transaksi: gagal di tengah, sandbox kembali kosong dan bukan `demo`.
     *
     * Satu akun pembantu (pengaju contoh, sandi acak yang tidak diketahui
     * siapa pun) dibuat lebih dulu: alur persetujuan menolak orang yang
     * menyetujui pekerjaannya sendiri, dan tanpa pengaju terpisah seluruh
     * data contoh berhenti sebagai draf dengan KPI nol.
     */
    public static function isiContoh(Akun $akun): bool
    {
        if (! config('demo.isi_contoh')) return false;

        $c = Company::withoutGlobalScopes()->find($akun->company_id);
        $u = $akun->user_id ? User::withoutGlobalScopes()->find($akun->user_id) : null;
        if (! $c || ! $u || ! $c->sandbox_demo) return false;

        /* Hanya MENAIKKAN batas yang ada (PHP-FPM, bawaan 30 detik).
           set_time_limit() memulai hitungan baru, jadi memanggilnya di
           proses tanpa batas (CLI: perintah artisan, penjadwal, uji)
           justru MEMASANG batas lima menit pada seluruh sisa prosesnya. */
        $batas = (int) ini_get('max_execution_time');
        if ($batas > 0 && $batas < 300) @set_time_limit(300);

        try {
            DB::transaction(function () use ($c, $u) {
                $pengaju = User::withoutGlobalScopes()->firstOrNew(['email' => 'pengaju.sandbox'.$c->id.'@contoh.test']);
                $pengaju->fill([
                    'name' => 'Pengawas Contoh', 'position' => 'Pengawas K3', 'department' => 'HSE',
                    'company_id' => $c->id, 'is_admin' => false, 'lms_role' => 'trainee', 'active' => true,
                ]);
                $pengaju->forceFill(['password' => Str::password(48), 'email_verified_at' => now()])->save();

                $c->forceFill(['demo' => true])->save();
                DataContoh::muat($c->fresh(), $u);
                $c->forceFill(['demo' => false])->save();
            });
            $akun->forceFill(['status_contoh' => Akun::CONTOH_DIMUAT])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Akun demo: data contoh sandbox gagal dimuat', ['akun' => $akun->id, 'galat' => $e->getMessage()]);
            $akun->forceFill(['status_contoh' => Akun::CONTOH_GAGAL])->save();

            return false;
        }
    }

    /* ───────────────────────── kendali admin ───────────────────────── */

    public static function perpanjang(Akun $akun, int $hari): void
    {
        $dasar = $akun->berakhir_pada->isFuture() ? $akun->berakhir_pada : now();
        $baru = $dasar->copy()->addDays($hari);

        DB::transaction(function () use ($akun, $baru) {
            $akun->forceFill(['berakhir_pada' => $baru, 'dinonaktifkan_pada' => null])->save();
            if ($akun->user_id) {
                User::withoutGlobalScopes()->whereKey($akun->user_id)
                    ->update(['demo_berakhir_at' => $baru, 'active' => true]);
            }
        });
    }

    public static function akhiri(Akun $akun): void
    {
        $akun->forceFill(['berakhir_pada' => now()])->save();
        if ($akun->user_id) {
            User::withoutGlobalScopes()->whereKey($akun->user_id)->update(['demo_berakhir_at' => now()]);
        }
        self::nonaktifkan($akun);
    }

    /* ───────────────────────── perapian ───────────────────────── */

    /**
     * Nonaktifkan akun yang sudah berakhir dan putus seluruh sesinya —
     * termasuk sesi "Ingat saya" yang tidak lewat pintu masuk lagi.
     * PastikanAktif sudah menolaknya sejak detik berakhir; ini membuat
     * statusnya terlihat jelas di Kelola Pengguna dan menutup sesi lain.
     */
    public static function nonaktifkan(Akun $akun): void
    {
        if ($akun->dinonaktifkan_pada) return;

        DB::transaction(function () use ($akun) {
            if ($akun->user_id) {
                User::withoutGlobalScopes()->whereKey($akun->user_id)->update([
                    'active' => false,
                    'remember_token' => Str::random(60),
                ]);
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $akun->user_id)->delete();
                }
            }
            $akun->forceFill(['dinonaktifkan_pada' => now()])->save();
        });
    }

    /**
     * Buang sandbox: data contoh, data yang diisi prospek, akun-akunnya,
     * dan perusahaannya. Data prospek di demo_akun tetap.
     *
     * Bila penghapusan tertahan kunci asing (baris yang diisi prospek di
     * tabel yang tidak dikenal DataContoh), seluruh transaksinya batal dan
     * akunnya dikosongkan identitasnya sebagai gantinya: surel dan nama
     * diganti, sandi diacak, nonaktif — tidak ada lagi yang dapat masuk,
     * dan surelnya bebas dipakai mendaftar lagi.
     */
    public static function bersihkan(Akun $akun): string
    {
        if ($akun->dibersihkan_pada) return 'sudah';

        self::nonaktifkan($akun);

        $c = $akun->company_id ? Company::withoutGlobalScopes()->find($akun->company_id) : null;

        try {
            DB::transaction(function () use ($akun, $c) {
                if ($c && $c->sandbox_demo) {
                    $c->forceFill(['demo' => true])->save();
                    DataContoh::buang($c->fresh());

                    $ids = User::withoutGlobalScopes()->where('company_id', $c->id)->pluck('id')->all();
                    if ($akun->user_id) $ids[] = $akun->user_id;
                    $ids = array_values(array_unique($ids));
                    if ($ids && config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))->whereIn('user_id', $ids)->delete();
                    }

                    $akun->forceFill(['user_id' => null, 'company_id' => null])->save();
                    $c->forceFill(['pemilik_user_id' => null])->save();
                    User::withoutGlobalScopes()->whereIn('id', $ids)->delete();
                    $c->delete();
                } elseif ($akun->user_id) {
                    $id = $akun->user_id;
                    $akun->forceFill(['user_id' => null])->save();
                    User::withoutGlobalScopes()->whereKey($id)->delete();
                }

                $akun->forceFill(['dibersihkan_pada' => now()])->save();
            });

            return 'dihapus';
        } catch (\Throwable $e) {
            Log::warning('Akun demo: sandbox tidak dapat dihapus utuh, akun dikosongkan', ['akun' => $akun->id, 'galat' => $e->getMessage()]);
            $akun->refresh();

            DB::transaction(function () use ($akun, $c) {
                if ($akun->user_id) {
                    User::withoutGlobalScopes()->whereKey($akun->user_id)->update([
                        'name' => 'Akun demo (dihapus)',
                        'email' => 'demo-terhapus-'.$akun->user_id.'-'.Str::lower(Str::random(6)).'@contoh.invalid',
                        'password' => bcrypt(Str::password(48)),
                        'active' => false,
                        'phone' => null,
                        'whatsapp' => null,
                    ]);
                }
                if ($c) $c->forceFill(['demo' => false, 'name' => 'Sandbox demo #'.$akun->id.' (dihapus)'])->save();
                $akun->forceFill(['dibersihkan_pada' => now()])->save();
            });

            return 'dikosongkan';
        }
    }
}
