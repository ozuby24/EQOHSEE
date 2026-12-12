<script setup lang="ts">
/**
 * Tanda tangan dan stempel EQOHSEE di dokumen cetak: surat penawaran dan faktur.
 *
 * ── DUA KEADAAN ──
 *
 * `otomatis`: stempel berlogo EQOHSEE dan tanda tangan Eqohsee dibubuhkan di
 * atas garis, tanpa tangan manusia. Bukan otomatis: hanya ruang kosong
 * setinggi `ruang` untuk tanda tangan basah, seperti sebelum ada stempel.
 *
 * ── SATU ANGKA MENGATUR SEMUANYA ──
 *
 * Stempel berdiameter sama dengan `ruang` (mm), dan tanda tangan serta
 * letaknya dihitung dari angka itu di CSS di bawah: ujung bawah goresan
 * tanda tangan jatuh di tengah garis, tepat di atas nama, dan pusat stempel
 * berada sedikit di kiri goresan, seperti pada contoh dari pemilik.
 * Halaman yang memakai komponen ini hanya perlu memperkirakan tinggi bloknya,
 * dan angkanya datang dari tandaTangan.ts.
 *
 * ── LOGO ──
 *
 * Gambar tengah stempel adalah /brand/eqohsee-icon.svg, berkas logo yang
 * sama dengan kop: logo baru tidak perlu diganti di dua tempat.
 */
import { useId } from 'vue';
import { LEBAR_TTD } from '../../tandaTangan';

withDefaults(defineProps<{
  nama?: string | null;
  jabatan?: string | null;
  otomatis: boolean;
  /**
   * Alamat gambar tanda tangan dari server, atau null. Berkasnya tidak lagi di
   * public/ (Update 50): rute faktur dan surat penawaran menyajikannya hanya
   * bagi pembaca dokumennya. Null berarti stempel tercetak tanpa goresan.
   */
  gambar?: string | null;
  /** Tinggi ruang di atas garis (mm); lihat `ruangPenandatangan` di tandaTangan.ts. */
  ruang: number;
}>(), { nama: null, jabatan: null, gambar: null });

/* Id unik: lembar cetak dapat memuat lebih dari satu stempel (mis. pratinjau berdampingan). */
const uid = useId();
const busurAtas = `tt-atas-${uid}`;
const busurBawah = `tt-bawah-${uid}`;

/** Bintang lima sudut sebagai titik poligon. */
function bintang(cx: number, cy: number, luar = 5.6, dalam = 2.35): string {
  const titik: string[] = [];

  for (let i = 0; i < 10; i++) {
    const sudut = ((-90 + i * 36) * Math.PI) / 180;
    const jari = i % 2 === 0 ? luar : dalam;
    titik.push(`${(cx + jari * Math.cos(sudut)).toFixed(2)},${(cy + jari * Math.sin(sudut)).toFixed(2)}`);
  }

  return titik.join(' ');
}
</script>

<template>
  <div class="tt" :class="{ 'tt-otomatis': otomatis }" :style="{ '--tt-h': `${ruang}mm`, '--tt-lebar': `${LEBAR_TTD}mm` }">
    <div class="tt-ruang">
      <template v-if="otomatis">
        <svg class="tt-stempel" viewBox="0 0 240 240" role="img" aria-label="Stempel EQOHSEE Software Development and IT Solutions">
          <defs>
            <!-- Busur atas (kiri ke kanan lewat puncak) dan busur bawah (kiri ke kanan lewat dasar): huruf atas menghadap keluar, huruf bawah menghadap pusat. -->
            <path :id="busurAtas" d="M 36,120 A 84,84 0 0 1 204,120" />
            <path :id="busurBawah" d="M 24,120 A 96,96 0 0 0 216,120" />
          </defs>

          <g class="tt-stempel-isi">
            <circle cx="120" cy="120" r="115" class="tt-cincin-tebal" />
            <circle cx="120" cy="120" r="109" class="tt-cincin-tipis" />
            <circle cx="120" cy="120" r="70" class="tt-cincin-zaitun" />
            <circle cx="120" cy="120" r="66" class="tt-cincin-tipis" />

            <text class="tt-huruf-atas" text-anchor="middle">
              <textPath :href="`#${busurAtas}`" startOffset="50%">EQOHSEE</textPath>
            </text>
            <text class="tt-huruf-bawah" text-anchor="middle">
              <textPath :href="`#${busurBawah}`" startOffset="50%">SOFTWARE DEVELOPMENT &amp; IT SOLUTIONS</textPath>
            </text>

            <polygon :points="bintang(24, 120)" class="tt-bintang" />
            <polygon :points="bintang(216, 120)" class="tt-bintang" />

            <image class="tt-logo" href="/brand/eqohsee-icon.svg" x="70" y="70" width="100" height="100" />
          </g>
        </svg>

        <img v-if="gambar" class="tt-paraf" :src="gambar" alt="Tanda tangan Eqohsee" width="690" height="1491">
      </template>
    </div>

    <div class="tt-garis">
      <p v-if="nama" class="tt-nama">{{ nama }}</p>
      <p v-if="jabatan" class="tt-jabatan">{{ jabatan }}</p>
    </div>
  </div>
</template>

<style scoped>
.tt {
  width: var(--tt-lebar);
  max-width: 100%;
}

.tt-ruang {
  position: relative;
  height: var(--tt-h);
}

/*
 * Letak dihitung dari tinggi ruang (--tt-h) dan lebar garis (--tt-lebar).
 * Ujung bawah goresan di tengah garis; pusat stempel 0,257 diameter di kirinya.
 * Goresan setinggi stempel dan lebarnya 0,4628 dari tingginya (bentuk berkas
 * PNG); ujung bawahnya berada 0,409 lebar gambar dari tepi kiri, yaitu 0,189
 * tinggi.
 */
.tt-stempel {
  position: absolute;
  bottom: 0;
  left: calc(var(--tt-lebar) / 2 - 0.757 * var(--tt-h));
  width: var(--tt-h);
  height: var(--tt-h);
  overflow: visible;
}

.tt-paraf {
  position: absolute;
  bottom: 0.3mm;
  left: calc(var(--tt-lebar) / 2 - 0.189 * var(--tt-h));
  width: auto;
  height: var(--tt-h);
  max-width: none;
}

.tt-stempel-isi :is(.tt-cincin-tebal, .tt-cincin-tipis, .tt-cincin-zaitun) {
  fill: none;
}

/* Pudar seperti cap karet, supaya goresan biru tanda tangan di atasnya tetap yang paling jelas. */
.tt-cincin-tebal { stroke: var(--teal); stroke-width: 3; opacity: 0.62; }
.tt-cincin-tipis { stroke: var(--teal); stroke-width: 1; opacity: 0.62; }
.tt-cincin-zaitun { stroke: var(--zaitun); stroke-width: 1.7; opacity: 0.7; }
.tt-bintang { fill: var(--zaitun); opacity: 0.8; }
.tt-logo { opacity: 0.88; }

.tt-huruf-atas,
.tt-huruf-bawah {
  fill: var(--teal);
  font-family: 'Archivo Tajam', 'Archivo', system-ui, sans-serif;
  opacity: 0.66;
}

.tt-huruf-atas {
  font-size: 24px;
  font-weight: 800;
  letter-spacing: 5px;
}

.tt-huruf-bawah {
  font-size: 10.4px;
  font-weight: 700;
  letter-spacing: 0.7px;
}

/* Garis dan teks di bawahnya. Bentuk baku (ruang kosong): rata kiri; otomatis: di tengah, seperti contoh. */
.tt-garis {
  padding-top: 1.2mm;
  border-top: 0.3mm solid var(--ink);
}

.tt-nama {
  font-weight: 700;
}

.tt-otomatis .tt-garis {
  text-align: center;
}

.tt-otomatis .tt-jabatan {
  color: var(--redam);
}
</style>
