<script setup lang="ts">
/*
  Impor MCU — CSV dari klinik, dua tahap.

  Unggah hanya membuat PRATINJAU: berkas dibaca, satuan dinormalkan,
  tiap baris divalidasi dan diskor tanpa menyentuh rekam klinis. Baru
  tombol Terapkan yang menulis pekerja, pemeriksaan, observasi, dan
  skor — dalam satu transaksi. Berkas yang identik dengan berkas yang
  sudah diterapkan ditolak, dan pemeriksaan yang sudah ada (pekerja,
  tanggal, jenis) dilewati.

  Sebaran RAHMA dan prioritas di pratinjau dihitung dari SEMUA baris
  yang diterima; tabel contohnya hanya 60 baris pertama. Mengeklik
  baris legenda menyaring tabel contoh itu.
*/
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import Dialog from '../../Components/Dialog.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import { useDialog } from '../../dialog';
import { REDUP } from '../../Grafik/warna';
import { n } from '../../energi';
import { alamat, KATEGORI_RAHMA, namaData, PITA_PRIORITAS, PITA_RAHMA, tglJam, WARNA_PRIORITAS, WARNA_RAHMA, type KamusObservasi } from './bantu';
import './mohis.css';

type Contoh = { nomor: number; kode: string | null; tanggal: string | null; departemen: string | null; rahma: string | null; status: string | null; hilang: string[]; prioritas: string | null };
type Tolak = { nomor: number; kode: string | null; galat: string[] };
type Ringkasan = {
  kolom_kurang?: string[]; kolom_dikenal?: string[]; kolom_asing?: string[]; ditolak?: Tolak[];
  kategori?: Record<string, number>; prioritas?: Record<string, number>; pernah?: boolean; contoh?: Contoh[]; terlalu_banyak?: boolean;
  hasil?: { dibuat: number; dilewati: number; pekerja_baru: number } | null;
};
type Aktif = { id: number; nama: string; status: string; baris: number; diterima: number; ditolak: number; ringkasan: Ringkasan; dibuat: string | null };
type Riwayat = {
  id: number; nama: string; baris: number; diterima: number; ditolak: number; status: string; oleh: string | null; dibuat: string | null;
  diterapkan: string | null; hasil: { dibuat: number; dilewati: number; pekerja_baru: number } | null;
};

const props = propHalaman();
const hak = computed<Record<string, boolean>>(() => props.hak ?? {});
const aktif = computed<Aktif | null>(() => props.aktif ?? null);
const ringkasan = computed<Ringkasan>(() => aktif.value?.ringkasan ?? {});
const daftar = computed<Riwayat[]>(() => props.daftar ?? []);
const templat = computed<string[]>(() => props.templat ?? []);
const maksKb = computed<number>(() => props.maksKb ?? 5120);
const maksBaris = computed<number>(() => props.maksBaris ?? 2000);
const labelPrioritas = computed<Record<string, string>>(() => props.labelPrioritas ?? {});
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const labelKebijakan = computed<Record<string, string>>(() => props.labelKebijakan ?? {});
const kamus = computed<KamusObservasi[]>(() => props.kamus ?? []);
const kamusPeta = computed(() => new Map(kamus.value.map(k => [k.kode, k])));
const labelKode = (k: string) => namaData(k, kamusPeta.value);
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const { dialog, tanya, batal, lanjut } = useDialog();

const WAJIB = ['employee_code', 'exam_date'];
const LABEL_BERKAS: Record<string, string> = { pratinjau: 'Pratinjau', diterapkan: 'Diterapkan', dibatalkan: 'Dibatalkan' };
const PITA_BERKAS: Record<string, string> = { pratinjau: 'mh-biru', diterapkan: 'mh-hijau', dibatalkan: 'mh-abu' };
const URUT_PRIORITAS = ['URGENT_CLINICAL_REVIEW', 'HIGH_PRIORITY', 'REVIEW_REQUIRED', 'LOWER_PRIORITY'];
const AKIBAT: Record<string, string> = {
  URGENT_CLINICAL_REVIEW: 'tugas di antrean + dokter diberi tahu',
  HIGH_PRIORITY: 'tugas di antrean',
  REVIEW_REQUIRED: 'tugas di antrean',
  LOWER_PRIORITY: 'tidak membuat tugas',
};

/* ── unggah ── */
const berkas = ref<File | null>(null);
const galatBerkas = ref('');
const seret = ref(false);
const mengunggah = ref(false);
const isianBerkas = ref<HTMLInputElement | null>(null);
function ukuran(b: number): string {
  if (b < 1024 * 1024) return `${n(Math.max(1, Math.round(b / 1024)), 0)} KB`;
  const mb = b / 1024 / 1024;

  return `${n(mb, Number.isInteger(mb) ? 0 : 1)} MB`;
}

function pilihBerkas(f: File | null | undefined) {
  galatBerkas.value = '';
  berkas.value = null;
  if (!f) return;
  const ekstensi = (f.name.split('.').pop() ?? '').toLowerCase();
  if (!['csv', 'txt'].includes(ekstensi)) {
    galatBerkas.value = 'Berkas harus CSV (.csv atau .txt). Dari Excel: Simpan Sebagai → CSV UTF-8.';
    return;
  }
  if (f.size > maksKb.value * 1024) {
    galatBerkas.value = `Ukuran berkas ${ukuran(f.size)} melebihi batas ${ukuran(maksKb.value * 1024)}. Pecah berkasnya menjadi beberapa bagian.`;
    return;
  }
  berkas.value = f;
}
function gantiBerkas(e: Event) {
  pilihBerkas((e.target as HTMLInputElement).files?.[0]);
}
function lepas(e: DragEvent) {
  seret.value = false;
  pilihBerkas(e.dataTransfer?.files?.[0]);
}
function kosongkan() {
  berkas.value = null;
  galatBerkas.value = '';
  if (isianBerkas.value) isianBerkas.value.value = '';
}
function unggah() {
  if (!berkas.value || mengunggah.value) return;
  router.post(u('/mohis/impor'), { berkas: berkas.value }, {
    forceFormData: true, preserveScroll: true,
    onStart: () => { mengunggah.value = true; },
    onFinish: () => { mengunggah.value = false; },
    onSuccess: () => kosongkan(),
    onError: (e: Record<string, string>) => { galatBerkas.value = e.berkas ?? e.perusahaan ?? Object.values(e)[0] ?? 'Unggahan gagal.'; },
  });
}

/* ── pratinjau ── */
/* Kolom wajib hilang: tidak satu baris pun dibaca, jadi "0 ditolak" bukan berarti lolos. */
const tidakDibaca = computed(() => (ringkasan.value.kolom_kurang ?? []).length > 0);
const bolehTerapkan = computed(() => {
  const a = aktif.value;

  return !!a && a.status === 'pratinjau' && a.diterima > 0 && !ringkasan.value.pernah && !tidakDibaca.value;
});
const proses = ref(false);
async function terapkan() {
  const a = aktif.value;
  if (!a || !bolehTerapkan.value || proses.value) return;
  const ok = await tanya({
    judul: 'Terapkan impor ke rekam klinis?',
    pesan: `${n(a.diterima, 0)} baris dari ${a.nama} disimpan dan langsung dinilai.\n`
      + 'Pemeriksaan yang sudah ada (pekerja, tanggal, dan jenis sama) dilewati. Temuan URGENT langsung masuk antrean dan dokter diberi tahu.',
    labelAksi: `Terapkan ${n(a.diterima, 0)} baris`,
  });
  if (!ok) return;
  router.post(u(`/mohis/impor/${a.id}/terapkan`), {}, {
    preserveScroll: true, onStart: () => { proses.value = true; }, onFinish: () => { proses.value = false; },
  });
}
async function batalkan() {
  const a = aktif.value;
  if (!a || a.status !== 'pratinjau' || proses.value) return;
  const ok = await tanya({
    judul: 'Batalkan pratinjau?',
    pesan: `Pratinjau ${a.nama} dihapus. Tidak ada data yang masuk ke rekam klinis; yang tersisa hanya catatan pembatalannya di jejak audit.`,
    labelAksi: 'Batalkan pratinjau', nada: 'bahaya',
  });
  if (!ok) return;
  router.post(u(`/mohis/impor/${a.id}/batal`), {}, {
    preserveScroll: true, onStart: () => { proses.value = true; }, onFinish: () => { proses.value = false; },
  });
}

/* Sebaran dari seluruh baris diterima. Sisa = baris yang tidak
   menghasilkan kategori / tidak memicu prioritas — ditulis sendiri,
   tidak dilebur ke kategori mana pun. */
type Pita = { kunci: string; label: string; n: number; warna: string; ket?: string };
const sebaranRahma = computed<Pita[]>(() => {
  const a = aktif.value;
  if (!a) return [];
  const k = ringkasan.value.kategori ?? {};
  const isi: Pita[] = KATEGORI_RAHMA.map(c => ({ kunci: c, label: c, n: k[c] ?? 0, warna: WARNA_RAHMA[c] }));
  const sisa = Math.max(0, a.diterima - isi.reduce((s, r) => s + r.n, 0));

  return [...isi, { kunci: '_tidak', label: 'Tidak dihitung', n: sisa, warna: REDUP, ket: 'data wajib kurang' }];
});
const sebaranPrioritas = computed<Pita[]>(() => {
  const a = aktif.value;
  if (!a) return [];
  const p = ringkasan.value.prioritas ?? {};
  const isi: Pita[] = URUT_PRIORITAS.map(k => ({ kunci: k, label: labelPrioritas.value[k] ?? k, n: p[k] ?? 0, warna: WARNA_PRIORITAS[k], ket: AKIBAT[k] }));
  const sisa = Math.max(0, a.diterima - isi.reduce((s, r) => s + r.n, 0));

  return [...isi, { kunci: '_tanpa', label: 'Tanpa pemicu', n: sisa, warna: REDUP, ket: 'tidak membuat tugas' }];
});
const tugasBaru = computed(() => ['URGENT_CLINICAL_REVIEW', 'HIGH_PRIORITY', 'REVIEW_REQUIRED'].reduce((s, k) => s + (ringkasan.value.prioritas?.[k] ?? 0), 0));
const persen = (x: number, dari: number) => (dari ? (x / dari) * 100 : 0);

/* ── tabel contoh & ditolak ── */
const tab = ref<'diterima' | 'ditolak'>('diterima');
const saringRahma = ref<string | null>(null);
const saringPrioritas = ref<string | null>(null);
watch(() => aktif.value?.id, () => {
  saringRahma.value = null;
  saringPrioritas.value = null;
  tab.value = (aktif.value?.diterima ?? 0) === 0 && (aktif.value?.ditolak ?? 0) > 0 ? 'ditolak' : 'diterima';
}, { immediate: true });

const contoh = computed<Contoh[]>(() => ringkasan.value.contoh ?? []);
const contohTampil = computed(() => contoh.value.filter(c => (saringRahma.value === null || (saringRahma.value === '_tidak' ? !c.rahma : c.rahma === saringRahma.value))
  && (saringPrioritas.value === null || (saringPrioritas.value === '_tanpa' ? !c.prioritas : c.prioritas === saringPrioritas.value))));
const ditolak = computed<Tolak[]>(() => ringkasan.value.ditolak ?? []);
function pilihRahma(k: string) {
  saringRahma.value = saringRahma.value === k ? null : k;
  tab.value = 'diterima';
}
function pilihPrioritas(k: string) {
  saringPrioritas.value = saringPrioritas.value === k ? null : k;
  tab.value = 'diterima';
}
const ringkasHilang = (h: string[]) => (h.length <= 3 ? h.map(labelKode).join(', ') : `${h.slice(0, 3).map(labelKode).join(', ')} +${h.length - 3}`);
</script>

<template>
  <Head title="MOHIS — Impor MCU" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div class="max-w-[760px]">
        <p class="mh-kepala-panel">MOHIS · Klinis</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Impor MCU</h1>
        <p class="text-[12px] text-stone-500">
          Unggah CSV hasil MCU dari klinik. Unggahan hanya membuat pratinjau; tidak ada yang masuk ke rekam klinis sebelum Anda menekan
          <b>Terapkan</b>.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a :href="u('/mohis/impor/templat')" class="eq-btn-lain" download><Ikon nama="file-down" :ukuran="15" />Unduh templat CSV</a>
        <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
      </div>
    </section>

    <ol class="im-alur" aria-label="Alur impor">
      <li><b>1</b><span>Unduh templat<small>kolom baku MOHIS, dua baris contoh</small></span></li>
      <li><b>2</b><span>Isi dari ekspor klinik<small>Excel → Simpan Sebagai → CSV UTF-8</small></span></li>
      <li :class="{ kini: !aktif || aktif.status !== 'pratinjau' }"><b>3</b><span>Unggah &amp; periksa<small>baris ditolak tampil dengan alasannya</small></span></li>
      <li :class="{ kini: aktif?.status === 'pratinjau' }"><b>4</b><span>Terapkan<small>disimpan, dinilai, masuk antrean</small></span></li>
    </ol>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
      <Kartu judul="Unggah berkas" :ket="`CSV · maks. ${ukuran(maksKb * 1024)} · ${n(maksBaris, 0)} baris`" ikon="file-spreadsheet" warna="toska">
        <form @submit.prevent="unggah">
          <label class="im-jatuh" :class="{ seret, ada: !!berkas, salah: !!galatBerkas }"
                 @dragenter.prevent="seret = true" @dragover.prevent="seret = true" @dragleave.prevent="seret = false" @drop.prevent="lepas">
            <input ref="isianBerkas" type="file" accept=".csv,.txt,text/csv,text/plain" class="sr-only" @change="gantiBerkas">
            <span class="im-jatuh-ikon"><Ikon :nama="berkas ? 'file-check-2' : 'file-spreadsheet'" :ukuran="22" /></span>
            <span v-if="berkas" class="min-w-0">
              <b class="block truncate text-cam-ink">{{ berkas.name }}</b>
              <small class="text-stone-500 num">{{ ukuran(berkas.size) }} · siap dibuat pratinjau</small>
            </span>
            <span v-else>
              <b class="block text-cam-ink">Seret berkas CSV ke sini</b>
              <small class="text-stone-500">atau klik untuk memilih dari komputer</small>
            </span>
          </label>
          <p v-if="galatBerkas" class="mh-galat mt-2" role="alert">{{ galatBerkas }}</p>

          <div class="mt-3 flex flex-wrap items-center gap-2">
            <button type="submit" class="eq-btn-utama" :disabled="!berkas || mengunggah">
              <Ikon nama="search-check" :ukuran="15" />{{ mengunggah ? 'Membaca berkas…' : 'Unggah & buat pratinjau' }}
            </button>
            <button v-if="berkas" type="button" class="eq-btn-lain" :disabled="mengunggah" @click="kosongkan">Ganti berkas</button>
          </div>
        </form>

        <dl class="im-ket mt-4">
          <div>
            <dt>Nilai di luar rentang</dt>
            <dd>
              {{ labelKebijakan[props.kebijakan] ?? props.kebijakan ?? '—' }}
              <Link v-if="hak.atur" :href="u('/mohis/pengaturan')" class="mh-tautan ml-1">ubah</Link>
            </dd>
          </div>
          <div>
            <dt>Pemeriksaan ganda</dt>
            <dd>Pekerja + tanggal + jenis yang sudah ada dilewati, bukan ditimpa.</dd>
          </div>
          <div>
            <dt>Pekerja baru</dt>
            <dd>NRP yang belum terdaftar dibuatkan register dari kolom berkas.</dd>
          </div>
        </dl>

        <details class="im-kolom mt-3">
          <summary>Kolom templat ({{ templat.length }})</summary>
          <p class="mt-2 text-[11px] text-stone-500">Wajib: <b>employee_code</b> dan <b>exam_date</b>. Kolom lain boleh kosong; data yang kurang membuat skor terkait tidak dihitung, bukan nol.</p>
          <ul class="mt-2 flex flex-wrap gap-1.5">
            <li v-for="k in templat" :key="k" :class="{ wajib: WAJIB.includes(k) }">{{ k }}</li>
          </ul>
        </details>
      </Kartu>

      <Kartu v-if="aktif" :judul="aktif.status === 'pratinjau' ? 'Pratinjau' : (aktif.status === 'diterapkan' ? 'Hasil impor' : 'Pratinjau dibatalkan')"
             :ket="`${aktif.nama} · ${tglJam(aktif.dibuat)}`" ikon="clipboard-check" :warna="aktif.status === 'diterapkan' ? 'hijau' : 'biru'">
        <template #aksi>
          <span class="mh-pita" :class="PITA_BERKAS[aktif.status] ?? 'mh-abu'">{{ LABEL_BERKAS[aktif.status] ?? aktif.status }}</span>
        </template>

        <section class="mh-angka im-angka">
          <div><span>Baris di berkas</span><b class="num">{{ n(aktif.baris, 0) }}</b><small>{{ (ringkasan.kolom_dikenal ?? []).length }} kolom dikenali</small></div>
          <div class="mh-u-hijau"><span>Dapat diterapkan</span><b class="num im-hijau">{{ n(aktif.diterima, 0) }}</b><small>{{ n(persen(aktif.diterima, aktif.baris), 0) }}% dari berkas</small></div>
          <button type="button" :disabled="!aktif.ditolak" :class="['mh-u-merah', { aktif: tab === 'ditolak' }]" :aria-pressed="tab === 'ditolak'" @click="tab = 'ditolak'">
            <span>Ditolak</span><b class="num" :class="{ 'im-merah': aktif.ditolak > 0 }">{{ n(aktif.ditolak, 0) }}</b>
            <small>{{ aktif.ditolak ? 'lihat alasannya' : (tidakDibaca ? 'berkas tidak dibaca' : 'semua baris lolos') }}</small>
          </button>
        </section>

        <div class="mt-3 space-y-2">
          <p v-if="(ringkasan.kolom_kurang ?? []).length" class="mh-catatan bahaya">
            <b>Kolom wajib tidak ada:</b> {{ (ringkasan.kolom_kurang ?? []).join(', ') }}. Tidak ada baris yang dibaca — gunakan templat MOHIS.
          </p>
          <p v-if="ringkasan.pernah && aktif.status === 'pratinjau'" class="mh-catatan bahaya">
            <b>Berkas yang sama persis sudah pernah diterapkan.</b> Pratinjau ini tidak dapat diterapkan lagi; batalkan saja.
          </p>
          <p v-if="ringkasan.terlalu_banyak" class="mh-catatan peringatan">
            Berkas berisi lebih dari {{ n(maksBaris, 0) }} baris; hanya {{ n(maksBaris, 0) }} baris pertama yang dibaca dan sisanya dihitung ditolak. Pecah berkasnya lalu unggah sisanya.
          </p>
          <p v-if="(ringkasan.kolom_asing ?? []).length" class="mh-catatan peringatan">
            Kolom tidak dikenal, diabaikan: <span class="mh-kode">{{ (ringkasan.kolom_asing ?? []).join(', ') }}</span>
          </p>
          <p v-if="aktif.status === 'dibatalkan'" class="mh-catatan">Pratinjau ini dibatalkan. Tidak ada data yang tersimpan ke rekam klinis.</p>
          <div v-if="aktif.status === 'diterapkan' && ringkasan.hasil" class="mh-catatan">
            <b>{{ n(ringkasan.hasil.dibuat, 0) }} pemeriksaan</b> tersimpan dan dinilai<template v-if="ringkasan.hasil.dilewati">, {{ n(ringkasan.hasil.dilewati, 0) }} dilewati karena sudah ada</template><template v-if="ringkasan.hasil.pekerja_baru">, {{ n(ringkasan.hasil.pekerja_baru, 0) }} pekerja baru terdaftar</template>.
            <span class="inline-flex flex-wrap gap-x-3 mt-1">
              <Link v-if="hak.klinis" :href="u('/mohis/antrean')" class="mh-tautan">Buka antrean tindak lanjut</Link>
              <Link v-if="hak.klinis" :href="u('/mohis/kohort')" class="mh-tautan">Buka kohort</Link>
            </span>
          </div>
        </div>

        <div v-if="aktif.status === 'pratinjau'" class="im-aksi">
          <p class="text-[11.5px] text-stone-500">
            <template v-if="bolehTerapkan">Perkiraan: paling banyak <b class="num">{{ n(tugasBaru, 0) }}</b> tugas tindak lanjut baru di antrean.</template>
            <template v-else-if="!aktif.diterima">Tidak ada baris yang dapat diterapkan.</template>
          </p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="eq-btn-lain" :disabled="proses" @click="batalkan">Batalkan pratinjau</button>
            <button type="button" class="eq-btn-utama" :disabled="!bolehTerapkan || proses" @click="terapkan">
              <Ikon nama="check" :ukuran="15" />Terapkan {{ n(aktif.diterima, 0) }} baris
            </button>
          </div>
        </div>
      </Kartu>

      <Kartu v-else judul="Belum ada pratinjau" ket="Unggah berkas untuk melihat hasil pemeriksaannya di sini" ikon="clipboard-check" warna="biru">
        <p class="mh-kosong">
          Setelah berkas dibaca, di sini tampil jumlah baris yang diterima dan ditolak, sebaran kategori RAHMA, perkiraan tugas tindak lanjut, dan alasan setiap penolakan.
        </p>
      </Kartu>
    </div>

    <div v-if="aktif && aktif.diterima > 0 && aktif.status !== 'dibatalkan'" class="grid gap-4 lg:grid-cols-2">
      <Kartu judul="Sebaran kategori RAHMA" :ket="`${n(aktif.diterima, 0)} baris diterima · klik untuk menyaring contoh`" ikon="activity" warna="ungu">
        <div class="im-tumpuk" role="img" :aria-label="sebaranRahma.filter(p => p.n).map(p => `${p.label} ${p.n}`).join(', ')">
          <i v-for="p in sebaranRahma.filter(p => p.n)" :key="p.kunci" :style="{ flexGrow: p.n, background: p.warna }" :class="{ redup: saringRahma && saringRahma !== p.kunci }"
             :title="`${p.label}: ${p.n}`" />
        </div>
        <ul class="im-legenda mt-3">
          <li v-for="p in sebaranRahma" :key="p.kunci">
            <button type="button" :disabled="!p.n" :class="{ aktif: saringRahma === p.kunci, redup: saringRahma && saringRahma !== p.kunci }" :aria-pressed="saringRahma === p.kunci" @click="pilihRahma(p.kunci)">
              <span class="im-legenda-label"><i :style="{ background: p.warna }" />{{ p.label }}<small v-if="p.ket">{{ p.ket }}</small></span>
              <span class="im-legenda-jalur"><i :style="{ width: (p.n ? Math.max(2, persen(p.n, aktif.diterima)) : 0) + '%', background: p.warna }" /></span>
              <span class="num im-legenda-n">{{ n(p.n, 0) }}<small>{{ n(persen(p.n, aktif.diterima), 0) }}%</small></span>
            </button>
          </li>
        </ul>
      </Kartu>

      <Kartu judul="Prioritas tindak lanjut" :ket="`Yang terjadi setelah diterapkan · klik untuk menyaring contoh`" ikon="list-checks" warna="amber">
        <div class="im-tumpuk" role="img" :aria-label="sebaranPrioritas.filter(p => p.n).map(p => `${p.label} ${p.n}`).join(', ')">
          <i v-for="p in sebaranPrioritas.filter(p => p.n)" :key="p.kunci" :style="{ flexGrow: p.n, background: p.warna }" :class="{ redup: saringPrioritas && saringPrioritas !== p.kunci }"
             :title="`${p.label}: ${p.n}`" />
        </div>
        <ul class="im-legenda mt-3">
          <li v-for="p in sebaranPrioritas" :key="p.kunci">
            <button type="button" :disabled="!p.n" :class="{ aktif: saringPrioritas === p.kunci, redup: saringPrioritas && saringPrioritas !== p.kunci }" :aria-pressed="saringPrioritas === p.kunci" @click="pilihPrioritas(p.kunci)">
              <span class="im-legenda-label"><i :style="{ background: p.warna }" />{{ p.label }}<small v-if="p.ket">{{ p.ket }}</small></span>
              <span class="im-legenda-jalur"><i :style="{ width: (p.n ? Math.max(2, persen(p.n, aktif.diterima)) : 0) + '%', background: p.warna }" /></span>
              <span class="num im-legenda-n">{{ n(p.n, 0) }}<small>{{ n(persen(p.n, aktif.diterima), 0) }}%</small></span>
            </button>
          </li>
        </ul>
      </Kartu>
    </div>

    <Kartu v-if="aktif && aktif.status !== 'dibatalkan' && (contoh.length || ditolak.length)" :judul="tab === 'diterima' ? 'Baris diterima' : 'Baris ditolak'"
           :ket="tab === 'diterima' ? `contoh ${contoh.length} baris pertama dari ${n(aktif.diterima, 0)}` : `${n(aktif.ditolak, 0)} baris · alasan per baris`"
           ikon="list" :warna="tab === 'diterima' ? 'hijau' : 'merah'" rapat>
      <template #aksi>
        <div class="mh-tab" role="tablist" aria-label="Baris pratinjau">
          <button type="button" role="tab" :aria-selected="tab === 'diterima'" :class="{ aktif: tab === 'diterima' }" @click="tab = 'diterima'">Diterima<span class="jml">{{ aktif.diterima }}</span></button>
          <button type="button" role="tab" :aria-selected="tab === 'ditolak'" :class="{ aktif: tab === 'ditolak' }" @click="tab = 'ditolak'">Ditolak<span class="jml">{{ aktif.ditolak }}</span></button>
        </div>
      </template>

      <template v-if="tab === 'diterima'">
        <div v-if="saringRahma || saringPrioritas" class="px-5 pb-3 flex flex-wrap items-center gap-2 text-[11.5px] text-stone-600">
          Disaring:
          <button v-if="saringRahma" type="button" class="im-chip" @click="saringRahma = null">RAHMA {{ saringRahma === '_tidak' ? 'tidak dihitung' : saringRahma }} <span aria-hidden="true">×</span></button>
          <button v-if="saringPrioritas" type="button" class="im-chip" @click="saringPrioritas = null">{{ saringPrioritas === '_tanpa' ? 'Tanpa pemicu' : labelPrioritas[saringPrioritas] }} <span aria-hidden="true">×</span></button>
          <span class="text-stone-500">· {{ contohTampil.length }} dari {{ contoh.length }} baris contoh</span>
        </div>
        <div class="overflow-x-auto">
          <table class="mh-tabel">
            <thead>
              <tr>
                <th scope="col" class="text-right">Baris</th>
                <th scope="col">NRP</th>
                <th scope="col">Tanggal</th>
                <th scope="col">Departemen</th>
                <th scope="col">RAHMA</th>
                <th scope="col">Prioritas</th>
                <th scope="col">Data kurang</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="c in contohTampil" :key="c.nomor">
                <td class="text-right num text-stone-500">{{ c.nomor }}</td>
                <td><span class="mh-kode">{{ c.kode ?? '—' }}</span></td>
                <td class="num whitespace-nowrap">{{ c.tanggal ?? '—' }}</td>
                <td>{{ c.departemen ?? '—' }}</td>
                <td>
                  <span v-if="c.rahma" class="mh-pita" :class="PITA_RAHMA[c.rahma]">{{ c.rahma }}</span>
                  <span v-else class="mh-pita polos mh-abu">{{ labelStatus[c.status ?? ''] ?? 'Tidak dihitung' }}</span>
                </td>
                <td>
                  <span v-if="c.prioritas" class="mh-pita" :class="PITA_PRIORITAS[c.prioritas]">{{ labelPrioritas[c.prioritas] ?? c.prioritas }}</span>
                  <span v-else class="text-stone-400">—</span>
                </td>
                <td class="text-[11.5px] text-stone-600" :title="c.hilang.map(labelKode).join(', ')">{{ c.hilang.length ? ringkasHilang(c.hilang) : '—' }}</td>
              </tr>
              <tr v-if="!contohTampil.length">
                <td colspan="7" class="mh-kosong">{{ contoh.length ? 'Tidak ada baris contoh yang cocok dengan saringan.' : 'Tidak ada baris yang diterima.' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <div v-else class="overflow-x-auto">
        <table class="mh-tabel">
          <thead>
            <tr>
              <th scope="col" class="text-right">Baris</th>
              <th scope="col">NRP</th>
              <th scope="col">Alasan ditolak</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="t in ditolak" :key="t.nomor">
              <td class="text-right num text-stone-500">{{ t.nomor }}</td>
              <td><span class="mh-kode">{{ t.kode ?? '—' }}</span></td>
              <td>
                <ul class="im-galat">
                  <li v-for="(g, i) in t.galat" :key="i">{{ g }}</li>
                </ul>
              </td>
            </tr>
            <tr v-if="!ditolak.length">
              <td colspan="3" class="mh-kosong">Tidak ada baris yang ditolak.</td>
            </tr>
          </tbody>
        </table>
        <p v-if="aktif.ditolak > ditolak.length" class="px-5 py-3 text-[11.5px] text-stone-500 border-t border-stone-100">
          Ditampilkan {{ ditolak.length }} alasan pertama dari {{ n(aktif.ditolak, 0) }} baris ditolak.
        </p>
      </div>
    </Kartu>

    <Kartu judul="Riwayat impor" :ket="daftar.length ? `${daftar.length} berkas terakhir` : null" ikon="history" warna="langit" rapat>
      <div class="overflow-x-auto">
        <table class="mh-tabel">
          <thead>
            <tr>
              <th scope="col">Berkas</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-right">Baris</th>
              <th scope="col" class="text-right">Diterima</th>
              <th scope="col" class="text-right">Ditolak</th>
              <th scope="col">Hasil</th>
              <th scope="col">Oleh</th>
              <th scope="col">Diunggah</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in daftar" :key="b.id" :class="{ terpilih: aktif?.id === b.id }">
              <td class="max-w-[260px]">
                <Link :href="u(`/mohis/impor?id=${b.id}`)" class="mh-sasaran font-bold text-cam-ink hover:underline break-all" :aria-current="aktif?.id === b.id ? 'true' : undefined">{{ b.nama }}</Link>
              </td>
              <td><span class="mh-pita" :class="PITA_BERKAS[b.status] ?? 'mh-abu'">{{ LABEL_BERKAS[b.status] ?? b.status }}</span></td>
              <td class="text-right num">{{ n(b.baris, 0) }}</td>
              <td class="text-right num">{{ n(b.diterima, 0) }}</td>
              <td class="text-right num" :class="{ 'im-merah': b.ditolak > 0 }">{{ n(b.ditolak, 0) }}</td>
              <td class="text-[11.5px] text-stone-600">
                <template v-if="b.hasil">{{ n(b.hasil.dibuat, 0) }} pemeriksaan<template v-if="b.hasil.dilewati"> · {{ n(b.hasil.dilewati, 0) }} dilewati</template><template v-if="b.hasil.pekerja_baru"> · {{ n(b.hasil.pekerja_baru, 0) }} pekerja baru</template></template>
                <template v-else>—</template>
              </td>
              <td class="text-[11.5px]">{{ b.oleh ?? '—' }}</td>
              <td class="num whitespace-nowrap text-[11.5px] text-stone-500">{{ tglJam(b.dibuat) }}</td>
            </tr>
            <tr v-if="!daftar.length">
              <td colspan="8" class="mh-kosong">Belum ada berkas yang diunggah.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </Kartu>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>

<style scoped>
.im-hijau { color: #15803D !important; }
.im-merah { color: #B42318 !important; }

/* Alur empat langkah. */
.im-alur { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.im-alur li { display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border-radius: 14px; border: 1px solid #E7E5E4; background: #fff; }
.im-alur li b { width: 24px; height: 24px; border-radius: 999px; display: grid; place-items: center; font-size: 11.5px; font-weight: 900; background: #F5F5F4; color: #57534E; flex: none; }
.im-alur li span { font-size: 12px; font-weight: 800; color: #292524; line-height: 1.3; }
.im-alur li small { display: block; font-size: 10.5px; font-weight: 500; color: #78716C; margin-top: 1px; }
.im-alur li.kini { border-color: #0C6670; box-shadow: inset 0 0 0 1px #0C6670; }
.im-alur li.kini b { background: #0C6670; color: #fff; }

/* Zona jatuh berkas. */
.im-jatuh { display: flex; align-items: center; gap: 13px; padding: 18px 16px; border-radius: 14px; border: 1.5px dashed #C9C5C1; background: #FAFAF9;
  cursor: pointer; transition: border-color .15s, background .15s; min-height: 76px; }
.im-jatuh:hover, .im-jatuh.seret { border-color: #0C6670; background: #F2F9F8; }
.im-jatuh.ada { border-style: solid; border-color: #9CC9C1; background: #F2F9F8; }
.im-jatuh.salah { border-color: #F87171; background: #FEF2F2; }
.im-jatuh:focus-within { outline: 2px solid #0C6670; outline-offset: 2px; }
.im-jatuh-ikon { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; background: #E3F3F1; color: #0C5F66; flex: none; }
.im-jatuh b { font-size: 13px; font-weight: 800; }
.im-jatuh small { font-size: 11.5px; }

.im-ket { display: grid; gap: 8px; }
.im-ket > div { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 10px; font-size: 11.5px; }
.im-ket dt { font-weight: 800; color: #57534E; }
.im-ket dd { color: #44403C; }

.im-kolom summary { cursor: pointer; font-size: 12px; font-weight: 800; color: #0C6670; min-height: 28px; display: flex; align-items: center; }
.im-kolom li { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 10.5px; padding: 2px 7px; border-radius: 7px; background: #F5F5F4; color: #44403C; }
.im-kolom li.wajib { background: #E3F3F1; color: #0C5F66; font-weight: 800; }

.im-angka { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.im-angka > button:disabled { cursor: default; transform: none; }
.im-aksi { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 14px; padding-top: 12px; border-top: 1px solid #F1F0EE; }

/* Sebaran — batang bertumpuk + legenda berbatang. */
.im-tumpuk { display: flex; gap: 2px; height: 16px; border-radius: 999px; overflow: hidden; background: #F5F5F4; }
.im-tumpuk i { display: block; min-width: 4px; height: 100%; transition: opacity .15s; }
.im-tumpuk i.redup { opacity: .22; }
.im-legenda { display: flex; flex-direction: column; gap: 2px; }
.im-legenda button { width: 100%; display: grid; grid-template-columns: minmax(150px, 230px) minmax(0, 1fr) 64px; gap: 10px; align-items: center; min-height: 34px;
  padding: 4px 8px; border-radius: 9px; text-align: left; border: 1px solid transparent; transition: opacity .15s; }
.im-legenda button:hover:not(:disabled) { background: #F6FAF9; border-color: #E3EFEC; }
.im-legenda button.aktif { background: #EAF5F2; border-color: #9CC9C1; }
.im-legenda button.redup { opacity: .4; }
.im-legenda button:disabled { cursor: default; opacity: .5; }
.im-legenda-label { display: flex; align-items: center; flex-wrap: wrap; gap: 0 7px; font-size: 12px; font-weight: 800; color: #292524; min-width: 0; }
.im-legenda-label i { width: 9px; height: 9px; border-radius: 3px; flex: none; }
.im-legenda-label small { flex-basis: 100%; padding-left: 16px; font-size: 10.5px; font-weight: 500; color: #78716C; }
.im-legenda-jalur { height: 9px; border-radius: 999px; background: #F1F0EE; overflow: hidden; }
.im-legenda-jalur i { display: block; height: 100%; border-radius: 999px; }
.im-legenda-n { text-align: right; font-size: 12.5px; font-weight: 900; color: #1C1917; line-height: 1.15; }
.im-legenda-n small { display: block; font-size: 10px; font-weight: 600; color: #78716C; }

.im-chip { display: inline-flex; align-items: center; gap: 5px; min-height: 26px; padding: 2px 10px; border-radius: 999px; border: 1px solid #9CC9C1; background: #EAF5F2; color: #0C5F66; font-weight: 800; font-size: 11.5px; }
.im-galat { list-style: disc; padding-left: 16px; color: #7F1D1D; font-size: 12px; }

@media (max-width: 900px) {
  .im-alur { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 640px) {
  .im-angka { grid-template-columns: minmax(0, 1fr); }
  .im-ket > div { grid-template-columns: minmax(0, 1fr); gap: 2px; }
  .im-legenda button { grid-template-columns: minmax(0, 1fr) 56px; }
  .im-legenda-jalur { grid-column: 1 / -1; grid-row: 2; }
}

:root[data-tema="gelap"] .im-hijau { color: #86EFAC !important; }
:root[data-tema="gelap"] .im-merah { color: #FCA5A5 !important; }
:root[data-tema="gelap"] .im-alur li { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .im-alur li b { background: #1A2428; color: #B4BEC3; }
:root[data-tema="gelap"] .im-alur li span { color: #E2E8EA; }
:root[data-tema="gelap"] .im-alur li small { color: #93A3AA; }
:root[data-tema="gelap"] .im-alur li.kini { border-color: #5CC8B8; box-shadow: inset 0 0 0 1px #5CC8B8; }
:root[data-tema="gelap"] .im-alur li.kini b { background: #12807A; color: #fff; }
:root[data-tema="gelap"] .im-jatuh { background: #101A1E; border-color: #3A4A50; }
:root[data-tema="gelap"] .im-jatuh:hover, :root[data-tema="gelap"] .im-jatuh.seret { background: #12302F; border-color: #5CC8B8; }
:root[data-tema="gelap"] .im-jatuh.ada { background: #12302F; border-color: #2F6B63; }
:root[data-tema="gelap"] .im-jatuh.salah { background: #2E1A1A; border-color: #7A3B36; }
:root[data-tema="gelap"] .im-jatuh-ikon { background: #10282B; color: #8DE0D2; }
:root[data-tema="gelap"] .im-ket dt { color: #B4BEC3; }
:root[data-tema="gelap"] .im-ket dd { color: #C8D2D6; }
:root[data-tema="gelap"] .im-kolom summary { color: #8DE0D2; }
:root[data-tema="gelap"] .im-kolom li { background: #1A2428; color: #C8D2D6; }
:root[data-tema="gelap"] .im-kolom li.wajib { background: #10282B; color: #8DE0D2; }
:root[data-tema="gelap"] .im-aksi { border-top-color: #243035; }
:root[data-tema="gelap"] .im-tumpuk { background: #1A2428; }
:root[data-tema="gelap"] .im-legenda button:hover:not(:disabled) { background: #18252A; border-color: #26363C; }
:root[data-tema="gelap"] .im-legenda button.aktif { background: #12302F; border-color: #2F6B63; }
:root[data-tema="gelap"] .im-legenda-label { color: #E2E8EA; }
:root[data-tema="gelap"] .im-legenda-label small { color: #93A3AA; }
:root[data-tema="gelap"] .im-legenda-jalur { background: #1F2D32; }
:root[data-tema="gelap"] .im-legenda-n { color: #E8EDEF; }
:root[data-tema="gelap"] .im-legenda-n small { color: #93A3AA; }
:root[data-tema="gelap"] .im-chip { background: #12302F; border-color: #2F6B63; color: #8DE0D2; }
:root[data-tema="gelap"] .im-galat { color: #F5B5B5; }
</style>
