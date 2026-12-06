<script setup lang="ts">
/**
 * Hazard Report — detail laporan dan tindak lanjut.
 *
 * Dua kiriman yang berbeda berdiri terpisah: tindak lanjut dan
 * penghapusan. Di Blade keduanya harus benar-benar dipisah karena form
 * bersarang tidak sah di HTML — di sini keduanya sekadar dua pemanggilan,
 * dan pemisahannya tetap dipertahankan supaya perilakunya sama.
 *
 * Tombol bagikan mengikuti kartu Hazard Report v3.0: salin teks WA,
 * kirim ke WA, dan cetak/simpan PDF. Teksnya disusun server
 * (Hazard::teksWa) — tombol salin dan kirim memakai SATU teks yang sama.
 */
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import type { HalamanDetailBahaya } from '../../types';
import Dialog from '../../Components/Dialog.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import { useDialog } from '../../dialog';
import { salinTeks } from '../../salin';
const { dialog, tanya, batal, lanjut } = useDialog();

const props = defineProps<HalamanDetailBahaya>();

const form = useForm({
  status: props.r.status,
  catatan_penutupan: props.r.catatanPenutupan ?? '',
  batas_akhir: props.r.batasAkhirIso ?? '',
  foto_tindaklanjut: [] as File[],
});

const inputFoto = ref<HTMLInputElement | null>(null);

/* Menutup tanpa foto tindak lanjut ditolak server. Dikatakan di sini
   SEBELUM tombol ditekan, bukan sesudah formulirnya kembali bergalat. */
const fotoKurang = computed(() =>
  form.status === 'Closed' && props.r.perluFotoTutup && form.foto_tindaklanjut.length === 0);

function simpan() {
  form.post(props.tautan.tindak, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      form.reset('foto_tindaklanjut');
      if (inputFoto.value) inputFoto.value.value = '';
    },
  });
}

function pilihFoto(e: Event) {
  form.foto_tindaklanjut = Array.from((e.target as HTMLInputElement).files ?? []);
}

const galatFoto = computed(() =>
  form.errors.foto_tindaklanjut
  ?? Object.entries(form.errors).find(([k]) => k.startsWith('foto_tindaklanjut.'))?.[1]);

const menghapus = ref(false);

async function hapus() {
  if (!await tanya(`Hapus laporan ${props.r.kode}? Tindakan ini tidak dapat dibatalkan.`)) return;

  menghapus.value = true;
  router.delete(props.tautan.hapus, { onFinish: () => { menghapus.value = false; } });
}

/* ── bagikan ── */
const tersalin = ref<'ya' | 'gagal' | null>(null);
const tekswaTerbuka = ref(false);

async function salinWa() {
  tersalin.value = (await salinTeks(props.wa.teks)) ? 'ya' : 'gagal';
  window.setTimeout(() => { tersalin.value = null; }, 2500);
}

const rinci: Array<[string, string | null]> = [
  ['Lokasi',      props.r.lokasi],
  ['Tanggal',     props.r.tanggal],
  ['Waktu',       props.r.waktu],
  ['Kategori',    props.r.kategori],
  ['Pelapor',     props.r.pelapor.nama],
  ['NRP',         props.r.pelapor.nrp],
  ['Jabatan',     props.r.pelapor.jabatan],
  ['Departemen',  props.r.pelapor.departemen],
  ['Perusahaan pelapor', props.r.pelapor.perusahaan],
  ['Ditujukan kepada',   props.r.tujuan],
];

const label = 'block text-[11.5px] font-bold uppercase tracking-wide text-stone-500 mb-1.5';
</script>

<template>
  <Head :title="`Laporan ${r.kode}`" />

  <div class="space-y-5">

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="text-[10px] font-bold bg-cam-ink text-white px-2 py-0.5 rounded num">{{ r.kode }}</span>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full text-white"
                  :style="{ background: r.warnaRisiko }">{{ r.risiko }}<template v-if="r.level"> · {{ r.level }}</template></span>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full text-white"
                  :style="{ background: r.warnaStatus }">{{ r.status }}</span>
            <span v-if="r.lewatTenggat"
                  class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-700">Lewat tenggat</span>
          </div>
          <p class="text-[15px] font-bold text-cam-ink mt-2.5 leading-snug">{{ r.deskripsi }}</p>
          <p v-if="r.sla || r.batasAkhir" class="text-[12px] text-stone-500 mt-1.5">
            <template v-if="r.sla">{{ r.sla }}</template>
            <template v-if="r.sla && r.batasAkhir"> · </template>
            <template v-if="r.batasAkhir">batas akhir <b :class="r.lewatTenggat ? 'text-red-600' : 'text-cam-ink'">{{ r.batasAkhir }}</b></template>
          </p>
        </div>

        <!-- -mr-3 / -ml-3: tombol hantu tidak berbidang, jadi bantalan
             12 px-nya terbaca sebagai jarak salah; ikonnya disejajarkan
             dengan tepi isi kartu. -->
        <a :href="tautan.kembali" class="eq-tombol eq-tombol-kecil eq-tombol-hantu shrink-0 -mr-3">
          <Ikon nama="arrow-left" />Kembali
        </a>
      </div>

      <!-- Bagikan: tiga jalan keluar laporan, seperti kartu v3.0 — tiga
           tombol 34 px berikon, bukan emoji yang tingginya berbeda tiap
           perangkat. -->
      <div class="eq-tombol-deret mt-4 pt-4 border-t border-stone-100">
        <button type="button" class="eq-tombol eq-tombol-kecil eq-tombol-garis" @click="salinWa">
          <Ikon :nama="tersalin === 'ya' ? 'check' : 'copy'" />
          {{ tersalin === 'ya' ? 'Tersalin' : tersalin === 'gagal' ? 'Gagal menyalin' : 'Salin teks WA' }}
        </button>
        <a :href="wa.tautan" target="_blank" rel="noopener" class="eq-tombol eq-tombol-kecil eq-tombol-wa">
          <Ikon nama="message-circle" />Kirim ke WhatsApp
        </a>
        <a :href="tautan.cetak" target="_blank" rel="noopener" class="eq-tombol eq-tombol-kecil eq-tombol-garis">
          <Ikon nama="printer" />Cetak / PDF
        </a>

        <details class="w-full mt-1" @toggle="tekswaTerbuka = ($event.target as HTMLDetailsElement).open">
          <summary class="eq-tombol eq-tombol-kecil eq-tombol-hantu w-fit -ml-3">
            <Ikon :nama="tekswaTerbuka ? 'eye-off' : 'eye'" />{{ tekswaTerbuka ? 'Sembunyikan teks WhatsApp' : 'Lihat teks WhatsApp' }}
          </summary>
          <pre class="mt-2 max-h-72 overflow-auto whitespace-pre-wrap rounded-xl bg-stone-50 border border-stone-100
                      p-3 text-[11.5px] leading-relaxed text-stone-700 font-sans">{{ wa.teks }}</pre>
        </details>
      </div>
    </div>

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3">Rincian</h3>
      <dl class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
        <div v-for="([label, nilai], i) in rinci" :key="i" class="flex gap-2 text-[12.5px]">
          <dt class="text-stone-400 w-[140px] shrink-0">{{ label }}</dt>
          <dd class="text-cam-ink font-semibold min-w-0 break-words">{{ nilai ?? '—' }}</dd>
        </div>
      </dl>

      <template v-if="r.unsafeAction.length || r.unsafeCondition.length">
        <div class="grid gap-4 sm:grid-cols-2 mt-4 pt-4 border-t border-stone-100">
          <div v-if="r.unsafeAction.length">
            <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400 mb-1.5">Tindakan tidak aman</p>
            <ul class="space-y-1">
              <li v-for="(x, i) in r.unsafeAction" :key="i" class="text-[12.5px] text-cam-ink">• {{ x }}</li>
            </ul>
          </div>
          <div v-if="r.unsafeCondition.length">
            <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400 mb-1.5">Kondisi tidak aman</p>
            <ul class="space-y-1">
              <li v-for="(x, i) in r.unsafeCondition" :key="i" class="text-[12.5px] text-cam-ink">• {{ x }}</li>
            </ul>
          </div>
        </div>
      </template>

      <div v-if="r.rekomendasi || r.hirarki" class="mt-4 pt-4 border-t border-stone-100">
        <p v-if="r.hirarki" class="text-[12.5px]">
          <span class="text-stone-400">Hirarki pengendalian: </span>
          <span class="font-semibold text-cam-ink">{{ r.hirarki }}</span>
        </p>
        <p v-if="r.rekomendasi" class="text-[12.5px] text-cam-ink mt-1.5 leading-relaxed whitespace-pre-line">
          <span class="text-stone-400">Rekomendasi:</span> {{ r.rekomendasi }}
        </p>
      </div>
    </div>

    <div v-if="r.foto.length" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3">Foto temuan</h3>
      <div class="grid gap-3 grid-cols-2 sm:grid-cols-3">
        <a v-for="(f, i) in r.foto" :key="i" :href="f" target="_blank" rel="noopener">
          <img :src="f" :alt="`Foto temuan ${i + 1}`" class="w-full h-36 object-cover rounded-xl border border-stone-200">
        </a>
      </div>
    </div>

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[13px] font-bold text-cam-ink mb-3.5">Tindak Lanjut</h3>

      <div v-if="r.ditutup" class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 mb-4">
        <p class="text-[12px] text-emerald-800">
          Ditutup oleh <b>{{ r.penutup ?? '—' }}</b> pada {{ r.ditutup }}.
        </p>
      </div>

      <div v-if="r.fotoTindakLanjut.length" class="grid gap-3 grid-cols-2 sm:grid-cols-3 mb-4">
        <a v-for="(f, i) in r.fotoTindakLanjut" :key="i" :href="f" target="_blank" rel="noopener">
          <img :src="f" :alt="`Foto tindak lanjut ${i + 1}`" class="w-full h-32 object-cover rounded-xl border border-stone-200">
        </a>
      </div>

      <div class="grid gap-3 sm:grid-cols-[200px_200px_1fr]">
        <div>
          <label :class="label" for="t-status">Status</label>
          <select id="t-status" v-model="form.status"
                  class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px]" aria-label="Status">
            <option v-for="s in opsi.status" :key="s" :value="s">{{ s }}</option>
          </select>
        </div>

        <div>
          <label :class="label" for="t-batas">Batas akhir</label>
          <input id="t-batas" v-model="form.batas_akhir" type="date" aria-label="Batas akhir perbaikan"
                 class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px]">
          <p v-if="r.lewatTenggat" class="text-[11px] font-bold text-red-600 mt-1.5">
            Lewat tenggat sejak {{ r.batasAkhir }}.
          </p>
        </div>

        <div>
          <label :class="label" for="t-catatan">Tindakan yang dilakukan / catatan penutupan</label>
          <textarea id="t-catatan" v-model="form.catatan_penutupan" rows="3"
                    class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] resize-none"></textarea>
        </div>
      </div>

      <div class="mt-3" :class="fotoKurang ? 'rounded-xl border border-amber-200 bg-amber-50/60 p-3' : ''">
        <label :class="label" for="t-foto">
          Foto tindak lanjut<span v-if="form.status === 'Closed' && r.perluFotoTutup" class="text-red-500"> *</span>
        </label>
        <p v-if="fotoKurang" class="text-[11.5px] font-semibold text-amber-700 mb-1.5">
          ⚠ Foto tindak lanjut wajib dilampirkan untuk menutup laporan.
        </p>
        <input id="t-foto" ref="inputFoto" type="file" multiple accept="image/*" capture="environment"
               class="text-[12px] text-stone-500" @change="pilihFoto">
        <p v-if="galatFoto" class="text-[11.5px] text-red-600 mt-1">{{ galatFoto }}</p>
      </div>

      <p v-if="form.errors.status" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.status }}</p>
      <p v-if="form.errors.batas_akhir" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.batas_akhir }}</p>

      <div class="eq-tombol-deret mt-4">
        <button type="button" :disabled="form.processing || fotoKurang" @click="simpan"
                class="eq-tombol eq-tombol-utama">
          <Ikon :nama="form.status === 'Closed' ? 'circle-check' : 'save'" />
          {{ form.processing ? 'Menyimpan…' : 'Simpan Tindak Lanjut' }}
        </button>

        <!-- Hapus tetap jauh di kanan dan berbentuk garis merah, bukan
             bidang merah: tindakan yang jarang dan tidak dapat dibatalkan
             tidak boleh lebih menonjol daripada Simpan di sebelahnya. -->
        <button v-if="admin" type="button" :disabled="menghapus" @click="hapus"
                class="eq-tombol eq-tombol-kecil eq-tombol-hapus ml-auto">
          <Ikon nama="x" />Hapus laporan
        </button>
      </div>
    </div>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
