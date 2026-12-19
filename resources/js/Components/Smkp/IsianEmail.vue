<script setup lang="ts">
/**
 * Isian beberapa alamat email sebagai chip (email pengingat per temuan & per PIC,
 * port DBEST #54/#56). Enter, koma, titik koma, atau keluar dari isian menambah
 * alamat; memilih calon dari daftar langsung menambahkannya. Calon hanya akun
 * auditi perusahaan audit & induknya — email lain cukup diketik.
 */
import { computed, ref, useId } from 'vue';
import Ikon from './Ikon.vue';

const props = withDefaults(defineProps<{
  modelValue: string[];
  maks: number;
  calon?: Array<{ email: string; nama: string; ket: string }>;
  placeholder?: string;
  id?: string;
}>(), { calon: () => [], placeholder: 'Ketik email lalu Enter', id: undefined });
const emit = defineEmits<{ 'update:modelValue': [nilai: string[]] }>();

const daftarId = `calon-email-${useId()}`;
const ketik = ref('');
const galat = ref('');
const masuk = ref<HTMLInputElement | null>(null);
// Sama longgarnya dengan email:filter di server untuk kasus umum; server tetap memeriksa.
const POLA = /^[^\s@<>(),;:"[\]]+@[^\s@<>(),;:"[\]]+\.[^\s@<>(),;:"[\]]{2,}$/;
const nama = computed(() => Object.fromEntries(props.calon.map((c) => [c.email, c.nama])));
const sisaCalon = computed(() => props.calon.filter((c) => !props.modelValue.includes(c.email)));

function tambah() {
  const bagian = ketik.value.split(/[\s,;]+/).map((x) => x.trim().toLowerCase()).filter(Boolean);
  if (!bagian.length) return;
  const daftar = [...props.modelValue];
  const salah: string[] = [];
  let penuh = false;
  for (const e of bagian) {
    if (!POLA.test(e)) { salah.push(e); continue; }
    if (daftar.includes(e)) continue;
    if (daftar.length >= props.maks) { penuh = true; break; }
    daftar.push(e);
  }
  galat.value = salah.length ? `Bukan alamat email: ${salah.join(', ')}` : (penuh ? `Paling banyak ${props.maks} penerima.` : '');
  ketik.value = salah.join(' ');
  if (daftar.length !== props.modelValue.length) emit('update:modelValue', daftar);
}

function buang(i: number) {
  const daftar = [...props.modelValue];
  daftar.splice(i, 1);
  galat.value = '';
  emit('update:modelValue', daftar);
}

function tombol(e: KeyboardEvent) {
  if (e.key === 'Enter' || e.key === ',' || e.key === ';') { e.preventDefault(); tambah(); }
  else if (e.key === 'Backspace' && !ketik.value && props.modelValue.length) buang(props.modelValue.length - 1);
}

// Calon dipilih dari daftar: langsung jadi chip.
function ketikan() {
  if (props.calon.some((c) => c.email === ketik.value.trim().toLowerCase())) tambah();
}
</script>

<template>
  <div>
    <div class="input h-auto min-h-[38px] flex flex-wrap items-center gap-1.5 py-1.5 cursor-text" @click="masuk?.focus()">
      <span v-for="(e, i) in modelValue" :key="e" :title="nama[e] ? `${nama[e]} <${e}>` : e"
            class="inline-flex max-w-full items-center gap-1 rounded-full border border-brand-100 bg-brand-50 py-0.5 pl-2.5 pr-1 text-[12px] text-brand-800">
        <span class="truncate">{{ nama[e] ? `${nama[e]} · ${e}` : e }}</span>
        <button type="button" class="shrink-0 rounded-full p-0.5 hover:bg-brand-100" :aria-label="`Hapus ${e}`" @click.stop="buang(i)"><Ikon nama="tutup" class="w-3 h-3" /></button>
      </span>
      <input :id="id" ref="masuk" v-model="ketik" type="text" inputmode="email" autocomplete="off" :list="daftarId"
             class="min-w-[160px] flex-1 border-0 bg-transparent p-0 text-[13px] focus:outline-none focus:ring-0"
             :placeholder="modelValue.length >= maks ? '' : (modelValue.length ? 'Tambah email…' : placeholder)"
             :disabled="modelValue.length >= maks && !ketik" @keydown="tombol" @input="ketikan" @blur="tambah">
      <datalist :id="daftarId">
        <option v-for="c in sisaCalon" :key="c.email" :value="c.email">{{ c.nama }} · {{ c.ket }}</option>
      </datalist>
    </div>
    <p v-if="galat" class="galat">{{ galat }}</p>
  </div>
</template>
