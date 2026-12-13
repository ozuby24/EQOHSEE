<script setup lang="ts">
/**
 * Studio Dokumen — buat dokumen baru dari bekal singkat.
 *
 * Penyusun memilih jenis, menulis judul dan beberapa kalimat tentang
 * pekerjaannya. Bila "Susun kerangka dengan AI" dicentang, AI mengisi
 * usulan untuk semua bagian; usulan itu tidak pernah langsung menjadi isi
 * dokumen, penyusun yang menerima atau menolaknya di editor.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Kredit { kuota: number; terpakai: number; sisa: number; takTerbatas: boolean }
interface Jenis { nilai: string; label: string; singkat: string; level: string; ket: string; pengesah: string }

const props = defineProps<{
  jenisAwal: string;
  opsi: { jenis: Jenis[] };
  kredit: Kredit;
  biaya: number;
  tautan: { simpan: string; daftar: string };
}>();

const form = useForm({
  jenis: props.jenisAwal,
  judul: '',
  departemen: '',
  area: '',
  pekerjaan: '',
  alat: '',
  pihak: '',
  catatan: '',
  pakai_ai: true,
});

const pilih = computed(() => props.opsi.jenis.find((j) => j.nilai === form.jenis));
const cukupKredit = computed(() => props.kredit.takTerbatas || props.kredit.sisa >= props.biaya);

const petunjuk: Record<string, { pekerjaan: string; alat: string; pihak: string }> = {
  sop:  { pekerjaan: 'Apa yang diatur prosedur ini, dari mana mulai dan di mana selesai', alat: 'Sistem, formulir, atau peralatan yang dipakai', pihak: 'Jabatan yang terlibat, mis. Dept Head, Supervisor, Operator' },
  ik:   { pekerjaan: 'Pekerjaan satu tugas, mis. mengganti ban HD785', alat: 'Alat, bahan, dan APD yang dibutuhkan', pihak: 'Siapa yang mengerjakan dan siapa pengawasnya' },
  ibpr: { pekerjaan: 'Aktivitas atau area yang dinilai risikonya', alat: 'Peralatan, bahan, atau energi yang ada di sana', pihak: 'Jabatan yang bertanggung jawab atas pengendalian' },
  jsea: { pekerjaan: 'Pekerjaan yang akan dilakukan, lokasi, dan urutan kasarnya', alat: 'Alat, kendaraan, dan APD yang dipakai', pihak: 'Tim pelaksana dan penanggung jawab tiap langkah' },
};
const p = computed(() => petunjuk[form.jenis] ?? petunjuk.sop);

function kirim() {
  form.post(props.tautan.simpan);
}

const label = 'block text-[11px] font-bold text-stone-500 mb-1';
const isian = 'ring-focus w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] transition';
</script>

<template>
  <Head title="Buat Dokumen Baru" />

  <form class="space-y-5" @submit.prevent="kirim">
    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400 mb-3">1. Jenis dokumen</div>
      <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
        <button v-for="j in opsi.jenis" :key="j.nilai" type="button"
                class="text-left rounded-xl border p-3.5 transition"
                :class="form.jenis === j.nilai ? 'border-cam-lime bg-lime-50/60 ring-2 ring-cam-lime/40' : 'border-stone-200 hover:bg-stone-50'"
                @click="form.jenis = j.nilai">
          <div class="text-[13px] font-bold text-cam-ink">{{ j.label }}</div>
          <div class="text-[11px] text-stone-400 mt-0.5">Level {{ j.level }} · disahkan {{ j.pengesah }}</div>
          <div class="text-[11.5px] text-stone-500 mt-1.5 leading-snug">{{ j.ket }}</div>
        </button>
      </div>
      <p v-if="form.errors.jenis" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.jenis }}</p>
    </div>

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="text-[11px] font-bold uppercase tracking-wide text-stone-400 mb-3">2. Bekal untuk penyusunan</div>
      <div class="grid gap-4 md:grid-cols-2">
        <label class="md:col-span-2">
          <span :class="label">Judul {{ pilih?.singkat ?? 'dokumen' }}</span>
          <input v-model="form.judul" required maxlength="200" :class="isian" placeholder="mis. Pengoperasian Settling Pond">
          <span v-if="form.errors.judul" class="block text-[11.5px] text-red-600 mt-1">{{ form.errors.judul }}</span>
        </label>
        <label>
          <span :class="label">Departemen</span>
          <input v-model="form.departemen" maxlength="120" :class="isian" placeholder="mis. Mining Operation">
        </label>
        <label>
          <span :class="label">Area atau lokasi</span>
          <input v-model="form.area" maxlength="160" :class="isian" placeholder="mis. Pit 2, settling pond R2">
        </label>
        <label class="md:col-span-2">
          <span :class="label">Pekerjaan</span>
          <textarea v-model="form.pekerjaan" rows="3" maxlength="1500" :class="isian" :placeholder="p.pekerjaan" />
        </label>
        <label>
          <span :class="label">Alat, bahan, dan APD</span>
          <textarea v-model="form.alat" rows="3" maxlength="1500" :class="isian" :placeholder="p.alat" />
        </label>
        <label>
          <span :class="label">Pihak yang terlibat</span>
          <textarea v-model="form.pihak" rows="3" maxlength="1500" :class="isian" :placeholder="p.pihak" />
        </label>
        <label class="md:col-span-2">
          <span :class="label">Catatan lain (opsional)</span>
          <textarea v-model="form.catatan" rows="2" maxlength="1500" :class="isian" placeholder="mis. ikuti format MHU, sudah ada IBPR induk, peraturan yang wajib dirujuk" />
        </label>
      </div>
    </div>

    <div class="bg-white rounded-2xl shadow-card border border-stone-100 p-5 flex flex-wrap items-center justify-between gap-4">
      <label class="flex items-start gap-2.5 text-[12.5px] text-stone-600 max-w-xl">
        <input v-model="form.pakai_ai" type="checkbox" class="mt-0.5 rounded border-stone-300" :disabled="!cukupKredit">
        <span>
          <b class="text-cam-ink">Susun kerangka dengan AI</b>
          ({{ biaya }} kredit). AI mengusulkan isi tiap bagian dari bekal di atas; Anda menerima atau menolak tiap usulan di editor.
          <span v-if="!cukupKredit" class="block text-amber-700 mt-1">Kredit AI bulan ini tidak cukup. Draf tetap dapat dibuat dan diisi manual.</span>
        </span>
      </label>

      <div class="flex items-center gap-2">
        <Link :href="tautan.daftar" class="rounded-xl border border-stone-200 px-4 py-2.5 text-[12.5px] font-bold text-stone-600 hover:bg-stone-50 transition">Batal</Link>
        <button type="submit" :disabled="form.processing"
                class="lime-gradient shadow-glow rounded-xl text-white px-5 py-2.5 text-[12.5px] font-bold hover:brightness-105 transition disabled:opacity-60">
          {{ form.processing ? (form.pakai_ai ? 'AI sedang menyusun…' : 'Menyimpan…') : 'Buat draf' }}
        </button>
      </div>
    </div>
  </form>
</template>
