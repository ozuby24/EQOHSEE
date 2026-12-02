<script setup lang="ts">
/*
  Studio Iklan Crocolie — kartu LinkedIn dari katalog toko.

  Barang yang ditawarkan hanya yang punya foto (sisi Depan menjadi
  gambarnya) dan masih Tersedia atau Draf: mengiklankan barang yang sudah
  terjual hanya mengundang pesan kecewa. Kartu Drop mengambil barang yang
  tercatat di drop itu; voucher aktif dapat ditempel sebagai pita kode.
*/
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import StudioIklan from '../../Components/Aplikasi/StudioIklan.vue';
import { formatDari, rupiah, siapkanHuruf, type KunciFormat } from '../../iklan/kanvas';
import { caption, gambarIklan, judulDraf, NADA, PALET, TEMPLAT, waktuRilis, type DataIklan, type Drop, type KunciTemplat, type Nada, type Produk, type Voucher } from '../../iklan/crocolie';
import { n } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const produk = computed<Produk[]>(() => props.produk ?? []);
const daftarDrop = computed<Drop[]>(() => props.drop ?? []);
const daftarVoucher = computed<Voucher[]>(() => props.voucher ?? []);
const kueriPerusahaan = computed(() => (props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''));
const SIMPAN = 'eqohsee.iklan.crocolie';

const tersedia = computed(() => produk.value.filter(p => p.status === 'Tersedia'));
const dropAwal = daftarDrop.value.find(d => d.akanDatang) ?? daftarDrop.value[0] ?? null;
const pilih = reactive({
  templat: 'pilihan' as KunciTemplat,
  format: 'potret' as KunciFormat,
  palet: 'mauve',
  sku: (tersedia.value.slice().sort((a, b) => b.harga - a.harga)[0]?.sku ?? produk.value[0]?.sku ?? '') as string,
  drop: (dropAwal?.nama ?? '') as string,
  koleksi: tersedia.value.slice(0, 6).map(p => p.sku) as string[],
  voucher: '',
  judul: '',
  kontak: '',
  toko: '',
  nada: 'profesional' as Nada,
});
const saringKategori = ref('');
const cari = ref('');

const barang = computed(() => produk.value.find(p => p.sku === pilih.sku) ?? null);
const drop = computed(() => daftarDrop.value.find(d => d.nama === pilih.drop) ?? null);
const isiDrop = computed(() => produk.value.filter(p => p.drop === pilih.drop));
const koleksi = computed(() => pilih.koleksi.map(s => produk.value.find(p => p.sku === s)).filter(Boolean) as Produk[]);
const voucher = computed(() => daftarVoucher.value.find(v => v.kode === pilih.voucher) ?? null);
const kategori = computed(() => [...new Set(produk.value.map(p => p.kategori).filter(Boolean))] as string[]);
const daftarPilih = computed(() => produk.value.filter(p => (!saringKategori.value || p.kategori === saringKategori.value)
  && (!cari.value || `${p.sku} ${p.nama} ${p.merek ?? ''}`.toLowerCase().includes(cari.value.toLowerCase()))));

const data = computed<DataIklan>(() => ({
  templat: pilih.templat, palet: PALET.find(p => p.kunci === pilih.palet) ?? PALET[0], toko: pilih.toko.trim() || app.value.nama,
  produk: barang.value, koleksi: pilih.templat === 'drop' ? (isiDrop.value.length ? isiDrop.value : koleksi.value) : koleksi.value,
  drop: drop.value ? { ...drop.value, barang: drop.value.barang || isiDrop.value.length } : null,
  voucher: voucher.value, judul: pilih.judul, kontak: pilih.kontak, grade: props.grade ?? {},
}));

/* ---------- gambar ---------- */
const studio = ref<InstanceType<typeof StudioIklan> | null>(null);
const sibuk = ref(false);
const peringatan = ref<string | null>(null);
let giliran = 0;
let tunda: ReturnType<typeof setTimeout> | null = null;
async function gambar() {
  const nomor = ++giliran;
  const tujuan = studio.value?.kanvas;
  if (!tujuan) return;
  sibuk.value = true;
  const f = formatDari(pilih.format);
  const bayangan = document.createElement('canvas');
  bayangan.width = f.w; bayangan.height = f.h;
  const ctx = bayangan.getContext('2d');
  if (!ctx) return;
  await siapkanHuruf();
  let catatan: string | null = null;
  try { catatan = await gambarIklan(ctx, f.w, f.h, data.value); } catch { catatan = 'Kartu gagal digambar — coba barang lain.'; }
  if (nomor !== giliran) return;
  tujuan.width = f.w; tujuan.height = f.h;
  tujuan.getContext('2d')?.drawImage(bayangan, 0, 0);
  peringatan.value = catatan;
  sibuk.value = false;
}
function jadwalkan() { if (tunda) clearTimeout(tunda); tunda = setTimeout(() => void gambar(), 140); }
watch(() => [pilih.templat, pilih.format, pilih.palet, pilih.sku, pilih.drop, pilih.koleksi.join(','), pilih.voucher, pilih.judul, pilih.kontak, pilih.toko], jadwalkan);
onMounted(() => {
  try {
    const s = JSON.parse(localStorage.getItem(SIMPAN) ?? '{}');
    pilih.kontak = s.kontak ?? '';
    pilih.toko = s.toko ?? '';
  } catch { /* penyimpanan peramban ditutup */ }
  tulisUlang();
  void gambar();
});
watch(() => [pilih.kontak, pilih.toko], () => { try { localStorage.setItem(SIMPAN, JSON.stringify({ kontak: pilih.kontak, toko: pilih.toko })); } catch { /* abaikan */ } });

/* ---------- caption ---------- */
const teksCaption = ref('');
const diubah = ref(false);
function tulisUlang() { teksCaption.value = caption(data.value, pilih.nada); diubah.value = false; }
function ubahCaption(v: string) { teksCaption.value = v; diubah.value = true; }
watch(() => [pilih.templat, pilih.nada], tulisUlang);
watch(() => [pilih.sku, pilih.drop, pilih.koleksi.join(','), pilih.voucher, pilih.judul, pilih.kontak, pilih.toko], () => { if (!diubah.value) tulisUlang(); });

function klikBarang(p: Produk) {
  if (pilih.templat === 'pilihan') { pilih.sku = p.sku; return; }
  const i = pilih.koleksi.indexOf(p.sku);
  if (i >= 0) pilih.koleksi.splice(i, 1);
  else if (pilih.koleksi.length < 6) pilih.koleksi.push(p.sku);
  else pilih.koleksi.splice(0, 1, p.sku);
}
const aktif = (p: Produk) => (pilih.templat === 'pilihan' ? pilih.sku === p.sku : pilih.koleksi.includes(p.sku));
const judulOtomatis = computed(() => judulDraf({ ...data.value, judul: '' }));

/* ---------- simpan draf ---------- */
const menyimpan = ref(false);
function simpan() {
  menyimpan.value = true;
  const hariIni = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  router.post(`/crocolie/data/iklan${kueriPerusahaan.value}`, {
    tanggal: hariIni, judul: judulDraf(data.value).slice(0, 150), saluran: 'LinkedIn',
    templat: TEMPLAT.find(t => t.kunci === pilih.templat)?.nama ?? 'Lainnya', drop: pilih.templat === 'drop' ? (drop.value?.nama ?? null) : null,
    caption: teksCaption.value.slice(0, 3000), status: 'Draf',
  }, { preserveScroll: true, preserveState: true, onFinish: () => { menyimpan.value = false; } });
}
const namaBerkas = computed(() => `iklan-${(pilih.toko.trim() || app.value.nama).toLowerCase().replace(/[^a-z0-9]+/g, '-')}-${pilih.templat}-${formatDari(pilih.format).w}x${formatDari(pilih.format).h}.png`);
</script>

<template>
  <Head title="Studio Iklan · Crocolie" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Promosi" aktif="_studio" :tambahan="props.halaman?.Promosi ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <StudioIklan ref="studio" v-model:templat-aktif="pilih.templat" v-model:format-aktif="pilih.format" v-model:nada="pilih.nada"
                 :caption="teksCaption" :templat="TEMPLAT" :daftar-nada="NADA" :sibuk="sibuk" :peringatan="peringatan"
                 :pengirim="pilih.toko.trim() || app.nama" :nama-berkas="namaBerkas" :bisa-simpan="!!props.izin?.tambah" :menyimpan="menyimpan"
                 :warna="(PALET.find(p => p.kunci === pilih.palet) ?? PALET[0]).gelap"
                 @update:caption="ubahCaption" @buat-ulang="tulisUlang" @simpan="simpan">
      <template #kendali>
        <div>
          <p class="sc-label">Warna</p>
          <div class="flex flex-wrap gap-2">
            <button v-for="p in PALET" :key="p.kunci" type="button" class="sc-palet" :class="{ aktif: pilih.palet === p.kunci }" :title="p.nama" :aria-label="p.nama" @click="pilih.palet = p.kunci">
              <i :style="{ background: p.gelap }" /><i :style="{ background: p.kertas }" /><i :style="{ background: p.aksen }" />
            </button>
          </div>
        </div>

        <template v-if="pilih.templat === 'drop'">
          <label class="block"><span class="sc-label block">Drop</span>
            <select v-model="pilih.drop" class="sc-input">
              <option v-for="d in daftarDrop" :key="d.nama" :value="d.nama">#{{ d.nomor }} {{ d.nama }} · {{ waktuRilis(d.rilis)?.hari ?? '—' }}{{ d.akanDatang ? ' (akan datang)' : '' }}</option>
            </select>
            <span class="sc-ket">{{ isiDrop.length }} barang tercatat di drop ini{{ isiDrop.length ? '' : ' — kolase memakai pilihan Koleksi' }}.</span>
          </label>
          <label class="block"><span class="sc-label block">Voucher (opsional)</span>
            <select v-model="pilih.voucher" class="sc-input">
              <option value="">— tanpa voucher —</option>
              <option v-for="v in daftarVoucher" :key="v.kode" :value="v.kode">{{ v.kode }} · {{ v.jenis === 'Persen' ? `${v.nilai}%` : rupiah(v.nilai) }}</option>
            </select>
          </label>
        </template>

        <div v-if="pilih.templat !== 'drop' || !isiDrop.length">
          <p class="sc-label">{{ pilih.templat === 'pilihan' ? 'Barang' : `Barang di kartu (${pilih.koleksi.length}/6)` }}</p>
          <div class="flex gap-2 mb-2">
            <input v-model="cari" type="search" class="sc-input" placeholder="Cari SKU atau nama" aria-label="Cari barang" />
            <select v-model="saringKategori" class="sc-input w-auto" aria-label="Kategori"><option value="">Semua</option><option v-for="k in kategori" :key="k">{{ k }}</option></select>
          </div>
          <div class="sc-barang">
            <button v-for="p in daftarPilih" :key="p.sku" type="button" :class="{ aktif: aktif(p) }" :title="`${p.sku} · ${p.nama}`" @click="klikBarang(p)">
              <img v-if="p.foto" :src="p.foto" :alt="p.nama" loading="lazy" />
              <em v-if="pilih.templat !== 'pilihan' && pilih.koleksi.includes(p.sku)">{{ pilih.koleksi.indexOf(p.sku) + 1 }}</em>
              <small>{{ p.status === 'Draf' ? 'Draf · ' : '' }}{{ n(p.harga / 1000, 0) }}rb</small>
            </button>
          </div>
          <span v-if="!produk.length" class="sc-ket">Belum ada barang berfoto. <Link :href="`/crocolie/galeri${kueriPerusahaan}`" class="underline">Unggah di Galeri Produk</Link></span>
          <div v-if="pilih.templat === 'pilihan' && barang" class="sc-rinci">
            <b>{{ barang.nama }}</b>
            <span>{{ barang.sku }} · {{ barang.ukuran_label || '—' }} · Rp {{ n(barang.harga, 0) }}</span>
            <span v-if="barang.grade"><Lencana :nilai="barang.grade" :nada="app.lencana" /> {{ props.grade?.[barang.grade] }}{{ barang.catatan_cacat ? ` · ${barang.catatan_cacat}` : '' }}</span>
          </div>
        </div>

        <label class="block"><span class="sc-label block">Judul kartu</span>
          <input v-model="pilih.judul" class="sc-input" maxlength="80" :placeholder="judulOtomatis" />
          <span class="sc-ket">Kosongkan untuk judul otomatis dari data.</span>
        </label>
        <div class="grid grid-cols-2 gap-2">
          <label class="block"><span class="sc-label block">Nama toko</span><input v-model="pilih.toko" class="sc-input" maxlength="40" :placeholder="app.nama" /></label>
          <label class="block"><span class="sc-label block">Kontak</span><input v-model="pilih.kontak" class="sc-input" maxlength="50" placeholder="@akuntoko · WA" /></label>
        </div>
      </template>
    </StudioIklan>

    <section v-if="(props.iklan ?? []).length" class="sc-riwayat">
      <div class="flex items-center justify-between gap-2 mb-2">
        <p class="text-[13px] font-black text-cam-ink">Konten iklan terakhir</p>
        <Link :href="`/crocolie/konten-iklan${kueriPerusahaan}`" class="eq-btn-mini">Semua konten & hasil</Link>
      </div>
      <table class="w-full text-[12.5px]">
        <thead><tr><th>Tanggal</th><th>Judul</th><th>Templat</th><th>Status</th><th class="text-right">Tayangan</th><th class="text-right">Klik</th><th class="text-right">Pesanan</th><th class="text-right">CTR</th></tr></thead>
        <tbody>
          <tr v-for="r in props.iklan" :key="r.id">
            <td class="num">{{ r.tanggal }}</td><td>{{ r.judul }}</td><td>{{ r.templat || '—' }}</td><td><Lencana :nilai="r.status" :nada="app.lencana" /></td>
            <td class="num text-right">{{ r.tayangan !== null ? n(r.tayangan, 0) : '—' }}</td><td class="num text-right">{{ r.klik !== null ? n(r.klik, 0) : '—' }}</td>
            <td class="num text-right">{{ r.pesanan ?? '—' }}</td><td class="num text-right">{{ r.ctr !== null ? `${n(r.ctr, 2)}%` : '—' }}</td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<style scoped>
.sc-label { display: block; font-size: 11.5px; font-weight: 800; color: #57534E; margin-bottom: 5px; }
.sc-ket { display: block; margin-top: 5px; font-size: 11.5px; color: #78716C; line-height: 1.4; }
.sc-input { width: 100%; border: 1px solid #E7DDE2; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; color: #1C1917; min-width: 0; }
.sc-palet { display: inline-flex; padding: 3px; border-radius: 10px; border: 2px solid transparent; }
.sc-palet i { width: 13px; height: 26px; }
.sc-palet i:first-child { border-radius: 6px 0 0 6px; } .sc-palet i:last-child { border-radius: 0 6px 6px 0; }
.sc-palet.aktif { border-color: #9D4E6E; }
.sc-barang { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; max-height: 300px; overflow-y: auto; }
.sc-barang button { position: relative; aspect-ratio: 4 / 5; border-radius: 10px; overflow: hidden; background: #F6EEF1; border: 2px solid transparent; }
.sc-barang button.aktif { border-color: #9D4E6E; box-shadow: 0 0 0 2px rgba(157, 78, 110, .25); }
.sc-barang img { width: 100%; height: 100%; object-fit: contain; padding: 6%; }
.sc-barang em { position: absolute; top: 4px; left: 4px; width: 20px; height: 20px; border-radius: 999px; background: #9D4E6E; color: #fff; font-size: 11px; font-weight: 900; font-style: normal; display: flex; align-items: center; justify-content: center; }
.sc-barang small { position: absolute; left: 4px; right: 4px; bottom: 4px; padding: 1px 5px; border-radius: 999px; background: rgba(58, 30, 43, .78); color: #fff; font-size: 9.5px; font-weight: 700; text-align: center; }
.sc-rinci { margin-top: 8px; padding: 9px 11px; border-radius: 12px; background: #FBF6F8; display: flex; flex-direction: column; gap: 3px; font-size: 12px; color: #5B4450; }
.sc-rinci b { color: #2A1620; font-size: 13px; }
.sc-riwayat { background: #fff; border: 1px solid #EFE6EA; border-radius: 18px; padding: 14px 16px; overflow-x: auto; }
.sc-riwayat th { text-align: left; font-size: 11px; font-weight: 800; color: #8A7480; padding: 6px 8px; border-bottom: 1px solid #F6EEF1; }
.sc-riwayat td { padding: 7px 8px; border-bottom: 1px solid #FBF6F8; color: #1C1917; }
:root[data-tema="gelap"] .sc-input { background: #20272B; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .sc-riwayat, :root[data-tema="gelap"] .sc-rinci { background: #1F1A1D; border-color: #3A2F34; }
:root[data-tema="gelap"] .sc-riwayat td { color: #EADDE3; border-color: #3A2F34; }
:root[data-tema="gelap"] .sc-label { color: #C9B8C0; }
</style>
