<script setup lang="ts">
/**
 * Isian Respon Manajemen auditi atas hasil Audit Internal SMKP (port DBEST
 * #24). Setiap bagian surat sudah berisi teks bawaan yang disusun dari data
 * audit; yang disimpan hanya bagian yang diubah, sehingga bagian lain tetap
 * mengikuti data (nilai capaian, elemen dengan temuan terbanyak, nama
 * penanda tangan). Surat dicetak di Print/Smkp/ResponManajemen.
 */
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import KepalaAudit from '../../Components/Smkp/KepalaAudit.vue';
import Ikon from '../../Components/Smkp/Ikon.vue';
import StatusSimpan from '../../Components/Smkp/StatusSimpan.vue';
import { useAutosimpan } from '../../smkp/lib/autosimpan';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import type { RingkasAudit } from '../../smkp/types';

const { dialog, tanya, batal, lanjut } = useDialog();

interface Bawaan {
  pembuka: string; pengantar: string; butir: string[]; penutup: string; nama: string; jabatan: string; tembusan: string[];
}
interface Isian extends Bawaan { tempat: string; tanggal: string; otomatis: string[]; tanpa_tembusan: boolean; disimpan: boolean }

const props = defineProps<{
  audit: RingkasAudit;
  versiSimpan: string;
  judul: string[];
  isian: Isian;
  bawaan: Bawaan;
  penanda: { kunci: string; jabatan: string; nama: string };
  data: {
    skor: number | null;
    tingkat: string | null;
    temuan: { jumlah: number; kategori: Record<string, number>; ditutup: number };
    kinerja: Record<string, string>;
    nasional: Record<string, number | string | null> | null;
    kalimatTemuan: string;
    butirKinerja: Record<string, { label: string; satuan: string }>;
  };
  saran: Record<string, { label: string; teks: string }>;
  status: { teks: string; siap: boolean };
  batas: { teks: number; butir: number; tembusan: number };
  bisaSunting: boolean;
}>();

const form = useForm({
  pembuka: props.isian.pembuka,
  pengantar: props.isian.pengantar,
  butir: [...props.isian.butir],
  penutup: props.isian.penutup,
  nama: props.isian.nama,
  jabatan: props.isian.jabatan,
  tempat: props.isian.tempat,
  tanggal: props.isian.tanggal,
  tembusan: [...props.isian.tembusan],
  // Penanda bahwa daftar tembusan ikut terkirim: daftar kosong berarti surat tanpa tembusan.
  tembusan_ada: true,
});

const url = `/smkp/${props.audit.id}/respon`;
const simpanOto = useAutosimpan({ form, url, versi: props.versiSimpan, aktif: () => props.bisaSunting });
watch(() => props.versiSimpan, (v) => simpanOto.sudahDisimpan(v));

function simpan() {
  form.post(url, { preserveScroll: true });
}

/* ---------- teks bawaan ---------- */
const rapat = (t: string) => t.replace(/\s+/g, ' ').trim();
type Bagian = 'pembuka' | 'pengantar' | 'penutup' | 'nama' | 'jabatan';
const samaTeks = (k: Bagian) => rapat(form[k]) === rapat(props.bawaan[k]);
const samaDaftar = (k: 'butir' | 'tembusan') => {
  const isi = form[k].filter((x) => x.trim() !== '');
  return isi.length === props.bawaan[k].length && isi.every((x, i) => rapat(x) === rapat(props.bawaan[k][i]));
};

async function pakaiBawaan(k: Bagian | 'butir' | 'tembusan') {
  const label = { pembuka: 'paragraf pembuka', pengantar: 'kalimat pengantar', penutup: 'paragraf penutup', nama: 'nama penanda tangan', jabatan: 'jabatan', butir: 'butir respon', tembusan: 'tembusan' }[k];
  if (!await tanya({
    judul: `Ganti ${label} dengan teks bawaan?`,
    pesan: 'Teks yang sekarang tertulis akan diganti teks bawaan yang disusun dari data audit.',
    labelAksi: 'Pakai teks bawaan',
  })) return;
  if (k === 'butir' || k === 'tembusan') form[k] = [...props.bawaan[k]];
  else form[k] = props.bawaan[k];
}

/* ---------- butir & tembusan ---------- */
function tambahSaran(teks: string) {
  if (form.butir.some((x) => rapat(x) === rapat(teks)) || form.butir.length >= props.batas.butir) return;
  const kosong = form.butir.findIndex((x) => x.trim() === '');
  if (kosong >= 0) form.butir[kosong] = teks;
  else form.butir.push(teks);
}
const saranAda = (teks: string) => form.butir.some((x) => rapat(x) === rapat(teks));

function geser(i: number, arah: -1 | 1) {
  const j = i + arah;
  if (j < 0 || j >= form.butir.length) return;
  const b = [...form.butir];
  [b[i], b[j]] = [b[j], b[i]];
  form.butir = b;
}

/* ---------- panel data ---------- */
const KINERJA = ['fr', 'sr', 'berbahaya', 'pak', 'kptk'] as const;
const persen = (v: number) => `${v.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
const angka = (v: unknown) => (v === null || v === undefined || v === '' ? '' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 }));
const kinerjaTerisi = computed(() => KINERJA.some((k) => (props.data.kinerja[k] ?? '') !== ''));

// Cetak & Word memakai isian tersimpan; perubahan yang belum disimpan tidak ikut.
async function bukaHasil(e: MouseEvent) {
  if (!form.isDirty) return;
  e.preventDefault();
  const tujuan = (e.currentTarget as HTMLAnchorElement).href;
  if (await tanya({
    judul: 'Lanjutkan tanpa menyimpan?',
    pesan: 'Ada perubahan Respon Manajemen yang belum disimpan dan tidak akan ikut ke surat. Tetap lanjutkan tanpa menyimpan?',
    labelAksi: 'Tetap lanjutkan',
  })) window.location.href = tujuan;
}

const bagian = 'kartu p-5 sm:p-6';
const hapus = 'p-1.5 rounded-md text-slate-300 hover:text-rose-600 hover:bg-rose-50 disabled:opacity-40';
const geserKelas = 'p-1.5 rounded-md text-slate-300 hover:text-navy-800 hover:bg-slate-100 disabled:opacity-30';
const lencanaBawaan = 'lencana bg-slate-100 text-slate-500';
const lencanaUbah = 'lencana bg-teal-50 text-teal-700';
</script>

<template>
  <div class="smkp-ui">
    <Head title="Respon Manajemen" />
    <KepalaAudit :audit="audit" aktif="formulir" :bisa-sunting="bisaSunting" />

    <form class="grid xl:grid-cols-[1fr_300px] gap-5 items-start" @submit.prevent="simpan">
      <fieldset :disabled="!bisaSunting" class="space-y-5 min-w-0">
        <section :class="bagian">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <h2 class="kartu-judul">Respon Manajemen</h2>
              <p class="kartu-sub">Tanggapan dan komitmen manajemen auditi atas hasil audit, dicetak sebagai surat berkop perusahaan.
                Teks bawaan disusun dari data audit; ubah seperlunya. Bagian yang tidak diubah tetap mengikuti data audit.</p>
            </div>
            <Link :href="`/smkp/${audit.id}/formulir`" class="btn-garis btn-kecil"><Ikon nama="panah-kiri" class="w-4 h-4" /> Berkas audit</Link>
          </div>
          <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50/70 px-4 py-3 text-center">
            <p v-for="(b, i) in judul" :key="i" class="text-[12.5px] font-bold uppercase leading-snug text-navy-900">{{ b }}</p>
          </div>
          <p class="bantu">Judul mengikuti nama perusahaan dan tahun audit.</p>
        </section>

        <section :class="bagian">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="kartu-judul">Paragraf pembuka</h2>
            <span :class="samaTeks('pembuka') ? lencanaBawaan : lencanaUbah">{{ samaTeks('pembuka') ? 'Teks bawaan' : 'Diubah' }}</span>
          </div>
          <textarea id="r-pembuka" v-model="form.pembuka" rows="7" class="input mt-3" :maxlength="batas.teks" aria-label="Paragraf pembuka" />
          <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2">
            <p class="bantu mt-0">Pisahkan paragraf dengan satu baris kosong.</p>
            <button v-if="!samaTeks('pembuka')" type="button" class="btn-hantu btn-kecil" @click="pakaiBawaan('pembuka')"><Ikon nama="putar" class="w-4 h-4" /> Pakai teks bawaan</button>
          </div>

          <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
            <label class="label mb-0" for="r-pengantar">Kalimat pengantar butir respon</label>
            <span :class="samaTeks('pengantar') ? lencanaBawaan : lencanaUbah">{{ samaTeks('pengantar') ? 'Teks bawaan' : 'Diubah' }}</span>
          </div>
          <textarea id="r-pengantar" v-model="form.pengantar" rows="3" class="input mt-1.5" :maxlength="batas.teks" />
          <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2">
            <p class="bantu mt-0">{{ data.skor !== null ? `Memuat nilai capaian ${persen(data.skor)} dari Penilaian.` : 'Belum ada butir yang dinilai, jadi nilai capaian belum disebut.' }}</p>
            <button v-if="!samaTeks('pengantar')" type="button" class="btn-hantu btn-kecil" @click="pakaiBawaan('pengantar')"><Ikon nama="putar" class="w-4 h-4" /> Pakai teks bawaan</button>
          </div>
        </section>

        <section :class="bagian">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="kartu-judul">Butir respon</h2>
              <p class="kartu-sub">Dicetak bernomor di bawah kalimat pengantar. Paling banyak {{ batas.butir }} butir.</p>
            </div>
            <span :class="samaDaftar('butir') ? lencanaBawaan : lencanaUbah">{{ samaDaftar('butir') ? 'Teks bawaan' : 'Diubah' }}</span>
          </div>
          <ol class="mt-4 space-y-3">
            <li v-for="(_, i) in form.butir" :key="i" class="grid grid-cols-[28px_1fr_auto] gap-2 items-start">
              <span class="block pt-2 text-[12.5px] font-semibold text-slate-500 tabular-nums">{{ i + 1 }}.</span>
              <textarea v-model="form.butir[i]" rows="3" class="input" maxlength="2000" :aria-label="`Butir respon ${i + 1}`" />
              <div class="flex flex-col">
                <button type="button" :class="geserKelas" :disabled="i === 0" :aria-label="`Naikkan butir ${i + 1}`" @click="geser(i, -1)"><Ikon nama="panah-atas" class="w-4 h-4" /></button>
                <button type="button" :class="geserKelas" :disabled="i === form.butir.length - 1" :aria-label="`Turunkan butir ${i + 1}`" @click="geser(i, 1)"><Ikon nama="panah-bawah" class="w-4 h-4" /></button>
                <button type="button" :class="hapus" :aria-label="`Hapus butir ${i + 1}`" @click="form.butir.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button>
              </div>
            </li>
          </ol>
          <p v-if="!form.butir.length" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[12.5px] text-amber-800">Belum ada butir respon. Surat memerlukan sedikitnya satu butir.</p>
          <div class="mt-3 flex flex-wrap items-center gap-2">
            <button v-if="form.butir.length < batas.butir" type="button" class="btn-garis btn-kecil" @click="form.butir.push('')"><Ikon nama="tambah" class="w-4 h-4" /> Butir</button>
            <button v-if="!samaDaftar('butir')" type="button" class="btn-hantu btn-kecil" @click="pakaiBawaan('butir')"><Ikon nama="putar" class="w-4 h-4" /> Pakai butir bawaan</button>
          </div>

          <div class="mt-5 rounded-lg border border-slate-200 p-4">
            <p class="text-[13px] font-semibold text-navy-900">Saran butir dari data audit</p>
            <ul class="mt-2 space-y-3">
              <li v-for="(s, k) in saran" :key="k">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <p class="text-[12.5px] font-semibold text-slate-700">{{ s.label }}</p>
                  <span v-if="saranAda(s.teks)" class="lencana bg-teal-50 text-teal-700"><Ikon nama="centang" class="w-3.5 h-3.5" /> Sudah dipakai</span>
                  <button v-else type="button" class="btn-garis btn-kecil" :disabled="form.butir.length >= batas.butir" @click="tambahSaran(s.teks)"><Ikon nama="tambah" class="w-4 h-4" /> Tambahkan</button>
                </div>
                <p class="mt-1 text-[12.5px] leading-relaxed text-slate-600">{{ s.teks }}</p>
              </li>
            </ul>
          </div>
        </section>

        <section :class="bagian">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="kartu-judul">Paragraf penutup</h2>
            <span :class="samaTeks('penutup') ? lencanaBawaan : lencanaUbah">{{ samaTeks('penutup') ? 'Teks bawaan' : 'Diubah' }}</span>
          </div>
          <textarea id="r-penutup" v-model="form.penutup" rows="3" class="input mt-3" :maxlength="batas.teks" aria-label="Paragraf penutup" />
          <div v-if="!samaTeks('penutup')" class="mt-1.5 flex justify-end">
            <button type="button" class="btn-hantu btn-kecil" @click="pakaiBawaan('penutup')"><Ikon nama="putar" class="w-4 h-4" /> Pakai teks bawaan</button>
          </div>
        </section>

        <section :class="bagian">
          <h2 class="kartu-judul">Tanda tangan</h2>
          <p class="kartu-sub">Surat ini hanya ditandatangani auditi, tanpa auditor:
            {{ penanda.kunci === 'pjo' ? 'Penanggung Jawab Operasional untuk perusahaan jasa pertambangan (IUJP).' : `${penanda.jabatan} pemegang IUP.` }}
            Gambar tanda tangan diunggah di halaman cetak.</p>
          <div class="mt-5 grid sm:grid-cols-2 gap-4">
            <div>
              <label class="label" for="r-nama">Nama penanda tangan</label>
              <input id="r-nama" v-model="form.nama" class="input" maxlength="150" :placeholder="bawaan.nama || 'Nama lengkap'">
              <p class="bantu">{{ bawaan.nama ? 'Bawaan dari pengesahan Rencana Audit atau profil perusahaan.' : 'Belum tercatat di pengesahan Rencana Audit maupun profil perusahaan.' }}</p>
            </div>
            <div>
              <label class="label" for="r-jabatan">Jabatan</label>
              <input id="r-jabatan" v-model="form.jabatan" class="input" maxlength="150">
              <button v-if="!samaTeks('jabatan')" type="button" class="btn-hantu btn-kecil mt-1" @click="pakaiBawaan('jabatan')"><Ikon nama="putar" class="w-4 h-4" /> {{ bawaan.jabatan }}</button>
            </div>
            <div><label class="label" for="r-tempat">Tempat</label><input id="r-tempat" v-model="form.tempat" class="input" maxlength="100" placeholder="mis. Ternate"></div>
            <div><label class="label" for="r-tanggal">Tanggal surat</label><input id="r-tanggal" v-model="form.tanggal" type="date" class="input"></div>
          </div>
          <p class="bantu">Tempat dan tanggal yang kosong dicetak bertitik untuk diisi tangan.</p>
        </section>

        <section :class="bagian">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="kartu-judul">Tembusan</h2>
              <p class="kartu-sub">Satu penerima per baris. Hapus semua baris untuk surat tanpa tembusan.</p>
            </div>
            <span :class="samaDaftar('tembusan') ? lencanaBawaan : lencanaUbah">{{ samaDaftar('tembusan') ? 'Teks bawaan' : form.tembusan.some((x) => x.trim()) ? 'Diubah' : 'Tanpa tembusan' }}</span>
          </div>
          <div class="mt-4 space-y-2">
            <div v-for="(_, i) in form.tembusan" :key="i" class="flex items-center gap-1.5">
              <span class="block w-7 shrink-0 text-[12px] text-slate-400 tabular-nums">{{ i + 1 }}.</span>
              <input v-model="form.tembusan[i]" class="input-kecil" maxlength="300" :aria-label="`Tembusan ${i + 1}`">
              <button type="button" :class="hapus" :aria-label="`Hapus tembusan ${i + 1}`" @click="form.tembusan.splice(i, 1)"><Ikon nama="tutup" class="w-4 h-4" /></button>
            </div>
          </div>
          <div class="mt-2 flex flex-wrap items-center gap-2">
            <button v-if="form.tembusan.length < batas.tembusan" type="button" class="btn-garis btn-kecil" @click="form.tembusan.push('')"><Ikon nama="tambah" class="w-4 h-4" /> Tembusan</button>
            <button v-if="!samaDaftar('tembusan')" type="button" class="btn-hantu btn-kecil" @click="pakaiBawaan('tembusan')"><Ikon nama="putar" class="w-4 h-4" /> Pakai tembusan bawaan</button>
          </div>
        </section>
      </fieldset>

      <aside class="xl:sticky xl:top-24 space-y-4">
        <div class="kartu p-5">
          <p class="text-[13px] font-bold text-navy-900">Data audit</p>
          <dl class="mt-3 space-y-2.5 text-[12.5px]">
            <div>
              <dt class="text-slate-500">Nilai capaian</dt>
              <dd class="font-semibold text-navy-900 tabular-nums">{{ data.skor !== null ? persen(data.skor) : 'Belum dinilai' }}<span v-if="data.tingkat" class="font-normal text-slate-500"> · {{ data.tingkat }}</span></dd>
            </div>
            <div>
              <dt class="text-slate-500">Temuan</dt>
              <dd class="text-slate-700">{{ data.kalimatTemuan }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Kinerja keselamatan periode audit</dt>
              <dd v-if="kinerjaTerisi">
                <ul class="mt-1 space-y-1">
                  <li v-for="k in KINERJA" :key="k" class="flex items-baseline justify-between gap-2">
                    <span class="text-slate-600">{{ k === 'kptk' ? 'KAPTK' : k === 'pak' ? 'PAK' : k === 'berbahaya' ? 'Kejadian berbahaya' : k.toUpperCase() }}</span>
                    <span class="font-semibold text-navy-900 tabular-nums">{{ data.kinerja[k] || '-' }}<span v-if="(k === 'fr' || k === 'sr') && data.nasional?.[k] != null" class="font-normal text-slate-500"> / nasional {{ angka(data.nasional[k]) }}</span></span>
                  </li>
                </ul>
              </dd>
              <dd v-else class="text-slate-500">Belum diisi di <Link :href="`/smkp/${audit.id}/tahap-1`" class="font-semibold text-navy-700 hover:underline">Tahap I</Link>.</dd>
            </div>
          </dl>
          <p class="mt-4 inline-flex items-start gap-1.5 text-[12.5px] font-medium" :class="status.siap ? 'text-hijau-700' : 'text-slate-500'">
            <Ikon :nama="status.siap ? 'centang-bulat' : 'jam'" class="mt-0.5 w-4 h-4 shrink-0" />{{ status.teks }}
          </p>
          <a :href="`/smkp/${audit.id}/respon/cetak`" class="mt-4 btn-garis btn-kecil w-full" @click="bukaHasil"><Ikon nama="cetak" class="w-4 h-4" /> Cetak surat</a>
          <a :href="`/smkp/${audit.id}/respon/cetak?unduh=word`" class="mt-2 btn-garis btn-kecil w-full" @click="bukaHasil"><Ikon nama="unduh" class="w-4 h-4" /> Unduh Word (.docx)</a>
        </div>
        <div v-if="bisaSunting" class="kartu p-5">
          <p class="text-[12.5px] text-slate-500" :class="form.isDirty ? 'text-amber-700 font-semibold' : ''">{{ form.isDirty ? 'Ada perubahan yang belum disimpan.' : 'Seluruh isian tersimpan.' }}</p>
          <StatusSimpan :keadaan="simpanOto.keadaan.value" :teks="simpanOto.teks.value" :pulihan="simpanOto.pulihan.value" @pulihkan="simpanOto.pulihkan" @buang="simpanOto.buangPulihan" />
          <p v-if="Object.keys(form.errors).length" class="galat mt-2">{{ Object.values(form.errors)[0] }}</p>
          <button class="mt-3 btn-utama w-full" :disabled="form.processing || !form.isDirty"><Ikon nama="simpan" class="w-4 h-4" /> {{ form.processing ? 'Menyimpan…' : 'Simpan Respon Manajemen' }}</button>
        </div>
      </aside>
    </form>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
