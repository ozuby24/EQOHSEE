<script setup lang="ts">
/**
 * Detail kontrak kerja PJP (CSMS, Update 79): kelayakan PJP, penilaian
 * risiko, syarat pra-kerja, kesiapan pekerja dari Miners, dan izin mulai
 * kerja. Alasan yang menahan izin dihitung server; halaman ini hanya
 * menggambarkannya.
 */
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Dialog from '../../Components/Dialog.vue';
import PjpNav from '../../Components/PjpNav.vue';
import PjpNavKontrak from '../../Components/PjpNavKontrak.vue';
import { useDialog } from '../../dialog';

type Syarat = {
  kunci: string; label: string; ket: string; wajib: boolean; otomatis: boolean; status: string; statusLabel: string;
  bukti: string | null; berlaku_sampai: string | null; sisaHari: number | null; kedaluwarsa: boolean;
  catatan: string | null; diperiksa: string | null; pemeriksa: string | null;
};
type Pekerja = {
  id: number; nama: string; jabatan: string | null; induksi: boolean; induksiKet: string;
  mcu: boolean; mcuKet: string; siap: boolean; catatan: string[];
};

const props = defineProps<{
  kontrak: {
    id: number; nomor: string; judul: string; pjp: string | null; pjpId: number; subkontraktor: string | null;
    lokasi: string | null; mulai: string | null; selesai: string | null; sisaMulai: number | null; sisaSelesai: number | null;
    status: string; statusLabel: string; tingkat: string; tingkatLabel: string;
    pjp_id: number; mnr_subkontraktor_id: number | null; lingkup: string | null; pengawas: string | null; pj_kontraktor: string | null;
    jumlah_pekerja: number | null; faktor: string[]; tingkatHitung: string; catatan: string | null; pencatat: string | null;
    izinPada: string | null; izinOleh: string | null; izinCatatan: string | null;
    dihentikanPada: string | null; dihentikanOleh: string | null; dihentikanAlasan: string | null; selesaiPada: string | null;
  };
  pjp: {
    id: number | null; nama: string | null; status: string | null; statusLabel: string | null;
    skor: number; kategori: string; layak: boolean; legalitas: { total: number; lengkap: number };
  };
  syarat: Syarat[];
  tenaga: { jumlah: number; siap: number; tanpaInduksi: number; tanpaMcu: number; baris: Pekerja[] } | null;
  gerbang: { boleh: boolean; alasan: string[] };
  bolehSetuju: boolean;
  pantau: {
    inspeksi: number; inspeksiTerakhir: string | null; skorTerakhir: number | null; inspeksiBerikut: string | null; sisaInspeksi: number | null;
    laporanKurang: number; bulanKurang: string[]; temuanTerbuka: number; temuanTerlambat: number;
    evaluasi: { total: number; peringkat: string; peringkatLabel: string; rekomendasiLabel: string; tanggal: string | null } | null;
  };
  opsi: {
    status: Record<string, string>; tingkat: Record<string, string>; statusSyarat: Record<string, string>;
    faktor: Array<{ kunci: string; label: string; bobot: number }>;
    pjp: Array<{ id: number; nama: string; status: string; skor: number; kategori: string; maks: string | null }>;
    subkontraktor: Array<{ id: number; nama: string }>;
  };
  tautan: Record<string, string>;
}>();

const { dialog, tanya, batal, lanjut } = useDialog();
const halaman = usePage();
const admin = computed(() => Boolean((halaman.props as any).pengguna?.admin));
const galat = computed<Record<string, string>>(() => ((halaman.props as any).errors ?? {}) as Record<string, string>);

const kartu = 'bg-white rounded-2xl shadow-card border border-stone-100 p-5';
const masukan = 'mt-1 w-full rounded-lg border-stone-200 text-[12px]';
const persen = (v: number) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(v) + '%';

const warnaTingkat: Record<string, string> = {
  rendah: 'bg-emerald-100 text-emerald-700', sedang: 'bg-amber-100 text-amber-800',
  tinggi: 'bg-orange-100 text-orange-700', kritis: 'bg-red-600 text-white',
};
const warnaStatus: Record<string, string> = {
  rencana: 'bg-stone-100 text-stone-600', mobilisasi: 'bg-sky-100 text-sky-700', berjalan: 'bg-emerald-100 text-emerald-700',
  dihentikan: 'bg-red-100 text-red-700', selesai: 'bg-violet-100 text-violet-700',
};
const warnaSyarat: Record<string, string> = {
  belum: 'bg-amber-100 text-amber-800', terpenuhi: 'bg-emerald-100 text-emerald-700', tidak_berlaku: 'bg-stone-100 text-stone-500',
};
const PERINGKAT: Record<string, number> = { rendah: 1, sedang: 2, tinggi: 3, kritis: 4 };

const praKerja = computed(() => ['rencana', 'mobilisasi'].includes(props.kontrak.status));
const wajib = computed(() => props.syarat.filter((s) => s.wajib));
const terpenuhi = computed(() => wajib.value.filter((s) => s.status === 'terpenuhi' && !s.kedaluwarsa).length);
const namaFaktor = (k: string) => props.opsi.faktor.find((f) => f.kunci === k)?.label ?? k;

/* ═══════════ syarat pra-kerja ═══════════ */

const aktifSyarat = ref<string | null>(null);
const fSyarat = useForm<any>({ kunci: '', status: 'terpenuhi', bukti: '', berlaku_sampai: '', catatan: '' });

function periksa(s: Syarat) {
  aktifSyarat.value = s.kunci;
  fSyarat.clearErrors();
  fSyarat.kunci = s.kunci;
  fSyarat.status = s.status === 'belum' ? 'terpenuhi' : s.status;
  fSyarat.bukti = s.bukti ?? '';
  fSyarat.berlaku_sampai = s.berlaku_sampai ?? '';
  fSyarat.catatan = s.catatan ?? '';
}
function simpanSyarat() {
  fSyarat.post(props.tautan.syarat, { preserveScroll: true, onSuccess: () => { aktifSyarat.value = null; } });
}

/* ═══════════ izin dan status ═══════════ */

const fMulai = useForm({ catatan: '' });
const fHenti = useForm({ alasan: '' });
const fLanjut = useForm({ tindakan: '' });

function mulai() { fMulai.post(props.tautan.mulai, { preserveScroll: true }); }
function hentikan() { fHenti.post(props.tautan.hentikan, { preserveScroll: true, onSuccess: () => fHenti.reset() }); }
function lanjutkan() { fLanjut.post(props.tautan.lanjutkan, { preserveScroll: true, onSuccess: () => fLanjut.reset() }); }
async function tutup() {
  if (!await tanya({ judul: 'Tutup kontrak ini sebagai selesai?', pesan: 'Kontrak yang selesai tidak dapat diubah lagi. Sesudahnya KTT atau admin mengisi evaluasi akhirnya.', labelAksi: 'Tutup kontrak' })) return;
  router.post(props.tautan.selesai, {}, { preserveScroll: true });
}
async function hapus() {
  if (!await tanya({ judul: `Hapus kontrak ${props.kontrak.nomor}?`, pesan: 'Seluruh catatan syarat pra-kerjanya ikut terhapus.', labelAksi: 'Hapus', nada: 'bahaya' })) return;
  router.delete(props.tautan.hapus);
}

/* ═══════════ ubah kontrak ═══════════ */

const bukaUbah = ref(false);
const fUbah = useForm<any>({
  pjp_id: props.kontrak.pjp_id, nomor: props.kontrak.nomor, judul: props.kontrak.judul, lokasi: props.kontrak.lokasi ?? '',
  mulai: props.kontrak.mulai ?? '', selesai: props.kontrak.selesai ?? '', jumlah_pekerja: props.kontrak.jumlah_pekerja ?? '',
  pengawas: props.kontrak.pengawas ?? '', pj_kontraktor: props.kontrak.pj_kontraktor ?? '',
  mnr_subkontraktor_id: props.kontrak.mnr_subkontraktor_id ?? '', lingkup: props.kontrak.lingkup ?? '',
  faktor: [...props.kontrak.faktor],
  tingkat_pilihan: PERINGKAT[props.kontrak.tingkat] > PERINGKAT[props.kontrak.tingkatHitung] ? props.kontrak.tingkat : '',
  catatan: props.kontrak.catatan ?? '',
});
function tingkatDari(faktor: string[]): string {
  const bobot = faktor.map((k) => props.opsi.faktor.find((f) => f.kunci === k)?.bobot ?? 0);
  const maks = bobot.length ? Math.max(...bobot) : 0;
  const tiga = bobot.filter((b) => b >= 3).length;
  const dua = bobot.filter((b) => b >= 2).length;
  if (maks >= 4 || tiga >= 3) return 'kritis';
  if (maks === 3 || dua >= 3) return 'tinggi';
  if (maks === 2) return 'sedang';
  return 'rendah';
}
const ubahHitung = computed(() => tingkatDari(fUbah.faktor));
function simpanUbah() {
  fUbah.put(props.tautan.ubah, { preserveScroll: true, onSuccess: () => { bukaUbah.value = false; } });
}
</script>

<template>
  <Head :title="`Kontrak ${kontrak.nomor}`" />

  <div class="space-y-5">
    <!-- Judul dan subjudul dicetak kop kerangka dari props `judul` dan `subjudul`. -->
    <PjpNav :tautan="tautan" aktif="kontrak" />

    <div class="flex flex-wrap items-center gap-2">
      <Link :href="tautan.kontrak" class="eq-btn-lain px-4 !flex-none">← Semua kontrak</Link>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaStatus[kontrak.status]">{{ kontrak.statusLabel }}</span>
      <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="warnaTingkat[kontrak.tingkat]">Risiko {{ kontrak.tingkatLabel }}</span>
      <span class="text-[12px] text-stone-500">{{ kontrak.mulai }}<span v-if="kontrak.selesai"> s.d. {{ kontrak.selesai }}</span><span v-if="kontrak.lokasi"> · {{ kontrak.lokasi }}</span></span>
      <button v-if="kontrak.status !== 'selesai'" type="button" class="ml-auto text-[12px] font-bold text-cam-orange-dark" @click="bukaUbah = !bukaUbah">{{ bukaUbah ? 'Batal ubah' : 'Ubah kontrak' }}</button>
    </div>

    <PjpNavKontrak :tautan="tautan" aktif="detail" />

    <!-- ═══════════ pemantauan (Update 80) ═══════════ -->
    <section v-if="!praKerja" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <Link :href="tautan.kontrakInspeksi" :class="kartu" class="block hover:border-stone-300">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Inspeksi lapangan</p>
        <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ pantau.inspeksi }}</p>
        <p class="text-[11px]" :class="(pantau.sisaInspeksi ?? 0) < 0 ? 'font-bold text-red-700' : 'text-stone-500'">
          <template v-if="pantau.sisaInspeksi !== null && pantau.sisaInspeksi < 0">Terlambat {{ Math.abs(pantau.sisaInspeksi) }} hari</template>
          <template v-else-if="pantau.inspeksiBerikut">Berikutnya paling lambat {{ pantau.inspeksiBerikut }}</template>
          <template v-else>Terakhir {{ pantau.inspeksiTerakhir ?? 'belum pernah' }}</template>
        </p>
      </Link>
      <Link :href="tautan.kontrakInspeksi" :class="kartu" class="block hover:border-stone-300">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Temuan terbuka</p>
        <p class="mt-1 text-[22px] font-extrabold" :class="pantau.temuanTerlambat ? 'text-red-700' : 'text-cam-ink'">{{ pantau.temuanTerbuka }}</p>
        <p class="text-[11px]" :class="pantau.temuanTerlambat ? 'font-bold text-red-700' : 'text-stone-500'">{{ pantau.temuanTerlambat }} lewat tenggat</p>
      </Link>
      <Link :href="tautan.kontrakKinerja" :class="kartu" class="block hover:border-stone-300">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Laporan bulanan</p>
        <p class="mt-1 text-[22px] font-extrabold" :class="pantau.laporanKurang ? 'text-amber-700' : 'text-cam-ink'">{{ pantau.laporanKurang ? pantau.laporanKurang + ' kurang' : 'Lengkap' }}</p>
        <p class="text-[11px] text-stone-500">{{ pantau.bulanKurang.length ? pantau.bulanKurang.slice(-2).join(', ') : 'tidak ada bulan yang tertunggak' }}</p>
      </Link>
      <Link :href="tautan.kontrakEvaluasi" :class="kartu" class="block hover:border-stone-300">
        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Evaluasi akhir</p>
        <template v-if="pantau.evaluasi">
          <p class="mt-1 text-[22px] font-extrabold text-cam-ink">{{ pantau.evaluasi.total.toLocaleString('id-ID') }} <span class="text-[12px]">{{ pantau.evaluasi.peringkatLabel }}</span></p>
          <p class="text-[11px] text-stone-500">{{ pantau.evaluasi.rekomendasiLabel }}</p>
        </template>
        <template v-else>
          <p class="mt-1 text-[22px] font-extrabold" :class="kontrak.status === 'selesai' ? 'text-amber-700' : 'text-stone-300'">{{ kontrak.status === 'selesai' ? 'Belum' : '—' }}</p>
          <p class="text-[11px] text-stone-500">{{ kontrak.status === 'selesai' ? 'Isi evaluasi akhirnya' : 'Diisi sesudah kontrak ditutup' }}</p>
        </template>
      </Link>
    </section>

    <!-- ═══════════ izin mulai kerja ═══════════ -->
    <section v-if="praKerja" :class="kartu" class="border-l-4" :style="{ borderLeftColor: gerbang.boleh ? '#10b981' : '#f59e0b' }">
      <h2 class="text-[14px] font-bold text-cam-ink">Izin mulai kerja</h2>
      <template v-if="gerbang.boleh">
        <p class="mt-1 text-[12px] text-emerald-700">PJP layak untuk tingkat risiko ini dan seluruh syarat wajib terpenuhi.</p>
        <form v-if="bolehSetuju" class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="mulai">
          <input v-model="fMulai.catatan" type="text" maxlength="1000" placeholder="Catatan izin, mis. pengawasan langsung pada minggu pertama" aria-label="Catatan izin" class="rounded-lg border-stone-200 text-[12px]">
          <button class="eq-btn-utama" :disabled="fMulai.processing">Terbitkan izin mulai kerja</button>
        </form>
        <p v-else class="mt-2 text-[12px] text-stone-500">Izin mulai kerja diterbitkan oleh KTT atau admin.</p>
      </template>
      <template v-else>
        <p class="mt-1 text-[12px] text-stone-600">{{ gerbang.alasan.length }} hal masih menahan izin mulai kerja:</p>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-[12px] text-amber-800">
          <li v-for="a in gerbang.alasan" :key="a">{{ a }}</li>
        </ul>
      </template>
      <p v-if="galat.gerbang" class="mt-2 text-[11.5px] text-red-600">{{ galat.gerbang }}</p>
    </section>

    <section v-else-if="kontrak.status === 'berjalan'" :class="kartu" class="border-l-4" style="border-left-color: #10b981">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-[14px] font-bold text-cam-ink">Pekerjaan berjalan</h2>
          <p class="mt-1 text-[12px] text-stone-600">Izin terakhir {{ kontrak.izinPada }} oleh {{ kontrak.izinOleh ?? '—' }}.</p>
          <p v-if="kontrak.izinCatatan" class="text-[12px] text-stone-500">{{ kontrak.izinCatatan }}</p>
        </div>
        <button v-if="bolehSetuju" type="button" class="eq-btn-lain px-4 !flex-none" @click="tutup">Tutup kontrak (selesai)</button>
      </div>
      <form class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="hentikan">
        <input v-model="fHenti.alasan" type="text" required maxlength="1000" placeholder="Alasan menghentikan pekerjaan, mis. pekerja tanpa APD di tepi highwall" aria-label="Alasan penghentian" class="rounded-lg border-stone-200 text-[12px]">
        <button class="rounded-xl bg-red-600 px-4 py-2 text-[12px] font-bold text-white" :disabled="fHenti.processing">Hentikan pekerjaan</button>
      </form>
      <p class="mt-1 text-[11px] text-stone-400">Siapa pun boleh menghentikan pekerjaan yang tidak aman. Melanjutkannya hanya oleh KTT atau admin.</p>
      <p v-if="fHenti.errors.alasan" class="mt-1 text-[11.5px] text-red-600">{{ fHenti.errors.alasan }}</p>
    </section>

    <section v-else-if="kontrak.status === 'dihentikan'" class="rounded-2xl border border-red-100 bg-red-50 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-[14px] font-bold text-red-700">Pekerjaan dihentikan</h2>
          <p class="mt-1 text-[12px] text-stone-700">Sejak {{ kontrak.dihentikanPada }} oleh {{ kontrak.dihentikanOleh ?? '—' }}.</p>
          <p class="text-[12px] text-stone-600">{{ kontrak.dihentikanAlasan }}</p>
        </div>
        <button v-if="bolehSetuju" type="button" class="eq-btn-lain px-4 !flex-none" @click="tutup">Tutup kontrak (selesai)</button>
      </div>
      <template v-if="bolehSetuju">
        <ul v-if="!gerbang.boleh" class="mt-3 list-disc space-y-1 pl-5 text-[12px] text-amber-800">
          <li v-for="a in gerbang.alasan" :key="a">{{ a }}</li>
        </ul>
        <form class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]" @submit.prevent="lanjutkan">
          <input v-model="fLanjut.tindakan" type="text" required maxlength="1000" placeholder="Tindakan perbaikan yang sudah diperiksa" aria-label="Tindakan perbaikan" class="rounded-lg border-stone-200 text-[12px]">
          <button class="eq-btn-utama" :disabled="fLanjut.processing || !gerbang.boleh">Lanjutkan pekerjaan</button>
        </form>
        <p v-if="fLanjut.errors.tindakan" class="mt-1 text-[11.5px] text-red-600">{{ fLanjut.errors.tindakan }}</p>
      </template>
      <p v-else class="mt-2 text-[12px] text-stone-500">Pekerjaan dilanjutkan oleh KTT atau admin sesudah tindakan perbaikannya diperiksa.</p>
    </section>

    <section v-else class="rounded-2xl border border-violet-100 bg-violet-50 p-5">
      <h2 class="text-[14px] font-bold text-violet-700">Kontrak selesai</h2>
      <p class="mt-1 text-[12px] text-stone-600">Ditutup {{ kontrak.selesaiPada ?? '—' }}.</p>
    </section>
    <p v-if="galat.status" class="text-[11.5px] text-red-600">{{ galat.status }}</p>

    <!-- ═══════════ ubah kontrak ═══════════ -->
    <section v-if="bukaUbah" :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Ubah kontrak</h2>
      <form class="mt-3 grid gap-4 lg:grid-cols-2" @submit.prevent="simpanUbah">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Perusahaan jasa (PJP)
            <select v-model="fUbah.pjp_id" required :disabled="!praKerja" :class="masukan">
              <option v-for="p in opsi.pjp" :key="p.id" :value="p.id">{{ p.nama }} · {{ persen(p.skor) }} ({{ p.kategori }})</option>
            </select>
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Nomor kontrak / PO
            <input v-model="fUbah.nomor" type="text" required maxlength="60" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Nama pekerjaan
            <input v-model="fUbah.judul" type="text" required maxlength="200" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Mulai
            <input v-model="fUbah.mulai" type="date" required :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Selesai
            <input v-model="fUbah.selesai" type="date" :min="fUbah.mulai || undefined" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Lokasi
            <input v-model="fUbah.lokasi" type="text" maxlength="150" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Rencana jumlah pekerja
            <input v-model="fUbah.jumlah_pekerja" type="number" min="1" max="5000" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Pengawas pemberi kerja
            <input v-model="fUbah.pengawas" type="text" maxlength="120" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600">Pengawas K3 kontraktor
            <input v-model="fUbah.pj_kontraktor" type="text" maxlength="120" :class="masukan">
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Pekerja dari Miners (subkontraktor)
            <select v-model="fUbah.mnr_subkontraktor_id" :class="masukan">
              <option value="">Tidak ditautkan</option>
              <option v-for="s in opsi.subkontraktor" :key="s.id" :value="s.id">{{ s.nama }}</option>
            </select>
          </label>
          <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Lingkup pekerjaan
            <textarea v-model="fUbah.lingkup" rows="3" maxlength="3000" :class="masukan" />
          </label>
        </div>
        <div class="space-y-3">
          <fieldset>
            <legend class="text-[11.5px] font-semibold text-stone-600">Faktor bahaya pekerjaan</legend>
            <div class="mt-1 grid gap-1.5 sm:grid-cols-2">
              <label v-for="f in opsi.faktor" :key="f.kunci" class="flex items-start gap-2 rounded-lg border border-stone-100 px-2.5 py-1.5 text-[11.5px] text-stone-700">
                <input v-model="fUbah.faktor" type="checkbox" :value="f.kunci" class="mt-0.5 rounded border-stone-300">
                <span class="flex-1">{{ f.label }}</span>
                <span class="rounded bg-stone-100 px-1.5 text-[10px] font-bold text-stone-500">{{ f.bobot }}</span>
              </label>
            </div>
          </fieldset>
          <p class="text-[12px] text-stone-600">Hasil penilaian:
            <span class="ml-1 rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[ubahHitung]">{{ opsi.tingkat[ubahHitung] }}</span>
          </p>
          <label class="block text-[11.5px] font-semibold text-stone-600">Naikkan tingkat (opsional)
            <select v-model="fUbah.tingkat_pilihan" :class="masukan">
              <option value="">Ikuti hasil penilaian</option>
              <option v-for="(label, t) in opsi.tingkat" :key="t" :value="t" :disabled="PERINGKAT[t] <= PERINGKAT[ubahHitung]">{{ label }}</option>
            </select>
          </label>
          <label class="block text-[11.5px] font-semibold text-stone-600">Catatan
            <textarea v-model="fUbah.catatan" rows="2" maxlength="3000" :class="masukan" />
          </label>
          <p v-for="(e, k) in fUbah.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
          <button class="eq-btn-utama w-full" :disabled="fUbah.processing">Simpan perubahan</button>
        </div>
      </form>
    </section>

    <div class="grid gap-5 lg:grid-cols-3">
      <!-- ═══════════ kelayakan PJP ═══════════ -->
      <section :class="kartu">
        <h2 class="text-[13px] font-bold text-cam-ink">Kelayakan PJP</h2>
        <Link v-if="pjp.id" :href="tautan.pjpDetail" class="mt-1 block text-[13px] font-bold text-cam-orange-dark hover:underline">{{ pjp.nama }}</Link>
        <p class="text-[11.5px] text-stone-500">{{ pjp.statusLabel }}</p>
        <p class="mt-3 text-[28px] font-extrabold" :class="pjp.layak ? 'text-emerald-600' : 'text-red-600'">{{ persen(pjp.skor) }}</p>
        <p class="text-[12px] text-stone-600">Skor prakualifikasi SMKP, kategori <b>{{ pjp.kategori }}</b>.</p>
        <p class="mt-2 text-[12px]" :class="pjp.layak ? 'text-emerald-700' : 'text-red-700'">
          {{ pjp.layak ? 'Layak' : 'Belum layak' }} untuk pekerjaan berisiko {{ kontrak.tingkatLabel }}.
        </p>
        <p class="mt-2 text-[12px]" :class="pjp.legalitas.lengkap < pjp.legalitas.total ? 'text-amber-700' : 'text-stone-600'">
          Dokumen legalitas {{ pjp.legalitas.lengkap }} dari {{ pjp.legalitas.total }} lengkap.
        </p>
        <Link :href="tautan.checklist" class="mt-3 inline-block text-[12px] font-bold text-cam-orange-dark hover:underline">Buka checklist persyaratan →</Link>
      </section>

      <!-- ═══════════ penilaian risiko ═══════════ -->
      <section :class="kartu" class="lg:col-span-2">
        <h2 class="text-[13px] font-bold text-cam-ink">Penilaian risiko pekerjaan</h2>
        <p class="mt-1 text-[12px] text-stone-600">
          Hasil hitung dari faktor bahaya: <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[kontrak.tingkatHitung]">{{ opsi.tingkat[kontrak.tingkatHitung] }}</span>
          <template v-if="kontrak.tingkat !== kontrak.tingkatHitung">
            · dinaikkan penilai menjadi <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="warnaTingkat[kontrak.tingkat]">{{ kontrak.tingkatLabel }}</span>
          </template>
        </p>
        <div class="mt-3 flex flex-wrap gap-1.5">
          <span v-for="f in kontrak.faktor" :key="f" class="rounded-full border border-stone-200 bg-stone-50 px-2.5 py-1 text-[11px] text-stone-700">{{ namaFaktor(f) }}</span>
          <span v-if="!kontrak.faktor.length" class="text-[12px] text-stone-400">Tidak ada faktor bahaya yang dipilih.</span>
        </div>
        <dl class="mt-4 grid gap-x-6 gap-y-2 text-[12px] sm:grid-cols-2">
          <div><dt class="text-stone-400">Lingkup</dt><dd class="text-stone-700 whitespace-pre-line">{{ kontrak.lingkup || '—' }}</dd></div>
          <div><dt class="text-stone-400">Pengawas pemberi kerja</dt><dd class="text-stone-700">{{ kontrak.pengawas || '—' }}</dd></div>
          <div><dt class="text-stone-400">Pengawas K3 kontraktor</dt><dd class="text-stone-700">{{ kontrak.pj_kontraktor || '—' }}</dd></div>
          <div><dt class="text-stone-400">Rencana jumlah pekerja</dt><dd class="text-stone-700">{{ kontrak.jumlah_pekerja ?? '—' }}</dd></div>
          <div><dt class="text-stone-400">Dicatat oleh</dt><dd class="text-stone-700">{{ kontrak.pencatat || '—' }}</dd></div>
          <div v-if="kontrak.catatan"><dt class="text-stone-400">Catatan</dt><dd class="text-stone-700">{{ kontrak.catatan }}</dd></div>
        </dl>
      </section>
    </div>

    <!-- ═══════════ syarat pra-kerja ═══════════ -->
    <section :class="kartu">
      <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h2 class="text-[14px] font-bold text-cam-ink">Syarat pra-kerja</h2>
          <p class="text-[11.5px] text-stone-500">Butir wajib ditentukan tingkat risiko dan faktor bahayanya. Butir anjuran tidak menahan izin.</p>
        </div>
        <p class="text-[12px] font-bold" :class="terpenuhi === wajib.length ? 'text-emerald-700' : 'text-amber-700'">{{ terpenuhi }} dari {{ wajib.length }} butir wajib terpenuhi</p>
      </div>

      <ul class="mt-3 divide-y divide-stone-100">
        <li v-for="s in syarat" :key="s.kunci" class="py-3">
          <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
              <p class="text-[12.5px] font-semibold text-stone-800">
                {{ s.label }}
                <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-bold" :class="s.wajib ? 'bg-red-50 text-red-700' : 'bg-stone-100 text-stone-500'">{{ s.wajib ? 'Wajib' : 'Anjuran' }}</span>
                <span v-if="s.otomatis" class="ml-1 rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold text-sky-700">Otomatis dari Miners</span>
              </p>
              <p class="text-[11.5px] text-stone-500">{{ s.ket }}</p>
              <p v-if="s.bukti" class="mt-1 text-[11.5px] text-stone-700">Bukti: {{ s.bukti }}</p>
              <p v-if="s.berlaku_sampai" class="text-[11.5px]" :class="s.kedaluwarsa ? 'text-red-700' : (s.sisaHari !== null && s.sisaHari <= 14 ? 'text-amber-700' : 'text-stone-500')">
                Berlaku s.d. {{ s.berlaku_sampai }}{{ s.sisaHari !== null ? (s.sisaHari < 0 ? ` (lewat ${Math.abs(s.sisaHari)} hari)` : ` (${s.sisaHari} hari lagi)`) : '' }}
              </p>
              <p v-if="s.catatan" class="text-[11.5px] text-stone-500">{{ s.catatan }}</p>
              <p v-if="s.diperiksa" class="text-[10.5px] text-stone-400">Diperiksa {{ s.diperiksa }} oleh {{ s.pemeriksa ?? '—' }}</p>
            </div>
            <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="s.kedaluwarsa ? 'bg-red-100 text-red-700' : warnaSyarat[s.status]">{{ s.kedaluwarsa ? 'Kedaluwarsa' : s.statusLabel }}</span>
            <button v-if="!s.otomatis && kontrak.status !== 'selesai'" type="button" class="text-[12px] font-bold text-cam-orange-dark" @click="periksa(s)">Periksa</button>
          </div>

          <form v-if="aktifSyarat === s.kunci" class="mt-3 grid gap-3 rounded-xl border border-stone-100 bg-stone-50 p-3 sm:grid-cols-2" @submit.prevent="simpanSyarat">
            <label class="text-[11.5px] font-semibold text-stone-600">Hasil pemeriksaan
              <select v-model="fSyarat.status" :class="masukan">
                <option v-for="(label, k) in opsi.statusSyarat" :key="k" :value="k" :disabled="k === 'tidak_berlaku' && s.wajib">{{ label }}</option>
              </select>
            </label>
            <label class="text-[11.5px] font-semibold text-stone-600">Berlaku sampai (bila ada)
              <input v-model="fSyarat.berlaku_sampai" type="date" :class="masukan">
            </label>
            <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Bukti
              <input v-model="fSyarat.bukti" type="text" maxlength="200" placeholder="Nomor dokumen, tanggal rapat, atau nama berkas" :class="masukan">
            </label>
            <label class="text-[11.5px] font-semibold text-stone-600 sm:col-span-2">Catatan
              <input v-model="fSyarat.catatan" type="text" maxlength="1000" :class="masukan">
            </label>
            <div class="sm:col-span-2">
              <p v-for="(e, k) in fSyarat.errors" :key="k" class="text-[11px] text-red-600">{{ e }}</p>
              <div class="mt-1 flex gap-3">
                <button class="eq-btn-utama px-5 !flex-none" :disabled="fSyarat.processing">Simpan</button>
                <button type="button" class="text-[12px] text-stone-500" @click="aktifSyarat = null">Batal</button>
              </div>
            </div>
          </form>
        </li>
      </ul>
    </section>

    <!-- ═══════════ tenaga kerja dari Miners ═══════════ -->
    <section :class="kartu">
      <h2 class="text-[14px] font-bold text-cam-ink">Kesiapan pekerja</h2>
      <template v-if="tenaga">
        <p class="text-[11.5px] text-stone-500">Pekerja aktif subkontraktor <b>{{ kontrak.subkontraktor }}</b> di Miners: induksi sah dan MCU berlaku dengan hasil layak.</p>
        <p class="mt-2 text-[12.5px] font-bold" :class="tenaga.jumlah && tenaga.siap === tenaga.jumlah ? 'text-emerald-700' : 'text-amber-700'">{{ tenaga.siap }} dari {{ tenaga.jumlah }} pekerja siap</p>
        <div v-if="tenaga.baris.length" class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[640px] text-left text-[12px]">
            <thead class="text-[10.5px] uppercase tracking-wide text-stone-400">
              <tr class="border-b border-stone-100"><th class="py-2 pr-3">Nama</th><th class="py-2 pr-3">Jabatan</th><th class="py-2 pr-3">Induksi</th><th class="py-2 pr-3">MCU</th><th class="py-2">Keadaan</th></tr>
            </thead>
            <tbody>
              <tr v-for="p in tenaga.baris" :key="p.id" class="border-b border-stone-50">
                <td class="py-2 pr-3 font-semibold text-stone-700">{{ p.nama }}</td>
                <td class="py-2 pr-3 text-stone-500">{{ p.jabatan ?? '—' }}</td>
                <td class="py-2 pr-3" :class="p.induksi ? 'text-emerald-700' : 'text-red-700'">{{ p.induksiKet }}</td>
                <td class="py-2 pr-3" :class="p.mcu ? 'text-emerald-700' : 'text-red-700'">{{ p.mcuKet }}</td>
                <td class="py-2">
                  <span class="rounded-full px-2 py-0.5 text-[10.5px] font-bold" :class="p.siap ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'">{{ p.siap ? 'Siap' : 'Belum siap' }}</span>
                  <template v-if="p.siap">
                    <p v-for="c in p.catatan" :key="c" class="mt-0.5 text-[11px] text-amber-700">{{ c }}</p>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="mt-2 text-[12px] text-stone-400">Belum ada pekerja aktif terdaftar di bawah subkontraktor ini pada Miners.</p>
      </template>
      <p v-else class="mt-1 text-[12px] text-stone-500">Kontrak ini belum menunjuk subkontraktor Miners, sehingga syarat induksi dan MCU diisi tangan. Pilih subkontraktornya lewat Ubah kontrak supaya keduanya diperiksa otomatis per pekerja.</p>
    </section>

    <div v-if="admin" class="text-right">
      <button type="button" class="text-[12px] text-stone-400 hover:text-red-600" @click="hapus">Hapus kontrak</button>
    </div>
  </div>

  <Dialog v-bind="dialog" @batal="batal" @lanjut="lanjut" />
</template>
