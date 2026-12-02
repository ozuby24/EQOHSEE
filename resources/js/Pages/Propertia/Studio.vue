<script setup lang="ts">
/*
  Studio Iklan PROPERTIA — kartu LinkedIn dari data proyek.

  Templatnya membaca data yang sama dengan dasbor: unit tersisa per
  tipe, simulasi angsuran, progres pembangunan, dan poligon site plan.
  Foto yang ditawarkan hanya yang berizin publikasi; foto render memberi
  catatan "Gambar ilustrasi" di kartunya.

  Kartu digambar ke kanvas bayangan lalu disalin ke pratinjau: gambar
  dari pilihan sebelumnya yang selesai lebih lambat tidak pernah
  menimpa pilihan terbaru.
*/
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Lencana from '../../Components/Aplikasi/Lencana.vue';
import StudioIklan from '../../Components/Aplikasi/StudioIklan.vue';
import { formatDari, siapkanHuruf, type KunciFormat } from '../../iklan/kanvas';
import { bulanIni, caption, gambarIklan, judulDraf, NADA, PALET, TEMPLAT, type DataIklan, type FotoIklan, type KunciTemplat, type Nada, type Tipe } from '../../iklan/propertia';
import { n } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const fotoSemua = computed<FotoIklan[]>(() => props.foto ?? []);
const tipeSemua = computed<Tipe[]>(() => props.tipe ?? []);
const kueriPerusahaan = computed(() => (props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''));
const SIMPAN_KONTAK = 'eqohsee.iklan.propertia.kontak';

const awalFoto = (() => {
  if (typeof window === 'undefined') return null;
  const id = Number(new URLSearchParams(window.location.search).get('foto'));
  return fotoSemua.value.find(f => f.id === id) ?? null;
})();

const pilih = reactive({
  templat: (awalFoto ? 'momen' : 'unit') as KunciTemplat,
  format: 'potret' as KunciFormat,
  palet: 'samudra',
  tipe: (tipeSemua.value.slice().sort((a, b) => b.tersedia - a.tersedia)[0]?.nama ?? '') as string,
  fotoUnit: null as number | null,
  fotoProgres: null as number | null,
  fotoMomen: (awalFoto ? [awalFoto.id] : fotoSemua.value.slice(0, 3).map(f => f.id)) as number[],
  judul: '',
  kontak: '',
  bulan: bulanIni(),
  latarPeta: 'denah' as 'denah' | 'satelit',
  nada: 'profesional' as Nada,
});

const tipe = computed(() => tipeSemua.value.find(t => t.nama === pilih.tipe) ?? null);
const cocokTipe = (f: FotoIklan, t: Tipe | null) => !!t && f.judul.toLowerCase().includes(t.nama.toLowerCase());
const fotoUnitTerpilih = computed(() => fotoSemua.value.find(f => f.id === pilih.fotoUnit)
  ?? fotoSemua.value.find(f => cocokTipe(f, tipe.value)) ?? fotoSemua.value.find(f => f.kategori === 'Unit Contoh') ?? fotoSemua.value[0] ?? null);
const fotoProgresTerpilih = computed(() => (pilih.fotoProgres === -1 ? null : fotoSemua.value.find(f => f.id === pilih.fotoProgres)
  ?? fotoSemua.value.find(f => f.kategori === 'Progres Konstruksi') ?? null));
const fotoMomen = computed(() => pilih.fotoMomen.map(id => fotoSemua.value.find(f => f.id === id)).filter(Boolean) as FotoIklan[]);

const data = computed<DataIklan>(() => ({
  templat: pilih.templat, palet: PALET.find(p => p.kunci === pilih.palet) ?? PALET[0], info: props.infoProyek, bunga: Number(props.bunga ?? 7.5),
  tipe: tipe.value, foto: pilih.templat === 'unit' ? fotoUnitTerpilih.value : pilih.templat === 'progres' ? fotoProgresTerpilih.value : (fotoMomen.value[0] ?? null),
  fotoMomen: fotoMomen.value, judul: pilih.judul, kontak: pilih.kontak, bulan: pilih.bulan, peta: props.peta ?? [],
  warnaStatus: props.warnaStatus, warnaKategori: props.warnaKategori, latarPeta: pilih.latarPeta, ubin: props.ubin ?? null,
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
  try { catatan = await gambarIklan(ctx, f.w, f.h, data.value); } catch { catatan = 'Kartu gagal digambar — coba templat atau foto lain.'; }
  if (nomor !== giliran) return;
  tujuan.width = f.w; tujuan.height = f.h;
  tujuan.getContext('2d')?.drawImage(bayangan, 0, 0);
  peringatan.value = catatan;
  sibuk.value = false;
}
function jadwalkan() { if (tunda) clearTimeout(tunda); tunda = setTimeout(() => void gambar(), 140); }
watch(() => [pilih.templat, pilih.format, pilih.palet, pilih.tipe, pilih.fotoUnit, pilih.fotoProgres, pilih.fotoMomen.join(','), pilih.judul, pilih.kontak, pilih.bulan, pilih.latarPeta], jadwalkan);
onMounted(() => {
  try { pilih.kontak = localStorage.getItem(SIMPAN_KONTAK) ?? ''; } catch { /* penyimpanan peramban ditutup */ }
  tulisUlang();
  void gambar();
});
watch(() => pilih.kontak, (v) => { try { localStorage.setItem(SIMPAN_KONTAK, v); } catch { /* abaikan */ } });

/* ---------- caption ---------- */
const teksCaption = ref('');
const diubah = ref(false);
function tulisUlang() { teksCaption.value = caption(data.value, pilih.nada); diubah.value = false; }
function ubahCaption(v: string) { teksCaption.value = v; diubah.value = true; }
watch(() => [pilih.templat, pilih.nada], tulisUlang);
watch(() => [pilih.tipe, pilih.fotoMomen.join(','), pilih.judul, pilih.kontak, pilih.bulan], () => { if (!diubah.value) tulisUlang(); });

/* ---------- pilihan foto ---------- */
function pilihFotoMomen(id: number) {
  const i = pilih.fotoMomen.indexOf(id);
  if (i >= 0) pilih.fotoMomen.splice(i, 1);
  else if (pilih.fotoMomen.length < 3) pilih.fotoMomen.push(id);
  else pilih.fotoMomen.splice(0, 1, id);
}
const fotoPilihan = computed(() => (pilih.templat === 'progres'
  ? [...fotoSemua.value].sort((a, b) => Number(b.kategori === 'Progres Konstruksi') - Number(a.kategori === 'Progres Konstruksi'))
  : fotoSemua.value));
const terpilih = (f: FotoIklan) => (pilih.templat === 'unit' ? fotoUnitTerpilih.value?.id === f.id : pilih.templat === 'progres' ? fotoProgresTerpilih.value?.id === f.id : pilih.fotoMomen.includes(f.id));
function klikFoto(f: FotoIklan) {
  if (pilih.templat === 'unit') pilih.fotoUnit = f.id;
  else if (pilih.templat === 'progres') pilih.fotoProgres = f.id;
  else pilihFotoMomen(f.id);
}
const judulOtomatis = computed(() => judulDraf({ ...data.value, judul: '' }));

function gantiProyek(p: string) {
  router.get('/propertia/studio-iklan', { ...(props.perusahaan ? { perusahaan: props.perusahaan } : {}), proyek: p });
}

/* ---------- simpan draf ---------- */
const menyimpan = ref(false);
function simpan() {
  menyimpan.value = true;
  const hariIni = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  router.post(`/propertia/data/iklan${kueriPerusahaan.value}`, {
    tanggal: hariIni, judul: judulDraf(data.value).slice(0, 150), saluran: 'LinkedIn',
    templat: TEMPLAT.find(t => t.kunci === pilih.templat)?.nama ?? 'Lainnya', proyek: props.infoProyek?.nama || null,
    caption: teksCaption.value.slice(0, 3000), status: 'Draft',
  }, { preserveScroll: true, preserveState: true, onFinish: () => { menyimpan.value = false; } });
}
const namaBerkas = computed(() => `iklan-${(props.infoProyek?.nama || 'propertia').toLowerCase().replace(/[^a-z0-9]+/g, '-')}-${pilih.templat}-${formatDari(pilih.format).w}x${formatDari(pilih.format).h}.png`);
</script>

<template>
  <Head title="Studio Iklan · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Marketing" aktif="_studio" :tambahan="props.halaman?.Marketing ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <div v-if="(props.proyek ?? []).length > 1" class="flex flex-wrap gap-2" role="group" aria-label="Pilih proyek">
      <button v-for="p in props.proyek" :key="p" type="button" class="st-chip" :class="{ aktif: p === props.pilihan }" @click="gantiProyek(p)">{{ p }}</button>
    </div>

    <StudioIklan ref="studio" v-model:templat-aktif="pilih.templat" v-model:format-aktif="pilih.format" v-model:nada="pilih.nada"
                 :caption="teksCaption" :templat="TEMPLAT" :daftar-nada="NADA" :sibuk="sibuk" :peringatan="peringatan"
                 :pengirim="props.perusahaanNama || props.infoProyek?.nama || 'PROPERTIA'" :nama-berkas="namaBerkas"
                 :bisa-simpan="!!props.izin?.tambah" :menyimpan="menyimpan" :warna="(PALET.find(p => p.kunci === pilih.palet) ?? PALET[0]).gelap"
                 @update:caption="ubahCaption" @buat-ulang="tulisUlang" @simpan="simpan">
      <template #kendali>
        <div>
          <p class="st-label">Warna</p>
          <div class="flex flex-wrap gap-2">
            <button v-for="p in PALET" :key="p.kunci" type="button" class="st-palet" :class="{ aktif: pilih.palet === p.kunci }" :title="p.nama" :aria-label="p.nama" @click="pilih.palet = p.kunci">
              <i :style="{ background: p.gelap }" /><i :style="{ background: p.aksen }" />
            </button>
          </div>
        </div>

        <label v-if="pilih.templat === 'unit'" class="block">
          <span class="st-label block">Tipe rumah</span>
          <select v-model="pilih.tipe" class="st-input">
            <option v-for="t in tipeSemua" :key="t.nama" :value="t.nama">{{ t.nama }} · {{ t.tersedia }} tersedia</option>
          </select>
          <span v-if="tipe" class="st-ket">Harga mulai Rp {{ n(tipe.harga, 0) }} · angsuran ± Rp {{ n(tipe.angsuran, 0) }}/bulan (DP 10%, 20 th, bunga {{ n(props.bunga, 2) }}%)</span>
        </label>

        <label v-if="pilih.templat === 'progres'" class="block">
          <span class="st-label block">Bulan laporan</span>
          <input v-model="pilih.bulan" class="st-input" maxlength="40" />
          <span class="st-ket">Rata-rata progres {{ props.infoProyek?.progresRata }}% · {{ props.infoProyek?.dibangun }} unit dibangun · {{ props.infoProyek?.siapHuni }} siap huni</span>
        </label>

        <div v-if="pilih.templat === 'siteplan'">
          <p class="st-label">Latar site plan</p>
          <div class="st-dua" role="radiogroup">
            <button type="button" :class="{ aktif: pilih.latarPeta === 'denah' }" @click="pilih.latarPeta = 'denah'">Denah</button>
            <button type="button" :class="{ aktif: pilih.latarPeta === 'satelit' }" :disabled="!props.ubin" @click="pilih.latarPeta = 'satelit'">Citra satelit</button>
          </div>
          <span v-if="!(props.peta ?? []).length" class="st-ket">Belum ada poligon kavling. <Link :href="`/propertia/peta-satelit${kueriPerusahaan}`" class="underline">Unggah KMZ</Link></span>
          <span v-else-if="pilih.latarPeta === 'satelit'" class="st-ket">Pastikan lisensi penyedia citra mengizinkan pemakaian komersial; atribusinya tercetak di kartu.</span>
        </div>

        <div v-if="pilih.templat !== 'siteplan'">
          <p class="st-label">{{ pilih.templat === 'momen' ? 'Foto kegiatan (sampai 3)' : 'Foto' }}</p>
          <div class="st-foto">
            <button v-if="pilih.templat === 'progres'" type="button" class="st-tanpa" :class="{ aktif: !fotoProgresTerpilih }" @click="pilih.fotoProgres = -1">Tanpa foto</button>
            <button v-for="f in fotoPilihan" :key="f.id" type="button" :class="{ aktif: terpilih(f) }" :title="`${f.judul} · ${f.kategori}`" @click="klikFoto(f)">
              <img v-if="f.url" :src="f.url" :alt="f.judul" loading="lazy" />
              <em v-if="pilih.templat === 'momen' && pilih.fotoMomen.includes(f.id)">{{ pilih.fotoMomen.indexOf(f.id) + 1 }}</em>
              <small v-if="f.jenis !== 'Foto Lapangan'">ilustrasi</small>
            </button>
          </div>
          <span v-if="!fotoSemua.length" class="st-ket">Belum ada foto berizin publikasi. <Link :href="`/propertia/galeri${kueriPerusahaan}`" class="underline">Unggah di Galeri Kegiatan</Link></span>
        </div>

        <label class="block"><span class="st-label block">Judul kartu</span>
          <input v-model="pilih.judul" class="st-input" maxlength="90" :placeholder="judulOtomatis" />
          <span class="st-ket">Kosongkan untuk judul otomatis dari data.</span>
        </label>
        <label class="block"><span class="st-label block">Kontak di kartu</span>
          <input v-model="pilih.kontak" class="st-input" maxlength="60" placeholder="WA 0812-0000-0000 · situsanda.co.id" />
        </label>
      </template>
    </StudioIklan>

    <section v-if="(props.iklan ?? []).length" class="st-riwayat">
      <div class="flex items-center justify-between gap-2 mb-2">
        <p class="text-[13px] font-black text-cam-ink">Konten iklan terakhir</p>
        <Link :href="`/propertia/konten-iklan${kueriPerusahaan}`" class="eq-btn-mini">Semua konten & hasil</Link>
      </div>
      <table class="w-full text-[12.5px]">
        <thead><tr><th>Tanggal</th><th>Judul</th><th>Templat</th><th>Status</th><th class="text-right">Tayangan</th><th class="text-right">Klik</th><th class="text-right">Lead</th><th class="text-right">CTR</th></tr></thead>
        <tbody>
          <tr v-for="r in props.iklan" :key="r.id">
            <td class="num">{{ r.tanggal }}</td><td>{{ r.judul }}</td><td>{{ r.templat || '—' }}</td><td><Lencana :nilai="r.status" :nada="app.lencana" /></td>
            <td class="num text-right">{{ r.tayangan !== null ? n(r.tayangan, 0) : '—' }}</td><td class="num text-right">{{ r.klik !== null ? n(r.klik, 0) : '—' }}</td>
            <td class="num text-right">{{ r.lead ?? '—' }}</td><td class="num text-right">{{ r.ctr !== null ? `${n(r.ctr, 2)}%` : '—' }}</td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<style scoped>
.st-chip { padding: 6px 13px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 700; color: #44403C; }
.st-chip.aktif { border-color: #0466C8; background: #EAF3FE; color: #031D40; }
.st-label { display: block; font-size: 11.5px; font-weight: 800; color: #57534E; margin-bottom: 5px; }
.st-ket { display: block; margin-top: 5px; font-size: 11.5px; color: #78716C; line-height: 1.4; }
.st-input { width: 100%; border: 1px solid #E2E8F0; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; color: #0F172A; }
.st-palet { display: inline-flex; padding: 3px; border-radius: 10px; border: 2px solid transparent; }
.st-palet i { width: 18px; height: 26px; }
.st-palet i:first-child { border-radius: 6px 0 0 6px; } .st-palet i:last-child { border-radius: 0 6px 6px 0; }
.st-palet.aktif { border-color: #0466C8; }
.st-dua { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 3px; border-radius: 11px; background: #F5F5F4; }
.st-dua button { padding: 6px; border-radius: 8px; font-size: 12px; font-weight: 800; color: #57534E; }
.st-dua button.aktif { background: #fff; color: #0F172A; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
.st-dua button:disabled { opacity: .45; }
.st-foto { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; max-height: 260px; overflow-y: auto; }
.st-foto button { position: relative; aspect-ratio: 4 / 3; border-radius: 9px; overflow: hidden; background: #E2E8F0; border: 2px solid transparent; }
.st-foto button.aktif { border-color: #0466C8; box-shadow: 0 0 0 2px rgba(4, 102, 200, .25); }
.st-foto img { width: 100%; height: 100%; object-fit: cover; }
.st-foto em { position: absolute; top: 4px; left: 4px; width: 20px; height: 20px; border-radius: 999px; background: #0466C8; color: #fff; font-size: 11px; font-weight: 900; font-style: normal; display: flex; align-items: center; justify-content: center; }
.st-foto small { position: absolute; left: 4px; bottom: 4px; padding: 1px 6px; border-radius: 999px; background: rgba(15, 23, 42, .72); color: #fff; font-size: 9.5px; font-weight: 700; }
.st-tanpa { font-size: 11.5px; font-weight: 800; color: #57534E; background: #F5F5F4 !important; }
.st-riwayat { background: #fff; border: 1px solid #E7E5E4; border-radius: 18px; padding: 14px 16px; overflow-x: auto; }
.st-riwayat th { text-align: left; font-size: 11px; font-weight: 800; color: #78716C; padding: 6px 8px; border-bottom: 1px solid #F1F5F9; }
.st-riwayat td { padding: 7px 8px; border-bottom: 1px solid #F8FAFC; color: #1C1917; }
:root[data-tema="gelap"] .st-input, :root[data-tema="gelap"] .st-chip { background: #20272B; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .st-riwayat { background: #1B2124; border-color: #2E373C; }
:root[data-tema="gelap"] .st-riwayat td { color: #E8EDEF; border-color: #2E373C; }
:root[data-tema="gelap"] .st-label { color: #B4BEC3; }
:root[data-tema="gelap"] .st-dua { background: #20272B; }
:root[data-tema="gelap"] .st-dua button.aktif { background: #2E373C; color: #fff; }
</style>
