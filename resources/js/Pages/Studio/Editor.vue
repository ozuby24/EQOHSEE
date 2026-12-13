<script setup lang="ts">
/**
 * Studio Dokumen — editor per bagian.
 *
 * Tiga hal yang dijaga halaman ini:
 *
 *  1. Usulan AI tidak pernah langsung menjadi isi. Ia tampil di bawah
 *     bagiannya dengan tombol Terima dan Tolak; yang menerima tetap
 *     penyusun, dan bagian yang diterima ditandai berasal dari AI.
 *  2. Suntingan yang belum disimpan tidak hilang ketika bagian lain
 *     disimpan. Tiap simpan memuat ulang props; bagian yang sedang
 *     disunting (kotor) tidak ditimpa oleh muatan ulang itu.
 *  3. Tombol persetujuan hanya muncul untuk orang dan status yang tepat,
 *     dan keputusan itu dibuat server (prop `boleh`), bukan di sini.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

interface Kolom { kunci: string; label: string; pilihan: string[] | null; angka: boolean }
interface Saran {
  id: number; aksi: string; teks: string | null; baris: Array<Record<string, unknown>>;
  alasan: string | null; perluCek: string[]; dibuat: string | null; urlTerima: string; urlTolak: string;
}
interface Bagian {
  kunci: string; huruf: string; judul: string; tipe: string; wajib: boolean; petunjuk: string;
  kolom: Kolom[]; teks: string; baris: Array<Record<string, unknown>>; asal: string | null;
  lengkap: boolean; saran: Saran[]; urlSimpan: string;
}
interface Temuan { tingkat: string; bagian: string | null; uraian: string }
interface Kredit { kuota: number; terpakai: number; sisa: number; takTerbatas: boolean }
interface Pita { min: number; nama: string; risiko: string; hari: number; tindakan: string }

const props = defineProps<{
  d: {
    id: number; kode: string; judul: string; jenis: string; labelJenis: string;
    status: string; labelStatus: string; revisi: string; departemen: string | null; area: string | null;
    pengesahLabel: string; penyusun: string | null; pemeriksa: string | null; pengesah: string | null;
    catatanRevisi: string | null; berkasAsal: string | null;
    analisa: { ringkasan: string | null; temuan: Temuan[] } | null;
    induk: { kode: string; judul: string; url: string } | null;
    turunan: Array<{ kode: string; judul: string; status: string; url: string }>;
    register: string | null;
  };
  bagian: Bagian[];
  periksa: { skor: number; bolehAjukan: boolean; temuan: Temuan[]; lengkap: Record<string, boolean> };
  kredit: Kredit;
  aksiAi: Array<{ kunci: string; label: string; biaya: number }>;
  biayaKerangka: number;
  risiko: { kemungkinan: Record<string, string>; keparahan: Record<string, string>; pita: Pita[] };
  boleh: {
    sunting: boolean; ajukan: boolean; paraf: boolean; sahkan: boolean; revisi: boolean;
    revisiBaru: boolean; turunan: boolean; hapus: boolean;
  };
  tautan: {
    daftar: string; ai: string; terimaSemua: string; ajukan: string; paraf: string; sahkan: string;
    revisi: string; revisiBaru: string; turunan: string; cetak: string; hapus: string;
  };
}>();

const { dialog, tanya, batal: tutupDialog, lanjut } = useDialog();

/* ───────── salinan kerja per bagian ───────── */

type Isi = { teks: string; baris: Array<Record<string, any>> };
const isi = reactive<Record<string, Isi>>({});
const kotor = reactive<Record<string, boolean>>({});
const simpanJalan = reactive<Record<string, boolean>>({});
const aksiPilih = reactive<Record<string, string>>({});

function salin(b: Bagian): Isi {
  return { teks: b.teks, baris: b.baris.map((r) => ({ ...r })) };
}

watch(() => props.bagian, (daftar) => {
  for (const b of daftar) {
    if (!kotor[b.kunci]) isi[b.kunci] = salin(b);
    if (!aksiPilih[b.kunci]) aksiPilih[b.kunci] = 'lengkapi';
  }
}, { immediate: true });

function tandai(k: string) { kotor[k] = true; }

function barisKosong(b: Bagian): Record<string, any> {
  const r: Record<string, any> = {};
  for (const k of b.kolom) r[k.kunci] = '';
  return r;
}

function tambahBaris(b: Bagian) { isi[b.kunci].baris.push(barisKosong(b)); tandai(b.kunci); }
function hapusBaris(b: Bagian, i: number) { isi[b.kunci].baris.splice(i, 1); tandai(b.kunci); }
function geser(b: Bagian, i: number, arah: number) {
  const arr = isi[b.kunci].baris;
  const j = i + arah;
  if (j < 0 || j >= arr.length) return;
  [arr[i], arr[j]] = [arr[j], arr[i]];
  tandai(b.kunci);
}

function simpan(b: Bagian) {
  simpanJalan[b.kunci] = true;
  const data = b.tipe === 'tabel' ? { baris: isi[b.kunci].baris } : { teks: isi[b.kunci].teks };
  router.patch(b.urlSimpan, data, {
    preserveScroll: true,
    onSuccess: () => { kotor[b.kunci] = false; },
    onFinish: () => { simpanJalan[b.kunci] = false; },
  });
}

function batal(b: Bagian) {
  kotor[b.kunci] = false;
  isi[b.kunci] = salin(b);
}

/* ───────── AI ───────── */

const catatanAi = reactive<Record<string, string>>({});
const aiJalan = ref<string | null>(null);

function cukup(biaya: number) { return props.kredit.takTerbatas || props.kredit.sisa >= biaya; }

async function mintaSaran(b: Bagian) {
  if (kotor[b.kunci] && !await tanya({ judul: 'Suntingan belum disimpan', pesan: 'AI akan membaca isi yang tersimpan, bukan suntingan yang sedang Anda ketik. Lanjutkan?', labelAksi: 'Lanjutkan' })) return;
  const aksi = aksiPilih[b.kunci] || 'lengkapi';
  aiJalan.value = b.kunci;
  router.post(props.tautan.ai, { aksi, kunci: b.kunci, catatan: catatanAi[b.kunci] || '' }, {
    preserveScroll: true,
    onFinish: () => { aiJalan.value = null; catatanAi[b.kunci] = ''; },
  });
}

async function kerangka() {
  if (!await tanya({ judul: `Susun kerangka dengan AI (${props.biayaKerangka} kredit)?`, pesan: 'Hasilnya berupa usulan per bagian. Isi yang sekarang tidak ditimpa.', labelAksi: 'Susun' })) return;
  aiJalan.value = '*';
  router.post(props.tautan.ai, { aksi: 'kerangka' }, { preserveScroll: true, onFinish: () => { aiJalan.value = null; } });
}

async function putuskan(s: Saran, terima: boolean, b: Bagian) {
  if (terima && kotor[b.kunci] && !await tanya({ judul: 'Ganti suntingan?', pesan: 'Menerima usulan akan mengganti suntingan yang belum disimpan pada bagian ini.', labelAksi: 'Terima usulan' })) return;
  router.post(terima ? s.urlTerima : s.urlTolak, {}, {
    preserveScroll: true,
    onSuccess: () => { if (terima) kotor[b.kunci] = false; },
  });
}

const adaSaran = computed(() => props.bagian.some((b) => b.saran.length > 0));

function terimaSemua() {
  router.post(props.tautan.terimaSemua, {}, { preserveScroll: true });
}

/* ───────── persetujuan ───────── */

const catatanRevisi = ref('');
const bukaRevisi = ref(false);

async function kirimAksi(url: string, pesan: string | null) {
  if (pesan && !await tanya(pesan)) return;
  router.post(url, {}, { preserveScroll: true });
}

function kembalikan() {
  router.post(props.tautan.revisi, { catatan: catatanRevisi.value }, {
    preserveScroll: true,
    onSuccess: () => { bukaRevisi.value = false; catatanRevisi.value = ''; },
  });
}

async function hapusDraf() {
  if (!await tanya({ judul: 'Hapus draf ini?', pesan: 'Semua bagian dan usulan AI ikut terhapus. Tindakan ini tidak dapat dibatalkan.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(props.tautan.hapus);
}

const adaKotor = computed(() => Object.values(kotor).some(Boolean));

/* ───────── matriks risiko IBPR ───────── */

function tingkat(k: unknown, p: unknown): Pita | null {
  const a = Number(k), b = Number(p);
  if (!(a >= 1 && a <= 5 && b >= 1 && b <= 5)) return null;
  const skor = a * b;
  const urut = [...props.risiko.pita].sort((x, y) => y.min - x.min);
  return urut.find((x) => skor >= x.min) ?? null;
}

const warnaPita: Record<string, string> = { Ekstrem: '#7F1D1D', Tinggi: '#DC2626', Sedang: '#D97706', Rendah: '#16A34A' };
const warnaTemuan: Record<string, string> = { kritis: '#DC2626', sedang: '#D97706', saran: '#2563EB' };
const warnaStatus: Record<string, string> = {
  draf: '#9AA3AE', diajukan: '#D97706', diperiksa: '#2563EB', terbit: '#16A34A', ditarik: '#6B7280',
};

function nilaiSel(v: unknown) { return v === null || v === undefined || v === '' ? '—' : String(v); }

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100';
const isian = 'ring-focus w-full rounded-lg border border-stone-200 px-2.5 py-1.5 text-[12.5px] transition';
const tombolKecil = 'rounded-lg border border-stone-200 px-3 py-1.5 text-[11.5px] font-bold text-stone-600 hover:bg-stone-50 transition disabled:opacity-50';
const tombolUtama = 'lime-gradient shadow-glow rounded-xl text-white px-4 py-2 text-[12.5px] font-bold hover:brightness-105 transition disabled:opacity-60';
</script>

<template>
  <Head :title="d.kode + ' · ' + d.judul" />

  <div class="space-y-5">
    <!-- Ringkasan dokumen dan tindakan -->
    <div :class="kartu" class="p-5">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-[9.5px] font-bold uppercase tracking-wide px-2 py-0.5 rounded text-white"
                  :style="{ background: warnaStatus[d.status] ?? '#9AA3AE' }">{{ d.labelStatus }}</span>
            <span class="text-[11.5px] font-bold text-stone-500">{{ d.labelJenis }} · {{ d.revisi }}</span>
          </div>
          <div class="text-[11.5px] text-stone-400 mt-1.5">
            <template v-if="d.departemen">{{ d.departemen }}</template>
            <template v-if="d.area"> · {{ d.area }}</template>
            <template v-if="d.penyusun"> · disusun {{ d.penyusun }}</template>
            <template v-if="d.pemeriksa"> · diperiksa {{ d.pemeriksa }}</template>
            <template v-if="d.pengesah"> · disahkan {{ d.pengesah }}</template>
          </div>
          <div v-if="d.berkasAsal" class="text-[11px] text-stone-400 mt-0.5">Berkas asal: {{ d.berkasAsal }}</div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <Link :href="tautan.daftar" :class="tombolKecil">Daftar</Link>
          <a :href="tautan.cetak" target="_blank" rel="noopener" :class="tombolKecil">Cetak / PDF</a>
          <button v-if="boleh.turunan" type="button" :class="tombolKecil"
                  @click="kirimAksi(tautan.turunan, 'Buat draf JSEA baru dari langkah-langkah dokumen ini?')">Buat JSEA turunan</button>
          <button v-if="boleh.revisiBaru" type="button" :class="tombolKecil"
                  @click="kirimAksi(tautan.revisiBaru, 'Buat draf revisi berikutnya? Versi terbit tetap berlaku sampai revisi disahkan.')">Revisi baru</button>
          <button v-if="boleh.hapus" type="button" :class="tombolKecil" class="!text-red-600" @click="hapusDraf">Hapus draf</button>
          <button v-if="boleh.revisi" type="button" :class="tombolKecil" @click="bukaRevisi = !bukaRevisi">Kembalikan ke penyusun</button>
          <button v-if="boleh.paraf" type="button" :class="tombolUtama"
                  @click="kirimAksi(tautan.paraf, 'Paraf sebagai pemeriksa? Dokumen akan diteruskan ke pengesah.')">Paraf pemeriksa</button>
          <button v-if="boleh.sahkan" type="button" :class="tombolUtama"
                  @click="kirimAksi(tautan.sahkan, `Sahkan dan terbitkan sebagai ${d.pengesahLabel}? Dokumen masuk register ISO & Dokumen.`)">Sahkan dan terbitkan</button>
          <button v-if="d.status === 'draf'" type="button" :class="tombolUtama" :disabled="!boleh.ajukan || adaKotor"
                  :title="adaKotor ? 'Simpan dulu bagian yang sedang disunting' : (!boleh.ajukan ? 'Selesaikan temuan kritis terlebih dahulu' : '')"
                  @click="kirimAksi(tautan.ajukan, 'Ajukan dokumen ke pemeriksa? Selama ditinjau, isi tidak dapat diubah.')">Ajukan ke pemeriksa</button>
        </div>
      </div>

      <div v-if="bukaRevisi" class="mt-4 border-t border-stone-100 pt-4">
        <label class="block">
          <span class="block text-[11px] font-bold text-stone-500 mb-1">Catatan untuk penyusun</span>
          <textarea v-model="catatanRevisi" rows="3" maxlength="3000" :class="isian" placeholder="Bagian mana yang perlu diperbaiki dan mengapa" />
        </label>
        <div class="mt-2 flex justify-end">
          <button type="button" :class="tombolUtama" :disabled="!catatanRevisi.trim()" @click="kembalikan">Kembalikan sebagai draf</button>
        </div>
      </div>

      <div v-if="d.register" class="mt-3 text-[12px] text-emerald-700">
        Sudah masuk register dokumen. <a :href="d.register" class="font-bold hover:underline">Buka di ISO &amp; Dokumen</a>
      </div>
    </div>

    <div v-if="d.catatanRevisi && d.status === 'draf'" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-[12.5px] text-amber-900">
      <b>Catatan revisi dari pemeriksa:</b>
      <p class="whitespace-pre-line mt-1">{{ d.catatanRevisi }}</p>
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
      <!-- Bagian-bagian dokumen -->
      <div class="space-y-4 min-w-0">
        <div v-if="d.analisa" :class="kartu" class="p-5">
          <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Hasil analisa berkas</div>
          <p v-if="d.analisa.ringkasan" class="text-[12.5px] text-stone-600 mt-2 whitespace-pre-line">{{ d.analisa.ringkasan }}</p>
          <ul v-if="d.analisa.temuan.length" class="mt-3 space-y-1.5">
            <li v-for="(t, i) in d.analisa.temuan" :key="i" class="flex gap-2 text-[12px]">
              <span class="shrink-0 text-[9.5px] font-bold uppercase px-1.5 py-0.5 rounded text-white h-fit"
                    :style="{ background: warnaTemuan[t.tingkat] ?? '#9AA3AE' }">{{ t.tingkat }}</span>
              <span class="text-stone-600"><b v-if="t.bagian">{{ t.bagian }}:</b> {{ t.uraian }}</span>
            </li>
          </ul>
        </div>

        <div v-if="adaSaran && boleh.sunting" class="rounded-2xl border border-lime-200 bg-lime-50/60 p-4 flex flex-wrap items-center justify-between gap-3">
          <p class="text-[12.5px] text-stone-700">Ada usulan AI yang menunggu keputusan Anda. Bagian yang masih kosong dapat diisi sekaligus.</p>
          <button type="button" :class="tombolKecil" class="bg-white" @click="terimaSemua">Isi bagian kosong dari usulan</button>
        </div>

        <section v-for="b in bagian" :key="b.kunci" :id="'bagian-' + b.kunci" :class="kartu" class="p-5">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="text-[14px] font-bold text-cam-ink">
                {{ b.huruf }}. {{ b.judul }}
                <span v-if="b.wajib" class="ml-1 text-[9.5px] font-bold uppercase text-stone-400">wajib</span>
              </div>
              <p class="text-[11.5px] text-stone-400 mt-0.5">{{ b.petunjuk }}</p>
            </div>
            <div class="flex items-center gap-2 text-[11px]">
              <span v-if="b.asal === 'ai'" class="px-1.5 py-0.5 rounded bg-lime-100 text-lime-800 font-bold">dari AI</span>
              <span v-if="b.lengkap" class="text-emerald-600 font-bold">Lengkap</span>
              <span v-else class="text-stone-400">Belum lengkap</span>
              <span v-if="kotor[b.kunci]" class="text-amber-600 font-bold">Belum disimpan</span>
            </div>
          </div>

          <!-- Isi: teks -->
          <div v-if="b.tipe !== 'tabel'" class="mt-3">
            <textarea v-if="boleh.sunting" v-model="isi[b.kunci].teks" rows="5" maxlength="20000" :class="isian"
                      :aria-label="b.judul" @input="tandai(b.kunci)" />
            <p v-else class="text-[12.5px] text-stone-700 whitespace-pre-line">{{ b.teks || 'Belum diisi.' }}</p>
          </div>

          <!-- Isi: tabel -->
          <div v-else class="mt-3 overflow-x-auto">
            <table class="w-full text-[12px]">
              <thead>
                <tr class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
                  <th class="py-1 pr-2 w-7">No</th>
                  <th v-for="k in b.kolom" :key="k.kunci" class="py-1 pr-2 font-bold whitespace-normal">{{ k.label }}</th>
                  <th v-if="d.jenis === 'ibpr' && b.kunci === 'risiko'" class="py-1 pr-2 whitespace-normal">Tingkat</th>
                  <th v-if="boleh.sunting" class="py-1 w-20" />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in isi[b.kunci].baris" :key="i" class="align-top border-t border-stone-100">
                  <td class="py-1.5 pr-2 text-stone-400">{{ i + 1 }}</td>
                  <td v-for="k in b.kolom" :key="k.kunci" class="py-1.5 pr-2 min-w-[90px]">
                    <template v-if="boleh.sunting">
                      <select v-if="k.pilihan" v-model="r[k.kunci]" :class="isian" :aria-label="k.label" @change="tandai(b.kunci)">
                        <option value="">—</option>
                        <option v-for="o in k.pilihan" :key="o" :value="o">{{ o }}</option>
                      </select>
                      <input v-else-if="k.angka" v-model.number="r[k.kunci]" type="number" min="1" max="5" :class="isian" class="w-16"
                             :aria-label="k.label" @input="tandai(b.kunci)">
                      <textarea v-else v-model="r[k.kunci]" rows="2" :class="isian" :aria-label="k.label" @input="tandai(b.kunci)" />
                    </template>
                    <span v-else class="whitespace-pre-line">{{ nilaiSel(r[k.kunci]) }}</span>
                  </td>
                  <td v-if="d.jenis === 'ibpr' && b.kunci === 'risiko'" class="py-1.5 pr-2 text-[11px] whitespace-nowrap">
                    <template v-for="(t, ti) in [tingkat(r.k_awal, r.p_awal), tingkat(r.k_sisa, r.p_sisa)]" :key="ti">
                      <span v-if="t" class="block font-bold" :style="{ color: warnaPita[t.nama] ?? '#57534E' }">{{ t.nama }}</span>
                      <span v-else class="block text-stone-300">—</span>
                    </template>
                  </td>
                  <td v-if="boleh.sunting" class="py-1.5 text-right whitespace-nowrap">
                    <button type="button" class="px-1 text-stone-400 hover:text-stone-700" title="Naik" @click="geser(b, i, -1)">↑</button>
                    <button type="button" class="px-1 text-stone-400 hover:text-stone-700" title="Turun" @click="geser(b, i, 1)">↓</button>
                    <button type="button" class="px-1 text-red-400 hover:text-red-600" title="Hapus baris" @click="hapusBaris(b, i)">✕</button>
                  </td>
                </tr>
                <tr v-if="!isi[b.kunci].baris.length">
                  <td :colspan="b.kolom.length + 3" class="py-3 text-stone-400">Belum ada baris.</td>
                </tr>
              </tbody>
            </table>
            <button v-if="boleh.sunting" type="button" :class="tombolKecil" class="mt-2" @click="tambahBaris(b)">+ Tambah baris</button>
          </div>

          <!-- Simpan dan AI -->
          <div v-if="boleh.sunting" class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-stone-100 pt-3">
            <div class="flex flex-wrap items-center gap-2">
              <select v-model="aksiPilih[b.kunci]" class="ring-focus rounded-lg border border-stone-200 px-2.5 py-1.5 text-[11.5px]" aria-label="Aksi AI">
                <option v-for="a in aksiAi" :key="a.kunci" :value="a.kunci">{{ a.label }}</option>
              </select>
              <input v-model="catatanAi[b.kunci]" maxlength="500" placeholder="Arahan tambahan (opsional)"
                     class="ring-focus rounded-lg border border-stone-200 px-2.5 py-1.5 text-[11.5px] w-56" aria-label="Arahan untuk AI">
              <button type="button" :class="tombolKecil" :disabled="aiJalan !== null || !cukup(1)" @click="mintaSaran(b)">
                {{ aiJalan === b.kunci ? 'AI sedang menulis…' : 'Minta saran AI (1 kredit)' }}
              </button>
            </div>
            <div class="flex items-center gap-2">
              <button v-if="kotor[b.kunci]" type="button" :class="tombolKecil" @click="batal(b)">Batal</button>
              <button type="button" :class="tombolUtama" :disabled="!kotor[b.kunci] || simpanJalan[b.kunci]" @click="simpan(b)">
                {{ simpanJalan[b.kunci] ? 'Menyimpan…' : 'Simpan bagian' }}
              </button>
            </div>
          </div>

          <!-- Usulan AI -->
          <div v-for="s in b.saran" :key="s.id" class="mt-3 rounded-xl border border-lime-200 bg-lime-50/50 p-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="text-[11px] font-bold text-lime-800">Usulan AI · {{ aksiAi.find((a) => a.kunci === s.aksi)?.label ?? s.aksi }}<template v-if="s.dibuat"> · {{ s.dibuat }}</template></div>
              <div v-if="boleh.sunting" class="flex gap-2">
                <button type="button" :class="tombolKecil" class="bg-white" @click="putuskan(s, false, b)">Tolak</button>
                <button type="button" :class="tombolUtama" class="!py-1.5" @click="putuskan(s, true, b)">Terima</button>
              </div>
            </div>
            <p v-if="s.alasan" class="text-[11.5px] text-stone-500 mt-1">{{ s.alasan }}</p>

            <p v-if="b.tipe !== 'tabel'" class="mt-2 text-[12.5px] text-stone-700 whitespace-pre-line">{{ s.teks }}</p>
            <div v-else class="mt-2 overflow-x-auto">
              <table class="w-full text-[11.5px]">
                <thead>
                  <tr class="text-left text-[10px] uppercase text-stone-400">
                    <th class="py-1 pr-2 w-6">No</th>
                    <th v-for="k in b.kolom" :key="k.kunci" class="py-1 pr-2 whitespace-normal">{{ k.label }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in s.baris" :key="i" class="align-top border-t border-lime-100">
                    <td class="py-1 pr-2 text-stone-400">{{ i + 1 }}</td>
                    <td v-for="k in b.kolom" :key="k.kunci" class="py-1 pr-2 whitespace-pre-line">{{ nilaiSel(r[k.kunci]) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="s.perluCek.length" class="mt-2 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-[11.5px] text-amber-900">
              <b>Periksa sebelum dipakai:</b>
              <ul class="list-disc pl-4 mt-0.5">
                <li v-for="(c, i) in s.perluCek" :key="i">{{ c }}</li>
              </ul>
            </div>
          </div>
        </section>
      </div>

      <!-- Panel samping -->
      <aside class="space-y-4 lg:sticky lg:top-4 h-fit">
        <div :class="kartu" class="p-4">
          <div class="flex items-baseline justify-between">
            <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Periksa kelengkapan</div>
            <div class="text-[18px] font-black" :class="periksa.skor >= 80 ? 'text-emerald-600' : periksa.skor >= 50 ? 'text-amber-600' : 'text-red-600'">{{ periksa.skor }}%</div>
          </div>
          <div class="mt-2 h-1.5 rounded-full bg-stone-100 overflow-hidden">
            <div class="h-full lime-gradient" :style="{ width: periksa.skor + '%' }" />
          </div>
          <p class="text-[11.5px] mt-2" :class="periksa.bolehAjukan ? 'text-emerald-700' : 'text-red-600'">
            {{ periksa.bolehAjukan ? 'Tidak ada temuan kritis. Dokumen dapat diajukan.' : 'Ada temuan kritis. Selesaikan dulu sebelum diajukan.' }}
          </p>
          <ul v-if="periksa.temuan.length" class="mt-3 space-y-1.5 max-h-80 overflow-y-auto">
            <li v-for="(t, i) in periksa.temuan" :key="i" class="flex gap-2 text-[11.5px]">
              <span class="shrink-0 mt-1 w-2 h-2 rounded-full" :style="{ background: warnaTemuan[t.tingkat] ?? '#9AA3AE' }" />
              <span class="text-stone-600"><b v-if="t.bagian">{{ t.bagian }}:</b> {{ t.uraian }}</span>
            </li>
          </ul>
          <p class="text-[10.5px] text-stone-400 mt-2">Diperbarui setiap kali bagian disimpan.</p>
        </div>

        <div :class="kartu" class="p-4">
          <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Kredit AI</div>
          <div class="text-[13px] font-bold text-cam-ink mt-1">
            {{ kredit.takTerbatas ? 'Tak terbatas' : kredit.sisa + ' tersisa dari ' + kredit.kuota }}
          </div>
          <button v-if="boleh.sunting" type="button" :class="tombolKecil" class="mt-3 w-full"
                  :disabled="aiJalan !== null || !cukup(biayaKerangka)" @click="kerangka">
            {{ aiJalan === '*' ? 'AI sedang menyusun…' : `Susun kerangka semua bagian (${biayaKerangka} kredit)` }}
          </button>
          <p class="text-[10.5px] text-stone-400 mt-2">Kredit hanya dipotong bila AI berhasil memberi usulan.</p>
        </div>

        <div v-if="d.induk || d.turunan.length" :class="kartu" class="p-4">
          <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Dokumen terkait</div>
          <div v-if="d.induk" class="mt-2 text-[12px]">
            Induk: <Link :href="d.induk.url" class="font-bold text-cam-lime-deep hover:underline">{{ d.induk.kode }}</Link>
            <span class="text-stone-400"> {{ d.induk.judul }}</span>
          </div>
          <ul v-if="d.turunan.length" class="mt-2 space-y-1 text-[12px]">
            <li v-for="t in d.turunan" :key="t.url">
              <Link :href="t.url" class="font-bold text-cam-lime-deep hover:underline">{{ t.kode }}</Link>
              <span class="text-stone-400"> {{ t.judul }} · {{ t.status }}</span>
            </li>
          </ul>
        </div>

        <div class="px-1 space-y-0.5">
          <a v-for="b in bagian" :key="b.kunci" :href="'#bagian-' + b.kunci"
             class="flex items-center gap-2 text-[11.5px] text-stone-500 hover:text-cam-ink py-0.5">
            <span class="w-2 h-2 rounded-full shrink-0" :class="b.lengkap ? 'bg-emerald-500' : 'bg-stone-300'" />
            {{ b.huruf }}. {{ b.judul }}
            <span v-if="b.saran.length" class="ml-auto text-[10px] font-bold text-lime-700">{{ b.saran.length }} usulan</span>
          </a>
        </div>
      </aside>
    </div>

    <Dialog v-bind="dialog" @batal="tutupDialog" @lanjut="lanjut" />
  </div>
</template>
