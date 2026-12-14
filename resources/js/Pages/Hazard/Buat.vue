<script setup lang="ts">
/**
 * Hazard Report — buat laporan (alur formulir v3.0).
 *
 * Empat bagian berurutan: Data Pelapor → Detail Temuan → Penyebab →
 * Pengendalian & Tindak Lanjut. Seluruhnya tampil sekaligus, bukan
 * wizard berhalaman: pelapor di lapangan kerap kembali ke bagian
 * sebelumnya, dan wizard yang menyembunyikan isian yang sudah diketik
 * membuat orang mengira isiannya hilang.
 *
 * Identitas pelapor sudah terisi dari akun yang sedang masuk, dan dapat
 * diganti ke orang lain lewat daftar man power — pelaporan di lapangan
 * kerap dititipkan kepada yang memegang perangkat. Memilih dari daftar,
 * bukan mengetik bebas, disengaja: di isian bebas itulah ejaan nama
 * mulai bervariasi, dan satu orang pecah menjadi beberapa di
 * perhitungan KPI.
 *
 * Aturannya sendiri (isian wajib, kunci kategori → penyebab, tenggat
 * dari risiko, foto wajib saat Closed) dijaga di server. Yang di sini
 * hanya membuatnya terlihat sebelum tombol kirim ditekan.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import type { HalamanBuatBahaya } from '../../types';
import Ikon from '../../Components/Energi/Ikon.vue';

const props = defineProps<HalamanBuatBahaya>();

const form = useForm<Record<string, any>>({
  ...props.awal,
  terlapor: '',
  lokasi: '',
  lokasi_lain: '',
  kategori: '',
  deskripsi: props.awal.deskripsi ?? '',
  unsafe_action: [] as string[],
  unsafe_condition: [] as string[],
  hirarki: '',
  rekomendasi: '',
  batas_akhir: '',
  status: props.awal.status || 'Open',
  catatan_penutupan: '',
  foto: [] as File[],
  foto_tindaklanjut: [] as File[],
});

/* ── Bagian 1: pelapor ── */

/* Pemilih man power. Menyalin seluruh identitasnya sekaligus, bukan
   namanya saja — NRP, jabatan, dan departemen ikut menentukan golongan
   dan target KPI orang itu. */
const cariOrang = ref('');

const orangCocok = computed(() => {
  const q = cariOrang.value.trim().toLowerCase();
  if (!q) return [];

  return props.manpower
    .filter((m) => m.nama.toLowerCase().includes(q) || (m.nrp ?? '').toLowerCase().includes(q))
    .slice(0, 6);
});

function pilihOrang(m: HalamanBuatBahaya['manpower'][number]) {
  form.pelapor_nama       = m.nama;
  form.pelapor_nrp        = m.nrp ?? '';
  form.pelapor_jabatan    = m.jabatan ?? '';
  form.pelapor_departemen = m.dept ?? '';
  form.pelapor_perusahaan = m.perusahaan ?? '';
  cariOrang.value = '';
}

/* ── Bagian 2 & 3: kategori mengunci daftar penyebab ── */

const bagian = computed(() =>
  props.opsi.bagianUnsafe[form.kategori] ?? { action: true, condition: true });

/* Centang yang tidak berlaku lagi dibuang saat kategorinya berganti —
   bukan sekadar disembunyikan. Yang tersembunyi tetap terkirim, dan
   laporan "Unsafe Condition" membawa centang tindakan tidak aman yang
   tidak pernah dilihat pelapornya sendiri. */
watch(() => form.kategori, () => {
  if (!bagian.value.action) form.unsafe_action = [];
  if (!bagian.value.condition) form.unsafe_condition = [];
});

function alih(daftar: 'unsafe_action' | 'unsafe_condition', nilai: string) {
  const kini = form[daftar];
  form[daftar] = kini.includes(nilai) ? kini.filter((x: string) => x !== nilai) : [...kini, nilai];
}

const tingkatDipilih = computed(() => props.opsi.tingkat.find((t) => t.nilai === form.risiko) ?? null);

/* Batas akhir otomatis — tanggal temuan + tenggat risikonya. Hanya
   PRATINJAU: yang menetapkannya server (Hazard::batasAkhir), dan isian
   yang dikosongkan memang dikirim kosong supaya server yang mengisinya. */
function tambahHari(iso: string, hari: number): string | null {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
  const d = new Date(`${iso}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + hari);
  return d.toISOString().slice(0, 10);
}

function tanggalBaca(iso: string | null): string {
  if (!iso) return '—';
  return new Date(`${iso}T00:00:00Z`).toLocaleDateString('id-ID', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC',
  });
}

const batasOtomatis = computed(() =>
  tingkatDipilih.value ? tambahHari(form.tanggal, tingkatDipilih.value.hari) : null);

/* ── Bagian 4: status saat melapor ── */

const perluTindakan = computed(() => form.status === 'In Progress' || form.status === 'Closed');
const perluFotoTutup = computed(() => form.status === 'Closed');

/* ── Foto: pratinjau dan buang satu per satu ── */

type Pratinjau = { berkas: File; url: string };
const pratinjau = ref<Record<'foto' | 'foto_tindaklanjut', Pratinjau[]>>({ foto: [], foto_tindaklanjut: [] });

function tambahFoto(medan: 'foto' | 'foto_tindaklanjut', e: Event) {
  const input = e.target as HTMLInputElement;
  const baru = Array.from(input.files ?? []).map((berkas) => ({ berkas, url: URL.createObjectURL(berkas) }));

  pratinjau.value[medan] = [...pratinjau.value[medan], ...baru];
  form[medan] = pratinjau.value[medan].map((p) => p.berkas);

  // Dikosongkan supaya berkas yang sama dapat dipilih lagi sesudah dibuang.
  input.value = '';
}

function buangFoto(medan: 'foto' | 'foto_tindaklanjut', i: number) {
  URL.revokeObjectURL(pratinjau.value[medan][i].url);
  pratinjau.value[medan].splice(i, 1);
  form[medan] = pratinjau.value[medan].map((p) => p.berkas);
}

onBeforeUnmount(() => {
  [...pratinjau.value.foto, ...pratinjau.value.foto_tindaklanjut].forEach((p) => URL.revokeObjectURL(p.url));
});

/* ── Kemajuan per bagian — penanda di atas, bukan gerbang ── */

const isi = (v: unknown) => (Array.isArray(v) ? v.length > 0 : String(v ?? '').trim() !== '');

const langkah = computed(() => [
  { no: 1, id: 'bagian-pelapor', judul: 'Pelapor',
    lengkap: ['pelapor_nama', 'pelapor_nrp', 'pelapor_perusahaan', 'pelapor_departemen', 'pelapor_jabatan', 'company_id']
      .every((k) => isi(form[k])) },
  { no: 2, id: 'bagian-temuan', judul: 'Temuan',
    lengkap: ['tanggal', 'waktu', 'lokasi', 'kategori', 'risiko', 'deskripsi'].every((k) => isi(form[k]))
      && (form.lokasi !== 'Lainnya' || isi(form.lokasi_lain)) },
  { no: 3, id: 'bagian-penyebab', judul: 'Penyebab',
    lengkap: isi(form.kategori) },
  { no: 4, id: 'bagian-kendali', judul: 'Pengendalian',
    lengkap: isi(form.hirarki) && isi(form.rekomendasi) && (!perluFotoTutup.value || form.foto_tindaklanjut.length > 0) },
]);

function ke(id: string) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

/* Galat larik (foto.0, foto_tindaklanjut.1) dipetakan ke medannya. */
const galat = (medan: string) =>
  form.errors[medan] ?? Object.entries(form.errors).find(([k]) => k.startsWith(`${medan}.`))?.[1];

const adaGalat = computed(() => Object.keys(form.errors).length > 0);

function simpan() {
  form
    .transform((d) => ({
      ...d,
      unsafe_action: bagian.value.action ? d.unsafe_action : [],
      unsafe_condition: bagian.value.condition ? d.unsafe_condition : [],
      catatan_penutupan: perluTindakan.value ? d.catatan_penutupan : '',
      foto_tindaklanjut: perluFotoTutup.value ? d.foto_tindaklanjut : [],
    }))
    .post(props.tautan.simpan, {
      forceFormData: true,
      preserveScroll: true,
      onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
    });
}

const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] transition bg-white';
const label = 'block text-[11.5px] font-bold uppercase tracking-wide text-stone-500 mb-1.5';
const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5 scroll-mt-24';
</script>

<template>
  <Head title="Buat Laporan Bahaya" />

  <form class="max-w-4xl mx-auto space-y-5" novalidate @submit.prevent="simpan">

    <!-- Penanda kemajuan: empat bagian, tercentang bila isian wajibnya lengkap. -->
    <nav class="sticky top-2 z-10 bg-white/90 backdrop-blur rounded-2xl border border-stone-100 shadow-card px-3 py-2.5"
         aria-label="Bagian formulir">
      <ol class="grid grid-cols-4 gap-1.5">
        <li v-for="l in langkah" :key="l.no">
          <button type="button" class="w-full flex items-center gap-2 rounded-xl px-2 py-1.5 text-left hover:bg-stone-50"
                  @click="ke(l.id)">
            <span class="flex-none w-6 h-6 rounded-full grid place-items-center text-[11px] font-extrabold"
                  :class="l.lengkap ? 'bg-emerald-600 text-white' : 'bg-stone-100 text-stone-500'">
              {{ l.lengkap ? '✓' : l.no }}
            </span>
            <span class="hidden sm:block text-[12px] font-bold" :class="l.lengkap ? 'text-emerald-700' : 'text-stone-500'">
              {{ l.judul }}
            </span>
          </button>
        </li>
      </ol>
    </nav>

    <div v-if="adaGalat" role="alert"
         class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-[12.5px] text-red-700">
      <b>Laporan belum terkirim.</b> Lengkapi isian bertanda merah di bawah.
    </div>

    <!-- ═════ Bagian 1 — Data Pelapor ═════ -->
    <section id="bagian-pelapor" :class="kartu">
      <h3 class="text-[13px] font-bold text-cam-ink mb-0.5">Bagian 1 · Data Pelapor</h3>
      <p class="text-[11.5px] text-stone-400 mb-3.5">Identitas menentukan golongan dan target KPI pelapor.</p>

      <div class="relative mb-4">
        <input v-model="cariOrang" :class="isian" placeholder="Cari nama atau NRP untuk mengisi otomatis…"
               aria-label="Cari man power">

        <div v-if="orangCocok.length"
             class="absolute z-20 left-0 right-0 mt-1 bg-white rounded-xl border border-stone-200
                    shadow-lg overflow-hidden">
          <button v-for="(m, i) in orangCocok" :key="i" type="button" @click="pilihOrang(m)"
                  class="w-full text-left px-3.5 py-2.5 hover:bg-stone-50 border-b border-stone-50 last:border-0">
            <p class="text-[12.5px] font-bold text-cam-ink">{{ m.nama }}</p>
            <p class="text-[11px] text-stone-400">
              {{ m.nrp ?? '—' }} · {{ m.jabatan ?? '—' }}<template v-if="m.perusahaan"> · {{ m.perusahaan }}</template>
            </p>
          </button>
        </div>
      </div>

      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label :class="label" for="h-nama">Nama <span class="text-red-500">*</span></label>
          <input id="h-nama" v-model="form.pelapor_nama" :class="isian" autocomplete="name">
          <p v-if="galat('pelapor_nama')" class="text-[11.5px] text-red-600 mt-1">{{ galat('pelapor_nama') }}</p>
        </div>
        <div>
          <label :class="label" for="h-nrp">Employee ID / NRP <span class="text-red-500">*</span></label>
          <input id="h-nrp" v-model="form.pelapor_nrp" :class="isian">
          <p v-if="galat('pelapor_nrp')" class="text-[11.5px] text-red-600 mt-1">{{ galat('pelapor_nrp') }}</p>
        </div>
        <div>
          <label :class="label" for="h-pt">Perusahaan pelapor <span class="text-red-500">*</span></label>
          <input id="h-pt" v-model="form.pelapor_perusahaan" :class="isian" list="daftar-pt-pelapor"
                 placeholder="Pilih atau ketik nama perusahaan">
          <datalist id="daftar-pt-pelapor">
            <option v-for="p in opsi.perusahaanPelapor" :key="p" :value="p" />
          </datalist>
          <p v-if="galat('pelapor_perusahaan')" class="text-[11.5px] text-red-600 mt-1">{{ galat('pelapor_perusahaan') }}</p>
        </div>
        <div>
          <label :class="label" for="h-dept">Departemen <span class="text-red-500">*</span></label>
          <input id="h-dept" v-model="form.pelapor_departemen" :class="isian" list="daftar-departemen"
                 placeholder="Pilih atau ketik departemen">
          <datalist id="daftar-departemen">
            <option v-for="d in opsi.departemen" :key="d" :value="d" />
          </datalist>
          <p v-if="galat('pelapor_departemen')" class="text-[11.5px] text-red-600 mt-1">{{ galat('pelapor_departemen') }}</p>
        </div>
        <div>
          <label :class="label" for="h-jabatan">Jabatan <span class="text-red-500">*</span></label>
          <input id="h-jabatan" v-model="form.pelapor_jabatan" :class="isian" list="daftar-jabatan"
                 placeholder="Pilih golongan jabatan">
          <datalist id="daftar-jabatan">
            <option v-for="j in opsi.jabatan" :key="j" :value="j" />
          </datalist>
          <p v-if="galat('pelapor_jabatan')" class="text-[11.5px] text-red-600 mt-1">{{ galat('pelapor_jabatan') }}</p>
        </div>
        <div>
          <label :class="label" for="h-tujuan">Ditujukan kepada <span class="text-red-500">*</span></label>
          <select id="h-tujuan" v-model="form.company_id" :class="isian" aria-label="Perusahaan">
            <option value="">— pilih perusahaan —</option>
            <option v-for="c in opsi.perusahaan" :key="c.id" :value="String(c.id)">{{ c.nama }}</option>
          </select>
          <p v-if="galat('company_id')" class="text-[11.5px] text-red-600 mt-1">{{ galat('company_id') }}</p>
        </div>
        <div class="sm:col-span-2">
          <label :class="label" for="h-terlapor">Nama terlapor / kontraktor / departemen tujuan</label>
          <input id="h-terlapor" v-model="form.terlapor" :class="isian" placeholder="Opsional">
        </div>
      </div>
    </section>

    <!-- ═════ Bagian 2 — Detail Temuan ═════ -->
    <section id="bagian-temuan" :class="kartu">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3.5">Bagian 2 · Detail Temuan</h3>

      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label :class="label" for="h-tanggal">Tanggal temuan <span class="text-red-500">*</span></label>
          <input id="h-tanggal" v-model="form.tanggal" type="date" :class="isian" aria-label="Tanggal">
          <p v-if="galat('tanggal')" class="text-[11.5px] text-red-600 mt-1">{{ galat('tanggal') }}</p>
        </div>
        <div>
          <label :class="label" for="h-waktu">Waktu <span class="text-red-500">*</span></label>
          <input id="h-waktu" v-model="form.waktu" type="time" :class="isian">
          <p v-if="galat('waktu')" class="text-[11.5px] text-red-600 mt-1">{{ galat('waktu') }}</p>
        </div>

        <div>
          <label :class="label" for="h-lokasi">Lokasi <span class="text-red-500">*</span></label>
          <select id="h-lokasi" v-model="form.lokasi" :class="isian" aria-label="Lokasi">
            <option value="">— pilih lokasi —</option>
            <optgroup v-for="g in opsi.lokasiKelompok" :key="g.grup" :label="g.grup">
              <option v-for="l in g.lokasi" :key="l" :value="l">{{ l }}</option>
            </optgroup>
            <option value="Lainnya">Lainnya…</option>
          </select>
          <p v-if="galat('lokasi')" class="text-[11.5px] text-red-600 mt-1">{{ galat('lokasi') }}</p>
        </div>
        <div v-if="form.lokasi === 'Lainnya'">
          <label :class="label" for="h-lokasi-lain">Sebutkan lokasinya <span class="text-red-500">*</span></label>
          <input id="h-lokasi-lain" v-model="form.lokasi_lain" :class="isian">
          <p v-if="galat('lokasi_lain')" class="text-[11.5px] text-red-600 mt-1">{{ galat('lokasi_lain') }}</p>
        </div>

        <div :class="form.lokasi === 'Lainnya' ? 'sm:col-span-2' : ''">
          <label :class="label" for="h-kategori">Kategori <span class="text-red-500">*</span></label>
          <select id="h-kategori" v-model="form.kategori" :class="isian" aria-label="Kategori">
            <option value="">— pilih kategori —</option>
            <option v-for="k in opsi.kategori" :key="k" :value="k">{{ k }}</option>
          </select>
          <p v-if="galat('kategori')" class="text-[11.5px] text-red-600 mt-1">{{ galat('kategori') }}</p>
        </div>
      </div>

      <!-- Tingkat risiko: tiga kartu, TANPA pilihan bawaan. Kartunya
           menyebut kelas dan tenggatnya, karena itulah akibat pilihan
           ini bagi perusahaan terlapor. -->
      <fieldset class="mt-4">
        <legend :class="label">Tingkat risiko <span class="text-red-500">*</span></legend>
        <div class="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Tingkat risiko">
          <label v-for="t in opsi.tingkat" :key="t.nilai"
                 class="relative flex cursor-pointer flex-col rounded-xl border-2 px-3.5 py-3 transition"
                 :class="form.risiko === t.nilai ? 'shadow-sm' : 'border-stone-200 hover:border-stone-300'"
                 :style="form.risiko === t.nilai ? { borderColor: t.warna, background: `${t.warna}12` } : {}">
            <input v-model="form.risiko" type="radio" name="risiko" :value="t.nilai" class="sr-only">
            <span class="flex items-center gap-2">
              <span class="w-2.5 h-2.5 rounded-full" :style="{ background: t.warna }"></span>
              <span class="text-[13px] font-extrabold uppercase tracking-wide text-cam-ink">{{ t.nilai }}</span>
              <span class="ml-auto rounded-md px-1.5 py-0.5 text-[10.5px] font-extrabold text-white"
                    :style="{ background: t.warna }">{{ t.level }}</span>
            </span>
            <span class="mt-1 text-[11.5px] text-stone-500">Diproses {{ t.hari }} × 24 jam</span>
          </label>
        </div>
        <p v-if="galat('risiko')" class="text-[11.5px] text-red-600 mt-1">{{ galat('risiko') }}</p>
      </fieldset>

      <div class="mt-4">
        <label :class="label" for="h-deskripsi">Deskripsi bahaya <span class="text-red-500">*</span></label>
        <textarea id="h-deskripsi" v-model="form.deskripsi" rows="4" :class="isian" style="resize:vertical"
                  placeholder="Jelaskan apa yang dilihat, di mana, dan mengapa berbahaya."></textarea>
        <p v-if="galat('deskripsi')" class="text-[11.5px] text-red-600 mt-1">{{ galat('deskripsi') }}</p>
      </div>

      <div class="mt-4">
        <label :class="label" for="h-foto">Foto temuan</label>
        <input id="h-foto" type="file" multiple accept="image/*" capture="environment"
               class="text-[12px] text-stone-500 py-1.5" @change="tambahFoto('foto', $event)">
        <div v-if="pratinjau.foto.length" class="mt-2 flex flex-wrap gap-2">
          <figure v-for="(p, i) in pratinjau.foto" :key="p.url" class="relative">
            <img :src="p.url" :alt="`Foto temuan ${i + 1}`"
                 class="w-20 h-20 object-cover rounded-lg border border-stone-200">
            <button type="button" :aria-label="`Buang foto ${i + 1}`"
                    class="absolute -top-1.5 -right-1.5 grid w-5 h-5 place-items-center rounded-full bg-red-600 text-white shadow"
                    @click="buangFoto('foto', i)"><Ikon nama="x" :ukuran="12" :tebal="3" /></button>
          </figure>
        </div>
        <p v-if="galat('foto')" class="text-[11.5px] text-red-600 mt-1">{{ galat('foto') }}</p>
      </div>
    </section>

    <!-- ═════ Bagian 3 — Penyebab ═════ -->
    <section id="bagian-penyebab" :class="kartu">
      <h3 class="text-[13px] font-bold text-cam-ink mb-0.5">Bagian 3 · Penyebab</h3>
      <p class="text-[11.5px] text-stone-400 mb-3.5">
        <template v-if="!form.kategori">Pilih kategori di Bagian 2 — daftar yang berlaku mengikuti kategorinya.</template>
        <template v-else-if="!bagian.action && !bagian.condition">
          Kategori <b>{{ form.kategori }}</b> tidak diuraikan lewat daftar tindakan atau kondisi tidak aman —
          cukup deskripsi bahayanya.
        </template>
        <template v-else>Boleh lebih dari satu.</template>
      </p>

      <div v-if="bagian.action || bagian.condition" class="grid gap-5"
           :class="bagian.action && bagian.condition ? 'sm:grid-cols-2' : ''">
        <div v-if="bagian.action">
          <p :class="label">Tindakan tidak aman (unsafe action)</p>
          <div class="space-y-1.5 max-h-64 overflow-y-auto pr-1">
            <label v-for="x in opsi.unsafeAction" :key="x"
                   class="flex items-start gap-2 text-[12px] text-stone-600 cursor-pointer">
              <input type="checkbox" :checked="form.unsafe_action.includes(x)"
                     class="mt-0.5 accent-[color:var(--eq-aksen,#13806B)]"
                     @change="alih('unsafe_action', x)">
              <span>{{ x }}</span>
            </label>
          </div>
        </div>

        <div v-if="bagian.condition">
          <p :class="label">Kondisi tidak aman (unsafe condition)</p>
          <div class="space-y-1.5 max-h-64 overflow-y-auto pr-1">
            <label v-for="x in opsi.unsafeCondition" :key="x"
                   class="flex items-start gap-2 text-[12px] text-stone-600 cursor-pointer">
              <input type="checkbox" :checked="form.unsafe_condition.includes(x)"
                     class="mt-0.5 accent-[color:var(--eq-aksen,#13806B)]"
                     @change="alih('unsafe_condition', x)">
              <span>{{ x }}</span>
            </label>
          </div>
        </div>
      </div>
    </section>

    <!-- ═════ Bagian 4 — Pengendalian & Tindak Lanjut ═════ -->
    <section id="bagian-kendali" :class="kartu">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3.5">Bagian 4 · Pengendalian &amp; Tindak Lanjut</h3>

      <fieldset>
        <legend :class="label">Rekomendasi hirarki pengendalian <span class="text-red-500">*</span></legend>
        <div class="flex flex-wrap gap-1.5" role="radiogroup" aria-label="Hirarki pengendalian">
          <label v-for="h in opsi.hirarki" :key="h"
                 class="cursor-pointer rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition"
                 :class="form.hirarki === h
                   ? 'border-cam-ink bg-cam-ink text-white'
                   : 'border-stone-200 text-stone-600 hover:border-stone-300'">
            <input v-model="form.hirarki" type="radio" name="hirarki" :value="h" class="sr-only">
            {{ h }}
          </label>
        </div>
        <p v-if="galat('hirarki')" class="text-[11.5px] text-red-600 mt-1">{{ galat('hirarki') }}</p>
      </fieldset>

      <div class="mt-4">
        <label :class="label" for="h-rekomendasi">Penjelasan detail rekomendasi perbaikan <span class="text-red-500">*</span></label>
        <textarea id="h-rekomendasi" v-model="form.rekomendasi" rows="3" :class="isian" style="resize:vertical"
                  placeholder="Apa yang harus dilakukan, oleh siapa, agar bahaya ini terkendali."></textarea>
        <p v-if="galat('rekomendasi')" class="text-[11.5px] text-red-600 mt-1">{{ galat('rekomendasi') }}</p>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <fieldset>
          <legend :class="label">Status temuan</legend>
          <div class="inline-flex rounded-xl border border-stone-200 p-0.5" role="radiogroup" aria-label="Status temuan">
            <label v-for="s in opsi.status" :key="s"
                   class="cursor-pointer rounded-lg px-3 py-1.5 text-[12px] font-bold transition"
                   :class="form.status === s ? 'bg-cam-ink text-white' : 'text-stone-500 hover:text-cam-ink'">
              <input v-model="form.status" type="radio" name="status" :value="s" class="sr-only">
              {{ s }}
            </label>
          </div>
          <p class="text-[11px] text-stone-400 mt-1.5 leading-relaxed">
            Pilih <b>In Progress</b> atau <b>Closed</b> bila bahaya sudah ditangani di tempat.
          </p>
        </fieldset>

        <div>
          <label :class="label" for="batas-akhir">Batas akhir perbaikan</label>
          <input id="batas-akhir" v-model="form.batas_akhir" type="date" :class="isian" :min="form.tanggal || undefined">
          <!-- Dikatakan apa yang terjadi bila dikosongkan. Medan tanggal
               tanpa keterangan mengundang orang mengisinya asal supaya
               formulirnya "lengkap", dan tenggat asal tidak ditagih siapa pun. -->
          <p class="text-[11px] text-stone-400 mt-1.5 leading-relaxed">
            <template v-if="batasOtomatis && !form.batas_akhir">
              Kosongkan untuk tenggat otomatis
              <b class="text-stone-600">{{ tingkatDipilih?.level }} · {{ tanggalBaca(batasOtomatis) }}</b>.
            </template>
            <template v-else-if="!form.risiko">Terisi otomatis dari tingkat risiko bila dikosongkan.</template>
            <template v-else>Tenggat disepakati manual — menggantikan tenggat otomatis.</template>
          </p>
          <p v-if="galat('batas_akhir')" class="text-[11.5px] text-red-600 mt-1">{{ galat('batas_akhir') }}</p>
        </div>
      </div>

      <div v-if="perluTindakan" class="mt-4">
        <label :class="label" for="h-tindakan">Tindakan yang telah dilakukan</label>
        <textarea id="h-tindakan" v-model="form.catatan_penutupan" rows="3" :class="isian" style="resize:vertical"
                  placeholder="Apa yang sudah dikerjakan untuk meminimalkan bahayanya."></textarea>
        <p v-if="galat('catatan_penutupan')" class="text-[11.5px] text-red-600 mt-1">{{ galat('catatan_penutupan') }}</p>
      </div>

      <div v-if="perluFotoTutup" class="mt-4 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5">
        <label :class="label" for="h-foto-tindak">Foto tindak lanjut <span class="text-red-500">*</span></label>
        <p class="text-[11.5px] font-semibold text-amber-700 mb-2">⚠ Foto tindak lanjut wajib dilampirkan untuk menutup laporan.</p>
        <input id="h-foto-tindak" type="file" multiple accept="image/*" capture="environment"
               class="text-[12px] text-stone-500 py-1.5" @change="tambahFoto('foto_tindaklanjut', $event)">
        <div v-if="pratinjau.foto_tindaklanjut.length" class="mt-2 flex flex-wrap gap-2">
          <figure v-for="(p, i) in pratinjau.foto_tindaklanjut" :key="p.url" class="relative">
            <img :src="p.url" :alt="`Foto tindak lanjut ${i + 1}`"
                 class="w-20 h-20 object-cover rounded-lg border border-stone-200">
            <button type="button" :aria-label="`Buang foto tindak lanjut ${i + 1}`"
                    class="absolute -top-1.5 -right-1.5 grid w-5 h-5 place-items-center rounded-full bg-red-600 text-white shadow"
                    @click="buangFoto('foto_tindaklanjut', i)"><Ikon nama="x" :ukuran="12" :tebal="3" /></button>
          </figure>
        </div>
        <p v-if="galat('foto_tindaklanjut')" class="text-[11.5px] text-red-600 mt-1">{{ galat('foto_tindaklanjut') }}</p>
      </div>
    </section>

    <div class="eq-tombol-deret">
      <button type="submit" :disabled="form.processing" class="eq-tombol eq-tombol-utama">
        <Ikon nama="send" />{{ form.processing ? 'Mengirim…' : 'Kirim Laporan' }}
      </button>
      <a :href="tautan.batal" class="eq-tombol eq-tombol-hantu">Batal</a>
      <p v-if="form.risiko === 'Tinggi'" class="text-[11.5px] text-red-600 font-semibold sm:ml-auto">
        Risiko TINGGI — petugas OHSE akan menerima surel peringatan.
      </p>
    </div>
  </form>
</template>
