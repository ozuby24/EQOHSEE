<script setup lang="ts">
/*
  Command Center SLA.

  Setiap tenggat regulasi yang sedang berjalan — lapor kecelakaan ke
  KaIT 2 × 24 jam, pemberitahuan awal KAPTK, jam kerja kemarin, laporan
  bulanan dan triwulan, masa berlaku MCU/kompetensi/izin, tenggat CAPA —
  dihitung ulang tiap kali halaman dibuka, urut dari yang paling
  mendesak. Penjadwal `statistik:pantau` memakai daftar yang sama untuk
  mengirim peringatan bertahap; riwayatnya ada di bawah.
*/
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import { n } from '../../energi';
import { namaBulan } from './bantu';
import './statistik.css';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const butir = computed<any[]>(() => props.butir ?? []);
const ringkas = computed(() => props.ringkas ?? { merah: 0, emas: 0, biru: 0, hijau: 0 });

const ATURAN: Record<string, string> = {
  lapor_kt: 'Lapor KaIT 2 × 24 jam', kaptk: 'Pemberitahuan awal KAPTK', manpower: 'Jam kerja harian',
  bulanan: 'Laporan bulanan', triwulan: 'Laporan triwulan', masa_mcu: 'Masa berlaku MCU',
  masa_kompetensi: 'Masa berlaku kompetensi', masa_izin: 'Masa berlaku izin', capa: 'Tenggat CAPA',
};
const PERAN: Record<string, string> = { ktt: 'KTT/PJO', hse: 'HSE', dokter: 'Dokter', admin: 'Admin site' };
const NADA: Record<string, string> = { merah: 'Kritis / terlambat', emas: 'Mendekati batas', biru: 'Berjalan', hijau: 'Aman' };

const saringNada = ref('');
const saringAturan = ref('');
const daftarAturan = computed(() => [...new Set(butir.value.map(b => b.aturan))]);
const tampil = computed(() => butir.value.filter(b => (!saringNada.value || b.nada === saringNada.value) && (!saringAturan.value || b.aturan === saringAturan.value)));

function sisa(jam: number | null) {
  if (jam === null || jam === undefined) return '—';
  const h = Math.abs(jam);
  const teks = h >= 48 ? `${Math.round(h / 24)} hari` : `${n(h, 1)} jam`;
  return jam < 0 ? `lewat ${teks}` : `${teks} lagi`;
}

/* Muat ulang daftar tiap 5 menit — halaman ini sering dibiarkan terbuka di ruang kendali. */
let jam: ReturnType<typeof setInterval> | null = null;
onMounted(() => { jam = setInterval(() => router.reload({ only: ['butir', 'ringkas', 'riwayat'] }), 5 * 60 * 1000); });
onBeforeUnmount(() => { if (jam) clearInterval(jam); });
</script>

<template>
  <Head title="Command Center SLA · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Compliance" aktif="_kepatuhan" :tambahan="props.halaman?.Compliance ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <section class="st-angka">
      <button v-for="k in ['merah', 'emas', 'biru', 'hijau']" :key="k" type="button" class="text-left" :class="{ 'ring-2 ring-teal-600': saringNada === k }" @click="saringNada = saringNada === k ? '' : k">
        <span class="inline-flex items-center gap-2"><i class="st-titik" :class="`st-${k}`" style="margin-top: 0" />{{ NADA[k] }}</span>
        <b class="num">{{ ringkas[k] ?? 0 }}</b>
        <small>{{ saringNada === k ? 'klik lagi untuk semua' : 'klik untuk menyaring' }}</small>
      </button>
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
      <Kartu judul="Tenggat berjalan" :ket="`${tampil.length} dari ${butir.length} butir — paling mendesak di atas`" ikon="bell-ring" warna="merah" rapat>
        <template #aksi>
          <label class="st-label">Aturan
            <select v-model="saringAturan" class="st-isian kecil">
              <option value="">Semua aturan</option>
              <option v-for="a in daftarAturan" :key="a" :value="a">{{ ATURAN[a] ?? a }}</option>
            </select>
          </label>
        </template>
        <ul class="divide-y divide-stone-100">
          <li v-for="b in tampil" :key="b.aturan + b.objek" class="flex gap-3 px-5 py-3">
            <i class="st-titik" :class="`st-${b.nada}`" />
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <p class="font-bold text-cam-ink">{{ b.judul }}</p>
                <span class="st-pita" :class="`st-${b.nada}`">{{ b.tahap }}</span>
                <span class="st-pita st-abu">{{ ATURAN[b.aturan] ?? b.aturan }}</span>
              </div>
              <p class="text-[12px] text-stone-600 mt-0.5">{{ b.pesan }}</p>
              <p class="text-[10.5px] text-stone-400 mt-0.5">
                <template v-if="b.perusahaan">{{ b.perusahaan }} · </template>{{ b.acuan }}
                <template v-if="(b.penerima ?? []).length"> · ke {{ b.penerima.map((p: string) => PERAN[p] ?? p).join(', ') }}</template>
              </p>
            </div>
            <div class="text-right shrink-0">
              <p class="num text-[12px] font-bold" :class="b.sisa_jam !== null && b.sisa_jam < 0 ? 'text-red-700' : 'text-stone-700'">{{ sisa(b.sisa_jam) }}</p>
              <p v-if="b.tenggat" class="text-[10.5px] text-stone-400 num">{{ b.tenggat }}</p>
              <Link v-if="b.tautan" :href="b.tautan" class="st-tautan text-[11px]">Tangani</Link>
            </div>
          </li>
          <li v-if="!tampil.length" class="st-kosong">Tidak ada tenggat pada saringan ini.</li>
        </ul>
      </Kartu>

      <div class="space-y-4">
        <Kartu judul="Kelengkapan data" :ket="`Sebelum laporan ${namaBulan(props.bulanLalu)} dikirim`" ikon="list-checks" warna="toska" rapat>
          <ul class="divide-y divide-stone-100">
            <li v-for="k in props.kelengkapan ?? []" :key="k.butir" class="flex items-start gap-3 px-5 py-2.5">
              <span class="st-pita" :class="k.baik ? 'st-hijau' : 'st-merah'">{{ k.baik ? '✓' : '!' }}</span>
              <div class="min-w-0 flex-1"><p class="text-[12.5px] font-bold text-cam-ink">{{ k.butir }}</p><p class="text-[11px] text-stone-500">{{ k.nilai }}</p></div>
              <Link v-if="k.tautan" :href="k.tautan" class="st-tautan text-[11px] shrink-0">Buka</Link>
            </li>
          </ul>
          <div class="px-5 pb-4 pt-2"><Link :href="`/statistik/periode?bulan=${props.bulanLalu}${props.perusahaan ? '&perusahaan=' + props.perusahaan : ''}`" class="eq-btn-lain inline-flex">Kunci & sahkan di halaman Periode</Link></div>
        </Kartu>

        <Kartu judul="PTPKKP" ket="Penilaian tingkat penerapan K3 — dikelola modul TPKKP" ikon="badge-check" warna="ungu">
          <div v-if="props.tpkkp" class="flex items-center justify-between gap-3">
            <div>
              <p class="text-[11px] font-bold text-stone-500">Tahun {{ props.tpkkp.tahun }} · {{ props.tpkkp.status }}</p>
              <p class="text-2xl font-black text-cam-ink num">{{ props.tpkkp.skor === null ? '—' : n(props.tpkkp.skor, 2) }}</p>
              <p class="text-[12px] text-stone-600">{{ props.tpkkp.kategori || 'Belum berkategori' }}</p>
            </div>
            <Link :href="props.tpkkp.tautan" class="eq-btn-lain">Buka TPKKP</Link>
          </div>
          <p v-else class="text-[12px] text-stone-500">Belum ada penilaian PTPKKP untuk perusahaan ini<template v-if="!props.perusahaan"> — pilih perusahaan terlebih dahulu</template>.</p>
        </Kartu>
      </div>
    </section>

    <Kartu judul="Riwayat peringatan" ket="Dikirim penjadwal setiap 15 menit — satu kali per tahap" ikon="history" warna="biru" rapat>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Waktu</th><th>Aturan</th><th>Tahap</th><th>Pesan</th><th class="text-right">Penerima</th></tr></thead>
          <tbody>
            <tr v-for="r in props.riwayat ?? []" :key="r.id">
              <td class="whitespace-nowrap num">{{ r.pada }}</td>
              <td>{{ ATURAN[r.aturan] ?? r.aturan }}</td>
              <td><span class="st-pita" :class="`st-${r.nada}`">{{ r.tahap }}</span></td>
              <td class="text-[12px]">{{ r.pesan }}</td>
              <td class="text-right num">{{ r.penerima ?? 0 }}</td>
            </tr>
            <tr v-if="!(props.riwayat ?? []).length"><td colspan="5" class="st-kosong">Belum ada peringatan terkirim.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>
  </div>
</template>
