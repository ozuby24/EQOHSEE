<script setup lang="ts">
/*
  Peta Satelit PROPERTIA — site plan di atas citra satelit.

  Surveyor menyerahkan batas kavling sebagai KMZ (Google Earth), KML,
  atau GeoJSON. Placemark yang namanya kode kavling ("A-01") tersambung
  ke data kavling: diwarnai status terkini dan diberi marka luas terukur.
  Luas itu dibandingkan dengan luas tanah di data penjualan — selisih di
  atas ambang ditandai, karena angka yang berbeda di brosur, PPJB, dan
  sertifikat baru ketahuan saat AJB.

  Ekspor KMZ membawa warna status dan marka luas ke Google Earth, untuk
  rapat dengan bank, notaris, atau calon pembeli.
*/
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import PetaKavling from '../../Components/Propertia/PetaKavling.vue';
import DenahKavling from '../../Components/Propertia/DenahKavling.vue';
import type { FiturKavling } from '../../Components/Propertia/PetaKavling.vue';
import { n } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const fitur = computed<FiturKavling[]>(() => props.fitur ?? []);
const izin = computed(() => props.izin ?? {});
const kueri = computed(() => {
  const q = new URLSearchParams();
  if (props.perusahaan) q.set('perusahaan', String(props.perusahaan));
  if (props.pilihan) q.set('proyek', props.pilihan);
  const s = q.toString();
  return s ? `?${s}` : '';
});

const mode = ref<'satelit' | 'denah'>(props.ubin ? 'satelit' : 'denah');
const alasanDenah = ref<string | null>(props.ubin ? null : 'Peta satelit dimatikan di konfigurasi server — menampilkan denah.');
function keDenah(alasan: string) { mode.value = 'denah'; alasanDenah.value = alasan; }

const terpilih = ref<number | null>(null);
const peta = ref<InstanceType<typeof PetaKavling> | null>(null);
function pilih(id: number) {
  terpilih.value = id;
  if (mode.value === 'satelit') peta.value?.fokus(id);
}

const saring = ref('');
const cari = ref('');
const kavling = computed(() => fitur.value.filter(f => f.kategori === 'Kavling')
  .filter(f => !saring.value || (saring.value === '_selisih' ? Math.abs(f.selisih ?? 0) > props.ambangSelisih : saring.value === '_lepas' ? !f.tersambung : f.status === saring.value))
  .filter(f => !cari.value || (f.kavling ?? f.nama).toLowerCase().includes(cari.value.toLowerCase()))
  .sort((a, b) => (a.kavling ?? a.nama).localeCompare(b.kavling ?? b.nama, 'id', { numeric: true })));
const umum = computed(() => fitur.value.filter(f => f.kategori !== 'Kavling'));
const terpilihFitur = computed(() => fitur.value.find(f => f.id === terpilih.value) ?? null);
const ha = (m2: number) => n(m2 / 10000, 2);

function gantiProyek(p: string) {
  router.get('/propertia/peta-satelit', { ...(props.perusahaan ? { perusahaan: props.perusahaan } : {}), proyek: p }, { preserveScroll: true });
}

/* ---------- unggah ---------- */
const form = useForm<{ berkas: File | null; proyek: string; ganti: boolean }>({ berkas: null, proyek: props.pilihan ?? '', ganti: true });
const masukan = ref<HTMLInputElement | null>(null);
function pilihBerkas(e: Event) { form.berkas = (e.target as HTMLInputElement).files?.[0] ?? null; }
function unggah() {
  if (!form.berkas) return;
  form.post(`/propertia/peta-satelit${props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''}`, {
    forceFormData: true, preserveScroll: true,
    onSuccess: () => { form.reset('berkas'); if (masukan.value) masukan.value.value = ''; },
  });
}
</script>

<template>
  <Head title="Peta Satelit · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Properti" aktif="_peta" :tambahan="props.halaman?.Properti ?? []" />
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
    </section>

    <div v-if="(props.proyek ?? []).length > 1" class="flex flex-wrap gap-2" role="group" aria-label="Pilih proyek">
      <button v-for="p in props.proyek" :key="p" type="button" class="ps-chip" :class="{ aktif: p === props.pilihan }" @click="gantiProyek(p)">{{ p }}</button>
    </div>

    <!-- ringkasan -->
    <section class="ps-angka" aria-label="Ringkasan peta">
      <div><span>Luas kawasan</span><b class="num">{{ props.ringkas.kawasan ? ha(props.ringkas.kawasan) : '—' }}<small v-if="props.ringkas.kawasan"> ha</small></b><em>dari poligon Batas Kawasan</em></div>
      <div><span>Kavling terpetakan</span><b class="num">{{ props.ringkas.tersambung }}<small> / {{ props.ringkas.tersambung + (props.belumTerpeta ?? []).length }}</small></b>
        <em>{{ (props.belumTerpeta ?? []).length ? `${props.belumTerpeta.length} kavling belum berpoligon` : 'semua kavling sudah berpoligon' }}</em></div>
      <div><span>Luas kavling terukur</span><b class="num">{{ n(props.ringkas.luasKavling, 0) }}<small> m²</small></b><em>jumlah poligon kategori Kavling</em></div>
      <div :class="{ awas: props.ringkas.selisih > 0 }"><span>Selisih luas &gt; {{ props.ambangSelisih }}%</span><b class="num">{{ props.ringkas.selisih }}</b>
        <em>{{ props.ringkas.selisih ? 'terukur ≠ luas tanah di data' : 'luas terukur sesuai data' }}</em></div>
    </section>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px] items-start">
      <Kartu :judul="props.pilihan ? `Site plan satelit · ${props.pilihan}` : 'Site plan satelit'" :ket="`${n(fitur.length, 0)} fitur · warna kavling = status terkini`" ikon="globe" warna="biru" rapat>
        <template #aksi>
          <div class="ps-mode" role="group" aria-label="Tampilan peta">
            <button type="button" :class="{ aktif: mode === 'satelit' }" :disabled="!props.ubin" @click="mode = 'satelit'; alasanDenah = null">Satelit 3D</button>
            <button type="button" :class="{ aktif: mode === 'denah' }" @click="mode = 'denah'">Denah</button>
          </div>
        </template>

        <div class="px-4 pb-4">
          <div class="ps-legenda" aria-label="Legenda status">
            <span v-for="r in props.ringkas.status" :key="r.status"><i :style="{ background: r.warna }" />{{ r.status }} <b class="num">{{ r.n }}</b></span>
            <span v-for="k in ['Jalan', 'Taman', 'Fasum']" :key="k" class="umum"><i :style="{ background: props.warnaKategori[k] }" />{{ k }}</span>
          </div>

          <template v-if="fitur.length">
            <PetaKavling v-if="mode === 'satelit' && props.ubin" ref="peta" :fitur="fitur" :ubin="props.ubin" :warna-status="props.warnaStatus"
                         :warna-kategori="props.warnaKategori" :terpilih="terpilih" :ambang-selisih="props.ambangSelisih" @pilih="terpilih = $event" @gagal="keDenah" />
            <template v-else>
              <p v-if="alasanDenah" class="ps-catatan">{{ alasanDenah }}</p>
              <DenahKavling :fitur="fitur" :warna-status="props.warnaStatus" :warna-kategori="props.warnaKategori" :terpilih="terpilih" @pilih="terpilih = $event" />
            </template>
            <p class="ps-kaki">
              Citra satelit untuk orientasi; ketepatan batas mengikuti berkas surveyor.
              <template v-if="mode === 'satelit' && props.ubin"> {{ props.ubin.atribusi }}.</template>
            </p>
          </template>
          <div v-else class="ps-kosong">
            <Ikon nama="globe" :ukuran="34" />
            <p class="font-black text-cam-ink text-[15px]">Belum ada batas kavling untuk {{ props.pilihan || 'proyek ini' }}</p>
            <p>Unggah KMZ dari Google Earth atau berkas KML/GeoJSON surveyor di bawah. Beri nama setiap placemark sama dengan kode kavlingnya, misalnya <b>A-01</b>.</p>
          </div>
        </div>
      </Kartu>

      <!-- daftar kavling -->
      <Kartu judul="Kavling di peta" :ket="`${kavling.length} ditampilkan · klik untuk terbang ke sana`" ikon="map-pin" warna="biru" rapat>
        <div class="px-4 pb-4 space-y-3">
          <div class="flex gap-2">
            <input v-model="cari" type="search" class="ps-input flex-1" placeholder="Cari kode, mis. B-12" aria-label="Cari kode kavling" />
            <select v-model="saring" class="ps-input" aria-label="Saring kavling">
              <option value="">Semua</option>
              <option v-for="r in props.ringkas.status" :key="r.status" :value="r.status">{{ r.status }}</option>
              <option value="_selisih">Selisih luas</option>
              <option value="_lepas">Belum tersambung</option>
            </select>
          </div>
          <ul class="ps-daftar">
            <li v-for="f in kavling" :key="f.id">
              <button type="button" :class="{ aktif: terpilih === f.id }" @click="pilih(f.id)">
                <i :style="{ background: f.status ? props.warnaStatus[f.status] : '#94A3B8' }" />
                <b>{{ f.kavling || f.nama }}</b>
                <span class="num">{{ f.luas ? `${n(f.luas, 0)} m²` : '—' }}</span>
                <em v-if="f.selisih !== null && Math.abs(f.selisih ?? 0) > props.ambangSelisih" class="awas num" :title="`Luas di data ${f.luas_tanah} m²`">{{ (f.selisih ?? 0) > 0 ? '+' : '' }}{{ n(f.selisih ?? 0, 1) }}%</em>
                <em v-else-if="!f.tersambung" class="lepas">belum tersambung</em>
                <em v-else>{{ f.status }}</em>
              </button>
            </li>
            <li v-if="!kavling.length" class="ps-hampa">Tidak ada kavling yang cocok.</li>
          </ul>
          <div v-if="terpilihFitur && terpilihFitur.kategori === 'Kavling'" class="ps-rinci">
            <p class="text-[11px] font-bold uppercase tracking-wide text-sky-800">{{ terpilihFitur.kategori }} · {{ terpilihFitur.nama }}</p>
            <p class="text-[17px] font-black text-cam-ink">{{ terpilihFitur.kavling || terpilihFitur.nama }} <span class="text-[12px] font-semibold text-stone-500">{{ terpilihFitur.tipe }}</span></p>
            <p>Luas terukur <b class="num">{{ terpilihFitur.luas ? n(terpilihFitur.luas, 0) + ' m²' : '—' }}</b> · di data <b class="num">{{ terpilihFitur.luas_tanah ? n(terpilihFitur.luas_tanah, 0) + ' m²' : '—' }}</b></p>
            <p v-if="terpilihFitur.selisih !== null && Math.abs(terpilihFitur.selisih ?? 0) > props.ambangSelisih" class="awas">
              Selisih {{ n(terpilihFitur.selisih ?? 0, 1) }}% — samakan dengan ukuran surveyor sebelum PPJB/AJB.
            </p>
            <Link :href="`/propertia/kavling${props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''}`" class="eq-btn-mini mt-2 inline-flex">Buka data kavling</Link>
          </div>
          <details v-if="umum.length" class="ps-umum">
            <summary>{{ umum.length }} fitur lain — jalan, taman, fasum, batas</summary>
            <ul>
              <li v-for="f in umum" :key="f.id"><i :style="{ background: props.warnaKategori[f.kategori] ?? '#E879F9' }" />{{ f.nama }}
                <span class="num">{{ f.luas ? (f.luas >= 10000 ? `${ha(f.luas)} ha` : `${n(f.luas, 0)} m²`) : f.kategori }}</span></li>
            </ul>
          </details>
          <p v-if="(props.belumTerpeta ?? []).length" class="ps-belum">
            <b>Belum berpoligon:</b> {{ props.belumTerpeta.slice(0, 18).join(', ') }}{{ props.belumTerpeta.length > 18 ? ` dan ${props.belumTerpeta.length - 18} lagi` : '' }}
          </p>
        </div>
      </Kartu>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 items-start">
      <Kartu judul="Unggah batas kavling" ket="KMZ dari Google Earth, KML, atau GeoJSON — maksimal 20 MB" ikon="upload" warna="hijau" rapat>
        <form v-if="izin.tambah" class="px-5 pb-5 space-y-3" @submit.prevent="unggah">
          <label class="ps-berkas" :class="{ isi: form.berkas }">
            <input ref="masukan" type="file" accept=".kmz,.kml,.geojson,.json,application/vnd.google-earth.kmz,application/vnd.google-earth.kml+xml,application/geo+json" @change="pilihBerkas" />
            <Ikon nama="upload" :ukuran="20" />
            <span>{{ form.berkas ? form.berkas.name : 'Pilih berkas .kmz, .kml, atau .geojson' }}</span>
          </label>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="block"><span class="ps-label block">Proyek</span>
              <select v-model="form.proyek" class="ps-input w-full">
                <option value="">— tanpa proyek —</option>
                <option v-for="p in props.proyek" :key="p" :value="p">{{ p }}</option>
              </select>
            </label>
            <label class="ps-centang"><input v-model="form.ganti" type="checkbox" /> Ganti peta lama proyek ini</label>
          </div>
          <p v-if="form.errors.berkas" class="ps-galat" role="alert">{{ form.errors.berkas }}</p>
          <button type="submit" class="eq-btn-utama" :disabled="!form.berkas || form.processing">{{ form.processing ? 'Mengunggah…' : 'Unggah & petakan' }}</button>
        </form>
        <p v-else class="px-5 pb-5 text-[13px] text-stone-500">Peran Anda hanya dapat melihat peta.</p>
      </Kartu>

      <Kartu judul="Ekspor & aturan penamaan" ket="Bawa site plan berwarna status ke Google Earth" ikon="download" warna="biru" rapat>
        <div class="px-5 pb-5 space-y-3 text-[13px] text-stone-600">
          <div class="flex flex-wrap gap-2">
            <a :href="`/propertia/peta-satelit/kmz${kueri}`" class="eq-btn-utama inline-flex items-center gap-2" :class="{ 'pointer-events-none opacity-50': !fitur.length }"><Ikon nama="download" :ukuran="15" />KMZ Google Earth</a>
            <a :href="`/propertia/peta-satelit/geojson${kueri}`" class="eq-btn-lain inline-flex items-center gap-2" :class="{ 'pointer-events-none opacity-50': !fitur.length }"><Ikon nama="download" :ukuran="15" />GeoJSON</a>
            <Link :href="`/propertia/peta-kavling${props.perusahaan ? `?perusahaan=${props.perusahaan}` : ''}`" class="eq-btn-lain">Rapikan fitur</Link>
          </div>
          <ul class="ps-aturan">
            <li><b>Nama placemark = kode kavling.</b> "A-01", "A01", dan "Kav A-1" dibaca sama; yang tidak cocok tetap tersimpan sebagai kavling belum tersambung.</li>
            <li><b>Fitur lain dikenali dari namanya:</b> "Batas kawasan", "Jalan …", "Taman …", "Masjid/Clubhouse" (fasum), "Gerbang". Kolom <i>kategori</i> di ExtendedData mengalahkan tebakan nama.</li>
            <li><b>Luas dihitung dari poligonnya</b> (dikurangi lubang), lalu dibandingkan dengan luas tanah di data kavling.</li>
            <li>KMZ hasil ekspor dapat diunggah ulang: marka luasnya dilewati, kategorinya terbaca kembali.</li>
          </ul>
        </div>
      </Kartu>
    </div>
  </div>
</template>

<style scoped>
.ps-chip { padding: 6px 13px; border-radius: 999px; border: 1px solid #E7E5E4; background: #fff; font-size: 12px; font-weight: 700; color: #44403C; }
.ps-chip.aktif { border-color: #0466C8; background: #EAF3FE; color: #031D40; }
.ps-angka { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.ps-angka > div { padding: 13px 15px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ps-angka span { font-size: 11.5px; font-weight: 700; color: #78716C; }
.ps-angka b { font-size: 24px; font-weight: 900; color: #031D40; line-height: 1.1; }
.ps-angka small { font-size: 13px; font-weight: 700; color: #57534E; }
.ps-angka em { font-style: normal; font-size: 11.5px; color: #A8A29E; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ps-angka .awas { border-color: #FCD34D; background: #FFFBEB; }
.ps-angka .awas b { color: #B45309; }
@media (max-width: 900px) { .ps-angka { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.ps-mode { display: inline-flex; padding: 3px; border-radius: 11px; background: #F1F5F9; gap: 2px; }
.ps-mode button { padding: 5px 12px; border-radius: 8px; font-size: 12px; font-weight: 800; color: #475569; }
.ps-mode button.aktif { background: #fff; color: #031D40; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
.ps-mode button:disabled { opacity: .45; cursor: not-allowed; }
.ps-legenda { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-bottom: 10px; font-size: 12px; font-weight: 600; color: #44403C; }
.ps-legenda span { display: inline-flex; align-items: center; gap: 6px; }
.ps-legenda i { width: 11px; height: 11px; border-radius: 3px; border: 1px solid rgba(15, 23, 42, .15); }
.ps-legenda .umum { color: #78716C; }
.ps-kaki { margin-top: 8px; font-size: 11px; color: #A8A29E; }
.ps-catatan { margin-bottom: 8px; padding: 8px 12px; border-radius: 10px; background: #FFFBEB; color: #92400E; font-size: 12px; font-weight: 600; }
.ps-kosong { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 56px 20px; text-align: center; color: #78716C; font-size: 13px; border: 1px dashed #CBD5E1; border-radius: 16px; }
.ps-input { border: 1px solid #E2E8F0; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; color: #0F172A; min-width: 0; }
.ps-daftar { max-height: 420px; overflow-y: auto; display: flex; flex-direction: column; gap: 3px; margin: 0 -4px; padding: 0 4px; }
.ps-daftar button { width: 100%; display: grid; grid-template-columns: 11px 58px 1fr auto; align-items: center; gap: 9px; padding: 7px 9px; border-radius: 10px; text-align: left; font-size: 12.5px; }
.ps-daftar button:hover { background: #F1F5F9; }
.ps-daftar button.aktif { background: #EAF3FE; box-shadow: inset 0 0 0 1px #93C5FD; }
.ps-daftar i { width: 11px; height: 11px; border-radius: 3px; }
.ps-daftar b { font-weight: 900; color: #031D40; }
.ps-daftar span { color: #475569; }
.ps-daftar em { font-style: normal; font-size: 11px; color: #78716C; justify-self: end; }
.ps-daftar em.awas { color: #B45309; font-weight: 800; }
.ps-daftar em.lepas { color: #BE123C; }
.ps-hampa { padding: 14px; text-align: center; color: #A8A29E; font-size: 12.5px; }
.ps-rinci { padding: 12px 13px; border-radius: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; font-size: 12.5px; color: #334155; display: flex; flex-direction: column; gap: 3px; }
.awas { color: #B45309; }
.ps-umum { font-size: 12px; color: #57534E; }
.ps-umum summary { cursor: pointer; font-weight: 700; }
.ps-umum ul { margin-top: 6px; display: flex; flex-direction: column; gap: 4px; }
.ps-umum li { display: grid; grid-template-columns: 11px 1fr auto; align-items: center; gap: 8px; }
.ps-umum i { width: 11px; height: 11px; border-radius: 3px; border: 1px solid rgba(15, 23, 42, .15); }
.ps-belum { font-size: 12px; color: #78716C; }
.ps-berkas { position: relative; display: flex; align-items: center; gap: 10px; padding: 16px; border: 1.5px dashed #94A3B8; border-radius: 14px; color: #475569; font-size: 13px; font-weight: 700; cursor: pointer; }
.ps-berkas.isi { border-color: #16A34A; background: #F0FDF4; color: #166534; }
.ps-berkas input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.ps-label { display: block; font-size: 11.5px; font-weight: 700; color: #57534E; margin-bottom: 4px; }
.ps-centang { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #334155; padding-top: 20px; }
.ps-galat { color: #B91C1C; font-size: 12.5px; font-weight: 600; }
.ps-aturan { display: flex; flex-direction: column; gap: 7px; padding-left: 18px; list-style: disc; }
:root[data-tema="gelap"] .ps-angka > div, :root[data-tema="gelap"] .ps-chip, :root[data-tema="gelap"] .ps-input { background: #1B2124; border-color: #2E373C; color: #E8EDEF; }
:root[data-tema="gelap"] .ps-angka b, :root[data-tema="gelap"] .ps-daftar b { color: #DCE8FB; }
:root[data-tema="gelap"] .ps-angka .awas { background: #2A2412; border-color: #6B5310; }
:root[data-tema="gelap"] .ps-daftar button:hover, :root[data-tema="gelap"] .ps-mode { background: #20272B; }
:root[data-tema="gelap"] .ps-daftar button.aktif { background: #172A45; }
:root[data-tema="gelap"] .ps-rinci { background: #1B2124; border-color: #2E373C; color: #D5DDE1; }
:root[data-tema="gelap"] .ps-mode button.aktif { background: #2E373C; color: #fff; }
:root[data-tema="gelap"] .ps-legenda, :root[data-tema="gelap"] .ps-aturan, :root[data-tema="gelap"] .ps-centang { color: #C9D3D8; }
:root[data-tema="gelap"] .ps-berkas { border-color: #4B5563; color: #C9D3D8; }
</style>
