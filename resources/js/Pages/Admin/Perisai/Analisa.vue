<script setup lang="ts">
/**
 * Perisai Akun (Update 88): analisa satu akun — asal akun, lokasi IP,
 * perangkat, riwayat masuk, aksi — dan karantina atau pelepasannya.
 */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Dialog from '../../../Components/Dialog.vue';
import { useDialog } from '../../../dialog';
const { dialog, tanya, batal, lanjut } = useDialog();

interface Lokasi {
  negara: string | null;
  namaNegara: string | null;
  wilayah: string | null;
  kota: string | null;
  jaringan: string | null;
  lintang: number | null;
  bujur: number | null;
  pusatData: boolean;
}

interface BarisIp {
  ip: string;
  lokal: boolean;
  lokasi: Lokasi | null;
  masuk: number;
  gagal: number;
  aksi: number;
  perangkat: string[];
  pertama: string | null;
  terakhir: string | null;
}

const props = defineProps<{
  judul: string;
  subjudul: string;
  akun: {
    id: number; nama: string; email: string; admin: boolean; aktif: boolean;
    dibuat: string | null; masukTerakhir: string | null; terverifikasi: boolean;
    karantina: { sejak: string | null; alasan: string | null; oleh: string | null } | null;
  };
  hasil: {
    asal: string;
    pernahAdmin: boolean;
    ip: BarisIp[];
    masuk: { waktu: string | null; peristiwa: string; ip: string | null; perangkat: string }[];
    aksi: { waktu: string | null; modul: string; aksi: string; detail: string; ip: string | null }[];
    modul: Record<string, number>;
    tanda: string[];
    skor: number;
    tingkat: [string, string];
    lokasiNyala: boolean;
  };
  sandiBaru: { untuk: string; sandi: string } | null;
  tautan: { kembali: string; karantina: string; lepas: string };
}>();

const halaman = usePage<any>();
const galat = computed<Record<string, string>>(() => halaman.props.errors ?? {});

const form = useForm({
  alasan: props.hasil.tanda.length ? 'Akun tidak dikenal: ' + props.hasil.tanda.join(' ') : '',
});
const lepasForm = useForm({});

async function karantinakan() {
  if (!await tanya(`Karantina ${props.akun.email} sekarang?\n\nAkun keluar dari semua sesi dan tidak dapat masuk lagi sampai dilepas superadmin.`)) return;
  form.post(props.tautan.karantina, { preserveScroll: true });
}

async function lepas() {
  if (!await tanya(`Lepas karantina ${props.akun.email}?\n\nPeran dan status dikembalikan seperti sebelum karantina, dengan sandi baru.`)) return;
  lepasForm.post(props.tautan.lepas, { preserveScroll: true });
}

const nada: Record<string, string> = {
  tinggi: 'bg-red-50 text-red-700',
  sedang: 'bg-cam-lime-soft text-cam-lime-deep',
  rendah: 'bg-stone-100 text-stone-700',
};

function tanggal(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '–';
}

function tempat(l: Lokasi | null): string {
  if (!l) return 'Belum diketahui';
  return [l.namaNegara, l.wilayah, l.kota].filter(Boolean).join(' · ');
}

function peta(l: Lokasi): string {
  return `https://www.openstreetmap.org/?mlat=${l.lintang}&mlon=${l.bujur}#map=10/${l.lintang}/${l.bujur}`;
}
</script>

<template>
  <Head :title="judul" />

  <div class="space-y-5">
    <div class="flex justify-end">
      <Link :href="tautan.kembali" class="btn-garis">Perisai Akun</Link>
    </div>

    <div v-if="sandiBaru"
         class="rounded-2xl border border-stone-200 bg-stone-100 px-5 py-4 text-[12px] text-stone-800 leading-relaxed">
      Karantina dilepas. Sandi baru untuk {{ sandiBaru.untuk }}:
      <code class="ml-1 font-mono font-bold text-cam-ink">{{ sandiBaru.sandi }}</code>
      — catat sekarang, sandi ini tidak ditampilkan lagi.
    </div>

    <div v-if="galat.alasan"
         class="rounded-2xl border border-red-100 bg-red-50 px-5 py-4 text-[12.5px] text-red-700 leading-relaxed">
      {{ galat.alasan }}
    </div>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
          <div class="text-[14px] font-bold text-cam-ink">{{ akun.nama }}</div>
          <div class="text-[11.5px] text-stone-600">{{ akun.email }}</div>
          <div class="mt-2 flex flex-wrap gap-1.5 text-[10.5px] font-bold">
            <span v-if="akun.karantina" class="rounded-md px-1.5 py-0.5 bg-red-50 text-red-700">Dikarantina</span>
            <span v-else class="rounded-md px-1.5 py-0.5 bg-stone-100 text-stone-700">{{ akun.aktif ? 'Aktif' : 'Nonaktif' }}</span>
            <span v-if="hasil.pernahAdmin" class="rounded-md px-1.5 py-0.5 bg-cam-lime-soft text-cam-lime-deep">Administrator</span>
            <span class="rounded-md px-1.5 py-0.5" :class="nada[hasil.tingkat[1]]">Risiko {{ hasil.tingkat[0] }} · {{ hasil.skor }}</span>
          </div>
        </div>
        <div class="text-[11px] text-stone-600 text-right">
          Dibuat {{ tanggal(akun.dibuat) }}<br>
          Masuk terakhir {{ tanggal(akun.masukTerakhir) }}<br>
          Surel {{ akun.terverifikasi ? 'terverifikasi' : 'belum terverifikasi' }}
        </div>
      </div>

      <h3 class="text-[12.5px] font-bold text-cam-ink mt-4 mb-1">Asal akun</h3>
      <p class="text-[12px] text-stone-700 leading-relaxed">{{ hasil.asal }}</p>

      <h3 class="text-[12.5px] font-bold text-cam-ink mt-4 mb-1">Tanda bahaya</h3>
      <ul v-if="hasil.tanda.length" class="list-disc pl-5 text-[12px] text-stone-700 leading-relaxed">
        <li v-for="t in hasil.tanda" :key="t">{{ t }}</li>
      </ul>
      <p v-else class="text-[12px] text-stone-600">Tidak ada tanda bahaya dari jejak yang tercatat.</p>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <template v-if="akun.karantina">
        <h3 class="text-[14px] font-bold text-cam-ink mb-1">Dalam karantina</h3>
        <p class="text-[12px] text-stone-700 leading-relaxed mb-3">
          Sejak {{ tanggal(akun.karantina.sejak) }} oleh {{ akun.karantina.oleh }}. Alasan: {{ akun.karantina.alasan }}
        </p>
        <button type="button" @click="lepas" :disabled="lepasForm.processing" class="btn-garis">Lepas karantina</button>
      </template>
      <template v-else>
        <h3 class="text-[14px] font-bold text-cam-ink mb-1">Karantina akun ini</h3>
        <p class="text-[11.5px] text-stone-600 leading-relaxed mb-3">
          Akun keluar dari semua sesi, tidak dapat masuk, diturunkan dari administrator, dan sandinya diganti acak.
          Administrator tidak dapat mengaktifkannya lagi dari Kelola Pengguna; hanya superadmin yang melepasnya dari sini.
          Data yang pernah dibuatnya tidak dihapus.
        </p>
        <form @submit.prevent="karantinakan" class="flex flex-wrap items-end gap-2.5">
          <label class="block">
            <span class="block text-[11.5px] font-semibold text-cam-ink">Alasan</span>
            <input v-model="form.alasan" type="text" required maxlength="480" autocomplete="off"
                   class="mt-1 w-96 max-w-full rounded-xl border-stone-200 text-[12.5px]">
          </label>
          <button type="submit" :disabled="form.processing || form.alasan.length < 5"
                  class="rounded-xl border border-red-200 px-4 py-2 text-[11.5px] font-bold text-red-700 hover:bg-red-50 transition disabled:opacity-40">
            Karantina
          </button>
        </form>
      </template>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-1">Dari mana akun ini masuk · {{ hasil.ip.length }} alamat</h3>
      <p class="text-[11.5px] text-stone-600 leading-relaxed mb-3.5">
        Lokasi dari alamat IP adalah perkiraan dari ipinfo.io: tepat untuk negara, sering meleset untuk kota, dan
        menunjuk lokasi server bila orangnya memakai VPN.
        <template v-if="!hasil.lokasiNyala"> Pencarian lokasi sedang dimatikan (PERISAI_LOKASI=false).</template>
      </p>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wider text-stone-600 border-b border-stone-200">
              <th class="py-2 pr-3 font-bold">Alamat</th>
              <th class="py-2 pr-3 font-bold">Perkiraan lokasi</th>
              <th class="py-2 pr-3 font-bold">Jaringan</th>
              <th class="py-2 pr-3 font-bold">Masuk / gagal / aksi</th>
              <th class="py-2 pr-3 font-bold">Perangkat</th>
              <th class="py-2 font-bold">Terakhir</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in hasil.ip" :key="r.ip" class="border-b border-stone-100 last:border-0">
              <td class="py-2 pr-3 font-mono text-[11.5px] text-cam-ink">{{ r.ip }}</td>
              <td class="py-2 pr-3 text-stone-700">
                <template v-if="r.lokal">Jaringan lokal</template>
                <template v-else>
                  <span :class="r.lokasi?.negara && r.lokasi.negara !== 'ID' ? 'font-bold text-red-700' : ''">{{ tempat(r.lokasi) }}</span>
                  <a v-if="r.lokasi && r.lokasi.lintang !== null" :href="peta(r.lokasi)" target="_blank" rel="noopener"
                     class="ml-1.5 text-[11px] font-semibold text-cam-lime-deep hover:underline">peta</a>
                </template>
              </td>
              <td class="py-2 pr-3 text-stone-700">
                {{ r.lokasi?.jaringan ?? '–' }}
                <span v-if="r.lokasi?.pusatData" class="ml-1 rounded-md px-1.5 py-0.5 text-[10px] font-bold bg-red-50 text-red-700">Pusat data / VPN</span>
              </td>
              <td class="py-2 pr-3 text-stone-700">{{ r.masuk }} / {{ r.gagal }} / {{ r.aksi }}</td>
              <td class="py-2 pr-3 text-stone-700">{{ r.perangkat.join(', ') || '–' }}</td>
              <td class="py-2 text-stone-600">{{ tanggal(r.terakhir) }}</td>
            </tr>
            <tr v-if="!hasil.ip.length">
              <td colspan="6" class="py-3 text-stone-600">Belum ada alamat IP tercatat untuk akun ini.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Apa yang dilakukan</h3>
      <div v-if="Object.keys(hasil.modul).length" class="flex flex-wrap gap-1.5 mb-3">
        <span v-for="(n, m) in hasil.modul" :key="m" class="rounded-md px-1.5 py-0.5 text-[10.5px] font-bold bg-stone-100 text-stone-700">{{ m }} · {{ n }}</span>
      </div>
      <div class="overflow-x-auto max-h-96 overflow-y-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wider text-stone-600 border-b border-stone-200">
              <th class="py-2 pr-3 font-bold">Waktu</th>
              <th class="py-2 pr-3 font-bold">Modul</th>
              <th class="py-2 pr-3 font-bold">Aksi</th>
              <th class="py-2 font-bold">Alamat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(a, i) in hasil.aksi" :key="i" class="border-b border-stone-100 last:border-0">
              <td class="py-2 pr-3 text-stone-600">{{ tanggal(a.waktu) }}</td>
              <td class="py-2 pr-3 text-stone-700">{{ a.modul }}</td>
              <td class="py-2 pr-3 text-stone-700">{{ a.aksi }}<span v-if="a.detail" class="text-stone-600"> · {{ a.detail }}</span></td>
              <td class="py-2 font-mono text-[11.5px] text-cam-ink">{{ a.ip ?? '–' }}</td>
            </tr>
            <tr v-if="!hasil.aksi.length">
              <td colspan="4" class="py-3 text-stone-600">Tidak ada aksi tercatat atas nama akun ini.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink mb-3">Riwayat masuk</h3>
      <div class="overflow-x-auto max-h-96 overflow-y-auto">
        <table class="w-full text-[12px]">
          <thead>
            <tr class="text-left text-[10.5px] uppercase tracking-wider text-stone-600 border-b border-stone-200">
              <th class="py-2 pr-3 font-bold">Waktu</th>
              <th class="py-2 pr-3 font-bold">Peristiwa</th>
              <th class="py-2 pr-3 font-bold">Alamat</th>
              <th class="py-2 font-bold">Perangkat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(m, i) in hasil.masuk" :key="i" class="border-b border-stone-100 last:border-0">
              <td class="py-2 pr-3 text-stone-600">{{ tanggal(m.waktu) }}</td>
              <td class="py-2 pr-3 text-stone-700">{{ m.peristiwa }}</td>
              <td class="py-2 pr-3 font-mono text-[11.5px] text-cam-ink">{{ m.ip ?? '–' }}</td>
              <td class="py-2 text-stone-700">{{ m.perangkat }}</td>
            </tr>
            <tr v-if="!hasil.masuk.length">
              <td colspan="4" class="py-3 text-stone-600">Belum ada catatan masuk untuk akun ini.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
