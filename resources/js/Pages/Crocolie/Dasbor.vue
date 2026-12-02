<script setup lang="ts">
/*
  Dashboard Crocolie Garage — ringkasan kerja hari ini.

  Urutan bacanya sama dengan panel admin Crocolie: yang harus dikemas
  dan dikirim lebih dulu, baru omzet, drop berikutnya, sell-through drop
  72 jam, stok yang mengendap, dan merek yang paling cepat laku.
*/
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Panggung from '../../Components/Energi/Panggung.vue';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Donat from '../../Grafik/Donat.vue';
import Kolom from '../../Grafik/Kolom.vue';
import Batang from '../../Grafik/Batang.vue';
import { n, rp } from '../../energi';

const props = propHalaman();
const d = computed(() => props.dasbor ?? {});
const k = computed(() => d.value.kartu ?? {});

const stat = computed(() => [
  { label: 'Perlu dikemas', nilai: n(k.value.antreanKemas, 0), satuan: 'pesanan', ikon: 'package', catatan: `${n(k.value.siapKirim, 0)} siap kirim · ${n(k.value.dikirim, 0)} dalam perjalanan` },
  { label: 'Omzet bulan ini', nilai: rp(k.value.omzetBulanIni), ikon: 'banknote', catatan: `30 hari ${rp(k.value.omzet30)} · ${n(k.value.pesananBulanIni, 0)} pesanan` },
  { label: 'Barang tayang', nilai: n(k.value.tersedia, 0), satuan: 'barang', ikon: 'tag',
    catatan: `Nilai stok ${rp(k.value.nilaiStok)}${k.value.terjadwal ? ` · ${n(k.value.terjadwal, 0)} menunggu drop` : ''} · ${n(k.value.draf, 0)} draf` },
  { label: 'Komplain terbuka', nilai: n(k.value.komplainTerbuka, 0), ikon: 'shield-alert', catatan: k.value.mengendap ? `${k.value.mengendap} barang mengendap > 30 hari` : 'Tidak ada stok mengendap' },
]);
const lencana = computed(() => [
  ...(k.value.menungguBayar ? [`${k.value.menungguBayar} menunggu bayar`] : []),
  `${n(k.value.terjual, 0)} barang terjual`,
  ...(d.value.dropBerikutnya ? [`Drop berikutnya ${new Date(d.value.dropBerikutnya.rilis.replace(' ', 'T')).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}`] : []),
]);
const harian = computed(() => d.value.harian ?? { label: [], nilai: [] });
const status = computed(() => (d.value.statusPesanan ?? []).map((s: any) => ({ label: s.label, nilai: s.nilai, url: '/crocolie/pesanan' })));
const merek = computed(() => (d.value.merek ?? []).map((m: any) => ({ label: m.label, nilai: m.nilai })));
const WARNA_GRADE: Record<string, string> = { 'Grade A+': '#3F8F5E', 'Grade A': '#4AA3A3', 'Grade B': '#C99A2E', 'Grade C': '#B4534F' };
const grade = computed(() => (d.value.grade ?? []).map((g: any) => ({ ...g, warna: WARNA_GRADE[g.label] })));
const tglWaktu = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');

const akses = [
  { slug: 'antrean', label: 'Antrean Pesanan', ket: 'Kemas, kirim, tuntaskan', ikon: 'package' },
  { slug: 'barang', label: 'Barang', ket: 'Upload & tayangkan', ikon: 'tag' },
  { slug: 'drop', label: 'Drop', ket: 'Jadwal rilis', ikon: 'calendar-clock' },
  { slug: 'komplain', label: 'Komplain', ket: 'Jendela 2×24 jam', ikon: 'shield-alert' },
  { slug: 'voucher', label: 'Voucher', ket: 'Potongan & kuota', ikon: 'percent' },
  { slug: 'pelanggan', label: 'Pelanggan', ket: 'Ukuran Saya & catatan', ikon: 'users' },
];
</script>

<template>
  <Head title="Crocolie Garage — Dashboard" />
  <div class="space-y-5">
    <section class="flex flex-wrap items-center justify-end gap-3">
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Panggung tema="crocolie" judul="Preloved terkurasi, satu-satunya" :sub="`Crocolie Garage · ${props.namaPerusahaan}`" :stat="stat" :lencana="lencana">
      <template #aksi><Link href="/crocolie/antrean" class="cr-panggung-btn">Buka antrean</Link></template>
    </Panggung>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
      <KartuGrafik judul="Omzet 14 hari" catatan="Pesanan yang sudah dibayar, per hari pesanannya dibuat" :angka="rp(k.omzet30) + ' / 30 hari'">
        <Kolom :label="harian.label" :deret="[{ nama: 'Omzet (Rp)', nilai: harian.nilai, warna: '#8E5468' }]" :tinggi="210" />
      </KartuGrafik>
      <KartuGrafik judul="Pesanan per status" catatan="Klik untuk membuka daftar pesanan">
        <Batang v-if="status.length" :baris="status" satuan="pesanan" apa-adanya />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada pesanan.</p>
      </KartuGrafik>
    </section>

    <section class="grid gap-4 xl:grid-cols-3 items-start">
      <Kartu judul="Drop" ket="Sell-through = barang terjual dalam 72 jam sejak rilis" ikon="calendar-clock" warna="mawar" rapat class="xl:col-span-2">
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px] cr-tabel">
            <thead><tr><th>Drop</th><th>Rilis</th><th class="text-right">Barang</th><th class="text-right">Laku</th><th class="text-right">Sell-through 72 jam</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
              <tr v-for="x in d.drop ?? []" :key="x.nama">
                <td><b class="text-cam-ink">{{ x.nama }}</b><span v-if="!x.sudahRilis" class="cr-jadwal">terjadwal</span></td>
                <td class="whitespace-nowrap">{{ tglWaktu(x.rilis) }}</td>
                <td class="text-right num">{{ x.barang }}</td>
                <td class="text-right num">{{ x.terjual }}</td>
                <td class="text-right num font-bold">{{ x.sellThrough === null ? '—' : n(x.sellThrough, 1) + '%' }}</td>
              </tr>
              <tr v-if="!(d.drop ?? []).length"><td colspan="5" class="px-5 py-6 text-center text-stone-400">Belum ada drop. <Link href="/crocolie/drop" class="underline">Jadwalkan drop</Link></td></tr>
            </tbody>
          </table>
        </div>
      </Kartu>
      <KartuGrafik judul="Stok tayang per grade" catatan="Komposisi kondisi barang yang sedang dijual">
        <Donat v-if="grade.length" :bagian="grade" :tengah="n(k.tersedia, 0)" tengah-label="barang" />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada barang tayang.</p>
      </KartuGrafik>
    </section>

    <section class="grid gap-4 xl:grid-cols-2 items-start">
      <Kartu judul="Stok mengendap" :ket="`Tayang lebih dari 30 hari tanpa terjual · ${n(k.mengendap, 0)} barang`" ikon="hourglass" warna="amber" rapat>
        <ul class="divide-y divide-stone-100 text-[12.5px]">
          <li v-for="p in d.mengendap ?? []" :key="p.sku" class="px-5 py-2.5 flex items-center justify-between gap-3">
            <span><b class="text-cam-ink">{{ p.sku }}</b> · {{ p.nama }}</span>
            <span class="text-right whitespace-nowrap"><b class="num">{{ rp(p.harga) }}</b><span class="block text-[11px] text-stone-500">{{ p.hari }} hari</span></span>
          </li>
          <li v-if="!(d.mengendap ?? []).length" class="px-5 py-6 text-center text-stone-400">Tidak ada stok mengendap.</li>
        </ul>
      </Kartu>
      <KartuGrafik judul="Merek terlaris" catatan="Jumlah barang terjual per merek">
        <Batang v-if="merek.length" :baris="merek" satuan="barang" />
        <p v-else class="text-[12px] text-stone-400 py-6 text-center">Belum ada barang terjual.</p>
      </KartuGrafik>
    </section>

    <section>
      <h2 class="text-[15px] font-black text-cam-ink mb-2">Akses cepat</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="a in akses" :key="a.slug" :href="`/crocolie/${a.slug}`" class="cr-akses">
          <span class="cr-akses-ikon"><Ikon :nama="a.ikon" :ukuran="18" /></span>
          <span><b class="block text-[13px] text-cam-ink">{{ a.label }}</b><span class="text-[11.5px] text-stone-500">{{ a.ket }}</span></span>
        </Link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.cr-panggung-btn { padding: 6px 13px; border-radius: 999px; background: #fff; color: #5E3447; font-size: 12px; font-weight: 800; }
.cr-tabel thead th { text-align: left; font-size: 11px; font-weight: 700; color: #78716C; padding: 8px 12px; background: #FAFAF9; white-space: nowrap; }
.cr-tabel thead th.text-right { text-align: right; }
.cr-tabel td { padding: 9px 12px; vertical-align: top; }
.cr-tabel th:first-child, .cr-tabel td:first-child { padding-left: 20px; }
.cr-jadwal { margin-left: 6px; font-size: 10.5px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: #FBEAF0; color: #8E2F52; }
.cr-akses { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; transition: border-color .15s, transform .15s; }
.cr-akses:hover { border-color: #A86A7B; transform: translateY(-1px); }
.cr-akses-ikon { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; background: #FBEAF0; color: #8E5468; flex: none; }
:root[data-tema="gelap"] .cr-tabel thead th { background: #20272B; color: #93A1A8; }
:root[data-tema="gelap"] .cr-akses { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .cr-akses-ikon { background: #2A1D24; color: #E9AEB8; }
</style>
