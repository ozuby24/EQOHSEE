<script setup lang="ts">
/**
 * Rincian satu jalan backup (Update 67): garis waktu tahap, isi arsip
 * ringkas, SHA-256, status tiap salinan, galat lengkap, dan aksi
 * unduh, simpan permanen, hapus.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import InputSandi from '../../../Components/InputSandi.vue';
import Dialog from '../../../Components/Dialog.vue';
import { useDialog } from '../../../dialog';
import { propHalaman } from '../../../halaman';

const props = propHalaman<{
  jalan: {
    kode: string; profil: string; profilLabel: string; pemicu: string; status: string; tahap: string | null; persen: number;
    waktu: string | null; ukuran: string | null; durasi: string | null; berkas: number | null; permanen: boolean; lokal: boolean;
    salinan: { tujuan: string; jenis: string | null; status: string; cocok: boolean | null; galat: string | null; ukuran: string | null }[];
    log: { w: string | null; p: string }[]; sha256: string | null; commit: string | null; sumber: string | null; db: string | null;
    manifest: { jumlah: number; baris: Record<string, number>; env: boolean; folder: Record<string, { jumlah: number; byte: number }> } | null;
    pemulai: string | null; galat: string | null; mulai: string | null; selesai: string | null;
  };
}>();

const j = computed(() => props.jalan);
const label: Record<string, string> = { sukses: 'Sukses', sebagian: 'Sebagian', gagal: 'Gagal', berjalan: 'Berjalan', antri: 'Mengantre', dibatalkan: 'Dibatalkan' };
const nada = (s: string) => (s === 'sukses' ? 'bg-emerald-100 text-emerald-800' : s === 'sebagian' ? 'bg-amber-100 text-amber-800' : s === 'gagal' ? 'bg-red-100 text-red-700' : 'bg-sky-100 text-sky-800');
const mb = (b: number) => (b >= 1073741824 ? (b / 1073741824).toFixed(1) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');

const { dialog, tanya, batal, lanjut } = useDialog();
const hapusForm = useForm({ sandi_akun: '' });
const bukaHapus = ref(false);
async function hapus() {
  if (!(await tanya({
    judul: 'Hapus arsip backup ini?',
    pesan: 'Arsip lokal dan seluruh salinannya di Google Drive atau bucket dihapus permanen.',
    labelAksi: 'Hapus arsip',
    nada: 'bahaya',
  }))) return;
  hapusForm.delete(`/admin/backup/${j.value.kode}`, { preserveScroll: true, onSuccess: () => { bukaHapus.value = false; hapusForm.reset(); } });
}
function togglePermanen() {
  router.patch(`/admin/backup/${j.value.kode}/simpan`, {}, { preserveScroll: true });
}

let pengatur: number | undefined;
onMounted(() => {
  if (j.value.status === 'antri' || j.value.status === 'berjalan') {
    pengatur = window.setInterval(() => router.reload({ preserveScroll: true } as any), 4000);
  }
});
onBeforeUnmount(() => window.clearInterval(pengatur));
</script>

<template>
  <Head :title="'Backup ' + j.kode" />

  <div class="space-y-5">
    <Link href="/admin/backup" class="text-[12px] font-semibold text-cam-lime-deep hover:underline">← Kembali ke Backup Data</Link>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="nada(j.status)">{{ label[j.status] ?? j.status }}</span>
          <h3 class="mt-2 text-[15px] font-bold text-cam-ink">{{ j.profilLabel }} · {{ j.waktu }}</h3>
          <p class="text-[11.5px] text-stone-500 mt-0.5">Pemicu {{ j.pemicu }}<template v-if="j.pemulai"> oleh {{ j.pemulai }}</template> · kode <span class="font-mono">{{ j.kode }}</span></p>
        </div>
        <div class="flex flex-wrap gap-2">
          <a v-if="j.lokal" :href="`/admin/backup/${j.kode}/unduh`" class="eq-btn-utama text-[12px]">Unduh arsip</a>
          <button v-if="j.status === 'sukses' || j.status === 'sebagian'" type="button" class="eq-btn-lain text-[12px]" @click="togglePermanen">
            {{ j.permanen ? 'Lepas simpan permanen' : 'Simpan permanen' }}
          </button>
          <button v-if="!['antri', 'berjalan'].includes(j.status)" type="button" class="eq-btn-tolak text-[12px]" @click="bukaHapus = !bukaHapus">Hapus</button>
        </div>
      </div>

      <div v-if="j.status === 'antri' || j.status === 'berjalan'" class="mt-4">
        <div class="flex justify-between text-[12px] text-sky-800"><span>{{ j.tahap }}</span><span class="num">{{ j.persen }}%</span></div>
        <div class="mt-1.5 h-2 rounded-full bg-sky-100 overflow-hidden"><div class="h-full bg-sky-500" :style="{ width: j.persen + '%' }" /></div>
      </div>

      <p v-if="j.galat" class="mt-4 rounded-xl border border-red-200 bg-red-50/70 p-3 text-[12.5px] text-red-800 whitespace-pre-line">{{ j.galat }}</p>

      <form v-if="bukaHapus" class="mt-4 rounded-xl border border-red-200 bg-red-50/40 p-4 space-y-2" @submit.prevent="hapus">
        <p class="text-[12.5px] text-red-900">Arsip lokal dan seluruh salinannya di Google Drive atau bucket akan dihapus. Tindakan ini tidak dapat dibatalkan.</p>
        <label class="block text-[12px] font-semibold text-cam-ink">Sandi akun Anda
          <InputSandi v-model="hapusForm.sandi_akun" kelas="mt-1 w-full rounded-xl border-stone-200 text-[12.5px]" autocomplete="current-password" required label="Sandi akun" />
        </label>
        <p v-if="hapusForm.errors.sandi_akun" class="text-[11.5px] text-red-600">{{ hapusForm.errors.sandi_akun }}</p>
        <button type="submit" class="eq-btn-tolak text-[12px]" :disabled="hapusForm.processing">Hapus arsip ini</button>
      </form>
    </section>

    <div class="grid gap-5 lg:grid-cols-3">
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Ringkasan</h3>
        <dl class="mt-3 grid grid-cols-[auto,1fr] gap-x-4 gap-y-1.5 text-[12.5px]">
          <dt class="text-stone-500">Ukuran arsip</dt><dd class="num">{{ j.ukuran ?? '–' }}</dd>
          <dt class="text-stone-500">Ukuran sumber</dt><dd class="num">{{ j.sumber ?? '–' }}</dd>
          <dt class="text-stone-500">Dump basis data</dt><dd class="num">{{ j.db ?? '–' }}</dd>
          <dt class="text-stone-500">Jumlah berkas</dt><dd class="num">{{ j.berkas ?? '–' }}</dd>
          <dt class="text-stone-500">Durasi</dt><dd>{{ j.durasi ?? '–' }}</dd>
          <dt class="text-stone-500">Mulai</dt><dd>{{ j.mulai ?? '–' }}</dd>
          <dt class="text-stone-500">Selesai</dt><dd>{{ j.selesai ?? '–' }}</dd>
          <dt class="text-stone-500">Commit</dt><dd class="font-mono text-[11.5px]">{{ j.commit ? j.commit.slice(0, 10) : '–' }}</dd>
          <dt class="text-stone-500">.env</dt><dd>{{ j.manifest?.env ? 'ikut, terenkripsi' : 'tidak ikut' }}</dd>
        </dl>
        <p v-if="j.sha256" class="mt-3 text-[11px] text-stone-500 break-all">SHA-256 <span class="font-mono">{{ j.sha256 }}</span></p>
      </section>

      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Salinan</h3>
        <ul class="mt-3 space-y-2.5 text-[12.5px]">
          <li v-for="s in j.salinan" :key="s.tujuan">
            <div class="flex items-center gap-2">
              <i class="h-2.5 w-2.5 rounded-full" :class="s.status === 'sukses' ? 'bg-emerald-500' : s.status === 'gagal' ? 'bg-red-500' : 'bg-stone-300'" />
              <b class="text-cam-ink">{{ s.tujuan }}</b><span class="text-stone-500">{{ s.status }}</span>
            </div>
            <p class="pl-[18px] text-[11px] text-stone-500">
              {{ s.ukuran ?? '' }}<template v-if="s.cocok === true"> · checksum cocok</template><template v-else-if="s.cocok === false"> · checksum TIDAK cocok</template>
            </p>
            <p v-if="s.galat" class="pl-[18px] text-[11px] text-red-600">{{ s.galat }}</p>
          </li>
          <li v-if="!j.salinan.length" class="text-stone-400">Belum ada salinan.</li>
        </ul>
      </section>

      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Isi arsip</h3>
        <table v-if="j.manifest" class="mt-3 w-full text-[12px]">
          <tbody>
            <tr v-for="(v, k) in j.manifest.folder" :key="k" class="border-b border-stone-50">
              <td class="py-1 font-mono text-[11px] break-all">{{ k }}</td><td class="py-1 text-right num">{{ v.jumlah }}</td><td class="py-1 pl-2 text-right num text-stone-500">{{ mb(v.byte) }}</td>
            </tr>
          </tbody>
        </table>
        <template v-if="j.manifest && Object.keys(j.manifest.baris).length">
          <p class="mt-3 text-[11.5px] font-semibold text-stone-600">Baris tabel utama</p>
          <p class="text-[11.5px] text-stone-500"><span v-for="(n, t) in j.manifest.baris" :key="t" class="mr-3">{{ t }} {{ n }}</span></p>
        </template>
        <p v-if="!j.manifest" class="mt-3 text-[12px] text-stone-400">Belum ada manifest.</p>
      </section>
    </div>

    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <h3 class="text-[14px] font-bold text-cam-ink">Garis waktu tahap</h3>
      <ol class="mt-3 space-y-1.5 text-[12.5px]">
        <li v-for="(l, i) in j.log" :key="i" class="flex gap-3"><span class="text-stone-400 whitespace-nowrap num">{{ l.w }}</span><span>{{ l.p }}</span></li>
        <li v-if="!j.log.length" class="text-stone-400">Belum ada catatan.</li>
      </ol>
    </section>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
