/**
 * Letak keterangan (tooltip) grafik MOHIS.
 *
 * Keterangannya ditaruh di dalam wadah grafik (position: relative), di
 * atas markanya — atau di bawahnya bila markanya terlalu dekat tepi
 * atas. Letak datarnya dijepit ke dalam wadah: keterangan yang separuh
 * badannya keluar dari kartu terpotong tanpa tanda apa pun, dan angka
 * yang terpotong itulah yang paling sering dicari.
 *
 * Dipakai untuk penunjuk DAN fokus papan ketik — sel yang dapat difokus
 * harus menampilkan keterangan yang sama dengan yang dihover.
 */
import { computed, reactive } from 'vue';

const SETENGAH = 130; // separuh max-width .mh-tip (260px)
const JARAK = 10;

/** `setengah`: separuh max-width keterangan bila grafik memberinya lebar sendiri. */
export function useTip(setengah = SETENGAH) {
  const tip = reactive({ tampil: false, x: 0, y: 0, bawah: false, lebar: 0 });

  function pasang(wadah: HTMLElement | null, x: number, atas: number, bawahY: number) {
    if (!wadah) return;
    const w = wadah.getBoundingClientRect();
    tip.lebar = w.width;
    tip.x = x;
    tip.bawah = atas < 96;
    tip.y = tip.bawah ? bawahY : atas;
    tip.tampil = true;
  }

  /** Di atas (atau di bawah) sebuah elemen di dalam wadah. */
  function dariElemen(wadah: HTMLElement | null, el: Element | null) {
    if (!wadah || !el) return;
    const w = wadah.getBoundingClientRect();
    const r = el.getBoundingClientRect();
    pasang(wadah, r.left - w.left + r.width / 2, r.top - w.top, r.bottom - w.top);
  }

  /** Di titik koordinat layar (mis. posisi penunjuk pada SVG). */
  function dariTitik(wadah: HTMLElement | null, clientX: number, clientY: number) {
    if (!wadah) return;
    const w = wadah.getBoundingClientRect();
    pasang(wadah, clientX - w.left, clientY - w.top, clientY - w.top);
  }

  function tutup() {
    tip.tampil = false;
  }

  const gaya = computed(() => {
    const kiri = tip.lebar > setengah * 2
      ? Math.min(Math.max(tip.x, setengah), tip.lebar - setengah)
      : tip.lebar / 2;

    return {
      left: `${kiri}px`,
      top: `${tip.y}px`,
      transform: tip.bawah ? `translate(-50%, ${JARAK}px)` : `translate(-50%, calc(-100% - ${JARAK}px))`,
    };
  });

  return { tip, gaya, dariElemen, dariTitik, tutup };
}
