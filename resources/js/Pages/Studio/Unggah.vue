<script setup lang="ts">
/**
 * Studio Dokumen — unggah dokumen lama untuk dianalisa.
 *
 * Berkasnya disimpan apa adanya sebagai arsip asal, lalu AI memetakan
 * isinya ke bagian baku dan mencatat temuan (bagian kosong, PIC tak
 * jelas, referensi usang). Hasilnya berupa usulan per bagian di editor,
 * bukan dokumen yang langsung ditimpa.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Kredit { kuota: number; terpakai: number; sisa: number; takTerbatas: boolean }
interface Jenis { nilai: string; label: string; singkat: string; level: string; ket: string; pengesah: string }

const props = defineProps<{
  opsi: { jenis: Jenis[] };
  kredit: Kredit;
  biaya: number;
  tautan: { simpan: string; daftar: string };
}>();

const form = useForm<{ jenis: string; judul: string; departemen: string; berkas: File | null }>({
  jenis: 'sop',
  judul: '',
  departemen: '',
  berkas: null,
});

const cukupKredit = computed(() => props.kredit.takTerbatas || props.kredit.sisa >= props.biaya);

function pilihBerkas(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0] ?? null;
  form.berkas = f;
}

function kirim() {
  form.post(props.tautan.simpan, { forceFormData: true });
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] transition';
</script>

<template>
  <Head title="Unggah dan Perbaiki" />

  <form class="space-y-5" @submit.prevent="kirim">
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 space-y-4">
      <div class="grid gap-4 md:grid-cols-3">
        <label>
          <span :class="label">Jenis dokumen</span>
          <select v-model="form.jenis" :class="isian">
            <option v-for="j in opsi.jenis" :key="j.nilai" :value="j.nilai">{{ j.label }}</option>
          </select>
        </label>
        <label>
          <span :class="label">Judul (opsional)</span>
          <input v-model="form.judul" maxlength="200" :class="isian" placeholder="Kosongkan untuk memakai nama berkas">
        </label>
        <label>
          <span :class="label">Departemen</span>
          <input v-model="form.departemen" maxlength="120" :class="isian">
        </label>
      </div>

      <label class="block rounded-2xl border-2 border-dashed border-stone-200 p-6 text-center hover:border-cam-lime/60 transition cursor-pointer">
        <span class="block text-[13px] font-bold text-cam-ink">{{ form.berkas ? form.berkas.name : 'Pilih berkas SOP, IK, IBPR, atau JSEA lama' }}</span>
        <span class="block text-[11.5px] text-stone-400 mt-1">PDF, DOCX, atau TXT, paling besar 20 MB</span>
        <input type="file" accept=".pdf,.docx,.txt" class="sr-only" @change="pilihBerkas">
      </label>
      <p v-if="form.errors.berkas" class="text-[11.5px] text-red-600">{{ form.errors.berkas }}</p>
      <p v-if="form.progress" class="text-[11.5px] text-stone-500">Mengunggah {{ form.progress.percentage }}%</p>

      <p class="text-[12px] text-stone-500 leading-relaxed">
        Analisa memakai {{ biaya }} kredit AI. AI membaca berkas, memetakan isinya ke format baku
        {{ opsi.jenis.find((j) => j.nilai === form.jenis)?.singkat ?? '' }}, lalu mengusulkan perbaikan per bagian.
        Isi berkas diperlakukan sebagai data, dan setiap angka atau nomor peraturan yang tidak ada di daftar
        kepatuhan perusahaan ditandai untuk Anda periksa.
      </p>
      <p v-if="!cukupKredit" class="text-[12px] text-amber-700">
        Kredit AI bulan ini tidak cukup untuk analisa. Berkas tetap tersimpan sebagai draf dan dapat diisi manual.
      </p>
    </div>

    <div class="flex items-center justify-end gap-2">
      <Link :href="tautan.daftar" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50 transition">Batal</Link>
      <button type="submit" :disabled="form.processing || !form.berkas"
              class="lime-gradient shadow-glow rounded-xl text-white px-5 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition disabled:opacity-60">
        {{ form.processing ? 'AI sedang menganalisa…' : 'Unggah dan analisa' }}
      </button>
    </div>
  </form>
</template>
