<script setup lang="ts">
/**
 * Kop dokumen cetak EQOHSEE.
 *
 * Dua bentuk:
 *   - penuh: halaman pertama. Satu pita gelap selebar kertas yang memuat
 *     semuanya: logo resmi dan sebutan di kiri, jenis dokumen dan nomor di
 *     kanan, lalu satu baris kontak berlabel (situs, surel, WhatsApp) dan,
 *     bila diisi, alamat kantor.
 *   - ringkas: halaman lanjutan. Kertas putih dengan logo kecil, nomor
 *     dokumen, dan satu garis halus, supaya lembar yang terlepas dari
 *     tumpukannya tetap dapat dikenali. Sengaja bukan pita gelap: pita gelap
 *     di tiap halaman isi (percobaan pertama, 15 mm) dinilai terlalu berat
 *     dan menyaingi isi surat; kop penuh di halaman pertama sudah memegang
 *     peran itu.
 *
 * ── MENGAPA KONTAK DI DALAM PITA ──
 *
 * Versi pertama menaruh kontak di jalur putih di bawah pita. Hasilnya dua
 * kotak yang masing-masing separuh kosong: pita dengan logo di satu sudut
 * dan judul di sudut lain, jalur putih dengan satu baris tipis. Kontak yang
 * ikut masuk ke pita membuat kop satu kesatuan yang terisi, dan lebih
 * rendah daripada dua kotak itu bersama-sama, jadi isi surat mendapat
 * ruang lebih.
 *
 * ── TINGGI ──
 *
 * Tinggi pita dihitung dari isinya di kopCetak.ts dan dipasang sebagai
 * tinggi pasti. Halaman yang memakai kop menghitung sisa kertas dari
 * fungsi yang sama, jadi tinggi kop tidak boleh berubah karena isinya.
 *
 * Logo: berkas resmi di public/brand (varian untuk latar gelap). Pitanya
 * tidak menggambar ulang atau mewarnai ulang logo; ia hanya menyediakan
 * latar yang cukup gelap bagi varian itu.
 *
 * Warna pita digambar di dalam SVG (KonturCetak), bukan CSS, supaya pita
 * dan huruf putihnya ikut tercetak walau "Grafik latar" dimatikan.
 */
import { computed } from 'vue';
import KonturCetak from './KonturCetak.vue';
import { alamatKop, butirKop, SEBUTAN_EQOHSEE, tinggiKopPenuh, TINGGI_KOP_RINGKAS, type KontakKop } from '../../kopCetak';

const props = withDefaults(defineProps<{
  ringkas?: boolean;
  /** Jenis dokumen: "Kwitansi", "Surat penawaran". */
  judul: string;
  nomor: string;
  /** Penanda keadaan yang menentukan boleh tidaknya dokumen dikirim, mis. "Draf". */
  tanda?: string | null;
  /** Anak judul pada kop ringkas, mis. "Lanjutan". */
  anak?: string | null;
  kontak?: KontakKop | null;
}>(), {
  ringkas: false,
  tanda: null,
  anak: null,
  kontak: null,
});

const LATAR = '#0C3F39';

const butir = computed(() => butirKop(props.kontak));
const alamat = computed(() => alamatKop(props.kontak));
const tinggi = computed(() => tinggiKopPenuh(props.kontak));

/** Bagian kanvas kontur yang tampil; rasionya mengikuti pita (lebar kertas 210 mm), berpusat di bagian yang sama. */
const viewBox = computed(() => {
  const h = (1000 * tinggi.value) / 210;

  return `0 ${(461 - h / 2).toFixed(1)} 1000 ${h.toFixed(1)}`;
});
</script>

<template>
  <header v-if="!ringkas" class="ke">
    <div class="ke-pita" :style="{ height: `${tinggi}mm` }">
      <KonturCetak class="ke-latar" :view-box="viewBox" :latar="LATAR" warna="#B4D96A" :kekuatan="0.46" :teras="0.09"
                   :tebal="0.9" memudar="kanan" />

      <div class="ke-isi">
        <div class="ke-atas">
          <div class="ke-kiri">
            <img src="/brand/eqohsee-navbar-dark.svg" alt="EQOHSEE" class="ke-logo" width="917" height="165">
            <p class="ke-sebutan">{{ SEBUTAN_EQOHSEE }}</p>
          </div>

          <div class="ke-kanan">
            <p class="ke-jenis cp-display">{{ judul }}</p>
            <p class="ke-nomor">
              <span v-if="tanda" class="ke-tanda">{{ tanda }}</span>
              <span class="cp-mono">{{ nomor }}</span>
            </p>
          </div>
        </div>

        <dl v-if="butir.length" class="ke-kontak">
          <div v-for="b in butir" :key="b.label" class="ke-butir">
            <dt>{{ b.label }}</dt>
            <dd>{{ b.nilai }}</dd>
          </div>
        </dl>

        <p v-if="alamat" class="ke-alamat" :class="{ 'ke-alamat-sendiri': !butir.length }">
          <span class="ke-alamat-label">Kantor</span>{{ alamat }}
        </p>
      </div>
    </div>
  </header>

  <header v-else class="ke ke-ringkas" :style="{ height: `${TINGGI_KOP_RINGKAS}mm` }">
    <KonturCetak class="ke-latar" view-box="0 432 1000 66.7" warna="#0F4C45" :kekuatan="0.2" memudar="bawah" />
    <div class="ke-ringkas-isi">
      <img src="/brand/eqohsee-navbar-light.svg" alt="EQOHSEE" class="ke-logo-kecil" width="917" height="165">
      <p class="ke-anak">
        <span v-if="tanda" class="ke-tanda-terang">{{ tanda }}</span>
        <span>{{ judul }}</span>
        <span class="cp-mono ke-anak-nomor">{{ nomor }}</span>
        <span v-if="anak" class="ke-anak-pisah">{{ anak }}</span>
      </p>
    </div>
  </header>
</template>

<style scoped>
.ke {
  flex: 0 0 auto;
}

.ke-pita {
  position: relative;
  overflow: hidden;
  color: #fff;
}

.ke-latar {
  position: absolute;
  inset: 0;
  display: block;
  width: 100%;
  height: 100%;
}

/* Tinggi pita = 7 + 18,6 + 3,4 + 0,26 + 3 + 7,8 + 5 mm (kopCetak.ts, KOP). */
.ke-isi {
  position: relative;
  display: flex;
  flex-direction: column;
  height: 100%;
  padding: 7mm 20mm 5mm;
}

.ke-atas {
  display: flex;
  flex: 0 0 auto;
  justify-content: space-between;
  gap: 10mm;
  height: 18.6mm;
}

.ke-kiri {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  min-width: 0;
}

.ke-logo {
  display: block;
  width: 60mm;
  height: auto;
}

.ke-sebutan {
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: #C7DAD5;
  letter-spacing: .01em;
}

.ke-kanan {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  justify-content: flex-end;
  text-align: right;
}

.ke-jenis {
  font-weight: 800;
  font-size: 22pt;
  line-height: 9mm;
  letter-spacing: .02em;
  text-transform: uppercase;
  color: #fff;
}

.ke-nomor {
  display: flex;
  align-items: center;
  gap: 3mm;
  margin-top: 0.8mm;
  font-size: 10pt;
  line-height: 4.6mm;
  font-weight: 500;
  color: #D8E9B0;
}

/* Penanda keadaan (mis. Draf): kotak berbingkai, bukan pil berwarna. */
.ke-tanda {
  padding: 0.2mm 2mm;
  border: 0.3mm solid #fff;
  font-size: 7.5pt;
  line-height: 3.6mm;
  font-weight: 700;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: #fff;
}

/* Kontak berlabel di bawah garis tipis: label di atas, nilai di bawahnya. */
.ke-kontak {
  display: flex;
  flex: 0 0 auto;
  justify-content: space-between;
  gap: 8mm;
  margin-top: 3.4mm;
  padding-top: 3mm;
  border-top: 0.26mm solid rgba(255, 255, 255, .3);
}

.ke-butir dt {
  font-size: 7.5pt;
  line-height: 3.4mm;
  font-weight: 600;
  color: #9DBFB7;
}

.ke-butir dd {
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: #F2F7F5;
}

.ke-alamat {
  display: flex;
  gap: 3mm;
  margin-top: 1.8mm;
  font-size: 8.5pt;
  line-height: 4.4mm;
  color: #F2F7F5;
}

/* Tanpa baris kontak di atasnya, alamat memakai garis pemisahnya sendiri. */
.ke-alamat-sendiri {
  margin-top: 3.4mm;
  padding-top: 3mm;
  border-top: 0.26mm solid rgba(255, 255, 255, .3);
}

.ke-alamat-label {
  flex: 0 0 auto;
  font-size: 7.5pt;
  font-weight: 600;
  color: #9DBFB7;
}

/* Kop ringkas: kertas putih, logo kecil, nomor, dan garis halus. Seni kontur samar di tepi atas. */
.ke-ringkas {
  position: relative;
  overflow: hidden;
}

/* Tinggi 14 mm sudah termasuk garis 0,26 mm di dasarnya; garis berhenti di batas isi (20 mm), bukan di tepi kertas. */
.ke-ringkas-isi {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 100%;
  margin: 0 20mm;
  padding-top: 2mm;
  border-bottom: 0.26mm solid var(--garis);
}

.ke-logo-kecil {
  display: block;
  width: 30mm;
  height: auto;
}

.ke-anak {
  display: flex;
  align-items: baseline;
  gap: 3mm;
  font-size: 8pt;
  line-height: 4mm;
  color: var(--redam);
  text-align: right;
}

.ke-anak-nomor {
  color: var(--ink);
}

.ke-anak-pisah {
  padding-left: 3mm;
  border-left: 0.26mm solid var(--garis);
  color: var(--ink);
  font-weight: 600;
}

/* Penanda keadaan pada kertas putih: kotak berbingkai tinta, bukan pil berwarna. */
.ke-tanda-terang {
  padding: 0.1mm 1.8mm;
  border: 0.3mm solid var(--ink);
  font-size: 7pt;
  line-height: 3.4mm;
  font-weight: 700;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: var(--ink);
}
</style>
