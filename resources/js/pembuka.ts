/*
  Membuang layar pembuka (resources/views/bagian/pembuka.blade.php)
  begitu halaman pertama terpasang.

  Layar itu muncul tertunda 150 md. Bila halaman sudah siap sebelumnya —
  kunjungan ulang dengan skrip yang tersimpan di peramban — ia dibuang
  seketika tanpa pernah terlihat: memudarkan sesuatu yang belum tampil
  justru menggambarnya sesaat, kilatan yang terbaca sebagai kerusakan.

  Yang sudah tampil dipudarkan dulu, lalu dibuang. Pewaktu cadangan
  memastikan ia tetap terbuang walau `animationend` tidak pernah menyala
  (tab di latar belakang, atau gerakan dimatikan sistem).
*/
export function buangPembuka(): void {
  const el = document.getElementById('eq-pembuka');
  if (!el) return;

  const buang = () => el.remove();

  if (parseFloat(getComputedStyle(el).opacity) < 0.05) {
    buang();
    return;
  }

  el.classList.add('is-selesai');
  el.addEventListener('animationend', (e) => { if (e.target === el) buang(); });
  setTimeout(buang, 450);
}
