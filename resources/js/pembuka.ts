/*
  Membuang layar pembuka (resources/views/bagian/pembuka.blade.php)
  begitu halaman pertama terpasang.

  Layar itu muncul tertunda 300 md. Bila halaman sudah siap sebelumnya —
  kunjungan ulang dengan skrip yang tersimpan di peramban — ia dibuang
  seketika tanpa pernah terlihat: memudarkan sesuatu yang belum tampil
  justru menggambarnya sesaat, kilatan yang terbaca sebagai kerusakan.

  Yang sudah mulai tampil dibiarkan terlihat sekurangnya TAHAN md
  (Update 59). Tanpa itu, halaman yang siap pada 350 md membuat layarnya
  muncul dan lenyap dalam sekejap — logo yang berkedip, bukan layar
  pembuka.

  Pewaktu cadangan memastikan ia tetap terbuang walau `animationend`
  tidak pernah menyala (tab di latar belakang, atau gerakan dimatikan
  sistem).
*/

/** Jeda muncul di CSS (`eq-pembuka-muncul … .3s`). Harus sama. */
const JEDA = 300;

/** Lama terlihat paling sedikit begitu mulai tampil. */
const TAHAN = 650;

function lamaTerlihat(el: HTMLElement): number {
  const muncul = el
    .getAnimations?.()
    .find((a) => (a as CSSAnimation).animationName === 'eq-pembuka-muncul');
  const t = muncul?.currentTime;

  /* Tanpa Web Animations API kita tidak tahu sejak kapan ia tampil;
     anggap sudah cukup lama supaya halaman tidak ditahan. */
  return typeof t === 'number' ? t - JEDA : Infinity;
}

export function buangPembuka(): void {
  const el = document.getElementById('eq-pembuka');
  if (!el) return;

  if (parseFloat(getComputedStyle(el).opacity) < 0.05) {
    el.remove();
    return;
  }

  const buang = () => el.remove();
  const pudar = () => {
    el.classList.add('is-selesai');
    el.addEventListener('animationend', (e) => { if (e.target === el) buang(); });
    setTimeout(buang, 450);
  };

  const sisa = Math.max(0, TAHAN - lamaTerlihat(el));
  if (sisa > 0) setTimeout(pudar, sisa);
  else pudar();
}
