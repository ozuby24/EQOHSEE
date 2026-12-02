<script setup lang="ts">
/*
  Galeri Kegiatan PROPERTIA — dokumentasi lapangan dan materi visual.

  Foto dikelompokkan per bulan, karena begitulah tim marketing mencarinya
  ("foto pengecoran bulan lalu"). Setiap foto membawa dua tanda yang
  menentukan apakah ia boleh tayang di iklan:
  - Jenis: foto lapangan atau render/ilustrasi. Render tetap boleh
    dipakai, tetapi iklannya otomatis bercatatan "gambar ilustrasi".
  - Izin publikasi: foto serah terima kunci dan akad menampilkan wajah
    customer; yang belum memberi izin tertulis ditandai Internal dan
    tidak ditawarkan di Studio Iklan.
*/
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { perkecil, ukuranBerkas } from '../../iklan/unggah';

type Foto = {
  id: number; url: string | null; tanggal: string | null; judul: string; kategori: string; jenis: string; proyek: string | null;
  kavling: string | null; publikasi: string; keterangan: string | null; lebar: number | null; tinggi: number | null;
};

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const semua = computed<Foto[]>(() => props.foto ?? []);
const kueriPerusahaan = computed(() => (props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''));

/* ---------- saring ---------- */
const kategori = ref('');
const jenis = ref('');
const cari = ref('');
const tersaring = computed(() => semua.value.filter(f => (!kategori.value || f.kategori === kategori.value) && (!jenis.value || f.jenis === jenis.value)
  && (!cari.value || `${f.judul} ${f.kavling ?? ''} ${f.keterangan ?? ''}`.toLowerCase().includes(cari.value.toLowerCase()))));
const hitung = computed(() => {
  const h: Record<string, number> = {};
  for (const f of semua.value) h[f.kategori] = (h[f.kategori] ?? 0) + 1;
  return h;
});
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const perBulan = computed(() => {
  const g = new Map<string, Foto[]>();
  for (const f of tersaring.value) {
    const k = f.tanggal ? f.tanggal.slice(0, 7) : 'tanpa';
    if (!g.has(k)) g.set(k, []);
    g.get(k)!.push(f);
  }
  return [...g.entries()].map(([k, daftar]) => ({
    k, judul: k === 'tanpa' ? 'Tanpa tanggal' : `${BULAN[Number(k.slice(5, 7)) - 1]} ${k.slice(0, 4)}`, daftar,
  }));
});
const tgl = (s: string | null) => (s ? new Date(s + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

/* ---------- lihat ---------- */
const lihat = ref<Foto | null>(null);
const indeksLihat = computed(() => (lihat.value ? tersaring.value.findIndex(f => f.id === lihat.value!.id) : -1));
function geser(arah: number) {
  const i = indeksLihat.value;
  if (i < 0) return;
  lihat.value = tersaring.value[(i + arah + tersaring.value.length) % tersaring.value.length];
}
function tombol(e: KeyboardEvent) {
  if (!lihat.value) return;
  if (e.key === 'Escape') lihat.value = null;
  if (e.key === 'ArrowRight') geser(1);
  if (e.key === 'ArrowLeft') geser(-1);
}
window.addEventListener('keydown', tombol);
onBeforeUnmount(() => window.removeEventListener('keydown', tombol));

/* ---------- unggah ---------- */
const bukaUnggah = ref(!semua.value.length);
const hariIni = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const form = useForm<{ foto: File[]; tanggal: string; judul: string; kategori: string; jenis: string; publikasi: string; proyek: string; kavling: string; keterangan: string }>({
  foto: [], tanggal: hariIni, judul: '', kategori: 'Progres Konstruksi', jenis: 'Foto Lapangan', publikasi: 'Boleh', proyek: props.saranProyek?.[0] ?? '', kavling: '', keterangan: '',
});
const pratinjau = reactive<{ url: string; nama: string; ukuran: number }[]>([]);
const menyiapkan = ref(false);
const galatBerkas = ref<string | null>(null);

async function pilihFoto(daftar: FileList | null) {
  if (!daftar?.length) return;
  galatBerkas.value = null;
  const baru = [...daftar].slice(0, props.maksSekali - form.foto.length);
  if (daftar.length > baru.length) galatBerkas.value = `Paling banyak ${props.maksSekali} foto sekali unggah.`;
  menyiapkan.value = true;
  for (const f of baru) {
    const kecil = await perkecil(f);
    form.foto.push(kecil);
    pratinjau.push({ url: URL.createObjectURL(kecil), nama: f.name, ukuran: kecil.size });
  }
  menyiapkan.value = false;
}
function buang(i: number) {
  URL.revokeObjectURL(pratinjau[i].url);
  pratinjau.splice(i, 1);
  form.foto.splice(i, 1);
}
function seret(e: DragEvent) { void pilihFoto(e.dataTransfer?.files ?? null); }
const galatForm = computed(() => Object.values(form.errors).filter(Boolean));
function kirim() {
  form.post(`/propertia/galeri${kueriPerusahaan.value}`, {
    forceFormData: true, preserveScroll: true,
    onSuccess: () => {
      pratinjau.forEach(p => URL.revokeObjectURL(p.url));
      pratinjau.splice(0);
      form.reset('foto', 'judul', 'keterangan', 'kavling');
      bukaUnggah.value = false;
    },
  });
}
onBeforeUnmount(() => pratinjau.forEach(p => URL.revokeObjectURL(p.url)));

const { dialog, tanya, batal, lanjut } = useDialog();
async function hapus(f: Foto) {
  if (!await tanya({ judul: `Hapus foto "${f.judul}"?`, pesan: 'Berkas fotonya ikut dihapus dari server dan tercatat di Log Aktivitas.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(`/propertia/data/foto/${f.id}${kueriPerusahaan.value}`, { preserveScroll: true, onSuccess: () => { lihat.value = null; } });
}
</script>

<template>
  <Head title="Galeri Kegiatan · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Marketing" aktif="_galeri" :tambahan="props.halaman?.Marketing ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <Kartu judul="Unggah foto kegiatan" :ket="`Sampai ${props.maksSekali} foto sekali unggah · diperkecil ke 2.400 px dan dibersihkan dari data lokasi sebelum dikirim`" ikon="camera" warna="hijau" rapat>
      <template #aksi>
        <button v-if="izin.tambah" type="button" class="eq-btn-lain" :aria-expanded="bukaUnggah" @click="bukaUnggah = !bukaUnggah">{{ bukaUnggah ? 'Tutup' : '+ Unggah foto' }}</button>
      </template>
      <form v-if="bukaUnggah && izin.tambah" class="px-5 pb-5 space-y-4" @submit.prevent="kirim">
        <label class="gl-jatuh" :class="{ isi: pratinjau.length }" @dragover.prevent @drop.prevent="seret">
          <input type="file" accept="image/jpeg,image/png,image/webp" multiple @change="pilihFoto(($event.target as HTMLInputElement).files); ($event.target as HTMLInputElement).value = ''" />
          <Ikon nama="upload" :ukuran="22" />
          <span>{{ menyiapkan ? 'Menyiapkan foto…' : 'Seret foto ke sini atau pilih dari perangkat' }}</span>
          <small>JPG, PNG, atau WebP</small>
        </label>
        <div v-if="pratinjau.length" class="gl-pratinjau">
          <figure v-for="(p, i) in pratinjau" :key="p.url">
            <img :src="p.url" :alt="p.nama" />
            <figcaption>{{ ukuranBerkas(p.ukuran) }}</figcaption>
            <button type="button" :aria-label="`Buang ${p.nama}`" @click="buang(i)">×</button>
          </figure>
        </div>
        <p v-if="galatBerkas" class="gl-galat">{{ galatBerkas }}</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <label class="lg:col-span-2"><span class="gl-label block">Judul kegiatan *</span><input v-model="form.judul" class="gl-input" maxlength="150" required placeholder="Pengecoran pondasi Blok C" /></label>
          <label><span class="gl-label block">Tanggal *</span><input v-model="form.tanggal" type="date" class="gl-input" required /></label>
          <label><span class="gl-label block">Kategori *</span><select v-model="form.kategori" class="gl-input"><option v-for="k in props.kategori" :key="k">{{ k }}</option></select></label>
          <label><span class="gl-label block">Jenis *</span><select v-model="form.jenis" class="gl-input"><option v-for="k in props.jenis" :key="k">{{ k }}</option></select></label>
          <label><span class="gl-label block">Izin publikasi *</span><select v-model="form.publikasi" class="gl-input"><option value="Boleh">Boleh untuk iklan</option><option value="Internal">Internal saja</option></select></label>
          <label><span class="gl-label block">Proyek</span><input v-model="form.proyek" class="gl-input" list="gl-proyek" maxlength="150" /></label>
          <label><span class="gl-label block">Kavling</span><input v-model="form.kavling" class="gl-input" list="gl-kavling" maxlength="40" placeholder="C-04" /></label>
          <label class="sm:col-span-2 lg:col-span-4"><span class="gl-label block">Keterangan</span><textarea v-model="form.keterangan" class="gl-input" rows="2" maxlength="1000" /></label>
        </div>
        <datalist id="gl-proyek"><option v-for="p in props.saranProyek" :key="p" :value="p" /></datalist>
        <datalist id="gl-kavling"><option v-for="k in props.saranKavling" :key="k" :value="k" /></datalist>
        <p v-if="form.publikasi === 'Boleh'" class="gl-catatan">Foto yang menampilkan wajah customer perlu izin tertulis darinya sebelum dipakai iklan. Belum ada izin? Pilih <b>Internal saja</b>.</p>
        <ul v-if="galatForm.length" class="gl-galat" role="alert"><li v-for="g in galatForm" :key="g">{{ g }}</li></ul>
        <button type="submit" class="eq-btn-utama" :disabled="!form.foto.length || form.processing || menyiapkan">
          {{ form.processing ? `Mengunggah ${form.foto.length} foto…` : `Simpan ${form.foto.length || ''} foto` }}
        </button>
      </form>
    </Kartu>

    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Saring kategori">
      <button type="button" class="gl-chip" :class="{ aktif: !kategori }" @click="kategori = ''">Semua <b>{{ semua.length }}</b></button>
      <button v-for="k in props.kategori.filter((x: string) => hitung[x])" :key="k" type="button" class="gl-chip" :class="{ aktif: kategori === k }" @click="kategori = kategori === k ? '' : k">
        {{ k }} <b>{{ hitung[k] }}</b>
      </button>
      <span class="flex-1" />
      <select v-model="jenis" class="gl-input gl-saring" aria-label="Saring jenis"><option value="">Semua jenis</option><option v-for="k in props.jenis" :key="k">{{ k }}</option></select>
      <input v-model="cari" type="search" class="gl-input gl-saring gl-cari" placeholder="Cari judul atau kavling" aria-label="Cari foto" />
    </div>

    <section v-for="g in perBulan" :key="g.k" class="space-y-3">
      <h2 class="gl-bulan">{{ g.judul }} <span>{{ g.daftar.length }} foto</span></h2>
      <div class="gl-grid">
        <button v-for="f in g.daftar" :key="f.id" type="button" class="gl-kartu" @click="lihat = f">
          <img v-if="f.url" :src="f.url" :alt="f.judul" loading="lazy" :width="f.lebar ?? undefined" :height="f.tinggi ?? undefined" />
          <span class="gl-lencana">
            <em>{{ f.kategori }}</em>
            <em v-if="f.jenis !== 'Foto Lapangan'" class="ilustrasi">Ilustrasi</em>
            <em v-if="f.publikasi === 'Internal'" class="internal">Internal</em>
          </span>
          <span class="gl-teks"><b>{{ f.judul }}</b><small>{{ tgl(f.tanggal) }}{{ f.kavling ? ` · ${f.kavling}` : '' }}</small></span>
        </button>
      </div>
    </section>
    <div v-if="!tersaring.length" class="gl-kosong">
      <Ikon nama="image" :ukuran="32" />
      <p>{{ semua.length ? 'Tidak ada foto yang cocok dengan saringan.' : 'Belum ada foto. Unggah dokumentasi progres, serah terima kunci, atau open house — foto lapangan paling dipercaya calon pembeli.' }}</p>
    </div>

    <Teleport to="body">
      <div v-if="lihat" class="gl-latar" role="dialog" aria-modal="true" :aria-label="lihat.judul" @click.self="lihat = null">
        <button type="button" class="gl-x" aria-label="Tutup" @click="lihat = null">×</button>
        <button v-if="tersaring.length > 1" type="button" class="gl-geser kiri" aria-label="Foto sebelumnya" @click="geser(-1)">‹</button>
        <figure class="gl-besar">
          <img v-if="lihat.url" :src="lihat.url" :alt="lihat.judul" />
          <figcaption>
            <div>
              <p class="text-[16px] font-black">{{ lihat.judul }}</p>
              <p class="opacity-80 text-[12.5px]">{{ tgl(lihat.tanggal) }} · {{ lihat.kategori }} · {{ lihat.jenis }}{{ lihat.kavling ? ` · ${lihat.kavling}` : '' }}{{ lihat.proyek ? ` · ${lihat.proyek}` : '' }}</p>
              <p v-if="lihat.keterangan" class="opacity-80 text-[12.5px] mt-1">{{ lihat.keterangan }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
              <Link v-if="lihat.publikasi === 'Boleh'" :href="`/propertia/studio-iklan?foto=${lihat.id}${props.perusahaan ? `&perusahaan=${props.perusahaan}` : ''}`" class="eq-btn-utama inline-flex items-center gap-2">
                <Ikon nama="sparkles" :ukuran="15" />Jadikan iklan
              </Link>
              <span v-else class="gl-internal">Internal — tidak ditawarkan untuk iklan</span>
              <a v-if="lihat.url" :href="lihat.url" target="_blank" rel="noopener" class="eq-btn-lain">Buka asli</a>
              <button v-if="izin.hapus" type="button" class="eq-btn-lain" @click="hapus(lihat)">Hapus</button>
            </div>
          </figcaption>
        </figure>
        <button v-if="tersaring.length > 1" type="button" class="gl-geser kanan" aria-label="Foto berikutnya" @click="geser(1)">›</button>
      </div>
    </Teleport>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.gl-jatuh { position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 26px 16px; border: 1.5px dashed #94A3B8; border-radius: 16px;
  color: #475569; font-size: 13.5px; font-weight: 700; text-align: center; cursor: pointer; background: #F8FAFC; }
.gl-jatuh.isi { border-color: #16A34A; background: #F0FDF4; color: #166534; }
.gl-jatuh small { font-weight: 600; color: #94A3B8; font-size: 11.5px; }
.gl-jatuh input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.gl-pratinjau { display: flex; flex-wrap: wrap; gap: 8px; }
.gl-pratinjau figure { position: relative; width: 96px; }
.gl-pratinjau img { width: 96px; height: 72px; object-fit: cover; border-radius: 10px; }
.gl-pratinjau figcaption { font-size: 10.5px; color: #78716C; text-align: center; }
.gl-pratinjau button { position: absolute; top: -6px; right: -6px; width: 22px; height: 22px; border-radius: 999px; background: #0F172A; color: #fff; font-size: 14px; line-height: 1; }
.gl-label { display: block; font-size: 11.5px; font-weight: 700; color: #57534E; margin-bottom: 4px; }
.gl-input { width: 100%; border: 1px solid #E2E8F0; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; color: #0F172A; }
.gl-saring { width: auto; max-width: 100%; }
.gl-cari { width: 224px; }
.gl-catatan { font-size: 12px; color: #92400E; background: #FFFBEB; border-radius: 10px; padding: 8px 12px; }
.gl-galat { color: #B91C1C; font-size: 12.5px; font-weight: 600; }
.gl-chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 700; color: #44403C; }
.gl-chip b { font-size: 11px; color: #A8A29E; }
.gl-chip.aktif { border-color: #0466C8; background: #EAF3FE; color: #031D40; }
.gl-bulan { font-size: 14px; font-weight: 900; color: #031D40; display: flex; align-items: baseline; gap: 8px; }
.gl-bulan span { font-size: 12px; font-weight: 600; color: #A8A29E; }
.gl-grid { columns: 4 240px; column-gap: 12px; }
.gl-kartu { position: relative; display: block; width: 100%; margin-bottom: 12px; break-inside: avoid; border-radius: 16px; overflow: hidden; background: #E2E8F0; text-align: left;
  box-shadow: 0 1px 2px rgba(15, 23, 42, .08); transition: transform .15s, box-shadow .15s; }
.gl-kartu:hover { transform: translateY(-2px); box-shadow: 0 12px 24px -14px rgba(15, 23, 42, .45); }
.gl-kartu img { display: block; width: 100%; height: auto; min-height: 120px; object-fit: cover; }
.gl-lencana { position: absolute; top: 9px; left: 9px; right: 9px; display: flex; flex-wrap: wrap; gap: 5px; }
.gl-lencana em { font-style: normal; padding: 3px 8px; border-radius: 999px; background: rgba(255, 255, 255, .92); color: #0F172A; font-size: 10.5px; font-weight: 800; }
.gl-lencana em.ilustrasi { background: rgba(124, 58, 237, .92); color: #fff; }
.gl-lencana em.internal { background: rgba(15, 23, 42, .85); color: #fff; }
.gl-teks { position: absolute; left: 0; right: 0; bottom: 0; padding: 26px 12px 10px; display: flex; flex-direction: column; color: #fff;
  background: linear-gradient(to top, rgba(2, 6, 23, .82), rgba(2, 6, 23, 0)); }
.gl-teks b { font-size: 13px; font-weight: 800; line-height: 1.25; }
.gl-teks small { font-size: 11px; opacity: .85; }
.gl-kosong { display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 48px 20px; color: #78716C; font-size: 13px; text-align: center; border: 1px dashed #CBD5E1; border-radius: 16px; }
.gl-latar { position: fixed; inset: 0; z-index: 90; background: rgba(2, 6, 23, .9); display: flex; align-items: center; justify-content: center; padding: 24px 60px; }
.gl-besar { max-width: min(1200px, 100%); max-height: 100%; display: flex; flex-direction: column; gap: 12px; }
.gl-besar img { max-height: calc(100vh - 200px); max-width: 100%; object-fit: contain; border-radius: 12px; margin: 0 auto; }
.gl-besar figcaption { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; color: #F1F5F9; }
.gl-internal { font-size: 12px; font-weight: 700; color: #CBD5E1; padding: 8px 0; }
.gl-x { position: absolute; top: 14px; right: 18px; width: 40px; height: 40px; border-radius: 12px; background: rgba(255, 255, 255, .12); color: #fff; font-size: 26px; line-height: 1; }
.gl-geser { position: absolute; top: 50%; transform: translateY(-50%); width: 44px; height: 64px; border-radius: 12px; background: rgba(255, 255, 255, .1); color: #fff; font-size: 34px; line-height: 1; }
.gl-geser.kiri { left: 10px; } .gl-geser.kanan { right: 10px; }
@media (max-width: 640px) { .gl-latar { padding: 60px 12px 20px; } .gl-geser { display: none; } }
:root[data-tema="gelap"] .gl-input, :root[data-tema="gelap"] .gl-chip { background: #1B2124; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .gl-jatuh { background: #1B2124; border-color: #4B5563; color: #C9D3D8; }
:root[data-tema="gelap"] .gl-bulan { color: #DCE8FB; }
:root[data-tema="gelap"] .gl-label { color: #B4BEC3; }
:root[data-tema="gelap"] .gl-catatan { background: #2A2412; color: #F3D98B; }
</style>
