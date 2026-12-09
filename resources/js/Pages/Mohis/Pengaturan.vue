<script setup lang="ts">
/*
  Pengaturan MOHIS — apa yang dapat diatur, apa yang terkunci, dan
  siapa yang boleh mengubah apa.

  Butir yang DAPAT DIATUR bersifat operasional: SLA (hanya boleh
  diperketat), ambang supresi (hanya boleh dinaikkan), interval MCU,
  pengingat, pengiriman ke OHSEC Statistik, satuan tampil, dan satu
  kebijakan klinis yang memang diserahkan kepada dokter. Butir klinis
  hanya dapat diubah pemegang hak tinjau (dokter); butir operasional
  oleh pemegang hak master (pengelola).

  Butir yang TERKUNCI menentukan arti angka klinis atau menjaga
  keselamatan data. Halaman ini menampilkan nilainya beserta alasannya —
  mengubahnya berarti versi skor baru, bukan mengisi formulir.

  Server hanya menerima butir yang boleh diubah peran pengirimnya, dan
  semuanya wajib dikirim; butir lain tidak ikut terkirim sama sekali.
*/
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { n } from '../../energi';
import { alamat, tglJam } from './bantu';
import './mohis.css';

type Nilai = number | boolean | string | null;
type Butir = {
  kunci: string; l: string; grup: string; ket: string; tipe: 'angka' | 'bool' | 'pilih'; min: number | null; maks: number | null;
  satuan: string | null; bawaan: Nilai; opsi: { nilai: string; label: string }[] | null; hak: 'tinjau' | 'master'; hak_label: string;
  boleh: boolean; nilai: Nilai;
};
type Kunci = { grup: string; l: string; nilai: string; alasan: string };
type Peran = { kunci: string; label: string; hak: string[]; n: number };
type Skor = { kode: string; nama: string; versi: string; status: string; domain: string; acuan: string; sidik: string | null };

const props = propHalaman();
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const diatur = computed<Butir[]>(() => props.diatur ?? []);
const terkunci = computed<Kunci[]>(() => props.terkunci ?? []);
const matriks = computed<{ hak: { kunci: string; label: string }[]; peran: Peran[] }>(() => props.peranMatriks ?? { hak: [], peran: [] });
const registri = computed<Skor[]>(() => props.registri ?? []);
const hak = computed(() => props.hak ?? {});
const { dialog, tanya, batal, lanjut } = useDialog();

const URUT_GRUP = ['Kebijakan klinis', 'Antrean tindak lanjut', 'Privasi', 'Jadwal', 'Integrasi', 'Tampilan'];
const IKON_GRUP: Record<string, string> = {
  'Kebijakan klinis': 'stethoscope', 'Antrean tindak lanjut': 'siren', Privasi: 'eye-off', Jadwal: 'calendar-clock', Integrasi: 'database', Tampilan: 'sliders-horizontal',
  'Skor klinis': 'calculator', Data: 'file-check-2', 'Tata kelola': 'gavel',
};

/* ── tab ── */
const q0 = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
type Tab = 'setelan' | 'kunci' | 'peran' | 'registri';
const TAB: { k: Tab; l: string }[] = [
  { k: 'setelan', l: 'Dapat diatur' }, { k: 'kunci', l: 'Terkunci' }, { k: 'peran', l: 'Peran & hak' }, { k: 'registri', l: 'Registri skor' },
];
const tab = ref<Tab>(TAB.some(t => t.k === q0.get('tab')) ? (q0.get('tab') as Tab) : 'setelan');
const jumlahTab = computed<Record<Tab, number>>(() => ({
  setelan: diatur.value.length, kunci: terkunci.value.length, peran: matriks.value.peran.length, registri: registri.value.length,
}));

/* ── isian setelan ── */
const f = reactive<Record<string, Nilai>>({});
const asli = (b: Butir): Nilai => (b.nilai === null || b.nilai === undefined ? b.bawaan : b.nilai);
function isi() {
  for (const b of diatur.value) f[b.kunci] = b.tipe === 'angka' ? Number(asli(b)) : (b.tipe === 'bool' ? !!asli(b) : String(asli(b)));
}
isi();
const sama = (a: Nilai, b: Nilai) => String(a) === String(b);
const berubah = computed(() => diatur.value.filter(b => b.boleh && !sama(f[b.kunci], b.tipe === 'bool' ? !!asli(b) : asli(b))));
const salah = (b: Butir): string | null => {
  if (b.tipe !== 'angka') return null;
  const v = Number(f[b.kunci]);
  if (!Number.isInteger(v)) return 'Harus bilangan bulat.';
  if (b.min !== null && v < b.min) return `Paling kecil ${b.min} ${b.satuan ?? ''}`.trim() + '.';
  if (b.maks !== null && v > b.maks) return `Paling besar ${b.maks} ${b.satuan ?? ''}`.trim() + '.';

  return null;
};
const adaSalah = computed(() => diatur.value.some(b => b.boleh && salah(b)));
const grupSetelan = computed(() => {
  const g = [...new Set(diatur.value.map(b => b.grup))].sort((a, b) => (URUT_GRUP.indexOf(a) + 99) % 99 - (URUT_GRUP.indexOf(b) + 99) % 99);

  return g.map(nama => ({ nama, isi: diatur.value.filter(b => b.grup === nama) }));
});
const bolehApaPun = computed(() => diatur.value.some(b => b.boleh));
const jumlahBoleh = computed(() => diatur.value.filter(b => b.boleh).length);

function teks(b: Butir, v: Nilai): string {
  if (b.tipe === 'bool') return v ? 'Aktif' : 'Nonaktif';
  if (b.tipe === 'pilih') return b.opsi?.find(o => o.nilai === String(v))?.label ?? String(v);

  return `${v}${b.satuan ? ' ' + b.satuan : ''}`;
}
/** Posisi sebuah nilai pada rentang butir angka, dalam persen. */
const posisi = (b: Butir, v: Nilai) => (b.min === null || b.maks === null || b.maks === b.min ? 0 : ((Number(v) - b.min) / (b.maks - b.min)) * 100);
function kembalikan(b: Butir) {
  f[b.kunci] = b.tipe === 'angka' ? Number(b.bawaan) : (b.tipe === 'bool' ? !!b.bawaan : String(b.bawaan));
}
function urungkan() {
  isi();
  galat.value = {};
}

const galat = ref<Record<string, string>>({});
const sibuk = ref(false);
async function simpan() {
  if (!berubah.value.length || adaSalah.value || sibuk.value) return;
  const daftar = berubah.value.map(b => `• ${b.l}: ${teks(b, asli(b))} → ${teks(b, f[b.kunci])}`).join('\n');
  const ok = await tanya({
    judul: `Simpan ${berubah.value.length} perubahan setelan`,
    pesan: `${daftar}\n\nBerlaku untuk perhitungan berikutnya. Hasil yang sudah tersimpan tidak berubah sampai dihitung ulang, dan perubahan ini masuk jejak audit.`,
    labelAksi: 'Simpan setelan',
  });
  if (!ok) return;
  const data = Object.fromEntries(diatur.value.filter(b => b.boleh).map(b => [b.kunci, b.tipe === 'angka' ? Number(f[b.kunci]) : f[b.kunci]]));
  router.put(u('/mohis/pengaturan'), data, {
    preserveScroll: true, preserveState: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
    onError: (e: Record<string, string>) => { galat.value = e; },
    onSuccess: () => { galat.value = {}; isi(); },
  });
}

/* ── terkunci ── */
const grupKunci = computed(() => {
  const g = [...new Set(terkunci.value.map(k => k.grup))];

  return g.map(nama => ({ nama, isi: terkunci.value.filter(k => k.grup === nama) }));
});

/* ── peran ── */
const namaPeran = (l: string) => l.split(' — ')[0];
const ketPeran = (l: string) => l.split(' — ').slice(1).join(' — ');
const punya = (p: Peran, h: string) => p.hak.includes(h);
const HAK_KLINIS = ['klinis', 'periksa', 'tinjau'];

/* ── registri ── */
const aktifSkor = computed(() => registri.value.filter(s => s.status === 'aktif').length);
</script>

<template>
  <Head title="MOHIS — Pengaturan" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Pengaturan</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Pengaturan Modul</h1>
        <p class="text-[12px] text-stone-500">Setelan operasional dapat diatur. Aturan yang menentukan arti angka klinis terkunci — beserta alasannya.</p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="mh-angka" aria-label="Ringkasan pengaturan">
      <div class="mh-u-hijau">
        <span class="inline-flex items-center gap-1.5"><Ikon nama="lock-open" :ukuran="13" class="pg-ikon-buka" />Dapat diatur</span>
        <b class="num">{{ n(diatur.length, 0) }}</b><small>{{ n(jumlahBoleh, 0) }} dapat Anda ubah</small>
      </div>
      <div class="mh-u-ungu">
        <span class="inline-flex items-center gap-1.5"><Ikon nama="lock" :ukuran="13" class="pg-ikon-kunci" />Terkunci</span>
        <b class="num">{{ n(terkunci.length, 0) }}</b><small>Hanya lewat versi skor baru</small>
      </div>
      <div>
        <span>Skor aktif</span>
        <b class="num">{{ n(aktifSkor, 0) }}<small class="inline text-[12px]"> / {{ n(registri.length, 0) }}</small></b><small>Sisanya draf, tidak dihitung</small>
      </div>
      <div>
        <span>Terakhir diubah</span>
        <b class="pg-waktu">{{ props.diubah ? tglJam(props.diubah) : 'Belum pernah' }}</b>
        <small>{{ props.tersimpan ? 'Setelan perusahaan ini' : 'Masih memakai nilai bawaan' }}</small>
      </div>
    </section>

    <div class="mh-tab" role="tablist" aria-label="Bagian pengaturan">
      <button v-for="t in TAB" :key="t.k" type="button" role="tab" :aria-selected="tab === t.k" :class="{ aktif: tab === t.k }" @click="tab = t.k">
        {{ t.l }}<span class="jml">{{ jumlahTab[t.k] }}</span>
      </button>
    </div>

    <!-- ═══ dapat diatur ═══ -->
    <template v-if="tab === 'setelan'">
      <p v-if="!props.tersimpan" class="mh-catatan">
        Perusahaan ini belum punya setelan tersimpan — angka di bawah adalah nilai bawaan blueprint. Menyimpan sekali menetapkannya untuk perusahaan ini.
      </p>
      <p v-if="!bolehApaPun" class="mh-catatan kunci">
        Anda dapat melihat setelan, tetapi tidak mengubahnya: butir klinis butuh hak tinjau (dokter), butir operasional butuh hak master (pengelola).
      </p>

      <div class="pg-legenda" aria-label="Keterangan hak">
        <span><i class="pg-hak tinjau" />Butir klinis — Dokter (hak tinjau)</span>
        <span><i class="pg-hak master" />Butir operasional — Pengelola (hak master)</span>
      </div>

      <section v-for="g in grupSetelan" :key="g.nama" class="space-y-2">
        <h2 class="pg-grup"><Ikon :nama="IKON_GRUP[g.nama] ?? 'cog'" :ukuran="15" />{{ g.nama }}</h2>
        <div class="grid gap-3 lg:grid-cols-2">
          <article v-for="b in g.isi" :key="b.kunci" class="pg-butir" :class="{ ubah: b.boleh && !sama(f[b.kunci], b.tipe === 'bool' ? !!asli(b) : asli(b)), mati: !b.boleh }">
            <header class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <h3 class="pg-judul">{{ b.l }}</h3>
                <p class="flex flex-wrap items-center gap-1.5 mt-1">
                  <span class="mh-pita polos" :class="b.hak === 'tinjau' ? 'mh-ungu' : 'mh-biru'">{{ b.hak_label }}</span>
                  <span v-if="b.boleh" class="mh-pita polos mh-hijau inline-flex items-center gap-1"><Ikon nama="lock-open" :ukuran="11" />Dapat Anda ubah</span>
                  <span v-else class="mh-pita polos mh-abu inline-flex items-center gap-1"><Ikon nama="lock" :ukuran="11" />Terkunci untuk peran Anda</span>
                </p>
              </div>
              <button v-if="b.boleh && !sama(f[b.kunci], b.tipe === 'bool' ? !!b.bawaan : b.bawaan)" type="button" class="eq-btn-mini shrink-0 inline-flex items-center gap-1"
                      :title="`Kembalikan ke bawaan: ${teks(b, b.bawaan)}`" @click="kembalikan(b)">
                <Ikon nama="rotate-ccw" :ukuran="12" />Bawaan
              </button>
            </header>
            <p class="pg-ket">{{ b.ket }}</p>

            <!-- angka: geser + ketik -->
            <div v-if="b.tipe === 'angka'" class="mt-3">
              <div class="flex items-center gap-3">
                <input v-model.number="f[b.kunci]" type="range" class="pg-geser" :min="b.min ?? 0" :max="b.maks ?? 100" step="1" :disabled="!b.boleh" :aria-label="`${b.l} (geser)`">
                <label class="pg-angka">
                  <span class="sr-only block">{{ b.l }}</span>
                  <input v-model.number="f[b.kunci]" type="number" class="mh-isian kecil num" :class="{ salah: salah(b) || galat[b.kunci] }" :min="b.min ?? undefined" :max="b.maks ?? undefined" step="1" :disabled="!b.boleh">
                  <small>{{ b.satuan }}</small>
                </label>
              </div>
              <div class="pg-skala" aria-hidden="true">
                <span>{{ b.min }}</span>
                <i class="pg-bawaan" :style="{ left: posisi(b, b.bawaan) + '%' }" :title="`Bawaan ${teks(b, b.bawaan)}`" />
                <span>{{ b.maks }}</span>
              </div>
              <p class="mh-petunjuk">Rentang yang diizinkan {{ b.min }}–{{ b.maks }} {{ b.satuan }} · bawaan {{ teks(b, b.bawaan) }}</p>
            </div>

            <!-- bool: sakelar -->
            <div v-else-if="b.tipe === 'bool'" class="mt-3 flex items-center gap-3">
              <button type="button" role="switch" class="pg-sakelar" :class="{ nyala: !!f[b.kunci] }" :aria-checked="!!f[b.kunci]" :aria-label="b.l" :disabled="!b.boleh"
                      @click="f[b.kunci] = !f[b.kunci]"><i /></button>
              <span class="text-[12.5px] font-bold text-cam-ink">{{ f[b.kunci] ? 'Aktif' : 'Nonaktif' }}</span>
            </div>

            <!-- pilih: segmen -->
            <fieldset v-else class="mt-3">
              <legend class="sr-only">{{ b.l }}</legend>
              <div class="pg-segmen">
                <label v-for="o in b.opsi ?? []" :key="o.nilai" :class="{ aktif: f[b.kunci] === o.nilai, mati: !b.boleh }">
                  <input v-model="f[b.kunci]" type="radio" :name="b.kunci" :value="o.nilai" class="sr-only" :disabled="!b.boleh">{{ o.label }}
                </label>
              </div>
            </fieldset>

            <p v-if="salah(b)" class="mh-galat mt-1">{{ salah(b) }}</p>
            <p v-if="galat[b.kunci]" class="mh-galat mt-1">{{ galat[b.kunci] }}</p>
            <p v-if="b.kunci === 'kebijakan_rentang' && props.kebijakan?.penetap" class="mh-petunjuk mt-2 inline-flex items-center gap-1">
              <Ikon nama="history" :ukuran="12" />Ditetapkan {{ props.kebijakan.penetap }} · {{ tglJam(props.kebijakan.pada) }}
            </p>
          </article>
        </div>
      </section>

      <div v-if="bolehApaPun" class="pg-simpan" :class="{ aktif: berubah.length }">
        <p class="text-[12px] font-bold text-stone-600">
          <template v-if="berubah.length"><b class="num text-cam-ink">{{ berubah.length }}</b> perubahan belum disimpan</template>
          <template v-else>Tidak ada perubahan.</template>
        </p>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="eq-btn-lain" :disabled="!berubah.length || sibuk" @click="urungkan">Urungkan</button>
          <button type="button" class="eq-btn-utama" :disabled="!berubah.length || adaSalah || sibuk" @click="simpan">{{ sibuk ? 'Menyimpan…' : 'Simpan setelan' }}</button>
        </div>
      </div>
    </template>

    <!-- ═══ terkunci ═══ -->
    <template v-else-if="tab === 'kunci'">
      <p class="mh-catatan kunci">
        Aturan di bawah menentukan arti angka klinis atau menjaga keselamatan data. Mengubahnya dari halaman ini akan membuat dua pekerja dengan nilai yang sama
        dinilai berbeda hanya karena tanggal pemeriksaannya — jadi perubahan semacam itu harus lewat versi skor baru yang disetujui Clinical Governance, dan hasil lama tetap berversi lama.
      </p>
      <section v-for="g in grupKunci" :key="g.nama" class="space-y-2">
        <h2 class="pg-grup"><Ikon :nama="IKON_GRUP[g.nama] ?? 'lock'" :ukuran="15" />{{ g.nama }} <span class="pg-jml">{{ g.isi.length }}</span></h2>
        <ul class="pg-kunci">
          <li v-for="k in g.isi" :key="k.l">
            <span class="pg-gembok"><Ikon nama="lock" :ukuran="14" /></span>
            <div class="min-w-0">
              <p class="pg-judul">{{ k.l }}</p>
              <p class="pg-nilai">{{ k.nilai }}</p>
              <p class="pg-ket mt-1"><b>Alasan:</b> {{ k.alasan }}</p>
            </div>
          </li>
        </ul>
      </section>
    </template>

    <!-- ═══ peran & hak ═══ -->
    <template v-else-if="tab === 'peran'">
      <Kartu judul="Matriks peran × hak MOHIS" ket="Hak melekat pada peran, bukan pada orang. Administrator sistem memegang seluruh hak." ikon="users" warna="ungu" rapat>
        <template v-if="hak.master" #aksi>
          <Link :href="u('/mohis/pengguna')" class="eq-btn-mini">Atur peran pengguna</Link>
        </template>
        <div class="overflow-x-auto">
          <table class="mh-tabel pg-matriks">
            <thead>
              <tr>
                <th scope="col" class="min-w-[220px]">Hak</th>
                <th v-for="p in matriks.peran" :key="p.kunci" scope="col" class="text-center" :title="ketPeran(p.label)">
                  <span class="block">{{ namaPeran(p.label) }}</span>
                  <small class="pg-n">{{ n(p.n, 0) }} pengguna</small>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in matriks.hak" :key="h.kunci">
                <th scope="row">
                  <span class="mh-kode text-[11px]">{{ h.kunci }}</span>
                  <span class="block text-[12px] font-semibold text-stone-700">{{ h.label }}</span>
                  <span v-if="HAK_KLINIS.includes(h.kunci)" class="mh-pita polos mh-ungu mt-1">membuka data klinis</span>
                </th>
                <td v-for="p in matriks.peran" :key="p.kunci" class="text-center">
                  <span v-if="punya(p, h.kunci)" class="pg-ya"><Ikon nama="check" :ukuran="14" /><span class="sr-only">Ya</span></span>
                  <span v-else class="pg-tidak" aria-label="Tidak">·</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ul class="pg-peran">
          <li v-for="p in matriks.peran" :key="p.kunci"><b>{{ namaPeran(p.label) }}</b> — {{ ketPeran(p.label) }}</li>
        </ul>
      </Kartu>
    </template>

    <!-- ═══ registri skor ═══ -->
    <template v-else>
      <Kartu judul="Registri skor" ket="Setiap hasil menyimpan kode dan versi skornya. Sidik berubah bila rumus perhitungannya disunting — dasar audit Clinical Governance." ikon="book-check" warna="toska" rapat>
        <div class="overflow-x-auto">
          <table class="mh-tabel">
            <thead>
              <tr><th scope="col">Skor</th><th scope="col">Versi</th><th scope="col">Status</th><th scope="col">Domain</th><th scope="col">Acuan</th><th scope="col">Sidik rumus</th></tr>
            </thead>
            <tbody>
              <tr v-for="s in registri" :key="s.kode" :class="{ 'opacity-70': s.status !== 'aktif' }">
                <td><b class="text-cam-ink">{{ s.nama }}</b><span class="block mh-kode text-[10.5px] text-stone-500">{{ s.kode }}</span></td>
                <td class="mh-kode text-[11.5px] whitespace-nowrap">{{ s.versi }}</td>
                <td><span class="mh-pita polos" :class="s.status === 'aktif' ? 'mh-hijau' : 'mh-abu'">{{ s.status === 'aktif' ? 'Aktif' : 'Draf' }}</span></td>
                <td class="text-[12px] whitespace-nowrap">{{ s.domain }}</td>
                <td class="text-[12px] min-w-[220px]">{{ s.acuan }}</td>
                <td class="mh-kode text-[11px] text-stone-500">{{ s.sidik ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="mh-petunjuk px-5 py-3">Skor berstatus draf belum disetujui Clinical Governance dan tidak pernah dihitung pada data produksi.</p>
      </Kartu>
    </template>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.pg-ikon-buka { color: #15803D; }
.pg-ikon-kunci { color: #B45309; }
.pg-waktu { font-size: 14px !important; line-height: 1.5 !important; }
.pg-legenda { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 11.5px; color: #57534E; font-weight: 600; }
.pg-legenda span { display: inline-flex; align-items: center; gap: 6px; }
.pg-hak { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.pg-hak.tinjau { background: #7C3AED; }
.pg-hak.master { background: #2563EB; }
.pg-grup { display: flex; align-items: center; gap: 7px; font-size: 13px; font-weight: 900; color: #10262E; margin-top: 6px; }
.pg-jml { font-size: 10.5px; font-weight: 800; color: #78716C; background: #F1F0EE; border-radius: 99px; padding: 1px 7px; }
.pg-butir { border: 1px solid #E7E5E4; border-radius: 16px; padding: 14px 16px; background: #fff; transition: border-color .15s, box-shadow .15s; }
.pg-butir.ubah { border-color: #D97706; box-shadow: inset 3px 0 0 #D97706; }
.pg-butir.mati { background: #FAFAF9; }
.pg-judul { font-size: 13.5px; font-weight: 800; color: #10262E; line-height: 1.3; }
.pg-ket { font-size: 11.5px; color: #57534E; line-height: 1.5; margin-top: 6px; }
.pg-geser { flex: 1; min-width: 0; accent-color: #0C6670; height: 24px; }
.pg-angka { display: inline-flex; align-items: center; gap: 6px; flex: none; }
.pg-angka input { width: 78px; text-align: right; }
.pg-angka small { font-size: 11px; font-weight: 700; color: #78716C; min-width: 34px; }
.pg-skala { position: relative; display: flex; justify-content: space-between; font-size: 10px; font-weight: 700; color: #A8A29E; margin: 0 126px 2px 0; padding-top: 6px; }
.pg-bawaan { position: absolute; top: 0; width: 2px; height: 7px; margin-left: -1px; background: #0C6670; border-radius: 1px; }
.pg-sakelar { position: relative; width: 46px; height: 26px; border-radius: 99px; background: #D6D3D1; transition: background .15s; flex: none; }
.pg-sakelar i { position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 99px; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .25); transition: transform .15s; }
.pg-sakelar.nyala { background: #0C6670; }
.pg-sakelar.nyala i { transform: translateX(20px); }
.pg-sakelar:disabled { opacity: .55; cursor: not-allowed; }
.pg-sakelar:focus-visible { outline: 2px solid #0C6670; outline-offset: 2px; }
.pg-segmen { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 12px; background: #F5F5F4; }
.pg-segmen label { padding: 6px 12px; border-radius: 9px; font-size: 12px; font-weight: 700; color: #57534E; cursor: pointer; min-height: 30px; display: inline-flex; align-items: center; }
.pg-segmen label.aktif { background: #fff; color: #0C5F66; box-shadow: 0 1px 3px rgba(0, 0, 0, .12), inset 0 0 0 1px #0C6670; }
.pg-segmen label.mati { cursor: not-allowed; opacity: .7; }
.pg-segmen label:focus-within { outline: 2px solid #0C6670; outline-offset: 1px; }
.pg-simpan { position: sticky; bottom: 12px; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; box-shadow: 0 10px 30px -18px rgba(16, 38, 46, .5); }
.pg-simpan.aktif { border-color: #D97706; }
.pg-kunci { display: grid; gap: 8px; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); }
.pg-kunci li { display: flex; gap: 12px; padding: 12px 14px; border-radius: 14px; border: 1px solid #ECEBE9; background: #fff; }
.pg-gembok { width: 30px; height: 30px; border-radius: 9px; display: grid; place-items: center; flex: none; background: #FEF3C7; color: #B45309; }
.pg-nilai { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11.5px; color: #0C5F66; background: #F2F9F8; border-radius: 7px; padding: 3px 7px; margin-top: 4px; display: inline-block; }
.pg-matriks th, .pg-matriks td { vertical-align: middle; }
.pg-matriks thead th { font-size: 11.5px; }
.pg-n { display: block; font-size: 10px; font-weight: 600; color: #78716C; text-transform: none; letter-spacing: 0; }
.pg-ya { display: inline-grid; place-items: center; width: 26px; height: 26px; border-radius: 8px; background: #DCFCE7; color: #15803D; }
.pg-tidak { color: #D6D3D1; font-size: 18px; font-weight: 900; }
.pg-peran { display: grid; gap: 4px; padding: 12px 20px 16px; font-size: 11.5px; color: #57534E; }
.pg-peran b { color: #10262E; }
@media (max-width: 640px) {
  .pg-skala { margin-right: 0; }
  .pg-kunci { grid-template-columns: minmax(0, 1fr); }
}

:root[data-tema="gelap"] .pg-ikon-buka { color: #4ADE80; }
:root[data-tema="gelap"] .pg-ikon-kunci { color: #FBBF24; }
:root[data-tema="gelap"] .pg-legenda { color: #B5C2C7; }
:root[data-tema="gelap"] .pg-hak.tinjau { background: #A78BFA; }
:root[data-tema="gelap"] .pg-hak.master { background: #60A5FA; }
:root[data-tema="gelap"] .pg-grup { color: #E8EDEF; }
:root[data-tema="gelap"] .pg-jml { background: #1F2B30; color: #93A3AA; }
:root[data-tema="gelap"] .pg-butir { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .pg-butir.mati { background: #111A1E; }
:root[data-tema="gelap"] .pg-butir.ubah { border-color: #D97706; }
:root[data-tema="gelap"] .pg-judul { color: #E8EDEF; }
:root[data-tema="gelap"] .pg-ket { color: #B5C2C7; }
:root[data-tema="gelap"] .pg-angka small { color: #93A3AA; }
:root[data-tema="gelap"] .pg-skala { color: #6B7C83; }
:root[data-tema="gelap"] .pg-bawaan { background: #5FC4B4; }
:root[data-tema="gelap"] .pg-sakelar { background: #3A4A50; }
:root[data-tema="gelap"] .pg-sakelar.nyala { background: #1F9A82; }
:root[data-tema="gelap"] .pg-segmen { background: #1A2428; }
:root[data-tema="gelap"] .pg-segmen label { color: #B5C2C7; }
:root[data-tema="gelap"] .pg-segmen label.aktif { background: #10282B; color: #8DE0D2; box-shadow: inset 0 0 0 1px #5FC4B4; }
:root[data-tema="gelap"] .pg-simpan { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .pg-simpan.aktif { border-color: #D97706; }
:root[data-tema="gelap"] .pg-kunci li { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .pg-gembok { background: #2E2410; color: #FBBF24; }
:root[data-tema="gelap"] .pg-nilai { background: #10282B; color: #8DE0D2; }
:root[data-tema="gelap"] .pg-n { color: #93A3AA; }
:root[data-tema="gelap"] .pg-ya { background: #12301F; color: #4ADE80; }
:root[data-tema="gelap"] .pg-tidak { color: #3A4A50; }
:root[data-tema="gelap"] .pg-peran { color: #B5C2C7; }
:root[data-tema="gelap"] .pg-peran b { color: #E8EDEF; }
</style>
