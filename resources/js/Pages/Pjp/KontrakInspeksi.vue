<script setup lang="ts">
/**
 * Inspeksi lapangan pemberi kerja atas pekerjaan kontraktor (CSMS, Update 80).
 *
 * Skor, butir kritis, dan tindak lanjutnya dihitung server
 * (App\Support\CsmsPantau). Halaman ini hanya mengingatkan lebih awal:
 * temuan kritis menuntut koreksi di tempat atau penghentian pekerjaan.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import Garis from '../../Grafik/Garis.vue';
import PjpNav from '../../Components/PjpNav.vue';
import PjpNavKontrak from '../../Components/PjpNavKontrak.vue';

type Inspeksi = {
  id: number; waktu: string | null; tanggal: string | null; pemeriksa: string; lokasi: string | null; jumlahPekerja: number | null;
  skor: number | null; jumlahTemuan: number; kritis: boolean; butirTemuan: string[]; temuan: string | null; koreksi: string | null; hentikan: boolean;
};
type Tindak = {
  id: number; judul: string; prioritas: string; status: string; penanggungJawab: string | null;
  target: string | null; selesai: string | null; terlambat: boolean; uraian: string | null;
};
type Butir = { kode: string; teks: string; label: string; kritis: boolean };

const props = defineProps<{
  kontrak: {
    id: number; nomor: string; judul: string; pjp: string | null; lokasi: string | null; status: string; statusLabel: string;
    tingkat: string; tingkatLabel: string; pjKontraktor: string | null; bolehInspeksi: boolean; bolehHenti: boolean;
    hariInspeksi: number; berikut: string | null; sisaBerikut: number | null;
  };
  inspeksi: Inspeksi[];
  ringkas: { jumlah: number; rataSkor: number | null; kritis: number; henti: number; temuanTerbuka: number; temuanTerlambat: number };
  tren: Array<{ label: string | null; skor: number | null }>;
  sering: Array<{ kode: string; label: string; n: number }>;
  tindak: Tindak[];
  butir: Butir[];
  opsi: { zonaMenit: number; zona: string; statusTindak: string[] };
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const untuk = (pola: string, id: number) => pola.replace('__ID__', String(id));

const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaTingkat: Record<string, string> = {
  rendah: 'bg-emerald-100 text-emerald-700', sedang: 'bg-amber-100 text-amber-800',
  tinggi: 'bg-orange-100 text-orange-700', kritis: 'bg-red-600 text-white',
};
const labelTindak: Record<string, string> = { rencana: 'Rencana', berjalan: 'Berjalan', selesai: 'Selesai', batal: 'Batal' };
const pilihanJawab: Array<[string, string]> = [['baik', 'Baik'], ['temuan', 'Temuan'], ['na', 'T/B']];

/* Jam dinding lokasi tambang, bukan jam peramban. */
const sekarang = () => new Date(Date.now() + Number(props.opsi.zonaMenit) * 60000).toISOString().slice(0, 16);
const jawabanKosong = () => Object.fromEntries(props.butir.map((b) => [b.kode, ''])) as Record<string, string>;

const form = useForm<any>({
  waktu: sekarang(), pemeriksa: '', lokasi: props.kontrak.lokasi ?? '', jumlah_pekerja: '',
  jawaban: jawabanKosong(), temuan: '', koreksi: '', hentikan: false,
});

const temuan = computed(() => props.butir.filter((b) => form.jawaban[b.kode] === 'temuan'));
const kritis = computed(() => temuan.value.filter((b) => b.kritis));
const belum = computed(() => props.butir.filter((b) => !form.jawaban[b.kode]).length);
const skorPratinjau = computed(() => {
  const nilai = props.butir.filter((b) => ['baik', 'temuan'].includes(form.jawaban[b.kode]));
  if (!nilai.length) return null;
  return Math.round((nilai.filter((b) => form.jawaban[b.kode] === 'baik').length / nilai.length) * 100);
});

const pesan = ref('');
function semuaBaik() {
  for (const b of props.butir) if (!form.jawaban[b.kode]) form.jawaban[b.kode] = 'baik';
}
function simpan() {
  pesan.value = '';
  if (belum.value) { pesan.value = `Masih ada ${belum.value} butir yang belum dinilai.`; return; }
  form.post(props.tautan.simpan, {
    preserveScroll: true,
    onSuccess: () => {
      const { pemeriksa, lokasi } = form;
      form.reset();
      Object.assign(form, { jawaban: jawabanKosong(), waktu: sekarang(), pemeriksa, lokasi, hentikan: false });
    },
  });
}

function ubahTindak(t: Tindak, status: string) {
  if (status === t.status) return;
  router.post(untuk(props.tautan.tindak, t.id), { status }, { preserveScroll: true });
}

const maksSering = computed(() => Math.max(1, ...props.sering.map((s) => s.n)));
const terbuka = computed(() => props.tindak.filter((t) => ['rencana', 'berjalan'].includes(t.status)));
const tertutup = computed(() => props.tindak.filter((t) => !['rencana', 'berjalan'].includes(t.status)));
const tampilTutup = ref(false);

const warnaSkor = (s: number | null) => s === null ? 'text-stone-400' : s >= 90 ? 'text-emerald-700' : s >= 75 ? 'text-amber-700' : 'text-red-700';
const jadwal = computed(() => {
  const s = props.kontrak.sisaBerikut;
  if (s === null) return null;
  if (s < 0) return `Terlambat ${Math.abs(s)} hari (batas ${props.kontrak.berikut})`;
  return s === 0 ? 'Paling lambat hari ini' : `Paling lambat ${props.kontrak.berikut} (${s} hari lagi)`;
});
</script>

<template>
  <Head :title="`Inspeksi lapangan ${kontrak.nomor}`" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kontrak" />

    <div class="flex flex-wrap items-center gap-2">
      <Link :href="tautan.kontrak" class="eq-btn-lain px-4 !flex-none">← Semua kontrak</Link>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaStatus[kontrak.status]">{{ kontrak.statusLabel }}</span>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaTingkat[kontrak.tingkat]">Risiko {{ kontrak.tingkatLabel }}</span>
      <span class="text-[12px] text-stone-500">Selang inspeksi paling lama {{ kontrak.hariInspeksi }} hari</span>
    </div>

    <PjpNavKontrak :tautan="tautan" aktif="inspeksi" />

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Inspeksi tercatat</p>
        <p class="mt-1 text-[26px] font-extrabold text-cam-ink">{{ ringkas.jumlah }}</p>
        <p class="text-[11px]" :class="(kontrak.sisaBerikut ?? 0) < 0 ? 'font-bold text-amber-700' : 'text-stone-500'">
          {{ jadwal ?? (kontrak.status === 'berjalan' ? 'Belum ada jadwal' : 'Jadwal berlaku saat pekerjaan berjalan') }}
        </p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Rata-rata skor</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="warnaSkor(ringkas.rataSkor)">{{ ringkas.rataSkor === null ? '—' : ringkas.rataSkor + '%' }}</p>
        <p class="text-[11px] text-stone-500">butir baik dari butir yang berlaku</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Temuan terbuka</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.temuanTerlambat ? 'text-red-700' : 'text-cam-ink'">{{ ringkas.temuanTerbuka }}</p>
        <p class="text-[11px]" :class="ringkas.temuanTerlambat ? 'font-bold text-red-700' : 'text-stone-500'">{{ ringkas.temuanTerlambat }} lewat tenggat</p>
      </div>
      <div :class="kartu">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Temuan kritis</p>
        <p class="mt-1 text-[26px] font-extrabold" :class="ringkas.kritis ? 'text-amber-700' : 'text-cam-ink'">{{ ringkas.kritis }}</p>
        <p class="text-[11px] text-stone-500">{{ ringkas.henti }} kali pekerjaan dihentikan dari inspeksi</p>
      </div>
    </section>

    <!-- ═══════════ formulir inspeksi ═══════════ -->
    <section v-if="kontrak.bolehInspeksi" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Catat inspeksi lapangan</h2>
      <p class="text-[11.5px] text-stone-500">Periksa langsung di lokasi kerja kontraktor. Temuan otomatis menjadi tindak lanjut untuk {{ kontrak.pjKontraktor || kontrak.pjp || 'kontraktor' }}.</p>
      <form class="mt-3 space-y-4" @submit.prevent="simpan">
        <div class="grid gap-3 sm:grid-cols-4">
          <label class="text-[11px] font-bold text-stone-500">Waktu ({{ opsi.zona }})<input v-model="form.waktu" type="datetime-local" required :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Pemeriksa<input v-model="form.pemeriksa" type="text" required maxlength="120" :class="masukan" placeholder="Nama pengawas pemberi kerja"></label>
          <label class="text-[11px] font-bold text-stone-500">Lokasi<input v-model="form.lokasi" type="text" maxlength="150" :class="masukan"></label>
          <label class="text-[11px] font-bold text-stone-500">Pekerja di lokasi<input v-model="form.jumlah_pekerja" type="number" min="0" max="5000" :class="masukan"></label>
        </div>

        <fieldset class="rounded-xl border border-stone-100 p-3">
          <legend class="px-1 text-[11px] font-bold text-stone-500">Butir pemeriksaan</legend>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-[11px] text-stone-500">Skor sementara: <span class="font-bold" :class="warnaSkor(skorPratinjau)">{{ skorPratinjau === null ? '—' : skorPratinjau + '%' }}</span></p>
            <button type="button" class="text-[11px] font-bold text-cam-ink" @click="semuaBaik">Tandai sisanya baik</button>
          </div>
          <div v-for="b in butir" :key="b.kode" class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-50 py-2">
            <p class="text-[12px] text-stone-700">
              {{ b.teks }}
              <span v-if="b.kritis" class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700">kritis</span>
            </p>
            <div class="flex gap-1" role="radiogroup" :aria-label="b.teks">
              <button v-for="[nilai, label] in pilihanJawab" :key="nilai" type="button" role="radio" :aria-checked="form.jawaban[b.kode] === nilai"
                      class="rounded-lg border px-3 py-1 text-[11px] font-bold"
                      :class="form.jawaban[b.kode] === nilai
                        ? (nilai === 'temuan' ? (b.kritis ? 'bg-red-600 text-white border-transparent' : 'bg-amber-500 text-white border-transparent') : 'bg-cam-ink text-white border-transparent')
                        : 'bg-white text-stone-500 border-stone-200'"
                      @click="form.jawaban[b.kode] = nilai">{{ label }}</button>
            </div>
          </div>
          <p class="mt-2 text-[10.5px] text-stone-400">T/B: tidak berlaku untuk pekerjaan ini, misalnya isolasi energi pada pekerjaan tanpa mesin atau listrik.</p>
        </fieldset>

        <div class="grid gap-3 sm:grid-cols-2">
          <label class="text-[11px] font-bold text-stone-500">Uraian temuan {{ temuan.length || form.hentikan ? '(wajib)' : '' }}
            <textarea v-model="form.temuan" rows="3" maxlength="2000" :required="temuan.length > 0 || form.hentikan" :class="masukan" placeholder="Siapa, di mana, apa yang tidak sesuai, dan perbaikan yang diminta"></textarea>
          </label>
          <label class="text-[11px] font-bold text-stone-500">Koreksi di tempat {{ kritis.length && !form.hentikan ? '(wajib)' : '' }}
            <textarea v-model="form.koreksi" rows="3" maxlength="2000" :required="kritis.length > 0 && !form.hentikan" :class="masukan" placeholder="Tindakan yang langsung dilakukan sebelum pekerjaan diteruskan"></textarea>
          </label>
        </div>

        <p v-if="kritis.length" class="rounded-xl bg-red-50 px-3 py-2 text-[11.5px] text-red-700">
          Temuan kritis: {{ kritis.map((b) => b.label).join(', ') }}. Koreksi di tempat sebelum pekerjaan diteruskan, atau hentikan pekerjaan.
        </p>

        <label v-if="kontrak.bolehHenti" class="flex items-start gap-2 rounded-xl border border-red-100 p-3 text-[12px] text-stone-700">
          <input v-model="form.hentikan" type="checkbox" class="mt-0.5 rounded border-stone-300">
          <span><span class="font-bold text-red-700">Hentikan pekerjaan.</span> Status kontrak menjadi Dihentikan; KTT atau admin yang dapat melanjutkannya sesudah perbaikan diperiksa.</span>
        </label>

        <div class="flex flex-wrap items-center gap-3">
          <button class="eq-btn-utama" :disabled="form.processing">Simpan inspeksi</button>
          <span class="text-[11px] text-stone-400">{{ belum ? `${belum} butir belum dinilai` : 'Semua butir sudah dinilai' }}</span>
        </div>
        <p v-if="pesan" class="text-[11px] text-red-600">{{ pesan }}</p>
        <p v-for="(e, k) in form.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
      </form>
    </section>
    <section v-else :class="kartu">
      <p class="text-[12px] text-stone-600">
        {{ kontrak.status === 'selesai' ? 'Kontrak sudah ditutup; riwayat inspeksinya tetap tersimpan di bawah.' : 'Inspeksi lapangan dicatat sejak kontraktor mobilisasi sampai kontrak ditutup.' }}
      </p>
    </section>

    <!-- ═══════════ tindak lanjut temuan ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Tindak lanjut temuan</h2>
        <p class="text-[11px] text-stone-500">Tenggat temuan kritis 1 hari, temuan lain 7 hari sejak inspeksi.</p>
      </div>
      <p v-if="!tindak.length" class="mt-2 text-[12px] text-stone-400">Belum ada temuan yang perlu ditindaklanjuti.</p>
      <ul class="mt-3 space-y-2">
        <li v-for="t in terbuka" :key="t.id" class="rounded-xl border p-3" :class="t.terlambat ? 'border-red-100 bg-red-50' : 'border-stone-100'">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[12.5px] font-bold text-cam-ink">{{ t.judul }}</p>
              <p class="text-[11px] text-stone-500">
                {{ t.penanggungJawab || 'Kontraktor' }} · tenggat {{ t.target ?? '—' }}
                <span v-if="t.terlambat" class="font-bold text-red-700"> · lewat tenggat</span>
                <span v-if="t.prioritas === 'tinggi' || t.prioritas === 'kritis'" class="font-bold text-red-700"> · prioritas {{ t.prioritas }}</span>
              </p>
              <p v-if="t.uraian" class="mt-1 whitespace-pre-line text-[11.5px] text-stone-600">{{ t.uraian }}</p>
            </div>
            <select :value="t.status" :aria-label="`Status tindak lanjut ${t.judul}`" class="rounded-lg border-stone-200 text-[12px]"
                    @change="ubahTindak(t, ($event.target as HTMLSelectElement).value)">
              <option v-for="s in opsi.statusTindak" :key="s" :value="s">{{ labelTindak[s] ?? s }}</option>
            </select>
          </div>
        </li>
      </ul>
      <button v-if="tertutup.length" type="button" class="mt-3 text-[11px] font-bold text-stone-500" @click="tampilTutup = !tampilTutup">
        {{ tampilTutup ? 'Sembunyikan' : 'Tampilkan' }} {{ tertutup.length }} tindak lanjut yang sudah ditutup
      </button>
      <ul v-if="tampilTutup" class="mt-2 space-y-1">
        <li v-for="t in tertutup" :key="t.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-stone-50 px-3 py-2 text-[11.5px] text-stone-600">
          <span>{{ t.judul }}</span>
          <span>{{ labelTindak[t.status] ?? t.status }}{{ t.selesai ? ` ${t.selesai}` : '' }}{{ t.target ? ` · tenggat ${t.target}` : '' }}</span>
        </li>
      </ul>
    </section>

    <!-- ═══════════ tren dan butir ═══════════ -->
    <section v-if="inspeksi.length" class="grid gap-4 lg:grid-cols-2">
      <KartuGrafik judul="Skor inspeksi" catatan="Dua belas inspeksi terakhir, persen butir baik dari butir yang berlaku." :angka="ringkas.rataSkor === null ? null : `rata-rata ${ringkas.rataSkor}%`">
        <Garis :label="tren.map((t) => t.label ?? '')" :deret="[{ nama: 'Skor', nilai: tren.map((t) => t.skor) }]" satuan="%" />
        <template #tabel>
          <table class="w-full text-[11.5px]">
            <thead><tr class="text-left text-stone-400"><th class="py-1">Tanggal</th><th class="py-1 text-right">Skor</th></tr></thead>
            <tbody><tr v-for="(t, i) in tren" :key="i" class="border-t border-stone-50"><td class="py-1">{{ t.label }}</td><td class="py-1 text-right">{{ t.skor ?? '—' }}</td></tr></tbody>
          </table>
        </template>
      </KartuGrafik>
      <div :class="kartu">
        <h3 class="text-[14px] font-bold text-cam-ink">Butir yang paling sering bertemuan</h3>
        <p v-if="!sering.length" class="mt-2 text-[12px] text-stone-400">Belum ada temuan.</p>
        <ul class="mt-3 space-y-2">
          <li v-for="s in sering" :key="s.kode">
            <div class="flex justify-between text-[11.5px] text-stone-600"><span>{{ s.label }}</span><span class="font-bold">{{ s.n }}×</span></div>
            <div class="mt-1 h-2 rounded-full bg-stone-100"><div class="h-2 rounded-full bg-amber-400" :style="{ width: (s.n / maksSering * 100) + '%' }" /></div>
          </li>
        </ul>
      </div>
    </section>

    <!-- ═══════════ riwayat ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Riwayat inspeksi</h2>
      <p v-if="!inspeksi.length" class="mt-2 text-[12px] text-stone-400">Belum ada inspeksi lapangan untuk kontrak ini.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[640px] text-[12px]">
          <thead>
            <tr class="text-left text-[11px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Waktu</th><th class="py-2 pr-3">Pemeriksa</th><th class="py-2 pr-3 text-right">Skor</th><th class="py-2 pr-3">Temuan</th><th class="py-2">Tindakan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="i in inspeksi" :key="i.id" class="border-t border-stone-100 align-top">
              <td class="py-2 pr-3 whitespace-nowrap">{{ i.waktu }}<span v-if="i.lokasi" class="block text-[11px] text-stone-400">{{ i.lokasi }}</span></td>
              <td class="py-2 pr-3">{{ i.pemeriksa }}<span v-if="i.jumlahPekerja !== null" class="block text-[11px] text-stone-400">{{ i.jumlahPekerja }} pekerja di lokasi</span></td>
              <td class="py-2 pr-3 text-right font-bold" :class="warnaSkor(i.skor)">{{ i.skor === null ? '—' : i.skor + '%' }}</td>
              <td class="py-2 pr-3">
                <span v-if="!i.butirTemuan.length" class="text-stone-400">Tidak ada</span>
                <span v-for="b in i.butirTemuan" :key="b" class="mb-1 mr-1 inline-block rounded-full bg-amber-50 px-2 py-0.5 text-[10.5px] font-bold text-amber-800">{{ b }}</span>
                <p v-if="i.temuan" class="text-[11px] text-stone-500">{{ i.temuan }}</p>
              </td>
              <td class="py-2">
                <span v-if="i.hentikan" class="rounded-full bg-red-600 px-2 py-0.5 text-[10.5px] font-bold text-white">Pekerjaan dihentikan</span>
                <p v-if="i.koreksi" class="text-[11px] text-stone-600">{{ i.koreksi }}</p>
                <span v-if="!i.hentikan && !i.koreksi" class="text-stone-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
