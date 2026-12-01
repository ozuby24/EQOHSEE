<?php

namespace App\Support\Anggota;

use App\Mail\SurelLangganan;
use App\Models\Anggota\Langganan;
use App\Models\Pembelian\Pesanan;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Mail};
use Throwable;

/**
 * Surel otomatis membership EQOHSEE Cloud (PASANG Update 30).
 *
 * Setiap surel punya kunci (jenis + langganan + tagihan + tanggal yang
 * relevan) di tabel anggota_surel: terkirim SEKALI meski pemicunya
 * berulang — penjadwal yang berjalan dua kali, webhook kembar, atau
 * peralihan harian yang menyusul hari terlewat. Yang gagal terkirim dicoba
 * lagi oleh anggota:siklus, paling banyak tiga kali.
 *
 * Pengiriman tidak pernah menggagalkan pemicunya: pembayaran tetap lunas
 * dan langganan tetap beralih walau server surel sedang turun.
 *
 * Penerima: pemilik workspace, ditambah alamat penagihan pada tagihan bila
 * berbeda (bagian keuangan pelanggan sering bukan pemakai aplikasinya).
 */
final class Surel
{
    public const TAGIHAN        = 'tagihan_perpanjangan';
    public const LUNAS          = 'lunas';
    public const UJI_COBA_H3    = 'uji_coba_h3';
    public const UJI_COBA_HABIS = 'uji_coba_habis';
    public const PENGINGAT_H7   = 'pengingat_h7';
    public const PENGINGAT_H1   = 'pengingat_h1';
    public const TENGGANG       = 'tenggang';
    public const TERBATAS       = 'terbatas';
    public const BERHENTI       = 'berhenti';
    public const WEBHOOK_GALAT  = 'webhook_galat';

    private const MAKS_PERCOBAAN = 3;

    /**
     * Kirim satu surel bila belum pernah terkirim untuk kunci ini.
     *
     * @param array<string,string> $data tambahan (webhook: gerbang, hasil)
     * @return bool terkirim sekarang
     */
    public static function kabari(string $jenis, ?Langganan $l = null, ?Pesanan $p = null, string $akhiran = '', array $data = []): bool
    {
        $kunci = substr(implode(':', array_filter([$jenis, $l ? 'L'.$l->id : null, $p ? 'P'.$p->id : null, $akhiran])), 0, 150);

        try {
            $baris = DB::table('anggota_surel')->where('kunci', $kunci)->first();
            if ($baris && ($baris->terkirim_pada || $baris->percobaan >= self::MAKS_PERCOBAAN)) return false;

            $isi = self::susun($jenis, $l, $p, $data);
            if (! $isi || $isi['penerima'] === []) return false;

            if (! $baris) {
                DB::table('anggota_surel')->insert([
                    'kunci' => $kunci, 'jenis' => $jenis,
                    'company_id' => $l?->company_id ?? $p?->company_id,
                    'langganan_id' => $l?->id, 'pesanan_id' => $p?->id, 'akhiran' => $akhiran !== '' ? substr($akhiran, 0, 60) : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        } catch (UniqueConstraintViolationException) {
            return false;   // pemicu lain baru saja mengambil kunci yang sama
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        DB::table('anggota_surel')->where('kunci', $kunci)->update([
            'percobaan' => DB::raw('percobaan + 1'),
            'penerima' => substr(implode(', ', $isi['penerima']), 0, 500),
            'updated_at' => now(),
        ]);

        try {
            Mail::to($isi['penerima'])->send($isi['surel']);
        } catch (Throwable $e) {
            report($e);
            DB::table('anggota_surel')->where('kunci', $kunci)->update([
                'galat' => substr(class_basename($e).': '.$e->getMessage(), 0, 255), 'updated_at' => now(),
            ]);

            return false;
        }

        DB::table('anggota_surel')->where('kunci', $kunci)->update(['terkirim_pada' => now(), 'galat' => null, 'updated_at' => now()]);

        return true;
    }

    /**
     * Ulangi surel yang gagal terkirim dalam tiga hari terakhir (anggota:siklus).
     * Isinya disusun ulang dari keadaan sekarang — tagihan yang sudah lunas
     * sejak itu tidak lagi ditagihkan.
     */
    public static function ulangi(): int
    {
        $n = 0;

        DB::table('anggota_surel')->whereNull('terkirim_pada')
            ->where('percobaan', '<', self::MAKS_PERCOBAAN)
            ->where('jenis', '!=', self::WEBHOOK_GALAT)
            ->where('created_at', '>=', now()->subDays(3))
            ->orderBy('id')->limit(100)->get()
            ->each(function ($b) use (&$n) {
                $l = $b->langganan_id ? Langganan::find($b->langganan_id) : null;
                $p = $b->pesanan_id ? Pesanan::find($b->pesanan_id) : null;
                if (self::kabari($b->jenis, $l, $p, (string) $b->akhiran)) $n++;
            });

        return $n;
    }

    /* ─────────────────────────── isi ─────────────────────────── */

    /**
     * @param array<string,string> $data
     * @return array{penerima: list<string>, surel: SurelLangganan}|null
     */
    private static function susun(string $jenis, ?Langganan $l, ?Pesanan $p, array $data): ?array
    {
        if ($jenis === self::WEBHOOK_GALAT) return self::webhookGalat($data);

        $l?->loadMissing(['paket', 'company.pemilik']);
        $p?->loadMissing(['company.pemilik']);

        $c = $l?->company ?? $p?->company;
        $paket = $l?->paket?->nama ?? (($p?->rencana['paket'] ?? null) ? (\App\Models\Anggota\Paket::kode($p->rencana['paket'])?->nama) : null) ?? 'EQOHSEE Cloud';
        $ws = $c?->name ?? 'Anda';
        $penerima = self::penerima($l, $p);
        $sapaan = 'Yth. '.($c?->pemilik?->name ?? $p?->pembeli_nama ?? 'Pelanggan EQOHSEE').',';
        $terbuka = $p ?? ($l ? self::tagihanTerbuka($l) : null);
        $bayar = $terbuka && $terbuka->bolehDibayar() ? ['label' => 'Bayar tagihan', 'url' => route('pembelian.bayar', $terbuka->token)] : null;
        $langganan = ['label' => 'Buka halaman Langganan', 'url' => route('langganan')];
        $harga = ['label' => 'Pilih paket', 'url' => route('harga')];

        /* Penawaran lanjut personal (Update 33) — hanya pada surel "uji coba
           berakhir", dan hanya bila penawarannya masih dapat dipakai. */
        $tawar = $jenis === self::UJI_COBA_HABIS && $c ? \App\Models\Anggota\Kupon::penawaranUntuk($c) : null;

        $surel = match ($jenis) {
            self::TAGIHAN => $p ? new SurelLangganan(
                "Tagihan perpanjangan {$paket} — ".self::nomor($p), $sapaan,
                [
                    "Langganan {$paket} workspace {$ws} berakhir ".self::tgl($l?->berakhir).'. Tagihan untuk periode berikutnya sudah terbit.',
                    'Bayar sebelum periode berakhir supaya akses tidak terputus. Faktur dapat dicetak dari halaman pembayaran.',
                ],
                self::rincianTagihan($p), $bayar ?? $langganan,
            ) : null,

            self::LUNAS => $p ? new SurelLangganan(
                'Pembayaran diterima — '.self::nomor($p), $sapaan,
                array_values(array_filter([
                    "Terima kasih. Pembayaran untuk langganan {$paket} workspace {$ws} sudah kami terima.",
                    $l ? 'Langganan aktif sampai '.self::tgl($l->berakhir).'.' : null,
                ])),
                ['Nomor' => self::nomor($p), 'Jumlah' => self::rupiah((int) $p->total), 'Diterima' => self::tgl(now())],
                ['label' => 'Lihat kwitansi', 'url' => route('bayar.faktur', $p->token)],
            ) : null,

            self::UJI_COBA_H3 => $l ? new SurelLangganan(
                "Uji coba {$paket} berakhir ".self::tgl($l->berakhir), $sapaan,
                [
                    "Uji coba {$paket} workspace {$ws} berakhir ".self::tgl($l->berakhir).'.',
                    'Pilih paket sebelum tanggal itu supaya modul tetap terbuka. Tanpa paket berbayar, workspace kembali ke Bronze (gratis); data yang sudah dimasukkan tetap tersimpan.',
                ],
                [], $harga,
            ) : null,

            self::UJI_COBA_HABIS => $l ? new SurelLangganan(
                $tawar ? "Uji coba {$paket} sudah berakhir — lanjutkan hemat {$tawar->label()}" : "Uji coba {$paket} sudah berakhir", $sapaan,
                array_values(array_filter([
                    "Uji coba workspace {$ws} berakhir ".self::tgl($l->berakhir).' dan kini kembali ke paket Bronze (gratis).',
                    'Data Anda tetap tersimpan dan terbuka kembali begitu berlangganan.',
                    $tawar ? "Khusus workspace {$ws}: potongan {$tawar->label()} untuk pembayaran pertama paket apa pun — "
                        ."kode {$tawar->kode}, berlaku sampai ".self::tgl($tawar->berakhir).'. Kodenya sudah terpasang bila Anda membuka tombol di bawah.' : null,
                ])),
                $tawar ? ['Kode' => $tawar->kode, 'Potongan' => $tawar->label(), 'Berlaku sampai' => self::tgl($tawar->berakhir)] : [],
                $tawar ? ['label' => 'Lanjutkan dengan potongan', 'url' => route('harga.checkout', ['paket' => 'gold', 'kupon' => $tawar->kode])] : $harga,
            ) : null,

            self::PENGINGAT_H7, self::PENGINGAT_H1 => $l ? new SurelLangganan(
                "Langganan {$paket} berakhir ".($jenis === self::PENGINGAT_H1 ? 'besok' : self::tgl($l->berakhir)), $sapaan,
                $terbuka && $bayar
                    ? ["Langganan {$paket} workspace {$ws} berakhir ".self::tgl($l->berakhir).'.',
                       'Tagihan perpanjangan '.self::nomor($terbuka).' sebesar '.self::rupiah((int) $terbuka->total).' belum dibayar.']
                    : ["Langganan {$paket} workspace {$ws} berakhir ".self::tgl($l->berakhir).'.',
                       'Perpanjangan otomatis tidak menyala, jadi belum ada tagihan. Perpanjang dari halaman Langganan supaya akses tidak terputus.'],
                $terbuka && $bayar ? self::rincianTagihan($terbuka) : [], $bayar ?? $langganan,
            ) : null,

            self::TENGGANG => $l ? new SurelLangganan(
                "Masa tenggang: langganan {$paket} lewat jatuh tempo", $sapaan,
                [
                    "Periode langganan workspace {$ws} berakhir ".self::tgl($l->berakhir).'.',
                    'Akses penuh tetap berjalan sampai '.self::tgl($l->tenggang_sampai).'. Sesudah itu modul berbayar hanya dapat dibaca dan diekspor sampai tagihan dibayar.',
                ],
                $terbuka && $bayar ? self::rincianTagihan($terbuka) : [], $bayar ?? $langganan,
            ) : null,

            self::TERBATAS => $l ? new SurelLangganan(
                "Akses terbatas: workspace {$ws}", $sapaan,
                [
                    "Sejak hari ini modul berbayar workspace {$ws} hanya dapat dibaca dan diekspor.",
                    'Masa terbatas berakhir '.self::tgl($l->terbatas_sampai).'; sesudah itu workspace kembali ke Bronze. Data tidak dihapus — bayar tagihan untuk memulihkan akses penuh.',
                ],
                $terbuka && $bayar ? self::rincianTagihan($terbuka) : [], $bayar ?? $langganan,
            ) : null,

            self::BERHENTI => $l ? new SurelLangganan(
                "Langganan {$paket} berhenti", $sapaan,
                [
                    "Langganan workspace {$ws} berhenti dan kembali ke paket Bronze (gratis).",
                    'Data tetap tersimpan; berlangganan lagi kapan saja untuk membukanya kembali.',
                ],
                [], $harga,
            ) : null,

            default => null,
        };

        return $surel ? ['penerima' => $penerima, 'surel' => $surel] : null;
    }

    /** @param array<string,string> $data @return array{penerima: list<string>, surel: SurelLangganan}|null */
    private static function webhookGalat(array $data): ?array
    {
        $admin = User::query()->where('is_admin', true)->whereNotNull('email_verified_at')
            ->orderBy('id')->limit(5)->pluck('email')
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();
        if ($admin === []) return null;

        $gerbang = $data['gerbang'] ?? 'gateway';

        return ['penerima' => $admin, 'surel' => new SurelLangganan(
            '['.config('app.name')."] Notifikasi {$gerbang} gagal diproses", 'Admin,',
            [
                "Notifikasi pembayaran dari {$gerbang} ditolak atau gagal diproses: ".($data['hasil'] ?? 'tanpa keterangan').'.',
                'Pembayaran pelanggan mungkin sudah masuk tetapi langganannya belum aktif. Periksa daftar webhook di Monetization Center; bila kunci gateway baru diganti, perbarui di Pengaturan pembayaran & iklan. Peringatan berikutnya untuk gateway ini paling cepat enam jam lagi.',
            ],
            [], ['label' => 'Buka Monetization Center', 'url' => route('admin.monetisasi')],
            'Peringatan otomatis untuk admin '.config('app.name').'.',
        )];
    }

    /** @return list<string> */
    private static function penerima(?Langganan $l, ?Pesanan $p): array
    {
        $c = $l?->company ?? $p?->company;
        $alamat = [$c?->pemilik?->email, $p?->pembeli_email];

        // Perusahaan lama tanpa pemilik tercatat: orang yang menerbitkan tagihannya.
        if (! $c?->pemilik && $p?->user_id) $alamat[] = User::query()->whereKey($p->user_id)->value('email');

        return array_values(array_unique(array_filter(
            array_map(fn ($e) => strtolower(trim((string) $e)), $alamat),
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false,
        )));
    }

    /** Tagihan perpanjangan yang masih dapat dibayar untuk langganan ini. */
    public static function tagihanTerbuka(Langganan $l): ?Pesanan
    {
        return Pesanan::query()->where('langganan_id', $l->id)
            ->where('jenis_tagihan', Pesanan::PERPANJANGAN)
            ->where('status', Pesanan::MENUNGGU_BAYAR)
            ->latest('id')->first();
    }

    /** @return array<string,string> */
    private static function rincianTagihan(Pesanan $p): array
    {
        return array_filter([
            'Nomor tagihan' => self::nomor($p),
            'Periode' => $p->periode_mulai && $p->periode_akhir ? self::tgl($p->periode_mulai).' – '.self::tgl($p->periode_akhir) : null,
            'Total' => self::rupiah((int) $p->total),
        ]);
    }

    private static function nomor(Pesanan $p): string
    {
        return $p->no_pesanan ?: '#'.$p->id;
    }

    private static function rupiah(int $n): string
    {
        return 'Rp '.number_format($n, 0, ',', '.');
    }

    private static function tgl(mixed $t): string
    {
        if (! $t) return '—';

        return Carbon::parse($t)->locale('id')->translatedFormat('j F Y');
    }
}
