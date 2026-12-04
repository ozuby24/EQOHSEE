<script setup lang="ts">
/**
 * Tutup laporan bahaya langsung dari monitor — padanan tombol ✓ pada
 * monitor Hazard Report v3.0.
 *
 * Menutup menuntut bukti: "⚠ Foto tindak lanjut wajib dilampirkan".
 * Laporan yang sudah punya foto tindak lanjut (dari pembaruan
 * sebelumnya) boleh ditutup tanpa foto baru. Aturannya dijaga server
 * (HazardController::follow); dialog ini hanya membuatnya terlihat
 * sebelum tombolnya ditekan.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import type { LaporanBahaya } from '../types';

const props = defineProps<{
  laporan: LaporanBahaya | null;
  /** Medan yang dimuat ulang sesudah tersimpan — sama dengan saringan monitor. */
  hanya: string[];
}>();

const emit = defineEmits<{ tutup: [] }>();

const form = useForm({
  status: 'Closed',
  catatan_penutupan: '',
  foto_tindaklanjut: [] as File[],
});

const pratinjau = ref<string[]>([]);
const inputFoto = ref<HTMLInputElement | null>(null);

function bersihkan() {
  pratinjau.value.forEach((u) => URL.revokeObjectURL(u));
  pratinjau.value = [];
  form.reset();
  form.clearErrors();
  if (inputFoto.value) inputFoto.value.value = '';
}

function pilihFoto(e: Event) {
  const berkas = Array.from((e.target as HTMLInputElement).files ?? []);
  pratinjau.value.forEach((u) => URL.revokeObjectURL(u));
  pratinjau.value = berkas.map((b) => URL.createObjectURL(b));
  form.foto_tindaklanjut = berkas;
}

const perluFoto = computed(() => !!props.laporan && !props.laporan.adaFotoTindak);
const fotoKurang = computed(() => perluFoto.value && form.foto_tindaklanjut.length === 0);

const galatFoto = computed(() =>
  form.errors.foto_tindaklanjut
  ?? Object.entries(form.errors).find(([k]) => k.startsWith('foto_tindaklanjut.'))?.[1]);

function simpan() {
  if (!props.laporan || fotoKurang.value) return;

  form.post(props.laporan.tindak, {
    forceFormData: true,
    preserveScroll: true,
    preserveState: true,
    only: props.hanya,
    onSuccess: () => { bersihkan(); emit('tutup'); },
  });
}

function batal() {
  bersihkan();
  emit('tutup');
}

function tekan(e: KeyboardEvent) {
  if (e.key === 'Escape') { e.preventDefault(); batal(); }
}

watch(() => props.laporan, (r) => {
  if (r) {
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', tekan);
  } else {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', tekan);
  }
});

onBeforeUnmount(() => {
  pratinjau.value.forEach((u) => URL.revokeObjectURL(u));
  document.body.style.overflow = '';
  window.removeEventListener('keydown', tekan);
});

const label = 'block text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-1.5';
</script>

<template>
  <Transition name="eq-pop">
    <div v-if="laporan" class="eq-pop-latar" role="dialog" aria-modal="true"
         :aria-label="`Tutup laporan ${laporan.kode}`" @click.self="batal">

      <div class="eq-tutup">
        <button type="button" class="eq-pop-silang" aria-label="Batal menutup" @click="batal">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>

        <span class="eq-pop-pil">Tindak lanjut</span>
        <h2 class="mt-2 text-[16px] font-extrabold text-cam-ink">Tutup laporan {{ laporan.kode }}</h2>
        <p class="mt-1 text-[12px] text-stone-500 line-clamp-2">{{ laporan.deskripsi }}</p>

        <div class="mt-4" :class="fotoKurang ? 'rounded-xl border border-amber-200 bg-amber-50/60 p-3' : ''">
          <label :class="label" for="tutup-foto">
            Foto tindak lanjut<span v-if="perluFoto" class="text-red-500"> *</span>
          </label>
          <p v-if="perluFoto" class="text-[11.5px] font-semibold text-amber-700 mb-1.5">
            ⚠ Foto tindak lanjut wajib dilampirkan.
          </p>
          <p v-else class="text-[11.5px] text-stone-400 mb-1.5">
            Laporan ini sudah punya foto tindak lanjut — foto baru boleh ditambahkan.
          </p>
          <input id="tutup-foto" ref="inputFoto" type="file" multiple accept="image/*" capture="environment"
                 class="text-[12px] text-stone-500" @change="pilihFoto">
          <div v-if="pratinjau.length" class="mt-2 flex flex-wrap gap-2">
            <img v-for="(u, i) in pratinjau" :key="u" :src="u" :alt="`Foto tindak lanjut ${i + 1}`"
                 class="w-16 h-16 object-cover rounded-lg border border-stone-200">
          </div>
          <p v-if="galatFoto" class="text-[11.5px] text-red-600 mt-1">{{ galatFoto }}</p>
        </div>

        <div class="mt-3">
          <label :class="label" for="tutup-catatan">Catatan penutupan</label>
          <textarea id="tutup-catatan" v-model="form.catatan_penutupan" rows="3"
                    class="ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] resize-none"
                    placeholder="Apa yang sudah dikerjakan sehingga bahaya ini selesai."></textarea>
        </div>

        <p v-if="form.errors.status" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.status }}</p>

        <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
          <button type="button" class="px-4 py-2.5 text-[12.5px] font-semibold text-stone-400 hover:text-cam-ink"
                  @click="batal">Batal</button>
          <button type="button" :disabled="form.processing || fotoKurang"
                  class="rounded-xl bg-emerald-600 px-4 py-2.5 text-[12.5px] font-bold text-white
                         hover:bg-emerald-700 transition disabled:opacity-40"
                  @click="simpan">
            {{ form.processing ? 'Menyimpan…' : '✓ Tutup laporan' }}
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.eq-tutup {
  position: relative;
  width: min(30rem, 100%);
  max-height: calc(100vh - 2rem);
  overflow-y: auto;
  border-radius: 1.1rem;
  background: #fff;
  padding: 1.25rem 1.25rem 1.1rem;
  box-shadow: 0 24px 60px -20px rgb(12 17 23 / .45);
}

/* Tombol silang memakai kelas silang pop-out global apa adanya: kotak
   ini position:relative, jadi silangnya menempel di pojok kanan
   atasnya. Kelas global itu sengaja tidak ditulis ulang di sini —
   lihat LapanganTest::test_kelas_scoped_tidak_senama_dengan_kelas_global. */

@media (max-width: 520px) {
  .eq-tutup { width: 100%; border-radius: 1.1rem 1.1rem 0 0; }
}
</style>
