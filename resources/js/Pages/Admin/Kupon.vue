<script setup lang="ts">
/**
 * Kupon promo checkout EQOHSEE Cloud (PASANG Update 30).
 *
 * Potongan sekali pada tagihan langganan baru atau upgrade — tidak pernah
 * pada perpanjangan. Pemakaian dihitung dari tagihan yang masih hidup atau
 * sudah lunas; tagihan yang batal/kedaluwarsa mengembalikan kuotanya.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { rupiah, tanggal } from '../../anggota';
import { propHalaman } from '../../halaman';

interface Baris {
  id: number; kode: string; label: string; jenis: string; nilai: number; paket: string[] | null; siklus: string | null;
  maksPakai: number | null; maksPerWorkspace: number; mulai: string | null; berakhir: string | null;
  aktif: boolean; catatan: string | null; terpakai: number; lunas: number; potongan: number; tautanAktif: string;
}

const props = propHalaman<{
  kupon: Baris[];
  pilihan: { paket: { nilai: string; label: string }[] };
  tautan: { simpan: string; monetisasi: string };
}>();

const form = useForm({
  kode: '', jenis: 'persen', nilai: 20 as number | string, maks_potongan: '' as number | string,
  paket: [] as string[], siklus: '', maks_pakai: '' as number | string, maks_per_workspace: 1,
  mulai: '', berakhir: '', catatan: '',
});

function simpan() {
  form.transform((d) => ({
    ...d,
    maks_potongan: d.maks_potongan === '' ? null : d.maks_potongan,
    maks_pakai: d.maks_pakai === '' ? null : d.maks_pakai,
    siklus: d.siklus || null, mulai: d.mulai || null, berakhir: d.berakhir || null,
  })).post(props.tautan.simpan, { preserveScroll: true, onSuccess: () => form.reset() });
}

function alih(k: Baris) {
  router.post(k.tautanAktif, {}, { preserveScroll: true });
}

const kelas = 'mt-1 w-full rounded-xl border-stone-200 text-[12.5px]';
</script>

<template>
  <Head title="Kupon Promo" />

  <div class="space-y-5">
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 class="text-[14px] font-bold text-cam-ink">Buat kupon</h3>
          <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl leading-relaxed">
            Pelanggan memasukkan kodenya di checkout. Potongan dihitung dari subtotal sebelum PPN dan hanya berlaku sekali,
            pada tagihan langganan baru atau upgrade.
          </p>
        </div>
        <a :href="props.tautan.monetisasi" class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline">← Monetization Center</a>
      </div>

      <form class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="simpan">
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Kode</span>
          <input v-model="form.kode" type="text" maxlength="30" required :class="kelas + ' uppercase font-mono'" placeholder="HSE2026">
          <span v-if="form.errors.kode" class="block text-[11px] text-red-600 mt-1">{{ form.errors.kode }}</span>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Jenis potongan</span>
          <select v-model="form.jenis" :class="kelas">
            <option value="persen">Persen</option>
            <option value="nominal">Nominal (rupiah)</option>
          </select>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">{{ form.jenis === 'persen' ? 'Persen' : 'Rupiah' }}</span>
          <input v-model="form.nilai" type="number" min="1" :max="form.jenis === 'persen' ? 100 : undefined" required :class="kelas">
          <span v-if="form.errors.nilai" class="block text-[11px] text-red-600 mt-1">{{ form.errors.nilai }}</span>
        </label>
        <label v-if="form.jenis === 'persen'" class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Potongan maksimum <span class="font-normal text-stone-400">(opsional)</span></span>
          <input v-model="form.maks_potongan" type="number" min="1000" step="1000" :class="kelas" placeholder="mis. 500000">
        </label>

        <fieldset class="sm:col-span-2">
          <legend class="block text-[12px] font-semibold text-cam-ink">Paket <span class="font-normal text-stone-400">(kosong = semua)</span></legend>
          <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1.5">
            <label v-for="p in props.pilihan.paket" :key="p.nilai" class="inline-flex items-center gap-2 text-[12px] text-cam-ink">
              <input v-model="form.paket" type="checkbox" :value="p.nilai" class="rounded border-stone-300 text-cam-lime-deep">{{ p.label }}
            </label>
          </div>
        </fieldset>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Siklus</span>
          <select v-model="form.siklus" :class="kelas">
            <option value="">Bulanan &amp; tahunan</option>
            <option value="bulanan">Bulanan saja</option>
            <option value="tahunan">Tahunan saja</option>
          </select>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Kuota total <span class="font-normal text-stone-400">(kosong = tanpa batas)</span></span>
          <input v-model="form.maks_pakai" type="number" min="1" :class="kelas">
        </label>

        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Per workspace</span>
          <input v-model="form.maks_per_workspace" type="number" min="1" max="100" required :class="kelas">
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Mulai</span>
          <input v-model="form.mulai" type="date" :class="kelas">
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Berakhir</span>
          <input v-model="form.berakhir" type="date" :class="kelas">
          <span v-if="form.errors.berakhir" class="block text-[11px] text-red-600 mt-1">{{ form.errors.berakhir }}</span>
        </label>
        <label class="block">
          <span class="block text-[12px] font-semibold text-cam-ink">Catatan</span>
          <input v-model="form.catatan" type="text" maxlength="150" :class="kelas" placeholder="mis. webinar K3 November">
        </label>

        <div class="sm:col-span-2 lg:col-span-4">
          <button type="submit" :disabled="form.processing"
                  class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
            Buat kupon
          </button>
        </div>
      </form>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Daftar kupon</h3>
      </header>
      <div v-if="props.kupon.length" class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-[12.5px]">
          <thead>
            <tr class="text-left text-stone-500">
              <th class="px-5 py-2 font-semibold">Kode</th>
              <th class="px-3 py-2 font-semibold">Potongan</th>
              <th class="px-3 py-2 font-semibold">Berlaku</th>
              <th class="px-3 py-2 font-semibold text-right">Terpakai</th>
              <th class="px-3 py-2 font-semibold text-right">Lunas · potongan</th>
              <th class="px-5 py-2 font-semibold text-right">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="k in props.kupon" :key="k.id">
              <td class="px-5 py-2.5">
                <span class="font-mono font-bold text-cam-ink">{{ k.kode }}</span>
                <span v-if="k.catatan" class="block text-[11px] text-stone-500">{{ k.catatan }}</span>
              </td>
              <td class="px-3 py-2.5 text-cam-ink">{{ k.label }}</td>
              <td class="px-3 py-2.5 text-stone-600">
                {{ k.paket?.length ? k.paket.join(', ') : 'Semua paket' }}{{ k.siklus ? ` · ${k.siklus}` : '' }}
                <span class="block text-[11px] text-stone-500">
                  {{ k.mulai ? tanggal(k.mulai) : 'sekarang' }} – {{ k.berakhir ? tanggal(k.berakhir) : 'tanpa batas' }}
                </span>
              </td>
              <td class="px-3 py-2.5 text-right num">{{ k.terpakai }}{{ k.maksPakai ? ` / ${k.maksPakai}` : '' }}</td>
              <td class="px-3 py-2.5 text-right num">{{ k.lunas }} · {{ rupiah(k.potongan) }}</td>
              <td class="px-5 py-2.5 text-right">
                <button type="button" class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                        :class="k.aktif ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-stone-200 bg-stone-50 text-stone-500'"
                        :aria-label="k.aktif ? `Nonaktifkan kupon ${k.kode}` : `Aktifkan kupon ${k.kode}`" @click="alih(k)">
                  {{ k.aktif ? 'Aktif' : 'Nonaktif' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="px-5 py-4 text-[12.5px] text-stone-500">Belum ada kupon.</p>
    </section>
  </div>
</template>
