<script setup lang="ts">
/*
  Profil pekerja — rekam kesehatan kerja satu orang.

  Membuka halaman ini TERCATAT di jejak audit, bersama tujuannya
  (review klinis, tindak lanjut, kelayakan, PAK, koreksi). Mengganti
  tujuan memuat ulang halaman supaya catatannya ikut berganti.

  Kiri: linimasa pemeriksaan. Kanan: pemeriksaan terpilih — skor
  terversi dengan rinciannya, audiogram terhadap baseline, dan
  observasi mentah ↔ baku. Nilai yang salah tidak pernah ditimpa:
  koreksi membuat baris baru dengan alasannya, baris lama tetap ada
  dan dapat diperlihatkan.

  Di bawahnya tren longitudinal dengan pita acuan, riwayat keputusan
  kelayakan, tugas tindak lanjut, dan kasus PAK.
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import Dialog from '../../Components/Dialog.vue';
import PetaRahma from '../../Components/Mohis/PetaRahma.vue';
import Audiogram from '../../Components/Mohis/Audiogram.vue';
import GarisPita from '../../Components/Mohis/GarisPita.vue';
import { useDialog } from '../../dialog';
import { n, tgl } from '../../energi';
import { alamat, fokusPanel, namaData, PITA_KELAYAKAN, PITA_PRIORITAS, PITA_RAHMA, sisaWaktu, teksPeringatan, teksTumpang, tglJam } from './bantu';
import './mohis.css';

type Obs = { id: number; kode: string; l: string; g: string; tampil: string; satuan: string | null; mentah: string | null; satuan_mentah: string | null;
  dikonversi: boolean; aktif: boolean; koreksi_dari: number | null; alasan: string | null; oleh: string | null; waktu: string | null };
type Kamus = { kode: string; l: string; g: string; satuan: string[]; opsi: Record<string, string> | null; min: number | null; maks: number | null; des: number | null; bulat: boolean };

const props = propHalaman();
const hak = computed<Record<string, boolean>>(() => props.hak ?? {});
const p = computed(() => props.pekerja ?? {});
const pilih = computed(() => props.pilih ?? null);
/* Tujuan membuka rekam: kunci = nilai yang dikirim, LABEL datang dari server (KlinisController::TUJUAN). */
const opsiTujuan = computed(() => Object.entries((props.tujuanOpsi ?? {}) as Record<string, string>).map(([nilai, label]) => ({ nilai, label })));
const periksa = computed<any[]>(() => props.periksa ?? []);
const seri = computed<any[]>(() => props.seri ?? []);
const kamus = computed<Kamus[]>(() => props.kamus ?? []);
const kamusPeta = computed(() => new Map(kamus.value.map(k => [k.kode, k])));
const labelPrioritas = computed<Record<string, string>>(() => props.labelPrioritas ?? {});
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const { dialog, tanya, batal, lanjut } = useDialog();
const galat = ref<Record<string, string>>({});
const sibuk = ref(false);
const opsi = (selesai?: () => void) => ({
  preserveScroll: true, preserveState: true,
  onStart: () => { sibuk.value = true; },
  onFinish: () => { sibuk.value = false; },
  onError: (e: Record<string, string>) => { galat.value = e; },
  onSuccess: () => { galat.value = {}; selesai?.(); },
});

function kunjungi(q: Record<string, string | number>) {
  const kini = Object.fromEntries(new URLSearchParams(window.location.search));
  router.get(window.location.pathname, { ...kini, ...q }, { preserveScroll: true });
}

/* ── observasi ── */
const urutGrup = computed(() => [...new Set(kamus.value.map(k => k.g))]);
/* Urutan di dalam grup mengikuti katalog, bukan abjad kode: abjad menaruh
   AUD_K_500 sesudah AUD_K_4000 dan TD_DIA sebelum TD_SIS. */
const urutKode = computed(() => new Map(kamus.value.map((k, i) => [k.kode, i])));
const posisiKode = (kode: string) => urutKode.value.get(kode) ?? Number.MAX_SAFE_INTEGER;
const tampilRiwayat = ref(false);
const obsAktif = computed<Obs[]>(() => (pilih.value?.observasi ?? []).filter((o: Obs) => o.aktif));
const obsLama = computed<Obs[]>(() => (pilih.value?.observasi ?? []).filter((o: Obs) => !o.aktif));
const grupObs = computed(() => {
  const peta = new Map<string, Obs[]>();
  for (const o of [...obsAktif.value, ...(tampilRiwayat.value ? obsLama.value : [])]) {
    if (!peta.has(o.g)) peta.set(o.g, []);
    peta.get(o.g)!.push(o);
  }
  const urut = (g: string) => { const i = urutGrup.value.indexOf(g); return i < 0 ? 999 : i; };

  return [...peta.entries()].sort((a, b) => urut(a[0]) - urut(b[0]))
    .map(([g, isi]) => ({ g, isi: isi.slice().sort((a, b) => posisiKode(a.kode) - posisiKode(b.kode) || a.kode.localeCompare(b.kode)
      || Number(b.aktif) - Number(a.aktif) || b.id - a.id) }));
});
const pernahKoreksi = (o: Obs) => o.koreksi_dari !== null;

/* ── skor ── */
const skor = computed<any[]>(() => pilih.value?.skor ?? []);
const rahma = computed(() => skor.value.find(s => s.kode === 'RAHMA') ?? null);
const skorLain = computed(() => skor.value.filter(s => s.kode !== 'RAHMA'));
const labelKode = (k: string) => namaData(k, kamusPeta.value);
const PITA_TINGKAT: Record<number, string> = { 0: 'mh-hijau', 1: 'mh-hijau', 2: 'mh-emas', 3: 'mh-jingga', 4: 'mh-merah' };
const pitaSkor = (s: any) => (s.kode === 'RAHMA' ? PITA_RAHMA[s.kategori] : (s.prioritas ? PITA_PRIORITAS[s.prioritas] : PITA_TINGKAT[s.tingkat ?? 0] ?? 'mh-abu'));

const adaAudio = computed(() => {
  const a = pilih.value?.audiogram;
  if (!a) return false;

  return Object.keys(a.kini?.K ?? {}).length > 0 || Object.keys(a.kini?.L ?? {}).length > 0;
});

/* ── tren longitudinal ── */
type Pita = { dari: number | null; sampai: number | null; keadaan: string; label: string; ket?: string };
const laki = computed(() => p.value.jenis_kelamin === 'Laki-laki');
const mmol = computed(() => props.satuanTampil === 'mmol/L');
const FAKTOR: Record<string, number> = { gdp: 18.016, tg: 88.57, hdl: 38.67 };

const DERET = computed(() => {
  const lp = laki.value ? 90 : 80;
  const hdl = laki.value ? 40 : 50;
  const d: { k: string; l: string; satuan: string; des: number; pita: Pita[]; min?: number; maks?: number; catatan?: (s: any) => string | null }[] = [
    { k: 'td_sis', l: 'Tekanan darah sistolik', satuan: 'mmHg', des: 0, min: 105, maks: 150,
      pita: [{ dari: null, sampai: 120, keadaan: 'baik', label: '< 120' }, { dari: 120, sampai: 140, keadaan: 'ingat', label: '120–139' }, { dari: 140, sampai: null, keadaan: 'gawat', label: '≥ 140' }],
      catatan: s => (s.td_sis !== null && s.td_dia !== null ? `TD ${n(s.td_sis, 0)}/${n(s.td_dia, 0)} mmHg` : null) },
    { k: 'lp', l: 'Lingkar perut', satuan: 'cm', des: 1, min: lp - 12, maks: lp + 8,
      pita: [{ dari: null, sampai: lp, keadaan: 'baik', label: `< ${lp}` }, { dari: lp, sampai: null, keadaan: 'serius', label: `≥ ${lp}`, ket: 'obesitas sentral' }] },
    { k: 'bmi', l: 'Indeks massa tubuh', satuan: 'kg/m²', des: 1, min: 20, maks: 27,
      pita: [{ dari: null, sampai: 18.5, keadaan: 'ingat', label: '< 18,5' }, { dari: 18.5, sampai: 23, keadaan: 'baik', label: '18,5–22,9' },
        { dari: 23, sampai: 25, keadaan: 'ingat', label: '23–24,9' }, { dari: 25, sampai: null, keadaan: 'serius', label: '≥ 25' }] },
    { k: 'gdp', l: 'Gula darah puasa', satuan: 'mg/dL', des: 0, min: 85, maks: 130,
      pita: [{ dari: null, sampai: 100, keadaan: 'baik', label: '< 100' }, { dari: 100, sampai: 126, keadaan: 'ingat', label: '100–125' }, { dari: 126, sampai: null, keadaan: 'gawat', label: '≥ 126' }] },
    { k: 'tg', l: 'Trigliserida', satuan: 'mg/dL', des: 0, min: 100, maks: 210,
      pita: [{ dari: null, sampai: 150, keadaan: 'baik', label: '< 150' }, { dari: 150, sampai: 200, keadaan: 'ingat', label: '150–199' }, { dari: 200, sampai: null, keadaan: 'serius', label: '≥ 200' }] },
    { k: 'hdl', l: 'Kolesterol HDL', satuan: 'mg/dL', des: 0, min: hdl - 10, maks: hdl + 15,
      pita: [{ dari: null, sampai: hdl, keadaan: 'serius', label: `< ${hdl}`, ket: 'HDL rendah' }, { dari: hdl, sampai: null, keadaan: 'baik', label: `≥ ${hdl}` }] },
    { k: 'egfr', l: 'eGFR (CKD-EPI 2021)', satuan: 'mL/min/1,73 m²', des: 0, min: 55, maks: 110,
      pita: [{ dari: null, sampai: 30, keadaan: 'gawat', label: 'G4–G5' }, { dari: 30, sampai: 60, keadaan: 'serius', label: 'G3' },
        { dari: 60, sampai: 90, keadaan: 'ingat', label: 'G2' }, { dari: 90, sampai: null, keadaan: 'baik', label: 'G1' }] },
    { k: 'fev1_z', l: 'FEV1 z-score', satuan: 'z', des: 2, min: -2.5, maks: 1,
      pita: [{ dari: null, sampai: -1.645, keadaan: 'serius', label: '< LLN' }, { dari: -1.645, sampai: null, keadaan: 'baik', label: '≥ LLN' }] },
    { k: 'aud_4k', l: 'Ambang dengar 4 kHz, telinga terburuk', satuan: 'dB HL', des: 0, min: 0, maks: 45,
      pita: [{ dari: null, sampai: 26, keadaan: 'baik', label: '≤ 25' }, { dari: 26, sampai: 41, keadaan: 'ingat', label: '26–40' }, { dari: 41, sampai: null, keadaan: 'serius', label: '> 40' }] },
  ];
  if (!mmol.value) return d;

  // Satuan tampil SI: nilai baku mg/dL dibagi faktornya, begitu pula batas pitanya.
  return d.map(x => {
    const f = FAKTOR[x.k];
    if (!f) return x;
    const bagi = (v: number | null | undefined) => (v === null || v === undefined ? v : Math.round((v / f) * 100) / 100);

    return { ...x, satuan: 'mmol/L', des: 2, min: bagi(x.min) as number, maks: bagi(x.maks) as number,
      pita: x.pita.map(pt => ({ ...pt, dari: bagi(pt.dari) as number | null, sampai: bagi(pt.sampai) as number | null,
        label: [pt.dari, pt.sampai].some(v => v !== null) ? pt.label.replace(/\d+/g, m => n(Number(m) / f, 1)) : pt.label })) };
  });
});
const nilaiSeri = (k: string) => seri.value.map(s => {
  const v = s[k];
  if (v === null || v === undefined) return null;
  const f = mmol.value ? FAKTOR[k] : undefined;

  return f ? Math.round((Number(v) / f) * 100) / 100 : Number(v);
});
const deretTampil = computed(() => DERET.value.filter(d => nilaiSeri(d.k).some(v => v !== null)));
const labelSeri = computed(() => seri.value.map(s => s.tanggal));

/* ── panel koreksi & tambah ── */
type Panel = { jenis: 'koreksi'; o: Obs } | { jenis: 'tambah' };
const panel = ref<Panel | null>(null);
const formPanel = ref<HTMLFormElement | null>(null);
fokusPanel(panel, formPanel);
function tutupPanel() {
  if (!sibuk.value) panel.value = null;
}
const f = reactive({ kode: '', nilai: '', satuan: '', alasan: '' });
const kamusPanel = computed(() => (panel.value?.jenis === 'koreksi' ? kamusPeta.value.get(panel.value.o.kode) : kamusPeta.value.get(f.kode)) ?? null);
const kodeTersedia = computed(() => {
  const ada = new Set(obsAktif.value.map(o => o.kode));

  return kamus.value.filter(k => !ada.has(k.kode));
});

function bukaKoreksi(o: Obs) {
  galat.value = {};
  const k = kamusPeta.value.get(o.kode);
  Object.assign(f, { kode: o.kode, nilai: '', satuan: k?.satuan?.[0] ?? '', alasan: '' });
  panel.value = { jenis: 'koreksi', o };
}
function bukaTambah() {
  galat.value = {};
  Object.assign(f, { kode: '', nilai: '', satuan: '', alasan: '' });
  panel.value = { jenis: 'tambah' };
}
function gantiKode() {
  f.nilai = '';
  f.satuan = kamusPeta.value.get(f.kode)?.satuan?.[0] ?? '';
}
function kirimPanel() {
  if (!panel.value || !pilih.value) return;
  const data = { nilai: f.nilai, satuan: f.satuan || null, alasan: f.alasan };
  if (panel.value.jenis === 'koreksi') {
    router.post(u(`/mohis/observasi/${panel.value.o.id}/koreksi`), data, opsi(() => { panel.value = null; }));
  } else {
    router.post(u(`/mohis/pemeriksaan/${pilih.value.id}/observasi`), { ...data, kode: f.kode }, opsi(() => { panel.value = null; }));
  }
}

async function hitungUlang() {
  if (!pilih.value) return;
  const ok = await tanya({
    judul: 'Hitung ulang skor pemeriksaan ini',
    pesan: 'Seluruh skor dihitung ulang dengan versi registri yang berlaku dari observasi aktif. Hasil versi lama tetap tersimpan sebagai riwayat.',
    labelAksi: 'Hitung ulang',
  });
  if (ok) router.post(u(`/mohis/pemeriksaan/${pilih.value.id}/hitung`), {}, opsi());
}

/* ── riwayat lain ── */
const kelayakan = computed<any[]>(() => props.kelayakan ?? []);
const tugas = computed<any[]>(() => props.tugas ?? []);
const pak = computed<any[]>(() => props.pak ?? []);
const STATUS_PAK: Record<string, string> = { draf: 'mh-abu', dirujuk: 'mh-biru', ditetapkan: 'mh-toska' };
const LABEL_PAK: Record<string, string> = { draf: 'Draf', dirujuk: 'Dirujuk', ditetapkan: 'Ditetapkan' };
const PITA_TUGAS: Record<string, string> = { terbuka: 'mh-emas', dijadwalkan: 'mh-biru', selesai: 'mh-hijau', batal: 'mh-abu' };
</script>

<template>
  <Head :title="`MOHIS — ${p.nama ?? 'Profil pekerja'}`" />
  <div class="mh-hal space-y-4">
    <section class="mh-kepala">
      <div class="min-w-0">
        <Link :href="u('/mohis/kohort')" class="mh-tautan text-[11.5px] inline-flex items-center gap-1"><Ikon nama="arrow-left" :ukuran="13" />Kohort pekerja</Link>
        <h1 class="text-[22px] font-black text-cam-ink leading-tight mt-1">{{ p.nama }}</h1>
        <p class="text-[12px] text-stone-600 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1">
          <span class="mh-kode">{{ p.kode }}</span>
          <span>{{ p.jenis_kelamin ?? '—' }}<template v-if="p.usia !== null && p.usia !== undefined"> · {{ p.usia }} tahun</template></span>
          <span>· {{ p.departemen ?? '—' }}<template v-if="p.jabatan"> · {{ p.jabatan }}</template></span>
          <span v-if="p.seg">· SEG {{ p.seg }}</span>
          <span v-if="p.kritis" class="mh-pita polos mh-ungu">safety-critical</span>
          <span class="mh-pita polos" :class="p.status === 'Aktif' ? 'mh-hijau' : 'mh-abu'">{{ p.status }}</span>
        </p>
        <p class="text-[11px] text-stone-500 mt-0.5">
          {{ p.site ?? 'Site —' }}<template v-if="p.perusahaan"> · {{ p.perusahaan }}</template><template v-if="p.mulai_kerja"> · mulai bekerja {{ tgl(p.mulai_kerja) }}</template>
        </p>
      </div>
      <label class="mh-label mh-tujuan">Tujuan membuka rekam ini
        <select class="mh-isian kecil" :value="props.tujuan" @change="kunjungi({ tujuan: ($event.target as HTMLSelectElement).value })">
          <option v-for="o in opsiTujuan" :key="o.nilai" :value="o.nilai">{{ o.label }}</option>
        </select>
        <span class="mh-petunjuk inline-flex items-center gap-1"><Ikon nama="history" :ukuran="12" />Tercatat di jejak audit bersama nama Anda.</span>
      </label>
    </section>

    <Kartu v-if="!periksa.length" judul="Belum ada pemeriksaan" ikon="stethoscope" warna="toska">
      <p class="text-[12.5px] text-stone-600">Pekerja ini belum punya hasil MCU tercatat.</p>
      <Link v-if="hak.periksa" :href="u(`/mohis/pemeriksaan/baru?pekerja=${p.id}`)" class="eq-btn-utama mt-3 inline-flex">Input pemeriksaan pertama</Link>
    </Kartu>

    <section v-else class="grid gap-4 xl:grid-cols-[260px_minmax(0,1fr)] items-start">
      <!-- linimasa -->
      <Kartu judul="Linimasa pemeriksaan" :ket="`${periksa.length} pemeriksaan`" ikon="calendar-clock" warna="toska" rapat>
        <ol class="mh-linimasa">
          <li v-for="x in periksa" :key="x.id">
            <button type="button" :class="{ aktif: pilih?.id === x.id }" :aria-current="pilih?.id === x.id ? 'true' : undefined" @click="kunjungi({ periksa: x.id })">
              <span class="flex items-center justify-between gap-2">
                <b class="num">{{ tgl(x.tanggal) }}</b>
                <span v-if="x.rahma" class="mh-pita polos" :class="PITA_RAHMA[x.rahma]">{{ x.rahma }}</span>
              </span>
              <small>{{ x.jenis }}<template v-if="x.klinik"> · {{ x.klinik }}</template></small>
              <small class="flex items-center gap-1.5 flex-wrap">
                <span v-if="x.prioritas" class="mh-pita polos" :class="PITA_PRIORITAS[x.prioritas]">{{ labelPrioritas[x.prioritas] ?? x.prioritas }}</span>
                <span>{{ x.observasi }} observasi<template v-if="x.sumber === 'impor'"> · impor</template></span>
              </small>
            </button>
          </li>
        </ol>
        <div v-if="hak.periksa" class="px-4 py-3 border-t border-stone-100">
          <Link :href="u(`/mohis/pemeriksaan/baru?pekerja=${p.id}`)" class="eq-btn-lain w-full justify-center inline-flex">+ Pemeriksaan baru</Link>
        </div>
      </Kartu>

      <div v-if="pilih" class="space-y-4 min-w-0">
        <Kartu :judul="`Pemeriksaan ${tgl(pilih.tanggal)}`" :ket="`${pilih.jenis}${pilih.klinik ? ' · ' + pilih.klinik : ''} · usia ${pilih.usia ?? '—'} tahun · skor dihitung ${tglJam(pilih.dihitung_pada)}`" ikon="heart-pulse" warna="merah">
          <template #aksi>
            <div class="flex flex-wrap items-center gap-2">
              <span v-if="pilih.prioritas" class="mh-pita" :class="PITA_PRIORITAS[pilih.prioritas]">{{ labelPrioritas[pilih.prioritas] }}</span>
              <button v-if="hak.periksa" type="button" class="eq-btn-lain inline-flex items-center gap-1.5" :disabled="sibuk" @click="hitungUlang"><Ikon nama="refresh-cw" :ukuran="14" />Hitung ulang</button>
            </div>
          </template>

          <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] items-start">
            <div>
              <p class="mh-subjudul">Matriks RAHMA</p>
              <PetaRahma :sel="props.matriks ?? []" acuan :sorot="rahma && rahma.status === 'dihitung' ? { x: rahma.sumbu_x, y: rahma.sumbu_y } : null" />
            </div>
            <div v-if="rahma" class="mh-skor besar">
              <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                <div class="min-w-0">
                  <p class="font-extrabold text-cam-ink">{{ rahma.nama }}</p>
                  <p class="text-[10.5px] text-stone-500"><span class="mh-kode">{{ rahma.versi }}</span> · {{ rahma.domain }}</p>
                </div>
                <span v-if="rahma.status === 'dihitung'" class="mh-pita" :class="PITA_RAHMA[rahma.kategori]">{{ rahma.kategori }}</span>
                <span v-else class="mh-pita mh-abu">{{ labelStatus[rahma.status] ?? rahma.status }}</span>
              </div>
              <table v-if="rahma.rincian?.komponen?.length" class="mh-rinci mt-2"><tbody>
                <tr v-for="(k, i) in rahma.rincian.komponen" :key="i"><td>{{ k.k }}</td><td class="num">{{ k.nilai }}</td><td class="num font-black">{{ k.poin }}</td></tr>
              </tbody>
              </table>
              <p v-if="rahma.rincian?.saran" class="mh-catatan mt-2"><b>Saran:</b> {{ rahma.rincian.saran }}</p>
              <p v-for="(w, i) in rahma.rincian?.overlap ?? []" :key="'t' + i" class="mh-petunjuk mt-2">{{ teksTumpang(w) }}</p>
              <p v-if="rahma.rincian?.hilang?.length" class="mh-catatan peringatan mt-2">Data kurang: {{ rahma.rincian.hilang.map(labelKode).join(', ') }}</p>
              <p v-for="(w, i) in rahma.rincian?.peringatan ?? []" :key="i" class="mh-catatan peringatan mt-2">{{ teksPeringatan(w) }}</p>
              <p v-if="rahma.rincian?.catatan" class="mh-petunjuk mt-2">{{ rahma.rincian.catatan }}</p>
            </div>
          </div>

          <div class="mt-4 grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
            <div v-for="s in skorLain" :key="s.kode" class="mh-skor">
              <!-- flex-wrap: pita kategori yang panjang turun ke baris berikut, bukan memotong kode skor. -->
              <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                <div class="min-w-0">
                  <p class="font-extrabold text-cam-ink text-[12.5px] leading-snug">{{ s.nama }}</p>
                  <p class="text-[10.5px] text-stone-500"><span class="mh-kode">{{ s.versi }}</span> · {{ s.domain }}</p>
                </div>
                <span v-if="s.status === 'dihitung' && s.kategori" class="mh-pita polos shrink-0" :class="pitaSkor(s)">{{ s.kategori }}</span>
                <span v-else-if="s.status !== 'dihitung'" class="mh-pita polos mh-abu shrink-0">{{ labelStatus[s.status] ?? s.status }}</span>
              </div>
              <p v-if="s.status === 'dihitung' && s.nilai !== null" class="text-[20px] font-black text-cam-ink num mt-1 leading-tight">{{ n(s.nilai, Number.isInteger(s.nilai) ? 0 : 2) }}</p>
              <table v-if="s.rincian?.komponen?.length" class="mh-rinci mt-1.5"><tbody>
                <tr v-for="(k, i) in s.rincian.komponen" :key="i"><td>{{ k.k }}</td><td class="num">{{ k.nilai }}</td><td class="num font-black">{{ k.poin ?? '' }}</td></tr>
              </tbody>
              </table>
              <p v-if="s.rincian?.hilang?.length" class="mh-petunjuk mt-1.5">Data kurang: {{ s.rincian.hilang.map(labelKode).join(', ') }}</p>
              <p v-for="(w, i) in s.rincian?.peringatan ?? []" :key="i" class="mh-petunjuk mt-1 text-amber-700">{{ teksPeringatan(w) }}</p>
              <p v-if="s.rincian?.saran" class="mh-petunjuk mt-1">{{ s.rincian.saran }}</p>
              <p v-if="s.rincian?.catatan" class="mh-petunjuk mt-1 opacity-80">{{ s.rincian.catatan }}</p>
            </div>
          </div>

          <details v-if="pilih.skor_lama?.length" class="mt-3">
            <summary class="text-[11.5px] font-bold text-stone-600 cursor-pointer">Hasil versi registri lama ({{ pilih.skor_lama.length }})</summary>
            <table class="mh-tabel mt-2">
              <thead><tr><th>Skor</th><th>Versi</th><th>Status</th><th>Kategori</th><th>Dihitung</th></tr></thead>
              <tbody>
                <tr v-for="(s, i) in pilih.skor_lama" :key="i"><td>{{ s.nama }}</td><td class="mh-kode">{{ s.versi }}</td><td>{{ labelStatus[s.status] ?? s.status }}</td><td>{{ s.kategori ?? '—' }}</td><td>{{ tglJam(s.dihitung) }}</td></tr>
              </tbody>
            </table>
          </details>
        </Kartu>

        <Kartu v-if="adaAudio" judul="Audiogram" :ket="pilih.audiogram.dasar ? `Dibandingkan baseline ${tgl(pilih.audiogram.dasar.tanggal)}` : 'Belum ada baseline — pemeriksaan ini dapat menjadi baseline'" ikon="ear" warna="ungu">
          <Audiogram :kini="pilih.audiogram.kini" :dasar="pilih.audiogram.dasar" :tinggi="260" />
        </Kartu>

        <Kartu judul="Observasi" :ket="`${obsAktif.length} aktif${obsLama.length ? ` · ${obsLama.length} baris lama dari koreksi` : ''}`" ikon="clipboard-list" warna="biru" rapat>
          <template #aksi>
            <div class="flex flex-wrap items-center gap-2">
              <label v-if="obsLama.length" class="inline-flex items-center gap-2 text-[11.5px] font-bold text-stone-600 min-h-[28px]">
                <input v-model="tampilRiwayat" type="checkbox" class="rounded">Tampilkan nilai sebelum koreksi
              </label>
              <button v-if="hak.periksa" type="button" class="eq-btn-lain" @click="bukaTambah">+ Tambah observasi</button>
            </div>
          </template>
          <div class="overflow-x-auto">
            <table class="mh-tabel">
              <thead><tr><th>Observasi</th><th class="text-right">Nilai baku</th><th>Dicatat sebagai</th><th>Asal</th><th v-if="hak.periksa"></th></tr></thead>
              <tbody>
                <template v-for="grp in grupObs" :key="grp.g">
                  <tr class="mh-grup"><td :colspan="hak.periksa ? 5 : 4">{{ grp.g }}</td></tr>
                  <tr v-for="o in grp.isi" :key="o.id" :class="{ 'mh-lama': !o.aktif }">
                    <td><span class="font-semibold">{{ o.l }}</span> <span class="mh-kode ml-1">{{ o.kode }}</span></td>
                    <td class="text-right num font-bold whitespace-nowrap">{{ o.tampil }} <span v-if="o.satuan" class="font-normal text-stone-500">{{ o.satuan }}</span></td>
                    <td class="text-[11.5px] text-stone-600">
                      <template v-if="o.mentah !== null">{{ o.mentah }} {{ o.satuan_mentah ?? '' }}</template><template v-else>—</template>
                      <span v-if="o.dikonversi" class="mh-pita polos mh-biru ml-1">dikonversi</span>
                    </td>
                    <td class="text-[11px] text-stone-500">
                      <template v-if="!o.aktif">Diganti koreksi</template>
                      <template v-else-if="pernahKoreksi(o)"><span class="mh-pita polos mh-emas">koreksi</span> {{ o.alasan }}</template>
                      <template v-else-if="o.alasan">{{ o.alasan }}</template>
                      <template v-else>Input awal</template>
                      <span class="block">{{ o.oleh ?? '—' }} · {{ tglJam(o.waktu) }}</span>
                    </td>
                    <td v-if="hak.periksa" class="text-right">
                      <button v-if="o.aktif" type="button" class="eq-btn-mini" @click="bukaKoreksi(o)">Koreksi</button>
                    </td>
                  </tr>
                </template>
                <tr v-if="!grupObs.length"><td :colspan="hak.periksa ? 5 : 4" class="mh-kosong">Belum ada observasi pada pemeriksaan ini.</td></tr>
              </tbody>
            </table>
          </div>
        </Kartu>
      </div>
    </section>

    <Kartu v-if="deretTampil.length" judul="Tren longitudinal" :ket="`${seri.length} pemeriksaan · pita latar = batas acuan klinis${mmol ? ' · lipid & gula dalam mmol/L' : ''}`" ikon="activity" warna="toska">
      <div v-if="seri.some(s => s.rahma)" class="flex flex-wrap items-center gap-2 mb-4">
        <span class="text-[11px] font-extrabold text-stone-600 mr-1">RAHMA</span>
        <template v-for="(s, i) in seri" :key="s.id">
          <span v-if="i" class="text-stone-300" aria-hidden="true">→</span>
          <span class="mh-pita polos" :class="s.rahma ? PITA_RAHMA[s.rahma] : 'mh-abu'" :title="tgl(s.tanggal)">{{ s.rahma ?? '—' }} <span class="font-semibold opacity-75 num">{{ tgl(s.tanggal).slice(3) }}</span></span>
        </template>
      </div>
      <div class="grid gap-x-5 gap-y-4 md:grid-cols-2 2xl:grid-cols-3">
        <div v-for="d in deretTampil" :key="d.k">
          <p class="mh-subjudul">{{ d.l }} <span class="font-semibold text-stone-500">· {{ d.satuan }}</span></p>
          <GarisPita :label="labelSeri" :nilai="nilaiSeri(d.k)" :satuan="d.satuan" :pita="d.pita as any" :desimal="d.des" :min="d.min ?? null" :maks="d.maks ?? null"
                     :catatan="d.catatan ? seri.map(d.catatan) : []" :tinggi="128" />
        </div>
      </div>
    </Kartu>

    <section class="grid gap-4 xl:grid-cols-3 items-start">
      <Kartu judul="Kelayakan kerja" :ket="`${kelayakan.length} keputusan`" ikon="shield-check" warna="hijau" rapat>
        <ul class="text-[12px]">
          <li v-for="k in kelayakan" :key="k.id" class="px-5 py-3 border-t border-stone-100">
            <div class="flex items-center justify-between gap-2">
              <span class="mh-pita" :class="PITA_KELAYAKAN[k.status]">{{ k.status_label }}</span>
              <span class="text-[10.5px] font-bold" :class="k.aktif ? 'text-emerald-700' : 'text-stone-500'">v{{ k.versi }} · {{ k.aktif ? 'aktif' : 'riwayat' }}</span>
            </div>
            <p v-if="k.pembatasan" class="mt-1 text-stone-600">Pembatasan: {{ k.pembatasan }}</p>
            <p class="text-[11px] text-stone-500 mt-1">Berlaku s.d. {{ tgl(k.berlaku_sampai) }} · {{ k.penanda_tangan ?? '—' }}, {{ tglJam(k.ditandatangani_pada) }}</p>
            <p v-if="k.alasan_amandemen" class="text-[11px] text-stone-500 mt-0.5">Amandemen: {{ k.alasan_amandemen }}</p>
            <p v-if="k.catatan_klinis" class="mh-catatan mt-1.5">{{ k.catatan_klinis }}</p>
          </li>
          <li v-if="!kelayakan.length" class="mh-kosong border-t border-stone-100">Belum ada keputusan kelayakan.</li>
        </ul>
        <div v-if="hak.kelayakan" class="px-5 py-3 border-t border-stone-100">
          <Link :href="u(`/mohis/kelayakan?cari=${encodeURIComponent(p.kode ?? '')}`)" class="mh-tautan text-[11.5px]">Buka di Kelayakan Kerja</Link>
        </div>
      </Kartu>

      <Kartu judul="Tindak lanjut" :ket="`${tugas.filter(t => ['terbuka', 'dijadwalkan'].includes(t.status)).length} berjalan`" ikon="list-checks" warna="amber" rapat>
        <ul class="text-[12px]">
          <li v-for="t in tugas" :key="t.id" class="px-5 py-3 border-t border-stone-100">
            <div class="flex items-center justify-between gap-2 flex-wrap">
              <span class="mh-pita polos" :class="PITA_PRIORITAS[t.prioritas]">{{ t.label }}</span>
              <span class="mh-pita polos" :class="PITA_TUGAS[t.status]">{{ t.status_label }}</span>
            </div>
            <p class="mt-1 text-stone-700">{{ t.pemicu ?? t.jenis }}</p>
            <p class="text-[11px] mt-0.5" :class="t.lewat ? 'text-red-700 font-bold' : 'text-stone-500'">
              <template v-if="['terbuka', 'dijadwalkan'].includes(t.status)">Tenggat {{ tglJam(t.tenggat) }} · {{ sisaWaktu(t.tenggat ? (new Date(t.tenggat).getTime() - Date.now()) / 3.6e6 : null) }}</template>
              <template v-else>Ditutup {{ tglJam(t.selesai_pada) }}<template v-if="t.penutup"> oleh {{ t.penutup }}</template></template>
            </p>
            <p v-if="t.catatan" class="text-[11px] text-stone-500 mt-0.5">{{ t.catatan }}</p>
          </li>
          <li v-if="!tugas.length" class="mh-kosong border-t border-stone-100">Belum ada tugas tindak lanjut.</li>
        </ul>
        <div class="px-5 py-3 border-t border-stone-100">
          <Link :href="u('/mohis/antrean')" class="mh-tautan text-[11.5px]">Buka antrean tindak lanjut</Link>
        </div>
      </Kartu>

      <Kartu judul="Penyakit akibat kerja" :ket="`${pak.length} kasus`" ikon="file-text" warna="ungu" rapat>
        <ul class="text-[12px]">
          <li v-for="x in pak" :key="x.id" class="border-t border-stone-100">
            <Link :href="u(`/mohis/pak/${x.id}`)" class="block px-5 py-3 hover:bg-stone-50">
              <span class="flex items-center justify-between gap-2">
                <b class="mh-kode">{{ x.nomor }}</b>
                <span class="mh-pita polos" :class="STATUS_PAK[x.status] ?? 'mh-abu'">{{ LABEL_PAK[x.status] ?? x.status }}</span>
              </span>
              <span class="block text-[11px] text-stone-500 mt-0.5">{{ tgl(x.tanggal) }} · {{ Math.min(x.langkah ?? 0, 7) }}/7 langkah<template v-if="x.keputusan_label"> · {{ x.keputusan_label }}</template></span>
            </Link>
          </li>
          <li v-if="!pak.length" class="mh-kosong border-t border-stone-100">Tidak ada kasus PAK.</li>
        </ul>
        <div class="px-5 py-3 border-t border-stone-100">
          <Link :href="u(`/mohis/pak?pekerja=${p.id}`)" class="mh-tautan text-[11.5px]">Buka Diagnosis PAK</Link>
        </div>
      </Kartu>
    </section>

    <!-- panel koreksi / tambah -->
    <div v-if="panel" class="mh-latar" @click.self="tutupPanel" @keydown.esc="tutupPanel">
      <form ref="formPanel" class="mh-panel" role="dialog" aria-modal="true" :aria-label="panel.jenis === 'koreksi' ? 'Koreksi observasi' : 'Tambah observasi'" @submit.prevent="kirimPanel">
        <div class="flex items-start justify-between gap-3 mb-4">
          <div>
            <p class="mh-kepala-panel">{{ panel.jenis === 'koreksi' ? 'Koreksi observasi' : 'Tambah observasi' }}</p>
            <h2 class="text-[17px] font-black text-cam-ink">{{ panel.jenis === 'koreksi' ? panel.o.l : 'Observasi baru' }}</h2>
            <p class="text-[11.5px] text-stone-500">Pemeriksaan {{ tgl(pilih?.tanggal) }} · {{ p.nama }}</p>
          </div>
          <button type="button" class="mh-x" aria-label="Tutup" @click="tutupPanel">×</button>
        </div>

        <p v-if="panel.jenis === 'koreksi'" class="mh-catatan mb-4">
          Nilai sekarang <b class="num">{{ panel.o.tampil }} {{ panel.o.satuan ?? '' }}</b>. Baris ini tidak ditimpa: koreksi dicatat
          sebagai baris baru bersama alasannya, lalu seluruh skor dihitung ulang.
        </p>

        <div class="space-y-3">
          <label v-if="panel.jenis === 'tambah'" class="mh-label">Observasi
            <select v-model="f.kode" class="mh-isian" :class="{ salah: galat.kode }" required @change="gantiKode">
              <option value="" disabled>Pilih observasi</option>
              <optgroup v-for="g in urutGrup.filter(x => kodeTersedia.some(k => k.g === x))" :key="g" :label="g">
                <option v-for="k in kodeTersedia.filter(x => x.g === g)" :key="k.kode" :value="k.kode">{{ k.l }} ({{ k.kode }})</option>
              </optgroup>
            </select>
            <span v-if="galat.kode" class="mh-galat">{{ galat.kode }}</span>
          </label>

          <template v-if="kamusPanel">
            <label v-if="kamusPanel.opsi" class="mh-label">Nilai
              <select v-model="f.nilai" class="mh-isian" :class="{ salah: galat.nilai }" required>
                <option value="" disabled>Pilih</option>
                <option v-for="(l, k) in kamusPanel.opsi" :key="k" :value="k">{{ l }}</option>
              </select>
              <span v-if="galat.nilai" class="mh-galat">{{ galat.nilai }}</span>
            </label>
            <div v-else class="grid grid-cols-[minmax(0,1fr)_140px] gap-3">
              <label class="mh-label">Nilai
                <input v-model="f.nilai" type="text" inputmode="decimal" class="mh-isian num" :class="{ salah: galat.nilai }" required autocomplete="off"
                       :placeholder="kamusPanel.min !== null && kamusPanel.maks !== null ? `${kamusPanel.min}–${kamusPanel.maks}` : ''">
                <span v-if="galat.nilai" class="mh-galat">{{ galat.nilai }}</span>
              </label>
              <label class="mh-label">Satuan
                <select v-model="f.satuan" class="mh-isian">
                  <option v-for="s in kamusPanel.satuan" :key="s" :value="s">{{ s }}</option>
                </select>
              </label>
            </div>
            <p v-if="!kamusPanel.opsi && kamusPanel.satuan.length > 1" class="mh-petunjuk">Nilai dalam satuan lain dikonversi ke {{ kamusPanel.satuan[0] }}; angka aslinya tetap tersimpan.</p>
          </template>

          <label class="mh-label">{{ panel.jenis === 'koreksi' ? 'Alasan koreksi' : 'Keterangan' }}
            <textarea v-model="f.alasan" rows="3" class="mh-isian" :class="{ salah: galat.alasan }" required minlength="5" maxlength="300"
                      :placeholder="panel.jenis === 'koreksi' ? 'Mis. salah ketik dari lembar hasil lab, dicocokkan dengan dokumen asli' : 'Mis. hasil lab menyusul dari klinik'" />
            <span class="mh-petunjuk">{{ f.alasan.trim().length }}/300 · minimal 5 karakter</span>
            <span v-if="galat.alasan" class="mh-galat">{{ galat.alasan }}</span>
          </label>
        </div>

        <div class="flex flex-wrap justify-end gap-2 mt-5">
          <button type="button" class="eq-btn-lain" @click="tutupPanel">Batal</button>
          <button type="submit" class="eq-btn-utama" :disabled="sibuk || f.alasan.trim().length < 5 || !f.nilai || (panel.jenis === 'tambah' && !f.kode)">
            {{ panel.jenis === 'koreksi' ? 'Simpan koreksi' : 'Tambah & hitung ulang' }}
          </button>
        </div>
      </form>
    </div>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.mh-kepala { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; }
.mh-tujuan { min-width: 230px; max-width: 300px; }
.mh-subjudul { font-size: 11.5px; font-weight: 800; color: #44403C; margin-bottom: 6px; }
.mh-linimasa { max-height: 560px; overflow-y: auto; }
.mh-linimasa li + li { border-top: 1px solid #F5F5F4; }
.mh-linimasa button { width: 100%; text-align: left; padding: 10px 16px; display: flex; flex-direction: column; gap: 3px; border-left: 3px solid transparent; transition: background .15s; }
.mh-linimasa button:hover { background: #F7FBFA; }
.mh-linimasa button.aktif { background: #E8F5F3; border-left-color: #0C6670; }
.mh-linimasa b { font-size: 12.5px; font-weight: 800; color: #10262E; }
.mh-linimasa small { font-size: 11px; color: #78716C; }
.mh-skor { border: 1px solid #E7E5E4; border-radius: 14px; padding: 11px 13px; background: #fff; }
.mh-skor.besar { background: #FCFCFB; }
.mh-rinci { width: 100%; font-size: 11.5px; border-collapse: collapse; }
.mh-rinci td { padding: 3px 0; border-top: 1px dashed #E7E5E4; color: #44403C; }
.mh-rinci td + td { text-align: right; padding-left: 8px; white-space: nowrap; }
.mh-grup td { background: #F7F7F6; font-size: 10.5px; font-weight: 900; text-transform: uppercase; letter-spacing: .05em; color: #0C6670; padding-top: 6px; padding-bottom: 6px; }
.mh-lama td { color: #A8A29E; }
.mh-lama td .num, .mh-lama td.num { text-decoration: line-through; }

:root[data-tema="gelap"] .mh-subjudul { color: #C8D3D7; }
:root[data-tema="gelap"] .mh-linimasa li + li { border-top-color: #243035; }
:root[data-tema="gelap"] .mh-linimasa button:hover { background: #18252A; }
:root[data-tema="gelap"] .mh-linimasa button.aktif { background: #12302F; border-left-color: #5CC8B8; }
:root[data-tema="gelap"] .mh-linimasa b { color: #E8EDEF; }
:root[data-tema="gelap"] .mh-linimasa small { color: #93A3AA; }
:root[data-tema="gelap"] .mh-skor { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .mh-skor.besar { background: #162227; }
:root[data-tema="gelap"] .mh-rinci td { border-top-color: #2E373C; color: #C8D3D7; }
:root[data-tema="gelap"] .mh-grup td { background: #1A2428; color: #8DE0D2; }
:root[data-tema="gelap"] .mh-lama td { color: #6B7A82; }
</style>
