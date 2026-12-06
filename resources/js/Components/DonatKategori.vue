<script setup lang="ts">
/**
 * Donat sebaran berkategori — beberapa potongan berwarna.
 *
 * Berbeda dari PjpDonat, yang menggambar SATU nilai terhadap sisanya
 * memakai pita capaian. Yang di sini sebaran: tiap potongan sebuah
 * kategori, warnanya datang dari server, dan urutannya ditetapkan di
 * sana pula — Rendah, Sedang, Tinggi selalu berurutan itu, sehingga
 * potongan merah berarti hal yang sama pada tiap perusahaan dan tiap
 * bulan. Diurut menurut besarnya di sini, warnanya akan berpindah
 * tempat setiap kali datanya berubah.
 *
 * ── Angka di tengah adalah TOTAL, bukan potongan terbesar ──
 *
 * Donat yang menuliskan persentase potongan terbesar di tengahnya
 * mengundang angka itu dibaca sebagai keseluruhan. Yang ditulis di sini
 * jumlah seluruhnya; menyentuh satu potongan (atau baris daftarnya)
 * menukar isi tengahnya dengan angka potongan itu sampai dilepas.
 */
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
  potong: Array<{ label: string; nilai: number; pct: number; warna: string }>;
  satuan?: string;
  /* Daftar selalu di bawah donat. Untuk kartu sempit (sepertiga lebar
     desktop): berdampingan, label daftarnya terpotong menjadi
     "Formulir …" padahal ruang di bawah donat kosong. */
  tegak?: boolean;
}>();

const R = 52;
const TEBAL = 18;
const KELILING = 2 * Math.PI * R;
/* Sela antar potongan. Tanpanya dua potongan bersebelahan yang
   warnanya mirip terbaca sebagai satu potongan besar. */
const SELA = 3;

const uid = `dk${Math.random().toString(36).slice(2, 8)}`;

const total = computed(() => props.potong.reduce((n, p) => n + p.nilai, 0));

/** Potongan beserta panjang busur dan pergeserannya, sudah berurut. */
const busur = computed(() => {
  const t = total.value;
  let lewat = 0;

  return props.potong.map((p) => {
    const penuh = t ? (p.nilai / t) * KELILING : 0;
    const geser = -lewat;
    lewat += penuh;

    return {
      ...p,
      /* Potongan bernilai nol tidak digambar sama sekali. Digambar
         sepanjang sela, ia muncul sebagai titik berwarna yang tidak
         mewakili apa pun. Potongan tunggal (100%) tidak bersela. */
      panjang: p.nilai > 0 ? Math.max(penuh - (p.nilai === t ? 0 : SELA), 0.8) : 0,
      geser,
    };
  });
});

/* Busur tumbuh sekali saat tampil: digambar sepanjang nol, lalu
   dipanjangkan pada bingkai berikutnya supaya transisinya berjalan. */
const siap = ref(false);
onMounted(() => requestAnimationFrame(() => { siap.value = true; }));

const sorot = ref<number | null>(null);
const pusat = computed(() => {
  const p = sorot.value === null ? null : props.potong[sorot.value];
  return p
    ? { angka: p.nilai.toLocaleString('id-ID'), ket: `${p.label} · ${p.pct.toLocaleString('id-ID')}%`, warna: p.warna }
    : { angka: total.value.toLocaleString('id-ID'), ket: props.satuan ?? 'total', warna: null };
});

function terang(hex: string, f = 0.3): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
  if (!m) return hex;
  const v = parseInt(m[1], 16);
  return `#${[(v >> 16) & 255, (v >> 8) & 255, v & 255]
    .map((c) => Math.round(c + (255 - c) * f).toString(16).padStart(2, '0')).join('')}`;
}
</script>

<template>
  <div class="dk" :class="{ 'dk-samping': !tegak }">
    <div class="dk-cincin">
      <svg viewBox="0 0 140 140" role="img" :aria-label="`Sebaran ${total} ${satuan ?? 'data'}`">
        <defs>
          <linearGradient v-for="(p, i) in busur" :id="`${uid}-${i}`" :key="i" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" :stop-color="terang(p.warna, .22)" />
            <stop offset="100%" :stop-color="p.warna" />
          </linearGradient>
        </defs>
        <circle cx="70" cy="70" :r="R" fill="none" :stroke-width="TEBAL" class="dk-jalur" />
        <circle cx="70" cy="70" :r="R - TEBAL / 2 - 5" class="dk-dalam" />
        <g transform="rotate(-90 70 70)">
          <circle v-for="(p, i) in busur" :key="i"
                  v-show="p.panjang > 0"
                  cx="70" cy="70" :r="R" fill="none"
                  :stroke="`url(#${uid}-${i})`" :stroke-width="sorot === i ? TEBAL + 5 : TEBAL" stroke-linecap="butt"
                  :stroke-dasharray="`${siap ? p.panjang : 0} ${KELILING}`"
                  :stroke-dashoffset="p.geser"
                  class="dk-busur" :class="{ 'dk-redup': sorot !== null && sorot !== i }"
                  @pointerenter="sorot = i" @pointerleave="sorot = null">
            <title>{{ p.label }}: {{ p.nilai }} ({{ p.pct }}%)</title>
          </circle>
        </g>
      </svg>
      <div class="dk-pusat" aria-hidden="true">
        <b class="num" :style="pusat.warna ? { color: pusat.warna } : undefined">{{ pusat.angka }}</b>
        <span>{{ pusat.ket }}</span>
      </div>
    </div>

    <ul class="dk-daftar">
      <li v-for="(p, i) in potong" :key="i" class="dk-baris" :class="{ 'dk-baris-aktif': sorot === i }"
          @pointerenter="sorot = i" @pointerleave="sorot = null">
        <div class="dk-baris-atas">
          <span class="dk-tanda" :style="{ background: `linear-gradient(135deg, ${terang(p.warna, .25)}, ${p.warna})` }"></span>
          <span class="dk-label">{{ p.label }}</span>
          <b class="dk-nilai num">{{ p.nilai.toLocaleString('id-ID') }}</b>
          <span class="dk-pct num">{{ p.pct.toLocaleString('id-ID') }}%</span>
        </div>
        <div class="dk-porsi"><i :style="{ width: (siap ? Math.min(100, p.pct) : 0) + '%', background: p.warna }"></i></div>
      </li>
      <li v-if="!potong.length" class="dk-kosong">Belum ada data.</li>
    </ul>
  </div>
</template>

<style scoped>
.dk { display: flex; flex-direction: column; align-items: center; gap: 18px; }
@media (min-width: 640px) {
  .dk-samping { flex-direction: row; gap: 22px; }
}

.dk-cincin { position: relative; width: 148px; height: 148px; flex: none; }
.dk-cincin svg { width: 100%; height: 100%; display: block; overflow: visible; }
.dk-jalur { stroke: #F1F0EC; }
.dk-dalam { fill: #FAFAF8; }
.dk-busur {
  cursor: pointer;
  transition: stroke-dasharray .9s cubic-bezier(.2, .8, .25, 1), stroke-width .18s, opacity .18s;
}
.dk-redup { opacity: .32; }

.dk-pusat {
  position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
  text-align: center; padding: 0 30px; pointer-events: none;
}
.dk-pusat b { font-size: 27px; font-weight: 800; letter-spacing: -.03em; line-height: 1; color: #1F2A30; }
.dk-pusat span {
  margin-top: 5px; font-size: 10.5px; font-weight: 600; line-height: 1.25; color: #8A949A;
  max-width: 100%; overflow: hidden; text-overflow: ellipsis; display: -webkit-box;
  -webkit-line-clamp: 2; -webkit-box-orient: vertical;
}

.dk-daftar { width: 100%; min-width: 0; display: grid; gap: 4px; }
.dk-baris { padding: 6px 8px; border-radius: 10px; cursor: default; transition: background-color .15s; }
.dk-baris-aktif { background: #F5F6F2; }
.dk-baris-atas { display: flex; align-items: center; gap: 8px; font-size: 12.5px; }
.dk-tanda { width: 11px; height: 11px; border-radius: 4px; flex: none; }
.dk-label { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #4A555C; font-weight: 500; }
.dk-nilai { margin-left: auto; flex: none; font-weight: 800; color: #1F2A30; }
.dk-pct { flex: none; width: 3.1rem; text-align: right; font-size: 11.5px; font-weight: 600; color: #8A949A; }
.dk-porsi { margin: 5px 0 0 19px; height: 4px; border-radius: 999px; background: #F0F0EC; overflow: hidden; }
.dk-porsi i { display: block; height: 100%; border-radius: inherit; opacity: .85; transition: width .9s cubic-bezier(.2, .8, .25, 1); }
.dk-kosong { font-size: 12px; color: #C4C0BC; }

@media (prefers-reduced-motion: reduce) {
  .dk-busur, .dk-porsi i { transition: none; }
}

[data-tema='gelap'] .dk-jalur { stroke: #1E2C32; }
[data-tema='gelap'] .dk-dalam { fill: #17242A; }
[data-tema='gelap'] .dk-pusat b { color: #E8F0F2; }
[data-tema='gelap'] .dk-pusat span,
[data-tema='gelap'] .dk-pct { color: #8FA3AA; }
[data-tema='gelap'] .dk-label { color: #B7C6CC; }
[data-tema='gelap'] .dk-nilai { color: #E8F0F2; }
[data-tema='gelap'] .dk-baris-aktif { background: #1A272C; }
[data-tema='gelap'] .dk-porsi { background: #1E2C32; }
</style>
