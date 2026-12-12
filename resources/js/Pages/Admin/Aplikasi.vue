<script setup lang="ts">
/**
 * Administrasi › Monetisasi › Unduh Aplikasi (PASANG Update 54).
 *
 * Berkas APK Android (unggah, atau tautan ke berkas di tempat lain),
 * keterangan rilis untuk halaman /aplikasi, dan gerbang iklan Monetag
 * sebelum unduhan. Gerbangnya MATI secara bawaan: nyalakan sesudah
 * peninjauan ulang AdSense selesai.
 */
import { computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
import { propHalaman } from '../../halaman';

const { dialog, tanya, batal, lanjut } = useDialog();

const props = propHalaman<{
  rilis: {
    sumber: 'berkas' | 'tautan' | null; nama: string; tautan: string; versi: string; ukuran: string | null;
    sha256: string | null; catatan: string; android: string; diperbarui: string | null; tampil: boolean;
  };
  gerbang: {
    aktif: boolean; detik: number; langkah: number;
    sponsorSiap: boolean; multitagSiap: boolean; hostCocok: boolean; host: string;
  };
  batas: { aplikasiMb: number; php: string; post: string };
  tautan: { halaman: string; pengaturan: string };
}>();

const form = useForm({
  apk: null as File | null,
  tautan: props.rilis.tautan,
  versi: props.rilis.versi,
  android: props.rilis.android,
  catatan: props.rilis.catatan,
  sha256: props.rilis.sumber === 'tautan' ? (props.rilis.sha256 ?? '') : '',
  tampil: props.rilis.tampil,
  gerbang: props.gerbang.aktif,
  detik: props.gerbang.detik,
  langkah: props.gerbang.langkah,
});

function pilihBerkas(e: Event) {
  form.apk = (e.target as HTMLInputElement).files?.[0] ?? null;
}

function simpan() {
  form.post('/admin/aplikasi', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => { form.apk = null; },
  });
}

async function hapus() {
  if (!(await tanya({
    judul: 'Hapus berkas APK?',
    pesan: 'Berkas unggahan dihapus dari server. Halaman unduhan memakai tautan bila diisi; tanpa tautan, tombol unduh hilang.',
    labelAksi: 'Hapus berkas',
    nada: 'bahaya',
  }))) return;
  router.delete('/admin/aplikasi/berkas', { preserveScroll: true });
}

const total = computed(() => Number(form.detik || 0) * Number(form.langkah || 0));
const peringatanGerbang = computed(() => {
  const g = props.gerbang;
  const out: string[] = [];
  if (!g.multitagSiap && !g.sponsorSiap) out.push('Belum ada tag Multitag atau Direct Link Monetag. Isi di Pembayaran & Iklan; tanpa keduanya layar sponsor tampil kosong.');
  else if (!g.sponsorSiap) out.push('Direct Link Monetag belum diisi: layar sponsor tampil tanpa tautan sponsor.');
  if (!g.hostCocok) out.push(`Domain ${g.host} tidak ada di daftar domain iklan, jadi gerbang tidak tampil di domain ini.`);
  return out;
});

const kelas = 'mt-1 w-full rounded-xl border-stone-200 text-[12.5px]';
</script>

<template>
  <Head title="Unduh Aplikasi" />

  <div class="space-y-5">
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <h3 class="text-[14px] font-bold text-cam-ink">Berkas APK</h3>
          <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl leading-relaxed">
            Unggah APK hasil build (disarankan <span class="font-mono">app-arm64-v8a-release.apk</span>, ±15 MB), atau isi
            tautan https ke berkas yang disimpan di tempat lain. Bila keduanya ada, berkas unggahan yang dipakai.
          </p>
        </div>
        <a :href="props.tautan.halaman" target="_blank" rel="noopener"
           class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline whitespace-nowrap">Lihat halaman unduhan ↗</a>
      </div>

      <div class="mt-4 rounded-xl border p-3.5 text-[12.5px]"
           :class="props.rilis.sumber ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/60'">
        <template v-if="props.rilis.sumber === 'berkas'">
          <b>Berkas terpasang:</b> {{ props.rilis.nama }}<template v-if="props.rilis.ukuran"> · {{ props.rilis.ukuran }}</template>
          <span v-if="props.rilis.sha256" class="block mt-1 font-mono text-[11px] text-stone-600 break-all">SHA-256 {{ props.rilis.sha256 }}</span>
          <button type="button" class="eq-btn-lain mt-2 text-[11.5px]" @click="hapus">Hapus berkas</button>
        </template>
        <template v-else-if="props.rilis.sumber === 'tautan'"><b>Memakai tautan:</b> <span class="break-all">{{ props.rilis.tautan }}</span></template>
        <template v-else><b>Belum ada berkas.</b> Halaman unduhan menampilkan "sedang disiapkan" sampai APK diunggah atau tautan diisi.</template>
      </div>

      <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="simpan">
        <label class="block sm:col-span-2">
          <span class="block text-[12px] font-semibold text-cam-ink">Unggah APK baru</span>
          <input type="file" accept=".apk,application/vnd.android.package-archive" :class="kelas + ' border p-2'" @change="pilihBerkas">
          <span class="block text-[11px] text-stone-500 mt-1">
            Batas aplikasi {{ props.batas.aplikasiMb }} MB; batas PHP server ini {{ props.batas.php }} (POST {{ props.batas.post }}).
            Bila berkas lebih besar dari batas PHP, pakai tautan.
          </span>
          <span v-if="form.progress" class="block text-[11px] text-stone-600 mt-1">Mengunggah… {{ form.progress.percentage }}%</span>
          <span v-if="form.errors.apk" class="block text-[11px] text-red-600 mt-1">{{ form.errors.apk }}</span>
        </label>

        <label class="block sm:col-span-2">
          <span class="block text-[12px] font-semibold text-cam-ink">Atau tautan berkas <span class="font-normal text-stone-400">(https)</span></span>
          <input v-model="form.tautan" type="url" maxlength="500" :class="kelas" placeholder="https://github.com/…/releases/download/v1.1.0/EQOHSEE.apk">
          <span v-if="form.errors.tautan" class="block text-[11px] text-red-600 mt-1">{{ form.errors.tautan }}</span>
        </label>

        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Versi</span>
          <input v-model="form.versi" type="text" maxlength="40" :class="kelas" placeholder="1.1.0">
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Perangkat yang didukung</span>
          <input v-model="form.android" type="text" maxlength="60" :class="kelas" placeholder="Android 7.0 ke atas">
        </label>

        <label v-if="props.rilis.sumber !== 'berkas'" class="block sm:col-span-2">
          <span class="block text-[12px] font-semibold text-cam-ink">SHA-256 berkas bertautan <span class="font-normal text-stone-400">(opsional; dihitung otomatis untuk unggahan)</span></span>
          <input v-model="form.sha256" type="text" maxlength="64" :class="kelas + ' font-mono'" placeholder="64 karakter heksadesimal">
          <span v-if="form.errors.sha256" class="block text-[11px] text-red-600 mt-1">{{ form.errors.sha256 }}</span>
        </label>

        <label class="block sm:col-span-2">
          <span class="block text-[12px] font-semibold text-cam-ink">Yang baru di versi ini</span>
          <textarea v-model="form.catatan" rows="4" maxlength="2000" :class="kelas" placeholder="Satu perubahan per baris"></textarea>
        </label>

        <label class="inline-flex items-center gap-2 text-[12.5px] text-cam-ink sm:col-span-2">
          <input v-model="form.tampil" type="checkbox" class="rounded border-stone-300 text-cam-lime-deep">
          Tampilkan halaman unduhan untuk umum
        </label>

        <fieldset class="sm:col-span-2 rounded-xl border border-stone-200 p-4">
          <legend class="px-1 text-[12.5px] font-bold text-cam-ink">Iklan Monetag sebelum unduhan</legend>

          <label class="inline-flex items-start gap-2 text-[12.5px] text-cam-ink">
            <input v-model="form.gerbang" type="checkbox" class="mt-0.5 rounded border-stone-300 text-cam-lime-deep">
            <span>
              <b>Nyalakan gerbang iklan</b> — pengunjung melihat layar sponsor penuh sebelum tombol unduh terbuka.
              <span class="block text-[11.5px] text-stone-500 mt-0.5">
                Saran: biarkan mati sampai Google menjawab peninjauan ulang AdSense. Halaman ini tidak pernah memuat AdSense,
                tetapi peninjau membaca seluruh situs.
              </span>
            </span>
          </label>

          <div class="mt-3 grid gap-4 sm:grid-cols-2">
            <label class="block">
              <span class="block text-[12px] font-semibold text-cam-ink">Detik per layar</span>
              <input v-model.number="form.detik" type="number" min="5" max="60" :class="kelas">
            </label>
            <label class="block">
              <span class="block text-[12px] font-semibold text-cam-ink">Jumlah layar sponsor</span>
              <select v-model.number="form.langkah" :class="kelas">
                <option :value="1">1 layar</option>
                <option :value="2">2 layar</option>
                <option :value="3">3 layar</option>
              </select>
            </label>
          </div>
          <p class="text-[11.5px] text-stone-500 mt-2">
            Pengunjung menunggu sekitar {{ total }} detik. Tautan sponsor (Direct Link) ditawarkan di tiap layar tetapi tidak
            diwajibkan: Monetag dan jaringan iklan lain membatalkan pendapatan dari klik yang dipaksa. Admin dan akun berbayar
            tidak pernah melihat gerbang ini.
          </p>
          <ul v-if="peringatanGerbang.length" class="mt-2 space-y-1">
            <li v-for="w in peringatanGerbang" :key="w" class="text-[11.5px] text-amber-700">⚠ {{ w }}
              <a :href="props.tautan.pengaturan" class="font-semibold underline">Buka pengaturan</a></li>
          </ul>
        </fieldset>

        <div class="sm:col-span-2">
          <button type="submit" :disabled="form.processing" class="eq-btn-utama">
            {{ form.apk ? 'Unggah & simpan' : 'Simpan' }}
          </button>
        </div>
      </form>
    </section>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
