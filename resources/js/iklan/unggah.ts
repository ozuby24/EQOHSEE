/**
 * Foto diperkecil di peramban sebelum diunggah.
 *
 * Foto kamera ponsel 8–12 MB, 4.000 px lebih; iklan LinkedIn paling
 * besar 1.200 px dan galeri cukup 2.400 px. Memperkecilnya di sini
 * menghemat kuota data tim lapangan dan ruang server — dan, yang lebih
 * penting, menggambar ulang ke kanvas membuang seluruh EXIF, termasuk
 * koordinat GPS yang tersimpan di foto serah terima kunci di rumah
 * customer.
 *
 * Bila peramban tidak sanggup (createImageBitmap tidak ada, berkas
 * rusak), berkas aslinya yang dikirim; server tetap memeriksanya.
 */
export const SISI_MAKS = 2400;

export async function perkecil(berkas: File, maks = SISI_MAKS, mutu = 0.86): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(berkas.type) || typeof createImageBitmap === 'undefined') return berkas;
  try {
    const gambar = await createImageBitmap(berkas, { imageOrientation: 'from-image' });
    const skala = Math.min(1, maks / Math.max(gambar.width, gambar.height));
    const w = Math.max(1, Math.round(gambar.width * skala));
    const h = Math.max(1, Math.round(gambar.height * skala));
    const kanvas = document.createElement('canvas');
    kanvas.width = w;
    kanvas.height = h;
    const ctx = kanvas.getContext('2d');
    if (!ctx) return berkas;

    // Foto produk berlatar transparan tetap PNG; selebihnya JPEG berlatar putih.
    const jenis = berkas.type === 'image/png' ? 'image/png' : 'image/jpeg';
    if (jenis === 'image/jpeg') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h); }
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(gambar, 0, 0, w, h);
    gambar.close();

    const blob = await new Promise<Blob | null>(r => kanvas.toBlob(r, jenis, mutu));
    if (!blob) return berkas;
    const dasar = berkas.name.replace(/\.[a-z0-9]+$/i, '') || 'foto';
    return new File([blob], `${dasar}.${jenis === 'image/png' ? 'png' : 'jpg'}`, { type: jenis, lastModified: berkas.lastModified });
  } catch {
    return berkas;
  }
}

export function ukuranBerkas(n: number): string {
  return n >= 1024 * 1024 ? `${(n / 1024 / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB` : `${Math.max(1, Math.round(n / 1024))} KB`;
}
