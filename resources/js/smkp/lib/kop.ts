/**
 * Baris bawah kop dokumen SMKP. Kop setiap formulir hanya memuat baris
 * Departemen (port DBEST #36, tanpa Divisi). Departemen kosong atau "-"
 * berarti barisnya tidak dicetak, sama di cetak dan Word.
 */
export function adaBarisKop(nilai: string | null | undefined): boolean {
    const v = (nilai ?? '').trim();
    return v !== '' && v !== '-';
}
