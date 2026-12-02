<script setup lang="ts">
/*
  Galeri Produk Crocolie — foto setiap barang per sisi.

  Barang preloved dijual dari fotonya: pembeli thrift memeriksa label,
  tekstur, dan cacat sebelum checkout, dan komplain "barang tidak sesuai
  foto" paling mudah ditolak kalau cacatnya memang sudah difoto. Karena
  itu galeri ini menandai dua kekurangan yang juga ditahan aturan tayang
  (AC-08): barang tanpa foto Depan, dan barang grade B/C tanpa foto
  cacat, tekstur, atau detail.
*/
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { rupiah } from '../../iklan/kanvas';
import { perkecil, ukuranBerkas } from '../../iklan/unggah';

type Foto = { id: number; url: string | null; jenis: string; urutan: number | null; keterangan: string | null };
type Produk = { id: number; sku: string; nama: string; merek: string | null; kategori: string | null; ukuran_label: string | null; grade: string | null;
  harga: number; status: string; drop: string | null; foto: Foto[] };

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const produk = computed<Produk[]>(() => props.produk ?? []);
const kueriPerusahaan = computed(() => (props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''));

const tanpaDepan = (p: Produk) => !p.foto.some(f => f.jenis === 'Depan');
const tanpaCacat = (p: Produk) => ['B', 'C'].includes(p.grade ?? '') && !p.foto.some(f => ['Cacat', 'Tekstur', 'Detail'].includes(f.jenis));
const sampul = (p: Produk) => p.foto.find(f => f.jenis === 'Depan') ?? p.foto[0] ?? null;

const status = ref('');
const kurang = ref(false);
const cari = ref('');
const tersaring = computed(() => produk.value.filter(p => (!status.value || p.status === status.value) && (!kurang.value || tanpaDepan(p) || tanpaCacat(p))
  && (!cari.value || `${p.sku} ${p.nama} ${p.merek ?? ''}`.toLowerCase().includes(cari.value.toLowerCase()))));
const jumlah = computed(() => ({
  semua: produk.value.length,
  foto: produk.value.reduce((a, p) => a + p.foto.length, 0),
  tanpaDepan: produk.value.filter(tanpaDepan).length,
  tanpaCacat: produk.value.filter(tanpaCacat).length,
}));
const perStatus = computed(() => (props.status as string[]).filter(s => s !== 'Arsip').map(s => ({ s, n: produk.value.filter(p => p.status === s).length })).filter(x => x.n));

/* ---------- lihat ---------- */
const lihat = ref<{ p: Produk; i: number } | null>(null);
const fotoLihat = computed(() => (lihat.value ? lihat.value.p.foto[lihat.value.i] ?? null : null));
function geser(arah: number) {
  if (!lihat.value) return;
  const n = lihat.value.p.foto.length;
  lihat.value = { p: lihat.value.p, i: (lihat.value.i + arah + n) % n };
}
function tombol(e: KeyboardEvent) {
  if (!lihat.value) return;
  if (e.key === 'Escape') lihat.value = null;
  if (e.key === 'ArrowRight') geser(1);
  if (e.key === 'ArrowLeft') geser(-1);
}
window.addEventListener('keydown', tombol);
onBeforeUnmount(() => window.removeEventListener('keydown', tombol));

const { dialog, tanya, batal, lanjut } = useDialog();
async function hapus(f: Foto, p: Produk) {
  if (!await tanya({ judul: `Hapus foto ${f.jenis} ${p.sku}?`, pesan: 'Berkas fotonya ikut dihapus dari server.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(`/crocolie/data/foto/${f.id}${kueriPerusahaan.value}`, { preserveScroll: true, onSuccess: () => { lihat.value = null; } });
}

/* ---------- unggah ---------- */
const untuk = ref<Produk | null>(null);
const form = useForm<{ produk: string; jenis: string; keterangan: string; foto: File[] }>({ produk: '', jenis: 'Depan', keterangan: '', foto: [] });
const pratinjau = reactive<{ url: string; ukuran: number }[]>([]);
const menyiapkan = ref(false);
function bukaUnggah(p: Produk) {
  untuk.value = p;
  form.clearErrors();
  form.produk = p.sku;
  form.jenis = tanpaDepan(p) ? 'Depan' : (tanpaCacat(p) ? 'Cacat' : 'Detail');
}
function tutupUnggah() {
  pratinjau.forEach(x => URL.revokeObjectURL(x.url));
  pratinjau.splice(0);
  form.reset();
  untuk.value = null;
}
async function pilihFoto(daftar: FileList | null) {
  if (!daftar?.length) return;
  menyiapkan.value = true;
  for (const f of [...daftar].slice(0, props.maksSekali - form.foto.length)) {
    const kecil = await perkecil(f);
    form.foto.push(kecil);
    pratinjau.push({ url: URL.createObjectURL(kecil), ukuran: kecil.size });
  }
  menyiapkan.value = false;
}
const galatForm = computed(() => Object.values(form.errors).filter(Boolean));
function kirim() {
  form.post(`/crocolie/galeri${kueriPerusahaan.value}`, { forceFormData: true, preserveScroll: true, onSuccess: () => tutupUnggah() });
}
onBeforeUnmount(() => pratinjau.forEach(x => URL.revokeObjectURL(x.url)));
</script>

<template>
  <Head title="Galeri Produk · Crocolie" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Barang" aktif="_galeri" :tambahan="props.halaman?.Barang ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <section class="gp-angka" aria-label="Ringkasan foto">
      <div><b class="num">{{ jumlah.semua }}</b><span>barang di galeri</span></div>
      <div><b class="num">{{ jumlah.foto }}</b><span>foto tersimpan</span></div>
      <div :class="{ awas: jumlah.tanpaDepan }"><b class="num">{{ jumlah.tanpaDepan }}</b><span>tanpa foto Depan</span></div>
      <div :class="{ awas: jumlah.tanpaCacat }"><b class="num">{{ jumlah.tanpaCacat }}</b><span>grade B/C tanpa foto cacat</span></div>
    </section>

    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Saring barang">
      <button type="button" class="gp-chip" :class="{ aktif: !status }" @click="status = ''">Semua</button>
      <button v-for="x in perStatus" :key="x.s" type="button" class="gp-chip" :class="{ aktif: status === x.s }" @click="status = status === x.s ? '' : x.s">{{ x.s }} <b>{{ x.n }}</b></button>
      <button type="button" class="gp-chip" :class="{ aktif: kurang }" :aria-pressed="kurang" @click="kurang = !kurang">Foto kurang</button>
      <span class="flex-1" />
      <input v-model="cari" type="search" class="gp-input w-60" placeholder="Cari SKU, nama, merek" aria-label="Cari barang" />
    </div>

    <div class="gp-grid">
      <article v-for="p in tersaring" :key="p.id" class="gp-kartu">
        <button type="button" class="gp-sampul" :disabled="!p.foto.length" :aria-label="`Lihat foto ${p.nama}`" @click="lihat = { p, i: Math.max(0, p.foto.indexOf(sampul(p)!)) }">
          <img v-if="sampul(p)?.url" :src="sampul(p)!.url!" :alt="p.nama" loading="lazy" />
          <span v-else class="gp-hampa"><Ikon nama="camera" :ukuran="26" />Belum ada foto</span>
          <span class="gp-sku">{{ p.sku }}</span>
          <span v-if="p.foto.length > 1" class="gp-jumlah">{{ p.foto.length }} foto</span>
        </button>
        <div class="gp-isi">
          <p class="gp-nama" :title="p.nama">{{ p.nama }}</p>
          <p class="gp-sub">{{ [p.merek, p.ukuran_label].filter(Boolean).join(' · ') }}</p>
          <div class="flex items-center justify-between gap-2 mt-1">
            <b class="gp-harga num">{{ rupiah(p.harga) }}</b>
            <span class="flex gap-1"><Lencana v-if="p.grade" :nilai="p.grade" :nada="app.lencana" /><Lencana :nilai="p.status" :nada="app.lencana" /></span>
          </div>
          <div v-if="p.foto.length > 1" class="gp-sisi">
            <button v-for="(f, i) in p.foto.slice(0, 5)" :key="f.id" type="button" :title="f.jenis" @click="lihat = { p, i }">
              <img v-if="f.url" :src="f.url" :alt="`${p.sku} ${f.jenis}`" loading="lazy" />
            </button>
          </div>
          <p v-if="tanpaDepan(p) && p.status === 'Tersedia'" class="gp-awas">Tayang tanpa foto Depan</p>
          <p v-else-if="tanpaCacat(p)" class="gp-awas">Grade {{ p.grade }} perlu foto cacat/tekstur</p>
          <button v-if="izin.tambah" type="button" class="gp-tambah" @click="bukaUnggah(p)">+ Foto</button>
        </div>
      </article>
    </div>
    <div v-if="!tersaring.length" class="gp-kosong">
      {{ produk.length ? 'Tidak ada barang yang cocok dengan saringan.' : 'Belum ada barang.' }}
      <Link v-if="!produk.length" :href="`/crocolie/barang${kueriPerusahaan}`" class="underline">Tambah barang</Link>
    </div>

    <Teleport to="body">
      <div v-if="untuk" class="gp-latar" @click.self="tutupUnggah">
        <form class="gp-panel" role="dialog" aria-modal="true" :aria-label="`Unggah foto ${untuk.sku}`" @submit.prevent="kirim">
          <header class="flex items-start justify-between gap-3">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wide text-pink-800">{{ untuk.sku }}</p>
              <p class="text-[18px] font-black text-cam-ink">{{ untuk.nama }}</p>
            </div>
            <button type="button" class="gp-x" aria-label="Tutup" @click="tutupUnggah">×</button>
          </header>
          <label class="block mt-4"><span class="gp-label block">Sisi foto</span>
            <select v-model="form.jenis" class="gp-input w-full"><option v-for="s in props.sisi" :key="s">{{ s }}</option></select>
          </label>
          <label class="gp-jatuh mt-3" :class="{ isi: pratinjau.length }">
            <input type="file" accept="image/jpeg,image/png,image/webp" multiple @change="pilihFoto(($event.target as HTMLInputElement).files); ($event.target as HTMLInputElement).value = ''" />
            <Ikon nama="upload" :ukuran="20" />
            <span>{{ menyiapkan ? 'Menyiapkan foto…' : 'Pilih foto' }}</span>
          </label>
          <div v-if="pratinjau.length" class="flex flex-wrap gap-2 mt-3">
            <figure v-for="x in pratinjau" :key="x.url" class="gp-mini"><img :src="x.url" alt="" /><figcaption>{{ ukuranBerkas(x.ukuran) }}</figcaption></figure>
          </div>
          <label class="block mt-3"><span class="gp-label block">Keterangan</span><input v-model="form.keterangan" class="gp-input w-full" maxlength="300" placeholder="Noda kecil di lengan kiri, difoto di samping penggaris" /></label>
          <p class="gp-saran">Foto di cahaya siang tanpa filter. Untuk cacat, sertakan penggaris atau koin sebagai pembanding ukuran.</p>
          <ul v-if="galatForm.length" class="gp-galat" role="alert"><li v-for="g in galatForm" :key="g">{{ g }}</li></ul>
          <footer class="mt-4 flex gap-2">
            <button type="submit" class="eq-btn-utama" :disabled="!form.foto.length || form.processing || menyiapkan">{{ form.processing ? 'Mengunggah…' : `Simpan ${form.foto.length || ''} foto` }}</button>
            <button type="button" class="eq-btn-lain" @click="tutupUnggah">Batal</button>
          </footer>
        </form>
      </div>

      <div v-if="lihat && fotoLihat" class="gp-latar gelap" role="dialog" aria-modal="true" :aria-label="`${lihat.p.nama} ${fotoLihat.jenis}`" @click.self="lihat = null">
        <button type="button" class="gp-x besar" aria-label="Tutup" @click="lihat = null">×</button>
        <figure class="gp-besar">
          <img v-if="fotoLihat.url" :src="fotoLihat.url" :alt="`${lihat.p.nama} ${fotoLihat.jenis}`" />
          <figcaption>
            <div>
              <p class="text-[15px] font-black">{{ lihat.p.nama }} · {{ fotoLihat.jenis }}</p>
              <p class="opacity-80 text-[12.5px]">{{ lihat.p.sku }} · foto {{ lihat.i + 1 }} dari {{ lihat.p.foto.length }}{{ fotoLihat.keterangan ? ` · ${fotoLihat.keterangan}` : '' }}</p>
            </div>
            <div class="flex gap-2">
              <button v-if="lihat.p.foto.length > 1" type="button" class="eq-btn-lain" @click="geser(-1)">‹</button>
              <button v-if="lihat.p.foto.length > 1" type="button" class="eq-btn-lain" @click="geser(1)">›</button>
              <button v-if="izin.hapus" type="button" class="eq-btn-lain" @click="hapus(fotoLihat, lihat.p)">Hapus</button>
            </div>
          </figcaption>
        </figure>
      </div>
    </Teleport>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.gp-angka { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.gp-angka > div { padding: 12px 15px; border-radius: 16px; background: #fff; border: 1px solid #EDE4E8; display: flex; align-items: baseline; gap: 8px; }
.gp-angka b { font-size: 22px; font-weight: 900; color: #4A2434; }
.gp-angka span { font-size: 12px; font-weight: 700; color: #8A7480; }
.gp-angka .awas { background: #FFF7ED; border-color: #FDBA74; }
.gp-angka .awas b { color: #C2410C; }
@media (max-width: 900px) { .gp-angka { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.gp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; border: 1px solid #EDE4E8; background: #fff; font-size: 12px; font-weight: 700; color: #5B4450; }
.gp-chip b { font-size: 11px; color: #A88E9A; }
.gp-chip.aktif { border-color: #9D4E6E; background: #FBEFF4; color: #4A2434; }
.gp-input { border: 1px solid #E7DDE2; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; color: #1C1917; }
.gp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(196px, 1fr)); gap: 14px; }
.gp-kartu { border-radius: 18px; overflow: hidden; background: #fff; border: 1px solid #EFE6EA; display: flex; flex-direction: column; }
.gp-sampul { position: relative; aspect-ratio: 4 / 5; background: radial-gradient(circle at 50% 38%, #FFFFFF 0%, #F6EEF1 70%); display: flex; align-items: center; justify-content: center; }
.gp-sampul img { width: 100%; height: 100%; object-fit: contain; padding: 6%; }
.gp-hampa { display: flex; flex-direction: column; align-items: center; gap: 6px; color: #B69BA7; font-size: 12px; font-weight: 700; }
.gp-sku { position: absolute; top: 9px; left: 9px; padding: 3px 8px; border-radius: 999px; background: rgba(74, 36, 52, .86); color: #fff; font-size: 10.5px; font-weight: 800; letter-spacing: .02em; }
.gp-jumlah { position: absolute; bottom: 9px; right: 9px; padding: 3px 8px; border-radius: 999px; background: rgba(255, 255, 255, .92); color: #4A2434; font-size: 10.5px; font-weight: 800; }
.gp-isi { padding: 10px 12px 12px; display: flex; flex-direction: column; gap: 2px; flex: 1; }
.gp-nama { font-size: 13px; font-weight: 800; color: #2A1620; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.gp-sub { font-size: 11.5px; color: #8A7480; }
.gp-harga { font-size: 13.5px; font-weight: 900; color: #4A2434; white-space: nowrap; }
.gp-sisi { display: flex; gap: 4px; margin-top: 6px; }
.gp-sisi button { width: 30px; height: 36px; border-radius: 7px; overflow: hidden; background: #F6EEF1; }
.gp-sisi img { width: 100%; height: 100%; object-fit: cover; }
.gp-awas { margin-top: 6px; font-size: 11.5px; font-weight: 700; color: #C2410C; }
.gp-tambah { margin-top: auto; align-self: flex-start; padding: 5px 11px; border-radius: 9px; background: #FBEFF4; color: #7A2E4C; font-size: 12px; font-weight: 800; }
.gp-tambah:hover { background: #F5DDE7; }
.gp-kartu .gp-tambah { margin-top: 8px; }
.gp-kosong { padding: 40px; text-align: center; color: #8A7480; font-size: 13px; border: 1px dashed #E7DDE2; border-radius: 16px; }
.gp-latar { position: fixed; inset: 0; z-index: 90; background: rgba(42, 22, 32, .45); display: flex; justify-content: flex-end; }
.gp-latar.gelap { background: rgba(20, 8, 14, .9); justify-content: center; align-items: center; padding: 24px; }
.gp-panel { width: min(440px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 22px; box-shadow: -12px 0 32px -12px rgba(0, 0, 0, .35); }
.gp-x { width: 34px; height: 34px; border-radius: 10px; font-size: 22px; line-height: 1; color: #57534E; background: #F5F5F4; }
.gp-x.besar { position: absolute; top: 14px; right: 18px; width: 40px; height: 40px; background: rgba(255, 255, 255, .12); color: #fff; font-size: 26px; }
.gp-label { display: block; font-size: 11.5px; font-weight: 700; color: #57534E; margin-bottom: 4px; }
.gp-jatuh { position: relative; display: flex; align-items: center; gap: 10px; padding: 16px; border: 1.5px dashed #C4A9B5; border-radius: 14px; color: #5B4450; font-size: 13px; font-weight: 700; cursor: pointer; }
.gp-jatuh.isi { border-color: #16A34A; background: #F0FDF4; color: #166534; }
.gp-jatuh input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.gp-mini { width: 74px; } .gp-mini img { width: 74px; height: 92px; object-fit: cover; border-radius: 9px; } .gp-mini figcaption { font-size: 10px; color: #8A7480; text-align: center; }
.gp-saran { margin-top: 10px; font-size: 12px; color: #6B5A62; background: #FBF6F8; padding: 8px 11px; border-radius: 10px; }
.gp-galat { margin-top: 8px; color: #B91C1C; font-size: 12.5px; font-weight: 600; }
.gp-besar { max-width: min(900px, 100%); display: flex; flex-direction: column; gap: 12px; }
.gp-besar img { max-height: calc(100vh - 180px); max-width: 100%; object-fit: contain; border-radius: 14px; margin: 0 auto; background: #F6EEF1; }
.gp-besar figcaption { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; color: #F5ECF0; }
:root[data-tema="gelap"] .gp-angka > div, :root[data-tema="gelap"] .gp-kartu, :root[data-tema="gelap"] .gp-chip, :root[data-tema="gelap"] .gp-input { background: #1F1A1D; border-color: #3A2F34; color: #EADDE3; }
:root[data-tema="gelap"] .gp-angka b, :root[data-tema="gelap"] .gp-nama, :root[data-tema="gelap"] .gp-harga { color: #F6DDE7; }
:root[data-tema="gelap"] .gp-panel { background: #1F1A1D; }
:root[data-tema="gelap"] .gp-sampul { background: radial-gradient(circle at 50% 38%, #3A2F34 0%, #241E21 75%); }
</style>
