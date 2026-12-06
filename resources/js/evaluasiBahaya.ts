/**
 * Pembantu tampilan Evaluasi Temuan — dipakai bersama oleh layar
 * (Pages/Hazard/Evaluasi.vue) dan lembar cetaknya
 * (Pages/Print/HazardEvaluasi.vue), supaya angka yang sama tidak pernah
 * ditulis dengan dua cara berbeda di dua tempat.
 */
import type { NadaEvaluasi } from './types';

/**
 * Angka gaya Indonesia: koma desimal, titik ribuan, desimal nol dibuang.
 * null berarti "belum dapat dinilai" dan ditulis "—", BUKAN 0.
 */
export function angka(v: number | null | undefined, desimal = 1): string {
  if (v === null || v === undefined || Number.isNaN(v)) return '—';

  return v.toLocaleString('id-ID', { maximumFractionDigits: desimal });
}

export function persen(v: number | null | undefined): string {
  return v === null || v === undefined ? '—' : `${angka(v)}%`;
}

/** Lebar batang dalam persen terhadap nilai terbesarnya, dijepit 0–100. */
export function lebar(n: number, maks: number): number {
  return maks > 0 ? Math.max(0, Math.min(100, (n / maks) * 100)) : 0;
}

/** Pita capaian — sama dengan CincinPersen dan grade indeks. */
export function nadaPersen(v: number | null | undefined): NadaEvaluasi {
  if (v === null || v === undefined) return 'netral';
  if (v >= 90) return 'baik';
  if (v >= 50) return 'perhatian';
  return 'bahaya';
}

export const LABEL_NADA: Record<NadaEvaluasi, string> = {
  bahaya: 'Mendesak',
  perhatian: 'Perlu perhatian',
  netral: 'Catatan',
  baik: 'Baik',
};

/** Warna penanda per nada — dipakai pada SVG dan bilah tepi kiri. */
export const WARNA_NADA: Record<NadaEvaluasi, string> = {
  baik: '#16A34A',
  perhatian: '#D97706',
  bahaya: '#DC2626',
  netral: '#A8A29E',
};
