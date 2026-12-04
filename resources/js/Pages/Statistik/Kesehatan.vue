<script setup lang="ts">
/*
  Kesehatan kerja — absensi sakit, spell, PAK, KAPTK.

  Satu absensi sakit = satu surat keterangan. Mesin spell di server
  menggabungkan absensi yang bersambung (tumpang tindih atau berjarak
  satu hari) menjadi satu SPELL — satu episode sakit. Absensi yang
  terpisah lebih jauh tetapi masih dalam 30 hari hanya dapat ditautkan
  oleh dokter, dengan alasan medis yang tercatat di jejak audit.

  Diagnosis hanya terbaca dan tertulis oleh pemegang hak medis; yang
  lain melihat golongan ICD-10 saja. Enam indikator Kepdirjen 185/2019
  dihitung dari register ini dan dari jam kerja yang disetujui.
*/
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import Dialog from '../../Components/Dialog.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Garis from '../../Grafik/Garis.vue';
import Kolom from '../../Grafik/Kolom.vue';
import { useDialog } from '../../dialog';
import { n, tgl } from '../../energi';
import { alamat, hariIni, namaBulan } from './bantu';
import './statistik.css';

type Tab = 'absen' | 'pak' | 'kaptk';

const props = propHalaman();
const app = computed(() => props.aplikasi);
const izin = computed(() => props.izin ?? {});
const medis = computed(() => !!props.medis);
const icd = computed<Record<string, string>>(() => props.icd ?? {});
const { dialog, tanya, minta, batal, lanjut } = useDialog();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const opsi = (selesai?: () => void) => ({
  preserveScroll: true, preserveState: true,
  onError: (e: Record<string, string>) => { galat.value = e; },
  onSuccess: () => { galat.value = {}; selesai?.(); },
});
const galat = ref<Record<string, string>>({});

function gantiBulan(e: Event) {
  const v = (e.target as HTMLInputElement).value;
  if (!/^\d{4}-\d{2}$/.test(v)) return;
  const q = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...q, bulan: v, tab: tab.value }, { preserveScroll: true });
}

/* ── indikator ── */
const INDIKATOR: { kunci: string; label: string; satuan: string; ket: string }[] = [
  { kunci: 'rasio_kelayakan', label: 'Rasio kelayakan kerja', satuan: '%', ket: 'pekerja layak MCU ÷ pekerja × 100' },
  { kunci: 'cmr', label: 'CMR', satuan: '%', ket: 'pekerja sakit (bukan kecelakaan) ÷ pekerja × 100' },
  { kunci: 'mfr', label: 'MFR', satuan: '', ket: 'pekerja sakit ÷ jam kerja × 1 juta' },
  { kunci: 'ssr', label: 'SSR', satuan: '', ket: 'hari hilang karena sakit ÷ spell × 1 juta' },
  { kunci: 'asr', label: 'ASR', satuan: '', ket: 'hari hilang karena sakit ÷ jam kerja × 1 juta' },
  { kunci: 'fr_pak', label: 'FR PAK', satuan: '', ket: 'kasus PAK ÷ tenaga kerja × 1 juta' },
];
const kini = computed(() => props.indikator?.kini ?? {});
const ytd = computed(() => props.indikator?.ytd ?? {});
const seri = computed<any[]>(() => props.seri ?? []);
const labelSeri = computed(() => seri.value.map(s => namaBulan(s.bulan, true)));

/* ── tab ── */
const tab = ref<Tab>((props.tab as Tab) ?? 'absen');
function pilihTab(t: Tab) {
  tab.value = t;
  const q = new URLSearchParams(window.location.search);
  q.set('tab', t);
  window.history.replaceState(window.history.state, '', `${window.location.pathname}?${q.toString()}`);
}

/* ── pemilih pekerja dari register MCU ── */
const pekerja = computed<{ nama: string; nrp: string; perusahaan: string | null }[]>(() => props.pekerja ?? []);
function isiDariNrp(f: { nrp: string; pekerja: string; perusahaan: string }) {
  const p = pekerja.value.find(x => (x.nrp ?? '').toUpperCase() === f.nrp.trim().toUpperCase());
  if (!p) return;
  if (!f.pekerja) f.pekerja = p.nama;
  if (!f.perusahaan && p.perusahaan) f.perusahaan = p.perusahaan;
}
function isiDariNama(f: { nrp: string; pekerja: string; perusahaan: string }) {
  const p = pekerja.value.find(x => x.nama === f.pekerja.trim());
  if (!p) return;
  if (!f.nrp) f.nrp = p.nrp;
  if (!f.perusahaan && p.perusahaan) f.perusahaan = p.perusahaan;
}

/* ═════════ absensi sakit ═════════ */
const absen = computed<any[]>(() => props.absen ?? []);
const cari = ref('');
const saringAsal = ref('');
const absenTampil = computed(() => {
  const c = cari.value.trim().toLowerCase();
  return absen.value.filter(a => (!saringAsal.value || a.asal === saringAsal.value)
    && (!c || `${a.pekerja} ${a.nrp} ${a.perusahaan ?? ''}`.toLowerCase().includes(c)));
});
const ringkasAbsen = computed(() => {
  const penyakit = absen.value.filter(a => a.asal === 'penyakit');
  const spell = new Set(penyakit.map(a => a.spell_id).filter(Boolean));
  return {
    absen: absen.value.length, hari: absen.value.reduce((s, a) => s + (a.hari ?? 0), 0),
    spell: spell.size, kecelakaan: absen.value.filter(a => a.asal === 'kecelakaan').length,
    tautan: penyakit.filter(a => (a.riwayat ?? []).length && !a.spell?.digabung).length,
  };
});

const panelAbsen = ref<null | { id: number | null }>(null);
const fa = reactive({ pekerja: '', nrp: '', perusahaan: '', mulai: '', selesai: '', asal: 'penyakit', golongan_icd: '', diagnosis: '', no_surat: '', dokter: '' });
const hariForm = computed(() => {
  if (!fa.mulai || !fa.selesai || fa.selesai < fa.mulai) return 0;
  return Math.round((new Date(`${fa.selesai}T00:00:00`).getTime() - new Date(`${fa.mulai}T00:00:00`).getTime()) / 86400000) + 1;
});
function bukaAbsen(a: any | null) {
  galat.value = {};
  Object.assign(fa, a ? {
    pekerja: a.pekerja ?? '', nrp: a.nrp ?? '', perusahaan: a.tertulis ?? '', mulai: a.mulai ?? '', selesai: a.selesai ?? '', asal: a.asal ?? 'penyakit',
    golongan_icd: a.golongan_icd ?? '', diagnosis: a.diagnosis ?? '', no_surat: a.no_surat ?? '', dokter: a.dokter ?? '',
  } : { pekerja: '', nrp: '', perusahaan: '', mulai: hariIni(), selesai: hariIni(), asal: 'penyakit', golongan_icd: '', diagnosis: '', no_surat: '', dokter: '' });
  panelAbsen.value = { id: a?.id ?? null };
}
function simpanAbsen() {
  if (!panelAbsen.value) return;
  const data = { ...fa, golongan_icd: fa.golongan_icd || null, diagnosis: medis.value ? (fa.diagnosis || null) : undefined };
  const id = panelAbsen.value.id;
  if (id) router.put(u(`/statistik/kesehatan/absen/${id}`), data, opsi(() => { panelAbsen.value = null; }));
  else router.post(u('/statistik/kesehatan/absen'), data, opsi(() => { panelAbsen.value = null; }));
}
async function hapusAbsen(a: any) {
  if (!await tanya({ judul: 'Hapus absensi sakit', pesan: `${a.pekerja} (${a.nrp}) · ${tgl(a.mulai)} s.d. ${tgl(a.selesai)}. Spell-nya dihitung ulang.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(u(`/statistik/kesehatan/absen/${a.id}`), { preserveScroll: true, preserveState: true });
}

/* spell: tautkan / pisahkan — hak medis */
const panelGabung = ref<any | null>(null);
const fg = reactive({ spell_id: 0, alasan: '' });
function bukaGabung(a: any) {
  galat.value = {};
  fg.spell_id = a.riwayat?.[0]?.id ?? 0;
  fg.alasan = '';
  panelGabung.value = a;
}
function simpanGabung() {
  if (!panelGabung.value) return;
  router.post(u(`/statistik/kesehatan/absen/${panelGabung.value.id}/gabung`), { ...fg }, opsi(() => { panelGabung.value = null; }));
}
async function pisah(a: any) {
  const alasan = await minta({ judul: 'Pisahkan dari spell', pesan: `${a.pekerja} · ${tgl(a.mulai)} s.d. ${tgl(a.selesai)} akan berdiri sebagai spell sendiri.`, label: 'Alasan medis', jenis: 'panjang', wajib: true, min: 10, labelAksi: 'Pisahkan' });
  if (alasan === null) return;
  router.post(u(`/statistik/kesehatan/absen/${a.id}/pisah`), { alasan }, opsi());
}

async function imporMiners() {
  if (!await tanya({ judul: 'Impor dari Miners', pesan: 'Rekam MCU dan kompetensi dari modul Miners perusahaan ini disalin ke register OHSEC. Aman diulang — baris yang sudah pernah diimpor diperbarui, tidak digandakan.', labelAksi: 'Impor' })) return;
  router.post(u('/statistik/impor-miners'), {}, { preserveScroll: true, preserveState: true });
}

/* ═════════ PAK ═════════ */
const pak = computed<any[]>(() => props.pak ?? []);
const STATUS_PAK: Record<string, { label: string; kelas: string }> = {
  dugaan: { label: 'Dugaan', kelas: 'st-emas' }, ditetapkan: { label: 'Ditetapkan PAK', kelas: 'st-merah' }, bukan_pak: { label: 'Bukan PAK', kelas: 'st-abu' },
};
const panelPak = ref<null | { id: number | null }>(null);
const fp = reactive({ pekerja: '', nrp: '', perusahaan: '', tanggal: '', golongan_icd: '', diagnosis: '', paparan: '', dokter: '', status: 'dugaan', dilaporkan: false });
function bukaPak(p: any | null) {
  galat.value = {};
  Object.assign(fp, p ? {
    pekerja: p.pekerja ?? '', nrp: p.nrp ?? '', perusahaan: p.tertulis ?? '', tanggal: p.tanggal ?? '', golongan_icd: p.golongan_icd ?? '',
    diagnosis: p.diagnosis ?? '', paparan: p.paparan ?? '', dokter: p.dokter ?? '', status: p.status ?? 'dugaan', dilaporkan: !!p.dilaporkan_pada,
  } : { pekerja: '', nrp: '', perusahaan: '', tanggal: hariIni(), golongan_icd: '', diagnosis: '', paparan: '', dokter: '', status: 'dugaan', dilaporkan: false });
  panelPak.value = { id: p?.id ?? null };
}
function simpanPak() {
  if (!panelPak.value) return;
  const data = { ...fp, golongan_icd: fp.golongan_icd || null };
  const id = panelPak.value.id;
  if (id) router.put(u(`/statistik/kesehatan/pak/${id}`), data, opsi(() => { panelPak.value = null; }));
  else router.post(u('/statistik/kesehatan/pak'), data, opsi(() => { panelPak.value = null; }));
}
async function hapusPak(p: any) {
  if (!await tanya({ judul: 'Hapus kasus PAK', pesan: `${p.pekerja} · ${tgl(p.tanggal)}.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(u(`/statistik/kesehatan/pak/${p.id}`), { preserveScroll: true, preserveState: true });
}

/* ═════════ KAPTK ═════════ */
const kaptk = computed<any[]>(() => props.kaptk ?? []);
const panelKaptk = ref<null | { id: number | null }>(null);
const fk = reactive({ waktu: '', pekerja: '', nrp: '', perusahaan: '', area: '', uraian: '', tindakan: '', dilaporkan: false });
function sekarangLokal() {
  const d = new Date();
  return `${hariIni(d)}T${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}
function bukaKaptk(k: any | null) {
  galat.value = {};
  Object.assign(fk, k ? {
    waktu: (k.waktu ?? '').replace(' ', 'T'), pekerja: k.pekerja ?? '', nrp: k.nrp ?? '', perusahaan: k.tertulis ?? '', area: k.area ?? '',
    uraian: k.uraian ?? '', tindakan: k.tindakan ?? '', dilaporkan: !!k.dilaporkan_pada,
  } : { waktu: sekarangLokal(), pekerja: '', nrp: '', perusahaan: '', area: '', uraian: '', tindakan: '', dilaporkan: false });
  panelKaptk.value = { id: k?.id ?? null };
}
function simpanKaptk() {
  if (!panelKaptk.value) return;
  const id = panelKaptk.value.id;
  const data = { ...fk, uraian: id && !medis.value ? undefined : (fk.uraian || null) };
  if (id) router.put(u(`/statistik/kesehatan/kaptk/${id}`), data, opsi(() => { panelKaptk.value = null; }));
  else router.post(u('/statistik/kesehatan/kaptk'), data, opsi(() => { panelKaptk.value = null; }));
}
async function hapusKaptk(k: any) {
  if (!await tanya({ judul: 'Hapus KAPTK', pesan: `${k.pekerja} · ${k.waktu}.`, labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(u(`/statistik/kesehatan/kaptk/${k.id}`), { preserveScroll: true, preserveState: true });
}
/* Pemberitahuan awal KAPTK: target < 6 jam, batas < 24 jam. */
const nadaKaptk = (k: any) => (k.dilaporkan_pada ? (k.jam <= 6 ? 'st-hijau' : k.jam < 24 ? 'st-emas' : 'st-merah') : (k.jam < 6 ? 'st-biru' : k.jam < 24 ? 'st-emas' : 'st-merah'));
</script>

<template>
  <Head title="Kesehatan Kerja · OHSEC Statistik" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center justify-between gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Kesehatan" aktif="_kesehatan" :tambahan="props.halaman?.Kesehatan ?? []" />
      <div class="flex flex-wrap items-end gap-3">
        <label class="st-label">Bulan<input type="month" class="st-isian kecil" :value="props.bulan" @change="gantiBulan"></label>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" />
      </div>
    </section>

    <section class="st-angka">
      <div v-for="i in INDIKATOR" :key="i.kunci">
        <span>{{ i.label }}</span>
        <b class="num">{{ n(kini[i.kunci], 2) }}{{ i.satuan }}</b>
        <small>YTD {{ n(ytd[i.kunci], 2) }}{{ i.satuan }} · {{ i.ket }}</small>
      </div>
    </section>

    <section class="st-angka">
      <div><span>Tenaga kerja</span><b class="num">{{ n(kini.tenaga, 0) }}</b><small>{{ n(kini.layak, 0) }} layak kerja menurut MCU</small></div>
      <div><span>Pekerja sakit</span><b class="num">{{ n(kini.sakit, 0) }}</b><small>{{ n(kini.spell, 0) }} spell · {{ n(kini.hari_sakit, 0) }} hari hilang</small></div>
      <div><span>PAK</span><b class="num">{{ n(kini.pak, 0) }}</b><small>YTD {{ n(ytd.pak, 0) }} kasus ditetapkan</small></div>
      <div><span>KAPTK</span><b class="num">{{ n(kini.kaptk, 0) }}</b><small>YTD {{ n(ytd.kaptk, 0) }} kejadian</small></div>
      <div><span>Jam kerja bulan ini</span><b class="num">{{ n(props.indikator?.jam, 0) }}</b><small>disetujui KTT/PJO — pembagi MFR dan ASR</small></div>
    </section>

    <section class="grid gap-4 xl:grid-cols-2">
      <KartuGrafik judul="Frekuensi & keparahan sakit" catatan="MFR dan ASR per bulan — per 1 juta jam kerja">
        <Garis :label="labelSeri" :deret="[{ nama: 'MFR', nilai: seri.map(s => s.mfr) }, { nama: 'ASR', nilai: seri.map(s => s.asr) }]" />
      </KartuGrafik>
      <KartuGrafik judul="Pekerja sakit, spell & hari hilang" catatan="Batang: pekerja sakit dan spell · garis: hari hilang">
        <Kolom :label="labelSeri" :deret="[{ nama: 'Pekerja sakit', nilai: seri.map(s => s.sakit) }, { nama: 'Spell', nilai: seri.map(s => s.spell) }]" :garis="{ nama: 'Hari hilang', nilai: seri.map(s => s.hari_sakit) }" />
      </KartuGrafik>
    </section>

    <div class="st-tab" role="tablist" aria-label="Register kesehatan">
      <button type="button" role="tab" :aria-selected="tab === 'absen'" :class="{ aktif: tab === 'absen' }" @click="pilihTab('absen')">Absensi sakit & spell · {{ absen.length }}</button>
      <button type="button" role="tab" :aria-selected="tab === 'pak'" :class="{ aktif: tab === 'pak' }" @click="pilihTab('pak')">Penyakit akibat kerja · {{ pak.length }}</button>
      <button type="button" role="tab" :aria-selected="tab === 'kaptk'" :class="{ aktif: tab === 'kaptk' }" @click="pilihTab('kaptk')">KAPTK · {{ kaptk.length }}</button>
    </div>

    <!-- ═════════ absensi sakit ═════════ -->
    <Kartu v-if="tab === 'absen'" judul="Absensi sakit" :ket="`${ringkasAbsen.absen} surat · ${ringkasAbsen.hari} hari · ${ringkasAbsen.spell} spell penyakit · ${ringkasAbsen.kecelakaan} karena kecelakaan`" ikon="activity" warna="toska" rapat>
      <template #aksi>
        <div class="flex flex-wrap gap-2">
          <button v-if="izin.tambah" type="button" class="eq-btn-lain inline-flex items-center gap-2" @click="imporMiners"><Ikon nama="download" :ukuran="15" />Impor MCU dari Miners</button>
          <button v-if="izin.tambah" type="button" class="eq-btn-utama" @click="bukaAbsen(null)">+ Catat absensi</button>
        </div>
      </template>
      <div class="flex flex-wrap items-end gap-3 px-5 pb-3">
        <label class="st-label">Cari<input v-model="cari" type="search" class="st-isian kecil" placeholder="Nama, NRP, perusahaan"></label>
        <label class="st-label">Asal
          <select v-model="saringAsal" class="st-isian kecil">
            <option value="">Semua</option><option value="penyakit">Penyakit</option><option value="kecelakaan">Kecelakaan</option>
          </select>
        </label>
        <p v-if="ringkasAbsen.tautan && medis" class="st-catatan peringatan">{{ ringkasAbsen.tautan }} absensi punya spell lain dalam 30 hari — periksa apakah episode penyakitnya sama.</p>
      </div>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Pekerja</th><th>Periode</th><th class="text-right">Hari</th><th>Asal · ICD-10</th><th>Spell</th><th>30 hari sebelumnya</th><th /></tr></thead>
          <tbody>
            <tr v-for="a in absenTampil" :key="a.id">
              <td class="min-w-[180px]"><p class="font-bold text-cam-ink">{{ a.pekerja }}</p><p class="text-[11px] text-stone-500">{{ a.nrp }} · {{ a.perusahaan || '—' }}</p></td>
              <td class="whitespace-nowrap">{{ tgl(a.mulai) }} – {{ tgl(a.selesai) }}<p v-if="a.no_surat || a.dokter" class="text-[10.5px] text-stone-400">{{ [a.no_surat, a.dokter].filter(Boolean).join(' · ') }}</p></td>
              <td class="text-right num font-bold">{{ a.hari }}</td>
              <td class="min-w-[170px]">
                <span class="st-pita" :class="a.asal === 'kecelakaan' ? 'st-merah' : 'st-biru'">{{ a.asal === 'kecelakaan' ? 'Kecelakaan' : 'Penyakit' }}</span>
                <p v-if="a.golongan_icd" class="text-[11px] text-stone-600 mt-1"><b>{{ a.golongan_icd }}</b> {{ icd[a.golongan_icd] }}</p>
                <p v-if="a.diagnosis" class="text-[11px] text-stone-500 italic">{{ a.diagnosis }}</p>
              </td>
              <td class="min-w-[150px]">
                <template v-if="a.spell">
                  <p class="font-bold num">#{{ a.spell.id }} · {{ a.spell.absen }} surat · {{ a.spell.hari }} hari</p>
                  <p class="text-[10.5px] text-stone-500">{{ tgl(a.spell.mulai) }} – {{ tgl(a.spell.selesai) }}</p>
                  <span v-if="a.spell.digabung" class="st-pita st-ungu mt-1" :title="a.spell.alasan || ''">Ditautkan dokter</span>
                </template>
                <span v-else class="text-[11px] text-stone-400">{{ a.asal === 'kecelakaan' ? 'Dihitung di hari hilang kecelakaan' : '—' }}</span>
              </td>
              <td class="min-w-[150px]">
                <template v-if="(a.riwayat ?? []).length">
                  <span class="st-pita st-emas">{{ a.riwayat.length }} spell</span>
                  <p v-for="r in a.riwayat.slice(0, 2)" :key="r.id" class="text-[10.5px] text-stone-500">#{{ r.id }} · {{ tgl(r.mulai) }} · {{ r.hari }} hari{{ r.golongan_icd ? ' · ' + r.golongan_icd : '' }}</p>
                </template>
                <span v-else class="text-[11px] text-stone-400">—</span>
              </td>
              <td class="text-right whitespace-nowrap">
                <div class="inline-flex flex-wrap justify-end gap-1">
                  <button v-if="medis && a.asal === 'penyakit' && (a.riwayat ?? []).length" type="button" class="eq-btn-mini" @click="bukaGabung(a)">Tautkan</button>
                  <button v-if="medis && a.spell && a.spell.absen > 1" type="button" class="eq-btn-mini" @click="pisah(a)">Pisahkan</button>
                  <button v-if="a.milik && izin.ubah" type="button" class="eq-btn-mini" @click="bukaAbsen(a)">Ubah</button>
                  <button v-if="a.milik && izin.hapus" type="button" class="eq-btn-mini bahaya" @click="hapusAbsen(a)">Hapus</button>
                </div>
              </td>
            </tr>
            <tr v-if="!absenTampil.length"><td colspan="7" class="st-kosong">Tidak ada absensi sakit pada {{ namaBulan(props.bulan) }}.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <!-- ═════════ PAK ═════════ -->
    <Kartu v-if="tab === 'pak'" judul="Penyakit akibat kerja" :ket="`${pak.length} kasus tahun ini — yang ditetapkan masuk FR PAK`" ikon="shield-check" warna="ungu" rapat>
      <template #aksi>
        <button v-if="medis" type="button" class="eq-btn-utama" @click="bukaPak(null)">+ Catat PAK</button>
      </template>
      <p v-if="!medis" class="st-catatan mx-5 mb-3">Diagnosis dan penetapan PAK hanya dapat diisi pemegang hak medis (dokter perusahaan).</p>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Pekerja</th><th>Tanggal</th><th>ICD-10 · Diagnosis</th><th>Paparan</th><th>Status</th><th>Pelaporan</th><th /></tr></thead>
          <tbody>
            <tr v-for="p in pak" :key="p.id">
              <td class="min-w-[170px]"><p class="font-bold text-cam-ink">{{ p.pekerja }}</p><p class="text-[11px] text-stone-500">{{ p.nrp || '—' }} · {{ p.perusahaan || '—' }}</p></td>
              <td class="whitespace-nowrap">{{ tgl(p.tanggal) }}<p v-if="p.dokter" class="text-[10.5px] text-stone-400">{{ p.dokter }}</p></td>
              <td class="min-w-[180px]"><p v-if="p.golongan_icd" class="text-[11.5px]"><b>{{ p.golongan_icd }}</b> {{ icd[p.golongan_icd] }}</p><p v-if="p.diagnosis" class="text-[11px] text-stone-500 italic">{{ p.diagnosis }}</p></td>
              <td>{{ p.paparan || '—' }}</td>
              <td><span class="st-pita" :class="STATUS_PAK[p.status]?.kelas ?? 'st-abu'">{{ STATUS_PAK[p.status]?.label ?? p.status }}</span></td>
              <td class="whitespace-nowrap"><span v-if="p.dilaporkan_pada" class="st-pita st-hijau">Dilaporkan {{ p.dilaporkan_pada }}</span><span v-else-if="p.status === 'ditetapkan'" class="st-pita st-merah">Belum dilaporkan</span><span v-else class="text-[11px] text-stone-400">—</span></td>
              <td class="text-right whitespace-nowrap">
                <div class="inline-flex gap-1">
                  <button v-if="medis" type="button" class="eq-btn-mini" @click="bukaPak(p)">Ubah</button>
                  <button v-if="medis && izin.hapus" type="button" class="eq-btn-mini bahaya" @click="hapusPak(p)">Hapus</button>
                </div>
              </td>
            </tr>
            <tr v-if="!pak.length"><td colspan="7" class="st-kosong">Belum ada kasus PAK tahun ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <!-- ═════════ KAPTK ═════════ -->
    <Kartu v-if="tab === 'kaptk'" judul="Kejadian akibat penyakit tenaga kerja (KAPTK)" ket="Pemberitahuan awal: target kurang dari 6 jam, batas 24 jam sejak kejadian" ikon="siren" warna="merah" rapat>
      <template #aksi>
        <button v-if="izin.tambah" type="button" class="eq-btn-utama" @click="bukaKaptk(null)">+ Catat KAPTK</button>
      </template>
      <div class="overflow-x-auto">
        <table class="st-tabel">
          <thead><tr><th>Waktu</th><th>Pekerja</th><th>Area</th><th>Uraian · Tindakan</th><th>Pemberitahuan awal</th><th /></tr></thead>
          <tbody>
            <tr v-for="k in kaptk" :key="k.id">
              <td class="whitespace-nowrap num">{{ k.waktu }}</td>
              <td class="min-w-[170px]"><p class="font-bold text-cam-ink">{{ k.pekerja }}</p><p class="text-[11px] text-stone-500">{{ k.nrp || '—' }} · {{ k.perusahaan || '—' }}</p></td>
              <td>{{ k.area || '—' }}</td>
              <td class="min-w-[220px]"><p v-if="k.uraian" class="text-[11.5px]">{{ k.uraian }}</p><p v-else-if="!medis" class="text-[11px] text-stone-400">Uraian medis hanya untuk dokter</p><p v-if="k.tindakan" class="text-[11px] text-stone-500">Tindakan: {{ k.tindakan }}</p></td>
              <td class="whitespace-nowrap">
                <span class="st-pita" :class="nadaKaptk(k)">{{ k.dilaporkan_pada ? `Dilaporkan · ${n(k.jam, 1)} jam` : `Belum · ${n(k.jam, 1)} jam berjalan` }}</span>
                <p v-if="k.dilaporkan_pada" class="text-[10.5px] text-stone-400">{{ k.dilaporkan_pada }}</p>
              </td>
              <td class="text-right whitespace-nowrap">
                <div class="inline-flex gap-1">
                  <button v-if="izin.ubah" type="button" class="eq-btn-mini" @click="bukaKaptk(k)">Ubah</button>
                  <button v-if="izin.hapus" type="button" class="eq-btn-mini bahaya" @click="hapusKaptk(k)">Hapus</button>
                </div>
              </td>
            </tr>
            <tr v-if="!kaptk.length"><td colspan="6" class="st-kosong">Belum ada KAPTK tahun ini.</td></tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <datalist id="st-pekerja-nama"><option v-for="p in pekerja" :key="p.nrp" :value="p.nama">{{ p.nrp }}</option></datalist>
    <datalist id="st-pekerja-nrp"><option v-for="p in pekerja" :key="p.nrp" :value="p.nrp">{{ p.nama }}</option></datalist>
    <datalist id="st-perusahaan"><option v-for="p in props.perusahaanSaran ?? []" :key="p" :value="p" /></datalist>

    <!-- panel absensi -->
    <div v-if="panelAbsen" class="st-latar" @click.self="panelAbsen = null">
      <form class="st-panel space-y-4" @submit.prevent="simpanAbsen">
        <div class="flex items-start justify-between gap-3">
          <div><p class="st-kepala-panel">Absensi sakit</p><h2 class="text-lg font-black text-cam-ink">{{ panelAbsen.id ? 'Ubah absensi' : 'Catat absensi baru' }}</h2></div>
          <button type="button" class="st-x" aria-label="Tutup" @click="panelAbsen = null">×</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="st-label">Nama pekerja<input v-model="fa.pekerja" class="st-isian" list="st-pekerja-nama" required @change="isiDariNama(fa)"><span v-if="galat.pekerja" class="st-galat">{{ galat.pekerja }}</span></label>
          <label class="st-label">NRP<input v-model="fa.nrp" class="st-isian" list="st-pekerja-nrp" required @change="isiDariNrp(fa)"><span class="st-petunjuk">Kunci penggabungan spell — harus sama antarsurat</span><span v-if="galat.nrp" class="st-galat">{{ galat.nrp }}</span></label>
          <label class="st-label sm:col-span-2">Perusahaan (kontraktor)<input v-model="fa.perusahaan" class="st-isian" list="st-perusahaan"></label>
          <label class="st-label">Mulai<input v-model="fa.mulai" type="date" class="st-isian" required><span v-if="galat.mulai" class="st-galat">{{ galat.mulai }}</span></label>
          <label class="st-label">Selesai<input v-model="fa.selesai" type="date" class="st-isian" :min="fa.mulai" required><span class="st-petunjuk">{{ hariForm }} hari kalender</span><span v-if="galat.selesai" class="st-galat">{{ galat.selesai }}</span></label>
          <label class="st-label">Asal
            <select v-model="fa.asal" class="st-isian">
              <option value="penyakit">Penyakit (masuk spell & indikator)</option>
              <option value="kecelakaan">Kecelakaan (dihitung di hari hilang)</option>
            </select>
          </label>
          <label class="st-label">Golongan ICD-10
            <select v-model="fa.golongan_icd" class="st-isian">
              <option value="">—</option>
              <option v-for="(l, k) in icd" :key="k" :value="k">{{ k }} · {{ l }}</option>
            </select>
          </label>
          <label v-if="medis" class="st-label sm:col-span-2">Diagnosis (rahasia medis)<textarea v-model="fa.diagnosis" rows="2" class="st-isian" /></label>
          <label class="st-label">No. surat keterangan<input v-model="fa.no_surat" class="st-isian"></label>
          <label class="st-label">Dokter pemeriksa<input v-model="fa.dokter" class="st-isian"></label>
        </div>
        <p v-for="(g, k) in galat" :key="k" class="st-galat">{{ g }}</p>
        <div class="flex justify-end gap-2"><button type="button" class="eq-btn-lain" @click="panelAbsen = null">Batal</button><button type="submit" class="eq-btn-utama">Simpan</button></div>
      </form>
    </div>

    <!-- panel tautkan spell -->
    <div v-if="panelGabung" class="st-latar" @click.self="panelGabung = null">
      <form class="st-panel space-y-4" @submit.prevent="simpanGabung">
        <div class="flex items-start justify-between gap-3">
          <div><p class="st-kepala-panel">Keputusan dokter</p><h2 class="text-lg font-black text-cam-ink">Tautkan ke spell sebelumnya</h2></div>
          <button type="button" class="st-x" aria-label="Tutup" @click="panelGabung = null">×</button>
        </div>
        <p class="st-catatan">{{ panelGabung.pekerja }} · {{ tgl(panelGabung.mulai) }} s.d. {{ tgl(panelGabung.selesai) }}. Bila episode penyakitnya sama, kedua absensi dihitung SATU spell — SSR naik, jumlah spell turun. Alasan tercatat di jejak audit.</p>
        <fieldset class="space-y-2">
          <legend class="st-label mb-1">Spell tujuan</legend>
          <label v-for="r in panelGabung.riwayat" :key="r.id" class="flex items-center gap-3 rounded-xl border border-stone-200 px-3 py-2 text-[12.5px]">
            <input v-model="fg.spell_id" type="radio" :value="r.id" name="spell-tujuan">
            <span><b class="num">#{{ r.id }}</b> · {{ tgl(r.mulai) }} – {{ tgl(r.selesai) }} · {{ r.hari }} hari{{ r.golongan_icd ? ' · ' + r.golongan_icd + ' ' + (icd[r.golongan_icd] ?? '') : '' }}</span>
          </label>
        </fieldset>
        <label class="st-label">Alasan medis<textarea v-model="fg.alasan" rows="3" class="st-isian" minlength="10" required /><span class="st-petunjuk">Minimal 10 karakter</span></label>
        <p v-for="(g, k) in galat" :key="k" class="st-galat">{{ g }}</p>
        <div class="flex justify-end gap-2"><button type="button" class="eq-btn-lain" @click="panelGabung = null">Batal</button><button type="submit" class="eq-btn-utama" :disabled="!fg.spell_id || fg.alasan.trim().length < 10">Tautkan</button></div>
      </form>
    </div>

    <!-- panel PAK -->
    <div v-if="panelPak" class="st-latar" @click.self="panelPak = null">
      <form class="st-panel space-y-4" @submit.prevent="simpanPak">
        <div class="flex items-start justify-between gap-3">
          <div><p class="st-kepala-panel">Penyakit akibat kerja</p><h2 class="text-lg font-black text-cam-ink">{{ panelPak.id ? 'Ubah kasus PAK' : 'Catat kasus PAK' }}</h2></div>
          <button type="button" class="st-x" aria-label="Tutup" @click="panelPak = null">×</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="st-label">Nama pekerja<input v-model="fp.pekerja" class="st-isian" list="st-pekerja-nama" required @change="isiDariNama(fp)"><span v-if="galat.pekerja" class="st-galat">{{ galat.pekerja }}</span></label>
          <label class="st-label">NRP<input v-model="fp.nrp" class="st-isian" list="st-pekerja-nrp" @change="isiDariNrp(fp)"></label>
          <label class="st-label sm:col-span-2">Perusahaan (kontraktor)<input v-model="fp.perusahaan" class="st-isian" list="st-perusahaan"></label>
          <label class="st-label">Tanggal diagnosis<input v-model="fp.tanggal" type="date" class="st-isian" :max="hariIni()" required><span v-if="galat.tanggal" class="st-galat">{{ galat.tanggal }}</span></label>
          <label class="st-label">Status
            <select v-model="fp.status" class="st-isian">
              <option value="dugaan">Dugaan (belum masuk FR PAK)</option>
              <option value="ditetapkan">Ditetapkan PAK</option>
              <option value="bukan_pak">Bukan PAK</option>
            </select>
          </label>
          <label class="st-label">Golongan ICD-10
            <select v-model="fp.golongan_icd" class="st-isian">
              <option value="">—</option>
              <option v-for="(l, k) in icd" :key="k" :value="k">{{ k }} · {{ l }}</option>
            </select>
          </label>
          <label class="st-label">Paparan / faktor bahaya<input v-model="fp.paparan" class="st-isian" placeholder="debu silika, bising, getaran…"></label>
          <label class="st-label sm:col-span-2">Diagnosis<textarea v-model="fp.diagnosis" rows="2" class="st-isian" /></label>
          <label class="st-label">Dokter<input v-model="fp.dokter" class="st-isian"></label>
          <label class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600 sm:mt-6"><input v-model="fp.dilaporkan" type="checkbox">Sudah dilaporkan ke KaIT</label>
        </div>
        <p v-for="(g, k) in galat" :key="k" class="st-galat">{{ g }}</p>
        <div class="flex justify-end gap-2"><button type="button" class="eq-btn-lain" @click="panelPak = null">Batal</button><button type="submit" class="eq-btn-utama">Simpan</button></div>
      </form>
    </div>

    <!-- panel KAPTK -->
    <div v-if="panelKaptk" class="st-latar" @click.self="panelKaptk = null">
      <form class="st-panel space-y-4" @submit.prevent="simpanKaptk">
        <div class="flex items-start justify-between gap-3">
          <div><p class="st-kepala-panel">KAPTK</p><h2 class="text-lg font-black text-cam-ink">{{ panelKaptk.id ? 'Ubah KAPTK' : 'Catat KAPTK' }}</h2></div>
          <button type="button" class="st-x" aria-label="Tutup" @click="panelKaptk = null">×</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="st-label">Waktu kejadian<input v-model="fk.waktu" type="datetime-local" class="st-isian" required><span class="st-petunjuk">Waktu setempat (WITA)</span><span v-if="galat.waktu" class="st-galat">{{ galat.waktu }}</span></label>
          <label class="st-label">Area<input v-model="fk.area" class="st-isian"></label>
          <label class="st-label">Nama pekerja<input v-model="fk.pekerja" class="st-isian" list="st-pekerja-nama" required @change="isiDariNama(fk)"><span v-if="galat.pekerja" class="st-galat">{{ galat.pekerja }}</span></label>
          <label class="st-label">NRP<input v-model="fk.nrp" class="st-isian" list="st-pekerja-nrp" @change="isiDariNrp(fk)"></label>
          <label class="st-label sm:col-span-2">Perusahaan (kontraktor)<input v-model="fk.perusahaan" class="st-isian" list="st-perusahaan"></label>
          <label v-if="medis || !panelKaptk.id" class="st-label sm:col-span-2">Uraian kejadian<textarea v-model="fk.uraian" rows="3" class="st-isian" /><span v-if="!medis" class="st-petunjuk">Setelah tersimpan, uraian hanya dapat diubah dokter.</span></label>
          <label class="st-label sm:col-span-2">Tindakan<input v-model="fk.tindakan" class="st-isian" placeholder="dirujuk ke RS, evakuasi medis…"></label>
          <label class="flex items-center gap-2 text-[12.5px] font-bold text-stone-600"><input v-model="fk.dilaporkan" type="checkbox">Pemberitahuan awal sudah dikirim</label>
        </div>
        <p v-for="(g, k) in galat" :key="k" class="st-galat">{{ g }}</p>
        <div class="flex justify-end gap-2"><button type="button" class="eq-btn-lain" @click="panelKaptk = null">Batal</button><button type="submit" class="eq-btn-utama">Simpan</button></div>
      </form>
    </div>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
