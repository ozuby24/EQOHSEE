<?php

namespace App\Support;

use App\Models\HazardReport;
use App\Models\User;
use App\Notifications\BahayaRisikoTinggi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Alur Hazard Report v3.0 yang berlaku di SETIAP pintu masuk laporan —
 * formulir web, temuan inspeksi yang dinaikkan, dan Mode Lapangan.
 *
 * Aturannya diletakkan di satu tempat supaya pintu keempat yang
 * ditambahkan nanti tidak lahir tanpa tenggat atau tanpa peringatan
 * hanya karena penulisnya menyalin pintu yang salah.
 */
final class AlurBahaya
{
    /**
     * Lengkapi isian laporan baru: batas akhir dari tingkat risiko bila
     * belum disepakati, dan centang penyebab yang tidak sesuai
     * kategorinya dibuang.
     *
     * @param  array<string,mixed>  $d
     * @return array<string,mixed>
     */
    public static function lengkapi(array $d): array
    {
        if (empty($d['batas_akhir'])) {
            $d['batas_akhir'] = Hazard::batasAkhir($d['risiko'] ?? null, $d['tanggal'] ?? null)?->toDateString();
        }

        $bagian = Hazard::bagianUnsafe($d['kategori'] ?? null);
        if (!$bagian['action'])    $d['unsafe_action'] = [];
        if (!$bagian['condition']) $d['unsafe_condition'] = [];

        return $d;
    }

    /**
     * Penerima peringatan risiko tinggi: petugas OHSE dan administrator
     * perusahaan terlapor serta perusahaan pelapor — bukan pelapornya
     * sendiri, yang sudah tahu.
     *
     * @return Collection<int,User>
     */
    public static function penerima(HazardReport $r): Collection
    {
        $perusahaan = array_values(array_unique(array_filter([
            $r->company_id, $r->user?->company_id,
        ])));

        if ($perusahaan === []) return collect();

        return User::query()
            ->whereIn('company_id', $perusahaan)
            ->where(fn ($q) => $q->where('ohse_role', 'ohse')->orWhere('is_admin', true))
            ->where('active', true)
            ->whereNotNull('email')
            ->when($r->user_id, fn ($q) => $q->where('id', '<>', $r->user_id))
            ->get();
    }

    /**
     * Kirim surel peringatan bila risikonya tinggi.
     *
     * Kegagalan surel TIDAK menggagalkan laporannya: laporan bahaya yang
     * hilang karena server surel sedang mati jauh lebih buruk daripada
     * peringatan yang terlambat. Kegagalannya dicatat, dan jumlah yang
     * terkirim dikembalikan supaya pemanggil dapat mengatakannya.
     */
    public static function peringatkan(HazardReport $r): int
    {
        if ($r->risiko !== 'Tinggi') return 0;

        $penerima = self::penerima($r);
        if ($penerima->isEmpty()) return 0;

        try {
            Notification::send($penerima, new BahayaRisikoTinggi($r));
            return $penerima->count();
        } catch (\Throwable $e) {
            Log::warning('Peringatan risiko tinggi gagal terkirim', ['kode' => $r->kode, 'galat' => $e->getMessage()]);
            return 0;
        }
    }
}
