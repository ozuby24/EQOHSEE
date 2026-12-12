<script setup lang="ts">
/**
 * Admin → Akun Demo (PASANG Update 52).
 *
 * Buat tautan pendaftaran sekali pakai untuk prospek, salin, kirim lewat
 * WhatsApp atau surel. Alamat lengkapnya hanya tampil sekali sesudah
 * dibuat — server menyimpan sidiknya saja.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { propHalaman } from '../../halaman';
import Dialog from '../../Components/Dialog.vue';
import { useDialog } from '../../dialog';

const { dialog, tanya, batal, lanjut } = useDialog();

interface Tautan {
  id: number; catatan: string | null; status: 'aktif' | 'terpakai' | 'dicabut' | 'kedaluwarsa';
  dibuat: string; oleh: string | null; sampai: string; dipakai: string | null; pendaftar: string | null;
  tautanCabut: string | null;
}
interface Akun {
  id: number; perusahaan: string; bidang: string; pic: string; jabatan: string; email: string; kontak: string;
  modul: string[]; kebutuhan: string | null; status: 'aktif' | 'berakhir' | 'dibersihkan';
  daftar: string; berakhir: string; contoh: string | null;
  tautanPerpanjang: string | null; tautanAkhiri: string | null;
}

const props = propHalaman<{
  tautanBaru: { alamat: string; sampai: string; catatan: string | null } | null;
  aturan: { tautanJam: number; lamaHari: number; simpanHari: number; isiContoh: boolean };
  tautan: Tautan[];
  akun: Akun[];
  tautanBuat: string;
}>();

const form = useForm({ catatan: '' });
function buat() {
  form.post(props.tautanBuat, { preserveScroll: true, onSuccess: () => form.reset() });
}

const tersalin = ref(false);
async function salin(teks: string) {
  try {
    await navigator.clipboard.writeText(teks);
    tersalin.value = true;
    setTimeout(() => { tersalin.value = false; }, 2000);
  } catch { /* peramban tanpa izin papan klip: alamatnya tetap dapat dipilih manual */ }
}

async function kirim(url: string | null, judul: string, pesan: string, labelAksi: string, nada: 'utama' | 'bahaya' = 'bahaya') {
  if (!url) return;
  if (await tanya({ judul, pesan, labelAksi, nada })) router.post(url, {}, { preserveScroll: true });
}

const labelTautan: Record<Tautan['status'], string> = { aktif: 'Aktif', terpakai: 'Terpakai', dicabut: 'Dicabut', kedaluwarsa: 'Kedaluwarsa' };
const labelAkun: Record<Akun['status'], string> = { aktif: 'Aktif', berakhir: 'Berakhir', dibersihkan: 'Sandbox dibersihkan' };
const nada = (s: string) => (s === 'aktif' ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500');
</script>

<template>
  <Head title="Akun Demo" />

  <div class="space-y-5">
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Buat tautan pendaftaran demo</h3>
      <p class="text-[11.5px] text-stone-500 mt-1 max-w-3xl leading-relaxed">
        Tautan acak, berlaku {{ props.aturan.tautanJam }} jam dan hanya untuk satu pendaftar. Prospek mengisi data perusahaan dan
        membuat kata sandinya sendiri, lalu mendapat sandbox dengan semua modul selama {{ props.aturan.lamaHari }} hari
        <template v-if="props.aturan.isiContoh">berisi data contoh</template>. Sesudah itu akunnya tidak dapat masuk; sandbox-nya dibuang
        {{ props.aturan.simpanHari }} hari kemudian, data prospeknya tetap di daftar ini.
      </p>

      <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="buat">
        <label class="block grow max-w-md">
          <span class="block text-[12px] font-semibold text-cam-ink">Catatan <span class="font-normal text-stone-400">(opsional, hanya untuk admin)</span></span>
          <input v-model="form.catatan" type="text" maxlength="150" class="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]" placeholder="mis. PT Contoh, dari WhatsApp 12 Des">
        </label>
        <button type="submit" :disabled="form.processing"
                class="rounded-xl bg-cam-lime-deep px-4 py-2 text-[11.5px] font-bold text-white hover:brightness-95 transition disabled:opacity-40">
          Buat tautan
        </button>
      </form>

      <div v-if="props.tautanBaru" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
        <p class="text-[12px] font-semibold text-emerald-800">
          Tautan baru<template v-if="props.tautanBaru.catatan"> · {{ props.tautanBaru.catatan }}</template>, berlaku sampai {{ props.tautanBaru.sampai }}.
          Salin sekarang: alamat lengkapnya tidak dapat ditampilkan lagi.
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
          <input :value="props.tautanBaru.alamat" readonly class="grow min-w-[260px] rounded-xl border-emerald-200 bg-white font-mono text-[12px]" @focus="($event.target as HTMLInputElement).select()">
          <button type="button" class="rounded-xl border border-emerald-300 bg-white px-3 py-2 text-[11.5px] font-bold text-emerald-800" @click="salin(props.tautanBaru!.alamat)">
            {{ tersalin ? 'Tersalin' : 'Salin' }}
          </button>
        </div>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Prospek yang mendaftar</h3>
      </header>
      <div v-if="props.akun.length" class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-[12.5px]">
          <thead>
            <tr class="text-left text-stone-500">
              <th class="px-5 py-2 font-semibold">Perusahaan</th>
              <th class="px-3 py-2 font-semibold">PIC &amp; kontak</th>
              <th class="px-3 py-2 font-semibold">Minat &amp; kebutuhan</th>
              <th class="px-3 py-2 font-semibold">Masa akun</th>
              <th class="px-5 py-2 font-semibold text-right">Tindakan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100 align-top">
            <tr v-for="a in props.akun" :key="a.id">
              <td class="px-5 py-3">
                <div class="font-semibold text-cam-ink">{{ a.perusahaan }}</div>
                <div class="text-stone-500">{{ a.bidang }}</div>
              </td>
              <td class="px-3 py-3">
                <div class="text-cam-ink">{{ a.pic }} <span class="text-stone-500">· {{ a.jabatan }}</span></div>
                <div class="text-stone-500">{{ a.email }}</div>
                <div class="text-stone-500">{{ a.kontak }}</div>
              </td>
              <td class="px-3 py-3 max-w-[280px]">
                <div class="text-cam-ink">{{ a.modul.join(', ') || '—' }}</div>
                <div v-if="a.kebutuhan" class="text-stone-500 mt-1 whitespace-pre-line">{{ a.kebutuhan }}</div>
              </td>
              <td class="px-3 py-3">
                <span class="inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="nada(a.status)">{{ labelAkun[a.status] }}</span>
                <div class="text-stone-500 mt-1">Daftar {{ a.daftar }}</div>
                <div class="text-stone-500">Berakhir {{ a.berakhir }}</div>
                <div v-if="a.contoh === 'gagal'" class="text-amber-700 mt-1">Data contoh gagal dimuat</div>
              </td>
              <td class="px-5 py-3 text-right whitespace-nowrap">
                <button v-if="a.tautanPerpanjang" type="button" class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline"
                        @click="kirim(a.tautanPerpanjang, 'Perpanjang akun demo?', `Akun ${a.email} mendapat tambahan ${props.aturan.lamaHari} hari.`, 'Perpanjang', 'utama')">
                  Perpanjang {{ props.aturan.lamaHari }} hari
                </button>
                <button v-if="a.tautanAkhiri" type="button" class="ml-3 text-[11.5px] font-semibold text-red-600 hover:underline"
                        @click="kirim(a.tautanAkhiri, 'Akhiri akun demo sekarang?', `Akun ${a.email} langsung tidak dapat masuk lagi.`, 'Akhiri')">
                  Akhiri
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="px-5 py-6 text-[12.5px] text-stone-500">Belum ada prospek yang mendaftar.</p>
    </section>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 overflow-hidden">
      <header class="px-5 py-3.5 border-b border-stone-100">
        <h3 class="text-[13.5px] font-bold text-cam-ink">Tautan terakhir</h3>
      </header>
      <div v-if="props.tautan.length" class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-[12.5px]">
          <thead>
            <tr class="text-left text-stone-500">
              <th class="px-5 py-2 font-semibold">#</th>
              <th class="px-3 py-2 font-semibold">Catatan</th>
              <th class="px-3 py-2 font-semibold">Dibuat</th>
              <th class="px-3 py-2 font-semibold">Berlaku sampai</th>
              <th class="px-3 py-2 font-semibold">Pendaftar</th>
              <th class="px-5 py-2 font-semibold text-right">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="t in props.tautan" :key="t.id">
              <td class="px-5 py-2.5 text-stone-500">{{ t.id }}</td>
              <td class="px-3 py-2.5 text-cam-ink">{{ t.catatan || '—' }}</td>
              <td class="px-3 py-2.5 text-stone-500">{{ t.dibuat }}<template v-if="t.oleh"> · {{ t.oleh }}</template></td>
              <td class="px-3 py-2.5 text-stone-500">{{ t.sampai }}</td>
              <td class="px-3 py-2.5 text-stone-500">{{ t.pendaftar || '—' }}</td>
              <td class="px-5 py-2.5 text-right whitespace-nowrap">
                <span class="inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="nada(t.status)">{{ labelTautan[t.status] }}</span>
                <button v-if="t.tautanCabut" type="button" class="ml-3 text-[11.5px] font-semibold text-red-600 hover:underline"
                        @click="kirim(t.tautanCabut, `Cabut tautan demo #${t.id}?`, 'Tautan itu langsung tidak dapat dipakai untuk mendaftar.', 'Cabut')">
                  Cabut
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="px-5 py-6 text-[12.5px] text-stone-500">Belum ada tautan.</p>
    </section>

    <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
  </div>
</template>
