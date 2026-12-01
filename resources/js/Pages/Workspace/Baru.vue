<script setup lang="ts">
/** Buat workspace Cloud — perusahaan sendiri + uji coba sekali per akun (FSD §5.1; Silver 7 hari sejak Update 35). */
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
  ujiCoba: { pernah: boolean; paket: string; nama: string; hari: number };
  tautan: { simpan: string; harga: string };
}>();

const form = useForm({ nama: '', izin: 'IUP', komoditas: '', lokasi: '' });

function kirim() {
  form.post(props.tautan.simpan);
}
</script>

<template>
  <Head title="Buat workspace" />

  <div class="max-w-[760px] mx-auto space-y-5">
    <section class="rounded-2xl border px-5 py-4"
             :class="ujiCoba.pernah ? 'bg-stone-50 border-stone-200' : 'bg-cam-lime-soft/60 border-cam-lime/30'">
      <p class="text-[13.5px] font-bold text-cam-ink">
        {{ ujiCoba.pernah ? 'Uji coba sudah pernah dipakai akun ini' : `Uji coba ${ujiCoba.nama} ${ujiCoba.hari} hari — gratis` }}
      </p>
      <p class="text-[12.5px] text-stone-600 mt-1 leading-relaxed">
        <template v-if="!ujiCoba.pernah">
          Begitu workspace dibuat, uji coba {{ ujiCoba.nama }} langsung aktif: satu audit SMKP (1 IUJP) — isi Tahap I
          dan cetak Berita Acara Tahap I — plus Hazard Report. Tanpa kartu dan tanpa tagihan. Tahap II, laporan, dan
          cetak lainnya terbuka saat Anda berlangganan; data uji coba tetap ada.
        </template>
        <template v-else>
          Workspace tetap dapat dibuat; pilih paket sesudahnya untuk membuka modulnya.
          <a :href="tautan.harga" class="font-semibold text-cam-orange hover:underline">Lihat paket</a>
        </template>
      </p>
    </section>

    <form class="rounded-2xl bg-white border border-stone-100 shadow-card p-5 space-y-4" @submit.prevent="kirim">
      <div>
        <label for="ws-nama" class="block text-[12.5px] font-bold text-cam-ink">Nama perusahaan</label>
        <input id="ws-nama" v-model="form.nama" type="text" required maxlength="150" autocomplete="organization"
               class="mt-1.5 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] focus:border-cam-lime focus:ring-cam-lime"
               placeholder="PT Tambang Sejahtera">
        <p v-if="form.errors.nama" class="text-[11.5px] text-red-600 mt-1">{{ form.errors.nama }}</p>
      </div>

      <fieldset>
        <legend class="block text-[12.5px] font-bold text-cam-ink">Jenis izin</legend>
        <div class="grid gap-3 sm:grid-cols-2 mt-1.5">
          <label v-for="[nilai, judul, ket] in [['IUP', 'IUP — pemegang izin usaha', 'Mengelola audit, IUJP terhubung, dan konsolidasi'], ['IUJP', 'IUJP — jasa pertambangan', 'Kontraktor yang diaudit atau melapor ke IUP']]"
                 :key="nilai" class="cursor-pointer rounded-xl border px-4 py-3"
                 :class="form.izin === nilai ? 'border-cam-lime ring-2 ring-cam-lime/25' : 'border-stone-200 hover:bg-stone-50'">
            <input v-model="form.izin" type="radio" class="sr-only" :value="nilai">
            <span class="block text-[13px] font-bold text-cam-ink">{{ judul }}</span>
            <span class="block text-[11.5px] text-stone-500 mt-0.5">{{ ket }}</span>
          </label>
        </div>
        <p v-if="form.errors.izin" class="text-[11.5px] text-red-600 mt-1">{{ form.errors.izin }}</p>
      </fieldset>

      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label for="ws-komoditas" class="block text-[12.5px] font-bold text-cam-ink">Komoditas <span class="font-normal text-stone-400">(opsional)</span></label>
          <input id="ws-komoditas" v-model="form.komoditas" type="text" maxlength="60"
                 class="mt-1.5 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] focus:border-cam-lime focus:ring-cam-lime"
                 placeholder="Batubara, nikel, emas…">
        </div>
        <div>
          <label for="ws-lokasi" class="block text-[12.5px] font-bold text-cam-ink">Lokasi <span class="font-normal text-stone-400">(opsional)</span></label>
          <input id="ws-lokasi" v-model="form.lokasi" type="text" maxlength="150"
                 class="mt-1.5 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-[13px] focus:border-cam-lime focus:ring-cam-lime"
                 placeholder="Kabupaten, provinsi">
        </div>
      </div>

      <p class="text-[11.5px] text-stone-500 leading-relaxed">
        Akun Anda pindah dari perusahaan demo ke workspace baru ini dan menjadi pemiliknya.
        Contoh data di perusahaan demo tidak ikut dipindahkan.
      </p>

      <button type="submit" class="w-full sm:w-auto rounded-xl bg-cam-lime px-5 py-3 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50"
              :disabled="form.processing || form.nama.trim().length < 3">
        {{ form.processing ? 'Membuat…' : (ujiCoba.pernah ? 'Buat workspace' : `Buat workspace & mulai uji coba ${ujiCoba.hari} hari`) }}
      </button>
    </form>
  </div>
</template>
