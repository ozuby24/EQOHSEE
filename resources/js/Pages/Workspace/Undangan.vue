<script setup lang="ts">
/**
 * Halaman undangan anggota tim (PASANG Update 30) — dapat dibuka sebelum
 * masuk. Tamu diarahkan masuk/daftar dengan alamat surel undangan, lalu
 * kembali ke sini; yang sudah masuk menerima dengan satu tombol.
 */
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import { tanggal } from '../../anggota';

defineOptions({ layout: PublicLayout });

const props = defineProps<{
  status: 'berlaku' | 'kedaluwarsa' | 'dipakai' | 'dibatalkan' | 'tidak_ada';
  undangan: { workspace: string | null; pengundang: string | null; email: string; peran: string | null; sampai: string } | null;
  akun: { nama: string; email: string; perusahaan: string | null } | null;
  tolak: string | null;
  tautan: { terima: string; masuk: string; daftar: string };
  /** Dibaca PublicLayout; dideklarasikan supaya tidak jatuh sebagai atribut HTML. */
  catatanKaki?: string;
}>();

const PESAN: Record<string, string> = {
  kedaluwarsa: 'Undangan ini sudah kedaluwarsa. Minta pemilik workspace mengirim undangan baru.',
  dipakai: 'Undangan ini sudah diterima.',
  dibatalkan: 'Undangan ini sudah dibatalkan oleh pemilik workspace.',
  tidak_ada: 'Tautan undangan tidak dikenal. Periksa kembali tautannya.',
};

const sibuk = ref(false);
function terima() {
  sibuk.value = true;
  router.post(props.tautan.terima, {}, { onFinish: () => { sibuk.value = false; } });
}
</script>

<template>
  <Head title="Undangan workspace" />

  <div class="mx-auto w-full max-w-lg px-4 py-10">
    <section class="rounded-2xl bg-white border border-stone-100 shadow-card p-6">
      <p class="text-[10.5px] font-bold uppercase tracking-[0.18em] text-cam-lime-deep">Undangan workspace</p>

      <template v-if="props.status === 'berlaku' && props.undangan">
        <h1 class="mt-2 text-[20px] font-extrabold text-cam-ink leading-snug">
          Bergabung ke {{ props.undangan.workspace }}
        </h1>
        <p class="mt-2 text-[13px] text-stone-600 leading-relaxed">
          <strong>{{ props.undangan.pengundang ?? 'Pemilik workspace' }}</strong> mengundang
          <strong>{{ props.undangan.email }}</strong><template v-if="props.undangan.peran"> sebagai <strong>{{ props.undangan.peran }}</strong></template>. Undangan berlaku sampai {{ tanggal(props.undangan.sampai) }}.
        </p>

        <template v-if="!props.akun">
          <p class="mt-4 text-[12.5px] text-stone-600">Masuk atau daftar dengan alamat <strong>{{ props.undangan.email }}</strong> — sesudah itu Anda kembali ke halaman ini.</p>
          <div class="mt-4 grid gap-2 sm:grid-cols-2">
            <a :href="props.tautan.masuk" class="rounded-xl bg-cam-lime-deep px-4 py-2.5 text-center text-[12.5px] font-bold text-white hover:brightness-95">Masuk</a>
            <a :href="props.tautan.daftar" class="rounded-xl border border-cam-lime-deep px-4 py-2.5 text-center text-[12.5px] font-bold text-cam-lime-deep hover:bg-cam-lime-soft/50">Daftar akun baru</a>
          </div>
        </template>

        <template v-else>
          <p v-if="props.tolak" class="mt-4 rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-[12.5px] text-amber-900">{{ props.tolak }}</p>
          <template v-else>
            <p class="mt-4 text-[12.5px] text-stone-600 leading-relaxed">
              Anda masuk sebagai <strong>{{ props.akun.nama }}</strong> ({{ props.akun.email }}).
              <template v-if="props.akun.perusahaan">Akun ini akan pindah dari <strong>{{ props.akun.perusahaan }}</strong> ke <strong>{{ props.undangan.workspace }}</strong>.</template>
            </p>
            <button type="button" :disabled="sibuk" @click="terima"
                    class="mt-4 w-full rounded-xl bg-cam-lime-deep px-4 py-3 text-[13px] font-bold text-white hover:brightness-95 disabled:opacity-50">
              {{ sibuk ? 'Memproses…' : `Terima undangan & masuk ke ${props.undangan.workspace}` }}
            </button>
          </template>
        </template>
      </template>

      <template v-else>
        <h1 class="mt-2 text-[18px] font-extrabold text-cam-ink">Undangan tidak dapat dipakai</h1>
        <p class="mt-2 text-[13px] text-stone-600">{{ PESAN[props.status] }}</p>
        <a href="/" class="mt-4 inline-block text-[12.5px] font-semibold text-cam-lime-deep hover:underline">Ke halaman depan</a>
      </template>
    </section>
  </div>
</template>
