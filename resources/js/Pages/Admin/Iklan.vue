<script setup lang="ts">
/**
 * Iklan & Sponsor — kampanye iklan pembuka modul untuk Bronze.
 * Sponsor langsung (eksklusif per modul / eCPM / per prospek) dijual
 * EQOHSEE sendiri; promosi EQOHSEE mengisi tayangan yang belum terjual.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { rupiah, tanggal } from '../../anggota';
import { propHalaman } from '../../halaman';

const props = propHalaman<any>();

const kosong = () => ({
  model: 'eksklusif', pengiklan: '', kontak: '', judul: '', isi: '', ajakan: 'Lihat produk', tautan: '',
  target: [] as string[], mulai: new Date().toISOString().slice(0, 10), berakhir: '',
  harga: props.tarif.eksklusifMin as number | null, maksTayang: null as number | null, bobot: 1,
  terimaProspek: true, catatan: '', aktif: true, gambar: null as File | null, hapusGambar: false,
});

const form = useForm(kosong());
const sunting = ref<number | null>(null);
const bukaForm = ref(false);

const HARGA_LABEL: Record<string, string> = {
  eksklusif: 'Harga per bulan', ecpm: 'Harga per 1.000 tayangan', prospek: 'Harga per prospek', promo: '',
};

const total30 = computed(() => props.kampanye.reduce((s: number, k: any) => s + (k.stat30?.nilai ?? 0), 0));
const prospekBaru = computed(() => props.kampanye.reduce((s: number, k: any) => s + (k.stat30?.prospek ?? 0), 0));

function baru() {
  sunting.value = null;
  form.defaults(kosong());
  form.reset();
  form.clearErrors();
  bukaForm.value = true;
}

function ubah(k: any) {
  sunting.value = k.id;
  Object.assign(form, {
    model: k.model, pengiklan: k.pengiklan ?? '', kontak: k.kontak ?? '', judul: k.judul, isi: k.isi ?? '',
    ajakan: k.ajakan ?? '', tautan: k.tautan ?? '', target: [...k.target], mulai: k.mulai ?? '', berakhir: k.berakhir ?? '',
    harga: k.harga, maksTayang: k.maksTayang, bobot: k.bobot, terimaProspek: k.terimaProspek, catatan: k.catatan ?? '',
    aktif: k.aktif, gambar: null, hapusGambar: false,
  });
  form.clearErrors();
  bukaForm.value = true;
}

function pilihModel(m: string) {
  form.model = m;
  if (m === 'eksklusif') form.harga = props.tarif.eksklusifMin;
  if (m === 'ecpm') form.harga = props.tarif.ecpm;
  if (m === 'prospek') { form.harga = props.tarif.prospek; form.terimaProspek = true; }
  if (m === 'promo') form.harga = null;
}

function simpan() {
  const url = sunting.value ? `/admin/iklan/${sunting.value}` : props.tautan.simpan;
  form.transform((d) => ({ ...d, isi: d.isi || null }))
    .post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => { bukaForm.value = false; } });
}

function alihAktif(k: any) {
  router.post(`/admin/iklan/${k.id}/aktif`, {}, { preserveScroll: true });
}

function berkas(e: Event) {
  form.gambar = (e.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
  <Head title="Iklan & Sponsor" />

  <div class="space-y-5">
    <section class="grid gap-3 sm:grid-cols-3">
      <div class="rounded-2xl bg-white border border-stone-100 shadow-card px-4 py-3.5">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">Perkiraan sponsor 30 hari</p>
        <p class="num text-[19px] font-extrabold text-cam-ink mt-1">{{ rupiah(total30) }}</p>
        <p class="text-[11px] text-stone-500 mt-0.5">eksklusif + eCPM + prospek</p>
      </div>
      <div class="rounded-2xl bg-white border border-stone-100 shadow-card px-4 py-3.5">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">Prospek 30 hari</p>
        <p class="num text-[19px] font-extrabold text-cam-ink mt-1">{{ prospekBaru }}</p>
        <p class="text-[11px] text-stone-500 mt-0.5">"Minta penawaran" dari pengguna Bronze</p>
      </div>
      <div class="rounded-2xl bg-cam-lime-soft/60 border border-cam-lime/30 px-4 py-3.5 text-[12px] text-cam-lime-deep leading-relaxed">
        <strong>Daftar harga acuan:</strong> eksklusif per modul {{ rupiah(props.tarif.eksklusifMin) }}–{{ rupiah(props.tarif.eksklusifMaks) }}/bln ·
        eCPM {{ rupiah(props.tarif.ecpm) }} · prospek {{ rupiah(props.tarif.prospek) }}.
      </div>
    </section>

    <div class="flex items-center gap-3">
      <h2 class="text-[15px] font-extrabold text-cam-ink">Kampanye</h2>
      <button type="button" class="ml-auto rounded-xl bg-cam-lime px-4 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark" @click="baru">
        + Kampanye sponsor
      </button>
    </div>

    <form v-if="bukaForm" class="rounded-2xl bg-white border border-cam-lime/40 shadow-card p-5 space-y-4" @submit.prevent="simpan">
      <div class="flex items-center">
        <h3 class="text-[13.5px] font-bold text-cam-ink">{{ sunting ? 'Ubah kampanye' : 'Kampanye baru' }}</h3>
        <button type="button" class="ml-auto text-[12px] font-semibold text-stone-500" @click="bukaForm = false">Tutup</button>
      </div>

      <div class="grid gap-2 sm:grid-cols-4">
        <button v-for="m in props.model" :key="m.nilai" type="button"
                class="text-left rounded-xl border px-3 py-2.5 text-[12px] font-semibold"
                :class="form.model === m.nilai ? 'border-cam-lime bg-cam-lime-soft/50 text-cam-lime-deep' : 'border-stone-200 text-stone-600'"
                @click="pilihModel(m.nilai)">{{ m.label }}</button>
      </div>

      <div class="grid gap-3 md:grid-cols-3">
        <label v-if="form.model !== 'promo'" class="text-[12px] font-semibold text-stone-600">Pengiklan
          <input v-model="form.pengiklan" list="daftar-pengiklan" type="text" maxlength="150" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]" placeholder="PT Vendor APD">
          <datalist id="daftar-pengiklan"><option v-for="p in props.pengiklan" :key="p" :value="p" /></datalist>
        </label>
        <label v-if="form.model !== 'promo'" class="text-[12px] font-semibold text-stone-600">Kontak pengiklan (untuk prospek)
          <input v-model="form.kontak" type="text" maxlength="150" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]" placeholder="sales@vendor.co.id / 08xx">
        </label>
        <label v-if="form.model !== 'promo'" class="text-[12px] font-semibold text-stone-600">{{ HARGA_LABEL[form.model] }} (Rp)
          <input v-model.number="form.harga" type="number" min="0" step="1000" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px] num">
        </label>
      </div>

      <div class="grid gap-3 md:grid-cols-2">
        <label class="text-[12px] font-semibold text-stone-600">Judul
          <input v-model="form.judul" type="text" required maxlength="120" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]">
        </label>
        <label class="text-[12px] font-semibold text-stone-600">Ajakan & tautan
          <span class="mt-1 flex gap-2">
            <input v-model="form.ajakan" type="text" maxlength="60" class="w-2/5 rounded-xl border-stone-200 text-[12.5px]" placeholder="Lihat produk">
            <input v-model="form.tautan" type="text" maxlength="255" class="w-3/5 rounded-xl border-stone-200 text-[12.5px]" placeholder="https://vendor.co.id/promo">
          </span>
        </label>
      </div>
      <label class="block text-[12px] font-semibold text-stone-600">Isi (maks. 300 karakter)
        <textarea v-model="form.isi" rows="2" maxlength="300" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]" />
      </label>

      <div>
        <p class="text-[12px] font-semibold text-stone-600">Modul target <span class="font-normal text-stone-400">(kosong = semua modul)</span></p>
        <div class="flex flex-wrap gap-1.5 mt-1.5">
          <label v-for="m in props.modul" :key="m.nilai"
                 class="cursor-pointer rounded-full border px-2.5 py-1 text-[11.5px] font-semibold"
                 :class="form.target.includes(m.nilai) ? 'border-cam-lime bg-cam-lime-soft text-cam-lime-deep' : 'border-stone-200 text-stone-600'">
            <input v-model="form.target" type="checkbox" class="sr-only" :value="m.nilai">{{ m.label }}
          </label>
        </div>
        <p v-if="form.errors.target" class="text-[11.5px] text-red-600 mt-1">{{ form.errors.target }}</p>
      </div>

      <div class="grid gap-3 md:grid-cols-5">
        <label class="text-[12px] font-semibold text-stone-600">Mulai<input v-model="form.mulai" type="date" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]"></label>
        <label class="text-[12px] font-semibold text-stone-600">Berakhir<input v-model="form.berakhir" type="date" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]"></label>
        <label class="text-[12px] font-semibold text-stone-600">Batas tayang<input v-model.number="form.maksTayang" type="number" min="1" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px] num" placeholder="tanpa batas"></label>
        <label class="text-[12px] font-semibold text-stone-600">Bobot<input v-model.number="form.bobot" type="number" min="1" max="100" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px] num"></label>
        <label class="text-[12px] font-semibold text-stone-600">Gambar (≤ 400 KB)
          <input type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 w-full text-[11.5px]" @change="berkas">
        </label>
      </div>

      <div class="flex flex-wrap gap-x-6 gap-y-2 text-[12.5px] text-stone-700">
        <label v-if="form.model !== 'promo'" class="inline-flex items-center gap-2"><input v-model="form.terimaProspek" type="checkbox" class="accent-[#13806B]" :disabled="form.model === 'prospek'"> Tampilkan "Minta penawaran"</label>
        <label class="inline-flex items-center gap-2"><input v-model="form.aktif" type="checkbox" class="accent-[#13806B]"> Aktif</label>
        <label v-if="sunting" class="inline-flex items-center gap-2"><input v-model="form.hapusGambar" type="checkbox" class="accent-[#13806B]"> Hapus gambar</label>
        <label class="inline-flex items-center gap-2 grow">No. kontrak / PO
          <input v-model="form.catatan" type="text" maxlength="255" class="flex-1 rounded-xl border-stone-200 text-[12.5px]">
        </label>
      </div>

      <p v-for="(g, k) in form.errors" :key="k" class="text-[11.5px] text-red-600">{{ g }}</p>
      <button type="submit" class="rounded-xl bg-cam-lime px-5 py-2.5 text-[13px] font-bold text-white hover:bg-cam-lime-dark disabled:opacity-50" :disabled="form.processing">
        {{ form.processing ? 'Menyimpan…' : 'Simpan kampanye' }}
      </button>
    </form>

    <section class="rounded-2xl bg-white border border-stone-100 shadow-card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-[12.5px]">
          <thead>
            <tr class="text-left text-stone-500 border-b border-stone-100">
              <th class="px-5 py-2.5 font-semibold">Kampanye</th>
              <th class="px-3 py-2.5 font-semibold">Model & harga</th>
              <th class="px-3 py-2.5 font-semibold">Target & jadwal</th>
              <th class="px-3 py-2.5 font-semibold text-right">Tayang 30 hr</th>
              <th class="px-3 py-2.5 font-semibold text-right">Klik</th>
              <th class="px-3 py-2.5 font-semibold text-right">Prospek</th>
              <th class="px-3 py-2.5 font-semibold text-right">Nilai 30 hr</th>
              <th class="px-5 py-2.5 font-semibold"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="k in props.kampanye" :key="k.id" :class="k.aktif ? '' : 'opacity-60'">
              <td class="px-5 py-3">
                <span class="font-semibold text-cam-ink">{{ k.judul }}</span>
                <span class="block text-[11px] text-stone-500">{{ k.cadangan ? 'Promosi EQOHSEE' : k.pengiklan }}<template v-if="k.catatan"> · {{ k.catatan }}</template></span>
              </td>
              <td class="px-3 py-3">
                {{ props.model.find((m: any) => m.nilai === k.model)?.label }}
                <span v-if="k.harga" class="block num text-[11px] text-stone-500">{{ rupiah(k.harga) }}</span>
              </td>
              <td class="px-3 py-3 text-[11.5px] text-stone-600 max-w-[220px]">
                {{ k.targetLabel }}
                <span class="block text-stone-400">{{ k.mulai ? tanggal(k.mulai) : 'sekarang' }} – {{ k.berakhir ? tanggal(k.berakhir) : 'tanpa batas' }}</span>
              </td>
              <td class="px-3 py-3 text-right num">{{ k.stat30?.tayang ?? 0 }}<span v-if="k.maksTayang" class="block text-[10.5px] text-stone-400">dari {{ k.maksTayang }}</span></td>
              <td class="px-3 py-3 text-right num">{{ (k.stat30?.klik ?? 0) + (k.stat30?.klikUpgrade ?? 0) }}</td>
              <td class="px-3 py-3 text-right num">{{ k.prospek }}</td>
              <td class="px-3 py-3 text-right num font-semibold text-cam-ink">{{ rupiah(k.stat30?.nilai ?? 0) }}</td>
              <td class="px-5 py-3 text-right whitespace-nowrap space-x-3">
                <button type="button" class="font-semibold text-cam-orange hover:underline" @click="ubah(k)">Ubah</button>
                <button type="button" class="font-semibold text-stone-500 hover:underline" @click="alihAktif(k)">{{ k.aktif ? 'Matikan' : 'Nyalakan' }}</button>
                <a :href="k.laporan" class="font-semibold text-cam-orange hover:underline">Laporan</a>
                <a v-if="k.prospek" :href="k.unduhProspek" class="font-semibold text-cam-orange hover:underline">Prospek</a>
              </td>
            </tr>
            <tr v-if="!props.kampanye.length"><td colspan="8" class="px-5 py-4 text-stone-500">Belum ada kampanye — jalankan php artisan anggota:paket untuk promosi bawaan.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <p class="text-[11.5px] text-stone-500 leading-relaxed">
      Iklan hanya tampil untuk pengguna Bronze di mode Cloud, tidak pernah di halaman harga, pembayaran, langganan, cetak/ekspor,
      atau untuk pelanggan berbayar. Statistik hanya agregat harian tanpa data pribadi; prospek berisi kontak yang diketik
      sendiri oleh pengguna dengan persetujuan untuk diteruskan ke pengiklan.
    </p>
  </div>
</template>
