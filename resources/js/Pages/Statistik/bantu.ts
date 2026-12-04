/**
 * Bantu bersama halaman OHSEC Statistik.
 */

/**
 * Alamat tulis yang membawa perusahaan yang sedang dilihat administrator.
 *
 * Server membaca perusahaan admin dari kueri `?perusahaan=` saja — kolom
 * `perusahaan` di badan formulir adalah NAMA kontraktor, bukan id. Tanpa
 * kueri ini simpanan admin jatuh ke perusahaan pilihan bilah atas, yang
 * belum tentu sama dengan yang sedang ditampilkan halaman.
 */
export function alamat(jalur: string, perusahaan: number | string | null | undefined): string {
  if (!perusahaan) return jalur;

  return `${jalur}${jalur.includes('?') ? '&' : '?'}perusahaan=${encodeURIComponent(String(perusahaan))}`;
}

/** Tanggal lokal 'YYYY-MM-DD' dari objek Date — tanpa geser zona UTC. */
export function hariIni(d = new Date()): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** Nama bulan 'YYYY-MM' dalam bahasa Indonesia ("Maret 2026"). */
export function namaBulan(ym: string, pendek = false): string {
  if (!/^\d{4}-\d{2}$/.test(ym)) return ym;

  return new Date(`${ym}-01T00:00:00`).toLocaleDateString('id-ID', { month: pendek ? 'short' : 'long', year: 'numeric' });
}
