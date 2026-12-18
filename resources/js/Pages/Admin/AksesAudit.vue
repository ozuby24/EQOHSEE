<script setup lang="ts">
/**
 * Pusat Kendali → Aturan Akses Audit (port DBEST #16).
 *
 * Per perusahaan: auditor (yang boleh mengaudit perusahaan itu di Audit
 * SMKP dan Audit Lingkungan) dan pengunggah data (yang mengunggah bukti dan
 * menjawab temuan/RTP). Perusahaan tanpa penugasan memakai aturan bawaan
 * (peran audit akun dan grup perusahaannya). Satu akun satu peran per
 * perusahaan — aturan independensi.
 */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import InputSandi from '../../Components/InputSandi.vue';
import { useDialog } from '../../dialog';

interface Orang { id: number; nama: string; email: string }
interface Baris { id: number; nama: string; kode: string; induk: boolean; auditor: Orang[]; pengunggah: Orang[] }
type StatusImpor = 'buat' | 'tetapkan' | 'sudah' | 'lewati' | 'selesai';
interface BarisImpor { email: string; peran: string | null; label: string; kl: string; kunci: number | null; pt: string; akun: string | null; status: StatusImpor; ket: string }
interface KelompokImpor { kunci: string; label: string; calon: number[]; pilih: number | null; jumlah: number }
interface Impor {
  tahap: 'pratinjau' | 'hasil';
  daftar: string;
  kelompok: KelompokImpor[];
  baris: BarisImpor[];
  perusahaan?: Array<{ id: number; nama: string }>;
  jumlah?: { dibuat: number; ditetapkan: number; sudah: number; dilewati: number };
}

const props = defineProps<{
  judul: string;
  baris: Baris[];
  peran: Record<string, string>;
  akun: Array<{ id: number; nama: string; email: string; auditor: boolean }>;
  impor: Impor | null;
  maksAuditi: number;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const halaman = usePage<any>();
const galat = computed<Record<string, string>>(() => halaman.props.errors ?? {});

const cari = ref('');
const tampil = computed(() => props.baris.filter((b) => !cari.value.trim() || b.nama.toLowerCase().includes(cari.value.trim().toLowerCase())));

const form = useForm({ company_id: '' as string | number, user_id: '' as string | number, peran: 'auditor' });
const pilihanAkun = computed(() => props.akun.filter((a) => form.peran !== 'auditor' || a.auditor));
function tetapkan(companyId?: number) {
  if (companyId) form.company_id = companyId;
  form.post('/admin/akses-audit', { preserveScroll: true, onSuccess: () => form.reset('user_id') });
}
/* Impor akun massal (port DBEST #24). Pratinjau tidak menulis apa pun. */
const contohImpor = 'PT Contoh Tambang\n- Auditor : auditor@contoh.co.id\n- Auditee : a@contoh.co.id, b@contoh.co.id';
const impor = useForm({
  daftar: props.impor?.tahap === 'pratinjau' ? props.impor.daftar : '',
  peta: Object.fromEntries((props.impor?.tahap === 'pratinjau' ? props.impor.kelompok : []).map((k) => [k.kunci, k.pilih])) as Record<string, number | null>,
  langkah: 'pratinjau' as 'pratinjau' | 'jalankan',
  sandi: '',
});
const pratinjau = computed(() => (props.impor?.tahap === 'pratinjau' ? props.impor : null));
const hitung = (st: StatusImpor) => (props.impor?.baris ?? []).filter((b) => b.status === st).length;
const akanDibuat = computed(() => (pratinjau.value ? hitung('buat') : 0));
const akanDiproses = computed(() => (pratinjau.value ? hitung('buat') + hitung('tetapkan') : 0));
const labelStatus: Record<StatusImpor, string> = { buat: 'Akun baru', tetapkan: 'Ditetapkan', sudah: 'Sudah ada', lewati: 'Dilewati', selesai: 'Selesai' };
const warnaStatus: Record<StatusImpor, string> = {
  buat: 'bg-teal-50 text-teal-800', tetapkan: 'bg-sky-50 text-sky-800', sudah: 'bg-stone-100 text-stone-600',
  lewati: 'bg-amber-50 text-amber-800', selesai: 'bg-emerald-50 text-emerald-800',
};
function kirimImpor(langkah: 'pratinjau' | 'jalankan') {
  impor.langkah = langkah;
  impor.post('/admin/akses-audit/impor', { preserveScroll: true, onSuccess: () => impor.reset('sandi') });
}
async function jalankanImpor() {
  const ok = await tanya({
    judul: 'Jalankan impor?',
    pesan: `${akanDiproses.value} penugasan akan ditetapkan${akanDibuat.value ? `, termasuk ${akanDibuat.value} akun baru dengan kata sandi awal yang Anda isi` : ''}. Akun yang sudah ada tidak diubah. Baris yang dilewati tidak diproses.`,
    labelAksi: 'Jalankan',
  });
  if (ok) kirimImpor('jalankan');
}

async function cabut(o: Orang, b: Baris, peran: string) {
  const ok = await tanya({
    judul: 'Cabut penugasan?',
    pesan: `${o.nama} tidak lagi menjadi ${props.peran[peran].toLowerCase()} ${b.nama}. Bila tidak ada penugasan tersisa, perusahaan ini kembali memakai aturan bawaan.`,
    labelAksi: 'Cabut', nada: 'bahaya',
  });
  if (ok) router.delete(`/admin/akses-audit/${o.id}`, { preserveScroll: true });
}
</script>

<template>
  <Head :title="judul" />
  <div class="space-y-5">
    <section class="rounded-2xl bg-white border border-stone-200 p-5 sm:p-6 shadow-card">
      <!-- Judul halaman sudah dicetak kop kerangka (prop `judul`); di sini cukup penjelasan perannya. -->
      <div class="grid gap-3 sm:grid-cols-3 text-[12.5px] leading-relaxed">
        <div class="rounded-xl bg-sky-50 border border-sky-200 p-3"><b class="block text-stone-900">Administrator</b>Melihat dan mengaudit seluruh perusahaan.</div>
        <div class="rounded-xl bg-teal-50 border border-teal-200 p-3"><b class="block text-stone-900">Auditor</b>Menilai, memverifikasi bukti & RTP, mengisi Tahap I, Rencana, dan Laporan perusahaan yang ditugaskan — juga perusahaan di luar grupnya.</div>
        <div class="rounded-xl bg-amber-50 border border-amber-200 p-3"><b class="block text-stone-900">Pengunggah data</b>Mengunggah bukti dan menjawab temuan/RTP — hanya untuk perusahaannya.</div>
      </div>
      <p class="mt-3 text-[12px] text-amber-800 bg-amber-50 rounded-lg px-3 py-2">
        Perusahaan tanpa penugasan memakai aturan bawaan: peran audit akun dan grup perusahaannya. Satu akun tidak boleh menjadi auditor sekaligus pengunggah perusahaan yang sama.
      </p>
    </section>

    <section class="rounded-2xl bg-white border border-stone-200 p-5 sm:p-6 shadow-card">
      <h2 class="text-[15px] font-bold text-stone-900">Tetapkan akses</h2>
      <form class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_180px_auto] items-end" @submit.prevent="tetapkan()">
        <label class="block"><span class="block text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-1">Perusahaan</span>
          <select v-model="form.company_id" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-[13px]" required>
            <option value="">— pilih —</option>
            <option v-for="b in baris" :key="b.id" :value="b.id">{{ b.nama }}</option>
          </select></label>
        <label class="block"><span class="block text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-1">Akun</span>
          <select v-model="form.user_id" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-[13px]" required>
            <option value="">— pilih —</option>
            <option v-for="a in pilihanAkun" :key="a.id" :value="a.id">{{ a.nama }} · {{ a.email }}</option>
          </select></label>
        <label class="block"><span class="block text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-1">Peran</span>
          <select v-model="form.peran" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-[13px]">
            <option v-for="(l, k) in peran" :key="k" :value="k">{{ l }}</option>
          </select></label>
        <button class="eq-btn-utama" style="flex:none" :disabled="form.processing">Tetapkan</button>
      </form>
      <p v-if="galat.user_id" class="mt-2 text-[12.5px] text-red-700">{{ galat.user_id }}</p>
      <p v-if="form.peran === 'auditor'" class="mt-1 text-[11.5px] text-stone-500">Hanya akun berperan auditor yang dapat ditugaskan sebagai auditor.</p>
    </section>

    <section id="impor" class="rounded-2xl bg-white border border-stone-200 p-5 sm:p-6 shadow-card">
      <h2 class="text-[15px] font-bold text-stone-900">Impor akun massal</h2>
      <p class="mt-1 text-[12.5px] text-stone-600 leading-relaxed">
        Tempelkan daftar per perusahaan: nama perusahaan di satu baris, lalu baris Auditor dan Auditee berisi e-mail. Hanya alamat e-mail yang diambil; teks lain seperti kata sandi diabaikan.
        Akun yang belum ada dibuat sebagai pengguna biasa: auditor tanpa perusahaan, auditee sebagai auditi perusahaannya (paling banyak {{ maksAuditi }} auditi aktif per perusahaan).
      </p>
      <form class="mt-3 space-y-3" @submit.prevent="kirimImpor('pratinjau')">
        <textarea v-model="impor.daftar" rows="6" class="w-full rounded-xl border border-stone-200 px-3 py-2 font-mono text-[12.5px]" :placeholder="contohImpor" aria-label="Daftar akun"></textarea>
        <p v-if="impor.errors.daftar" class="text-[12.5px] text-red-700">{{ impor.errors.daftar }}</p>

        <div v-if="pratinjau && pratinjau.kelompok.length" class="rounded-xl border border-stone-200 p-3 space-y-2">
          <p class="text-[11px] font-bold uppercase tracking-wide text-stone-500">Perusahaan pada daftar</p>
          <label v-for="k in pratinjau.kelompok" :key="k.kunci" class="grid gap-2 sm:grid-cols-[1fr_1.4fr] items-center text-[13px]">
            <span><b class="text-stone-900">{{ k.label || 'Tanpa nama perusahaan' }}</b> <span class="text-stone-500">· {{ k.jumlah }} e-mail</span>
              <span v-if="k.calon.length > 1" class="block text-[11.5px] text-amber-700">{{ k.calon.length }} perusahaan cocok, pilih salah satu.</span>
              <span v-else-if="!k.calon.length && k.label" class="block text-[11.5px] text-amber-700">Tidak dikenali, pilih perusahaannya.</span></span>
            <select v-model="impor.peta[k.kunci]" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-[13px]">
              <option :value="null">Belum dipilih</option>
              <option v-for="p in pratinjau.perusahaan ?? []" :key="p.id" :value="p.id">{{ k.calon.includes(p.id) ? '★ ' : '' }}{{ p.nama }}</option>
            </select>
          </label>
          <p class="text-[11.5px] text-stone-500">Setelah mengganti pilihan, tekan Pratinjau lagi.</p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
          <button type="submit" class="eq-btn-lain" style="flex:none" :disabled="impor.processing">Pratinjau</button>
          <template v-if="pratinjau && akanDiproses">
            <label v-if="akanDibuat" class="block"><span class="block text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-1">Kata sandi awal akun baru</span>
              <InputSandi v-model="impor.sandi" autocomplete="new-password" sebutan="kata sandi awal" kelas="w-60 rounded-xl border border-stone-200 px-3 py-2 text-[13px]" /></label>
            <button type="button" class="eq-btn-utama" style="flex:none" :disabled="impor.processing" @click="jalankanImpor">Jalankan impor</button>
          </template>
        </div>
        <p v-if="impor.errors.sandi" class="text-[12.5px] text-red-700">{{ impor.errors.sandi }}</p>
        <p v-if="akanDibuat" class="text-[11.5px] text-stone-500">Sampaikan kata sandi awal kepada pemilik akun lewat jalur terpisah, dan minta mereka menggantinya setelah masuk.</p>
      </form>

      <div v-if="props.impor?.baris.length" class="mt-4">
        <p class="text-[12.5px] text-stone-700">
          <template v-if="props.impor.tahap === 'hasil' && props.impor.jumlah">Hasil impor: {{ props.impor.jumlah.dibuat }} akun dibuat, {{ props.impor.jumlah.ditetapkan }} penugasan, {{ props.impor.jumlah.sudah }} sudah ada, {{ props.impor.jumlah.dilewati }} dilewati.</template>
          <template v-else>Pratinjau: {{ hitung('buat') }} akun baru, {{ hitung('tetapkan') }} ditetapkan ke akun yang ada, {{ hitung('sudah') }} sudah ada, {{ hitung('lewati') }} dilewati.</template>
        </p>
        <div class="gulir-x mt-2">
          <table class="w-full min-w-[720px] text-[12.5px]">
            <thead class="bg-stone-50 text-left text-[10.5px] uppercase tracking-wide text-stone-500">
              <tr><th class="px-3 py-2">E-mail</th><th class="px-3 py-2">Peran</th><th class="px-3 py-2">Perusahaan</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Keterangan</th></tr>
            </thead>
            <tbody>
              <tr v-for="(b, i) in props.impor.baris" :key="i" class="border-t border-stone-100 align-top">
                <td class="px-3 py-2 break-all">{{ b.email }}<span v-if="b.akun" class="block text-[11.5px] text-stone-500">{{ b.akun }}</span></td>
                <td class="px-3 py-2">{{ b.peran ? peran[b.peran] : '—' }}</td>
                <td class="px-3 py-2">{{ b.pt || b.label || '—' }}</td>
                <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-[11.5px] font-semibold" :class="warnaStatus[b.status]">{{ labelStatus[b.status] }}</span></td>
                <td class="px-3 py-2 text-stone-600">{{ b.ket }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section class="rounded-2xl bg-white border border-stone-200 shadow-card overflow-hidden">
      <div class="p-4 border-b border-stone-100">
        <input v-model="cari" type="search" class="w-full sm:w-80 rounded-xl border border-stone-200 px-3 py-2 text-[13px]" placeholder="Cari perusahaan" aria-label="Cari perusahaan">
      </div>
      <div class="gulir-x">
        <table class="w-full min-w-[760px] text-[13px]">
          <thead class="bg-stone-50 text-left text-[10.5px] uppercase tracking-wide text-stone-500">
            <tr><th class="px-4 py-2">Perusahaan</th><th class="px-4 py-2">Auditor</th><th class="px-4 py-2">Pengunggah data</th></tr>
          </thead>
          <tbody>
            <tr v-for="b in tampil" :key="b.id" class="border-t border-stone-100 align-top">
              <td class="px-4 py-3"><b class="text-stone-900">{{ b.nama }}</b><span v-if="b.kode" class="text-stone-400"> · {{ b.kode }}</span>
                <span class="block text-[11.5px] text-stone-500">{{ b.auditor.length || b.pengunggah.length ? 'Aturan khusus' : 'Aturan bawaan' }}</span></td>
              <td v-for="peranKunci in ['auditor', 'pengunggah']" :key="peranKunci" class="px-4 py-3">
                <span v-for="o in (b as any)[peranKunci] as Orang[]" :key="o.id" class="inline-flex items-center gap-1 mr-1 mb-1 rounded-full bg-stone-100 px-2.5 py-1 text-[12px]">
                  {{ o.nama }}
                  <button type="button" class="text-stone-400 hover:text-red-600" :aria-label="`Cabut ${o.nama}`" @click="cabut(o, b, peranKunci)">×</button>
                </span>
                <span v-if="!(b as any)[peranKunci].length" class="text-[12px] text-stone-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
