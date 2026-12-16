<script setup lang="ts">
/**
 * Daftar superadmin (keamanan Tahap 0).
 *
 * Akar ditulis di kode dan tidak dapat dicabut dari sini. Superadmin
 * tambahan diangkat dari akun aktif bersurel terverifikasi; mengangkat
 * meminta sandi diketik ulang.
 */
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';
const { dialog, tanya, batal, lanjut } = useDialog();

interface Baris {
  email: string;
  akar: boolean;
  adaAkun: boolean;
  nama: string | null;
  admin: boolean;
  aktif: boolean;
  terverifikasi: boolean;
  duaFaktor: boolean;
  berlaku: boolean;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  baris: Baris[];
  tautan: { tambah: string; cabut: string; users: string };
}>();

const halaman = usePage<any>();
const galat = computed<Record<string, string>>(() => halaman.props.errors ?? {});

const form = useForm({ email: '' });

function tambah() {
  form.post(props.tautan.tambah, { preserveScroll: true, onSuccess: () => form.reset() });
}

async function cabut(email: string) {
  if (!await tanya(`Cabut ${email} dari superadmin?\n\nAkunnya tetap administrator.`)) return;
  router.delete(props.tautan.cabut, { data: { email }, preserveScroll: true });
}

function keterangan(b: Baris): string {
  if (!b.adaAkun) return 'Belum punya akun';
  if (!b.aktif) return 'Akun nonaktif';
  if (!b.terverifikasi) return 'Surel belum terverifikasi';
  if (!b.admin) return 'Belum administrator';
  return b.duaFaktor ? 'Berlaku, dua faktor aktif' : 'Berlaku, dua faktor belum aktif';
}
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <section class="brand-gradient rounded-2xl p-6 text-white shadow-card relative overflow-hidden">
      <div class="absolute -right-20 -top-20 w-56 h-56 rounded-full bg-cam-lime/20 blur-3xl"></div>
      <div class="relative flex items-start justify-between gap-4 flex-wrap">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-[0.22em] text-cam-lime-light">Keamanan</span>
          <h1 class="text-[20px] font-extrabold mt-1">{{ judul }}</h1>
          <p class="text-[12px] text-white/80 mt-1">{{ subjudul }}</p>
        </div>
        <Link :href="tautan.users"
              class="glass rounded-xl px-3.5 py-2 text-[11.5px] font-bold text-white hover:bg-white/20 transition shrink-0">
          Kelola Pengguna
        </Link>
      </div>
    </section>

    <div v-if="galat.email"
         class="rounded-2xl border border-red-100 bg-red-50 px-5 py-4 text-[12.5px] text-red-700 leading-relaxed">
      {{ galat.email }}
    </div>

    <div class="rounded-2xl border border-stone-200 bg-stone-100 px-5 py-4 text-[12px] text-stone-800 leading-relaxed">
      Hanya superadmin yang dapat mengangkat atau mencabut administrator, mengubah akun administrator,
      dan membuka <strong>Keamanan &amp; Jaringan</strong> serta <strong>Backup Data</strong>.
      Superadmin akar ditetapkan di kode aplikasi dan tidak dapat dicabut dari layar ini.
    </div>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Daftar superadmin</h3>
      <ul class="divide-y divide-stone-100">
        <li v-for="b in baris" :key="b.email" class="flex items-center justify-between gap-3 py-2.5 flex-wrap">
          <div class="min-w-0">
            <div class="text-[12.5px] font-semibold text-cam-ink truncate">
              {{ b.nama ?? b.email }}
              <span v-if="b.akar" class="ml-1.5 rounded-md bg-cam-lime-soft px-1.5 py-0.5 text-[10px] font-bold text-cam-lime-deep">Akar</span>
            </div>
            <div class="text-[11px] text-stone-600">{{ b.email }} · {{ keterangan(b) }}</div>
          </div>
          <button v-if="!b.akar" type="button" @click="cabut(b.email)"
                  class="rounded-xl border border-red-200 px-3 py-1.5 text-[11px] font-bold text-red-700 hover:bg-red-50 transition">
            Cabut
          </button>
        </li>
      </ul>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-1">Angkat superadmin</h3>
      <p class="text-[11.5px] text-stone-600 leading-relaxed mb-3">
        Alamatnya harus sudah punya akun aktif dengan surel terverifikasi. Akunnya otomatis menjadi administrator.
      </p>
      <form @submit.prevent="tambah" class="flex flex-wrap items-end gap-2.5">
        <label class="block">
          <span class="block text-[11.5px] font-semibold text-cam-ink">Alamat surel</span>
          <input v-model="form.email" type="email" required autocomplete="off"
                 class="mt-1 w-72 rounded-xl border-stone-200 text-[12.5px]">
        </label>
        <button type="submit" :disabled="form.processing || !form.email"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
          Angkat
        </button>
      </form>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
