<script setup lang="ts">
/**
 * Matriks APD per jabatan (Update 81): identifikasi kebutuhan APD,
 * Permenakertrans PER.08/MEN/VII/2010 Pasal 7 ayat (2) huruf a.
 *
 * Tiap sel menyatakan satu jenis APD menurut Pasal 3: wajib (dengan
 * jumlahnya) atau dipakai bila bahayanya ada (dengan keterangan
 * kapan). Matriks bawaan bersama dipakai sampai perusahaan menyimpan
 * matriksnya sendiri untuk jabatan itu.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ApdNav from '../../Components/ApdNav.vue';

type Sel = { sifat: string; jumlah: number; keterangan: string | null };
type Jabatan = { id: number; nama: string; pekerja: number; sumber: 'bersama' | 'sendiri' | null; sel: Record<string, Sel> };
type Jenis = { kunci: string; nama: string; contoh: string };

const props = defineProps<{
  jabatan: Jabatan[];
  jenis: Jenis[];
  stok: Record<string, number>;
  opsi: { sifat: Array<{ nilai: string; label: string }> };
  bolehUbah: boolean;
  tautan: Record<string, string>;
}>();

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'w-full rounded-lg border-stone-200 text-[12px]';
const angka = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v);

const saring = ref<'semua' | 'berpekerja' | 'kosong'>('berpekerja');
const tampak = computed(() => props.jabatan.filter((j) =>
  saring.value === 'semua' ? true : saring.value === 'berpekerja' ? j.pekerja > 0 : Object.keys(j.sel).length === 0));

const dibuka = ref<Jabatan | null>(null);
const form = useForm<{ sel: Record<string, { sifat: string; jumlah: number | string; keterangan: string }> }>({ sel: {} });

function buka(j: Jabatan) {
  dibuka.value = j;
  form.clearErrors();
  form.sel = Object.fromEntries(props.jenis.map((x) => [x.kunci, {
    sifat: j.sel[x.kunci]?.sifat ?? '',
    jumlah: j.sel[x.kunci]?.jumlah ?? 1,
    keterangan: j.sel[x.kunci]?.keterangan ?? '',
  }]));
}

function simpan() {
  if (!dibuka.value) return;
  form.post(props.tautan.simpan.replace('__ID__', String(dibuka.value.id)), {
    preserveScroll: true,
    onSuccess: () => { dibuka.value = null; },
  });
}

const galat = (kunci: string, bagian: string) => (form.errors as Record<string, string>)[`sel.${kunci}.${bagian}`];
const jumlahWajib = (j: Jabatan) => Object.values(j.sel).filter((s) => s.sifat === 'wajib').length;
</script>

<template>
  <Head title="Matriks APD" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <ApdNav :tautan="tautan" aktif="matriks" />

    <section :class="kartu">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-[11.5px] text-stone-500">
          <span class="font-bold text-stone-700">W</span> wajib dipakai selama bekerja, angkanya jumlah yang dipegang.
          <span class="font-bold text-stone-700">K</span> dipakai bila bahayanya ada (mis. bekerja di ketinggian, dekat air, atau di area bising).
          Pekerja dihitung kurang hanya untuk APD wajib.
        </p>
        <select v-model="saring" aria-label="Saring jabatan" class="rounded-lg border-stone-200 text-[12px]">
          <option value="berpekerja">Jabatan berpekerja aktif</option>
          <option value="kosong">Belum bermatriks</option>
          <option value="semua">Semua jabatan</option>
        </select>
      </div>

      <p v-if="!tampak.length" class="mt-3 text-[12px] text-stone-400">Tidak ada jabatan pada saringan ini. Daftar jabatan diatur di Master Miners.</p>
      <div v-else class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[980px] text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wide text-stone-400">
              <th class="py-2 pr-3">Jabatan</th>
              <th v-for="x in jenis" :key="x.kunci" class="px-1 py-2 text-center" :title="x.contoh">{{ x.nama }}</th>
              <th class="py-2 pl-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="j in tampak" :key="j.id" class="border-t border-stone-100" :class="dibuka?.id === j.id ? 'bg-stone-50' : ''">
              <td class="py-2 pr-3">
                <span class="font-bold text-cam-ink">{{ j.nama }}</span>
                <span class="block text-[10.5px] text-stone-500">
                  {{ j.pekerja }} pekerja aktif ·
                  <template v-if="j.sumber === 'sendiri'">matriks perusahaan</template>
                  <template v-else-if="j.sumber === 'bersama'">bawaan bersama</template>
                  <span v-else class="font-bold text-amber-700">belum ada matriks</span>
                </span>
              </td>
              <td v-for="x in jenis" :key="x.kunci" class="px-1 py-2 text-center">
                <span v-if="j.sel[x.kunci]?.sifat === 'wajib'" class="inline-block min-w-[30px] rounded bg-emerald-100 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700" :title="j.sel[x.kunci].keterangan ?? 'Wajib'">W{{ j.sel[x.kunci].jumlah > 1 ? ' ×' + j.sel[x.kunci].jumlah : '' }}</span>
                <span v-else-if="j.sel[x.kunci]?.sifat === 'kondisional'" class="inline-block min-w-[30px] rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-bold text-sky-700" :title="j.sel[x.kunci].keterangan ?? ''">K</span>
                <span v-else class="text-stone-300">·</span>
              </td>
              <td class="py-2 pl-2 text-right">
                <button v-if="bolehUbah" type="button" class="text-[11.5px] font-bold text-cam-orange-dark hover:underline" @click="buka(j)">{{ Object.keys(j.sel).length ? 'Ubah' : 'Isi' }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ═══════════ penyunting satu jabatan ═══════════ -->
    <section v-if="dibuka" :class="kartu">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-[14px] font-bold text-cam-ink">Kebutuhan APD · {{ dibuka.nama }}</h2>
        <button type="button" class="text-[11.5px] font-bold text-stone-500 hover:underline" @click="dibuka = null">Tutup</button>
      </div>
      <p v-if="dibuka.sumber === 'bersama'" class="mt-1 text-[11.5px] text-amber-700">Jabatan ini memakai matriks bawaan bersama. Menyimpan membuat matriks milik perusahaan untuk jabatan ini; bawaan bersama tidak berubah.</p>
      <p class="mt-1 text-[11.5px] text-stone-500">Kosongkan sifat untuk jenis yang tidak dibutuhkan. Jumlah wajib dipakai untuk menghitung kekurangan, mis. 2 pasang sarung tangan.</p>

      <form class="mt-3 space-y-2" @submit.prevent="simpan">
        <div v-for="x in jenis" :key="x.kunci" class="grid items-start gap-2 rounded-xl border border-stone-100 p-3 md:grid-cols-[220px_200px_90px_1fr]">
          <div>
            <p class="text-[12px] font-bold text-cam-ink">{{ x.nama }}</p>
            <p class="text-[10.5px] text-stone-500">{{ x.contoh }} · stok {{ angka(stok[x.kunci] ?? 0) }}</p>
          </div>
          <select v-model="form.sel[x.kunci].sifat" :aria-label="`Sifat ${x.nama}`" :class="masukan">
            <option value="">Tidak dibutuhkan</option>
            <option v-for="s in opsi.sifat" :key="s.nilai" :value="s.nilai">{{ s.label }}</option>
          </select>
          <input v-model="form.sel[x.kunci].jumlah" type="number" min="1" max="20" :disabled="form.sel[x.kunci].sifat !== 'wajib'" :aria-label="`Jumlah ${x.nama}`" :class="masukan" />
          <div>
            <input v-model="form.sel[x.kunci].keterangan" type="text" maxlength="200" :disabled="!form.sel[x.kunci].sifat"
                   :placeholder="form.sel[x.kunci].sifat === 'kondisional' ? 'Kapan dipakai, mis. bekerja di ketinggian lebih dari 1,8 m' : 'Keterangan atau spesifikasi (pilihan)'"
                   :aria-label="`Keterangan ${x.nama}`" :class="masukan" />
            <p v-if="galat(x.kunci, 'keterangan')" class="mt-1 text-[11px] text-red-700">{{ galat(x.kunci, 'keterangan') }}</p>
            <p v-if="galat(x.kunci, 'jumlah')" class="mt-1 text-[11px] text-red-700">{{ galat(x.kunci, 'jumlah') }}</p>
          </div>
        </div>
        <div class="flex items-center gap-3 pt-1">
          <button type="submit" class="rounded-lg bg-cam-ink px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50" :disabled="form.processing">Simpan matriks</button>
          <span class="text-[11px] text-stone-500">{{ jumlahWajib(dibuka) }} jenis wajib sebelum diubah.</span>
        </div>
      </form>
    </section>
  </div>
</template>
