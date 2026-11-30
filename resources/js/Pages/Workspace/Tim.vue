<script setup lang="ts">
/**
 * Anggota tim workspace EQOHSEE Cloud (PASANG Update 30).
 *
 * Pemilik mengundang lewat surel; kursi dibatasi kuota pengguna paket
 * (anggota aktif + undangan yang belum diterima). Tautan undangan juga
 * ditampilkan sekali sesudah dibuat, untuk dibagikan lewat WhatsApp —
 * yang tersimpan di server hanya sidiknya.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../anggota';
import { propHalaman } from '../../halaman';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

const { dialog, tanya, batal, lanjut } = useDialog();

const props = propHalaman<{
  pemilik: boolean;
  kursi: { terpakai: number; batas: number };
  anggota: { id: number; nama: string; email: string; aktif: boolean; pemilik: boolean; saya: boolean; keluarkan: string | null }[];
  undangan: { id: number; email: string; sampai: string; batal: string }[];
  tautanUndangan: string | null;
  tautan: { undang: string; harga: string; langganan: string };
}>();

const form = useForm({ email: '' });
const penuh = computed(() => props.kursi.batas !== -1 && props.kursi.terpakai >= props.kursi.batas);
const tersalin = ref(false);

function undang() {
  form.post(props.tautan.undang, { preserveScroll: true, onSuccess: () => form.reset() });
}

async function salin() {
  if (!props.tautanUndangan) return;
  try {
    await navigator.clipboard.writeText(props.tautanUndangan);
    tersalin.value = true;
    setTimeout(() => { tersalin.value = false; }, 2000);
  } catch { /* pengguna masih dapat menyalinnya manual */ }
}

async function kirim(url: string, judul: string) {
  if (!await tanya({ judul, nada: 'bahaya' })) return;
  router.post(url, {}, { preserveScroll: true });
}

const waUrl = computed(() => props.tautanUndangan
  ? `https://wa.me/?text=${encodeURIComponent(`Undangan bergabung ke workspace kami di EQOHSEE: ${props.tautanUndangan}`)}`
  : null);
</script>

<template>
  <Head title="Anggota tim" />

  <div class="space-y-5">
    <section class="rounded-2xl border px-5 py-3.5 text-[12.5px] flex flex-wrap items-center gap-x-6 gap-y-1.5 bg-cam-lime-soft/50 border-cam-lime/30 text-cam-lime-deep">
      <span><strong>Kursi:</strong> {{ props.kursi.terpakai }} dari {{ props.kursi.batas === -1 ? 'tak terbatas' : props.kursi.batas }} terpakai</span>
      <span class="text-[11.5px]">termasuk undangan yang belum diterima</span>
      <a :href="props.tautan.langganan" class="ml-auto font-bold underline underline-offset-2">Langganan →</a>
    </section>

    <section v-if="props.pemilik" class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Undang anggota</h3>
      <p class="text-[11.5px] text-stone-500 mt-1 leading-relaxed">
        Undangan berlaku 7 hari dan hanya dapat diterima akun beralamat surel yang sama. Anggota baru melihat seluruh modul paket workspace ini.
      </p>

      <p v-if="penuh" class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-4 py-2.5 text-[12px] text-amber-900">
        Kuota pengguna paket ini sudah terpakai.
        <a :href="props.tautan.harga" class="font-bold underline">Upgrade paket</a> untuk menambah anggota, atau batalkan undangan yang belum diterima.
      </p>

      <form v-else class="mt-3 flex flex-wrap gap-2" @submit.prevent="undang">
        <label for="email-undangan" class="sr-only">Alamat surel</label>
        <input id="email-undangan" v-model="form.email" type="email" required maxlength="150" autocomplete="off"
               placeholder="nama@perusahaan.co.id" class="min-w-[240px] flex-1 rounded-xl border-stone-200 text-[12.5px]">
        <button type="submit" :disabled="form.processing"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
          Kirim undangan
        </button>
      </form>
      <p v-if="form.errors.email" class="mt-1.5 text-[11.5px] text-red-600">{{ form.errors.email }}</p>

      <div v-if="props.tautanUndangan" class="mt-4 rounded-xl bg-stone-50 border border-stone-200 px-4 py-3 text-[11.5px] text-stone-600">
        <p class="font-semibold text-cam-ink">Tautan undangan — ditampilkan sekali ini saja:</p>
        <code class="mt-1 block break-all rounded-lg bg-white border border-stone-200 px-3 py-2 font-mono text-[11.5px] text-cam-ink select-all">{{ props.tautanUndangan }}</code>
        <div class="mt-2 flex flex-wrap gap-3">
          <button type="button" class="font-semibold text-cam-lime-deep hover:underline" @click="salin">{{ tersalin ? 'Tersalin ✓' : 'Salin tautan' }}</button>
          <a v-if="waUrl" :href="waUrl" target="_blank" rel="noopener" class="font-semibold text-cam-lime-deep hover:underline">Bagikan lewat WhatsApp ↗</a>
        </div>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Anggota</h3>
      </header>
      <ul class="divide-y divide-stone-100">
        <li v-for="a in props.anggota" :key="a.id" class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
          <span>
            <strong class="text-cam-ink">{{ a.nama }}</strong>
            <span v-if="a.pemilik" class="ml-2 rounded-full bg-cam-lime-soft px-2 py-0.5 text-[10.5px] font-bold text-cam-lime-deep">Pemilik</span>
            <span v-if="a.saya" class="ml-2 text-[11px] text-stone-400">(Anda)</span>
            <span v-if="!a.aktif" class="ml-2 text-[11px] text-red-600">nonaktif</span>
            <span class="block text-[11.5px] text-stone-500">{{ a.email }}</span>
          </span>
          <button v-if="a.keluarkan" type="button" class="text-[11.5px] font-semibold text-red-700 hover:underline"
                  @click="kirim(a.keluarkan!, `Keluarkan ${a.nama} dari workspace ini?`)">Keluarkan</button>
        </li>
      </ul>
    </section>

    <section v-if="props.pemilik && props.undangan.length" class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Undangan belum diterima</h3>
      </header>
      <ul class="divide-y divide-stone-100">
        <li v-for="u in props.undangan" :key="u.id" class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
          <span>
            <strong class="text-cam-ink">{{ u.email }}</strong>
            <span class="block text-[11.5px] text-stone-500">berlaku sampai {{ tanggal(u.sampai) }}</span>
          </span>
          <button type="button" class="text-[11.5px] font-semibold text-stone-600 hover:underline"
                  @click="kirim(u.batal, `Batalkan undangan untuk ${u.email}?`)">Batalkan</button>
        </li>
      </ul>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
