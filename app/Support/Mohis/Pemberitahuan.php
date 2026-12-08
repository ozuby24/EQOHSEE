<?php

namespace App\Support\Mohis;

use App\Models\Mohis\{Pekerja, TindakLanjut};
use App\Models\User;
use App\Notifications\TindakLanjutMohis;
use App\Support\Waktu;
use Illuminate\Support\Facades\{Log, Notification};

/**
 * Pemberitahuan antrean klinis — tanpa isi klinis.
 *
 * Teksnya disusun di sini, satu tempat, supaya uji ST-19 dapat
 * memeriksanya: kode pekerja, prioritas, tenggat, tautan. Tidak pernah
 * nama penyakit, kode ICD-10, kategori skor, atau angka laboratorium.
 */
final class Pemberitahuan
{
    public const PENUTUP = 'Rincian klinis hanya dapat dibuka di MOHIS oleh tenaga kesehatan yang berwenang. Surel ini dikirim otomatis oleh EQOHSEE.';

    /** @return array{subjek: string, baris: list<string>, tautan: string} */
    public static function isi(TindakLanjut $t, ?Pekerja $w): array
    {
        $label = Prioritas::LABEL[$t->prioritas] ?? 'Tindak lanjut';

        return [
            'subjek' => 'MOHIS · '.$label.' · '.($w?->kode ?? 'pekerja'),
            'baris' => [
                'Ada tindak lanjut klinis baru dengan prioritas "'.$label.'".',
                'Pekerja: '.($w?->kode ?? '-'),
                // Tenggat tersimpan UTC; surel dibaca di lokasi kerja — jam setempat berikut zonanya.
                'Tenggat: '.($t->tenggat ? Waktu::lokal($t->tenggat)->format('d/m/Y H:i').' '.Waktu::singkatan() : '-'),
            ],
            'tautan' => route('mohis.antrean'),
        ];
    }

    /** Dokter perusahaan yang menerima pemberitahuan. */
    public static function penerima(?int $c)
    {
        return User::query()->withoutGlobalScopes()->where('company_id', $c)->where('mohis_role', 'dokter')
            ->where('active', true)->whereNotNull('email')->get();
    }

    /** Kirim untuk tugas URGENT yang baru lahir atau baru naik ke URGENT. */
    public static function kirim(?TindakLanjut $t): int
    {
        if (!$t || $t->prioritas !== Prioritas::URGENT) return 0;
        $penerima = self::penerima($t->company_id);
        if ($penerima->isEmpty()) return 0;

        try {
            Notification::send($penerima, new TindakLanjutMohis(self::isi($t, Pekerja::withoutGlobalScopes()->find($t->pekerja_id))));

            return $penerima->count();
        } catch (\Throwable $e) {
            Log::warning('Pemberitahuan MOHIS gagal terkirim', ['tugas' => $t->id, 'galat' => $e->getMessage()]);

            return 0;
        }
    }
}
