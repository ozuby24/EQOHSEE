<script setup lang="ts">
/**
 * Administrasi › Sistem & Keamanan › Backup Data (PASANG Update 71).
 *
 * Satu pertanyaan dijawab di layar pertama: apakah data aman hari ini?
 * Enam angka di atas, lalu grafik ukuran dan durasi, kesehatan tiap
 * tujuan, kalender 30 hari, jadwal, dan riwayat. Restore tidak ada di
 * sini: hanya `php artisan backup:pulihkan` di server.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { propHalaman } from '../../../halaman';

interface Salinan { tujuan: string; jenis: string | null; status: string; cocok: boolean | null; galat: string | null; ukuran: string | null }
interface Baris {
  kode: string; profil: string; profilLabel: string; pemicu: string; status: string; tahap: string | null; persen: number;
  waktu: string | null; ukuran: string | null; durasi: string | null; berkas: number | null; permanen: boolean; lokal: boolean; salinan: Salinan[];
}
interface Tujuan {
  id: number; jenis: string; jenisLabel: string; nama: string; aktif: boolean; status: string; pesan: string | null; akun: string | null;
  diuji: string | null; terakhir: string | null; jumlah: number;
  kuota: { terpakai: string | null; batas: string | null; persen: number | null } | null;
}

const props = propHalaman<{
  ringkas: {
    terakhir: { kode: string; status: string; tahap: string | null; persen: number; profil: string; waktu: string | null } | null;
    umurJam: number | null; ambangJam: number; ukuran: number | null; ukuranTeks: string | null; selisihPersen: number | null;
    suksesPersen: number | null; jalanJadwal: number; salinanLuar: string[];
    ujiPulih: { waktu: string; kode: string; lulus: boolean; pesan: string } | null;
  };
  seri: { kode: string; tanggal: string; mb: number; menit: number; berkas: number | null }[];
  kalender: { tanggal: string; label: string; status: string | null; jumlah: number }[];
  tujuan: Tujuan[];
  jadwal: { id: number; nama: string; profil: string; ekspresi_cron: string; aktif: boolean; terakhir: string | null; berikutnya: string | null }[];
  riwayat: { baris: Baris[]; halaman: { kini: number; akhir: number; total: number; tautan: { label: string; url: string | null; aktif: boolean }[] } };
  saring: { status: string; profil: string };
  kondisi: { siap: boolean; mailer: boolean; berjalan: boolean; aesDidukung: boolean; disk: { sisa: string | null; total: string | null; persen: number | null } };
}>();

const form = useForm({ profil: 'penuh' });
function jalankan() {
  form.post('/admin/backup/jalankan', { preserveScroll: true, onSuccess: () => mulaiPantau() });
}

/* ── progres langsung ── */
const progres = ref<{ status: string; tahap: string | null; persen: number } | null>(null);
let pengatur: number | undefined;
const aktif = computed(() => {
  const t = props.ringkas.terakhir;
  return t && (t.status === 'antri' || t.status === 'berjalan') ? t : null;
});
function mulaiPantau() {
  window.clearInterval(pengatur);
  if (!aktif.value) return;
  const kode = aktif.value.kode;
  pengatur = window.setInterval(async () => {
    try {
      const r = await fetch(`/admin/backup/${kode}/status`, { headers: { Accept: 'application/json' } });
      if (!r.ok) return;
      const d = await r.json();
      progres.value = d;
      if (d.selesai) {
        window.clearInterval(pengatur);
        router.reload({ preserveScroll: true } as any);
      }
    } catch { /* jaringan putus sesaat: coba lagi pada putaran berikutnya */ }
  }, 3000);
}
watch(aktif, () => mulaiPantau());

/* ── KPI ── */
type Nada = 'baik' | 'ingat' | 'gawat' | 'netral';
const label: Record<string, string> = { sukses: 'Sukses', sebagian: 'Sebagian', gagal: 'Gagal', berjalan: 'Berjalan', antri: 'Mengantre', dibatalkan: 'Dibatalkan' };
const nadaStatus = (s: string | null | undefined): Nada => (s === 'sukses' ? 'baik' : s === 'sebagian' ? 'ingat' : s === 'gagal' ? 'gawat' : 'netral');

const kpi = computed(() => {
  const r = props.ringkas;
  const umur = r.umurJam;
  return [
    { label: 'Status jalan terakhir', angka: r.terakhir ? label[r.terakhir.status] ?? r.terakhir.status : 'Belum ada', catatan: r.terakhir?.waktu ?? 'belum pernah berjalan', nada: nadaStatus(r.terakhir?.status) },
    { label: 'Umur backup penuh sukses', angka: umur === null ? 'Belum ada' : umur < 1 ? '< 1 jam' : `${umur} jam`, catatan: `merah bila lewat ${r.ambangJam} jam`, nada: (umur === null || umur > r.ambangJam ? 'gawat' : 'baik') as Nada },
    { label: 'Ukuran arsip penuh terakhir', angka: r.ukuranTeks ?? '–', catatan: r.selisihPersen === null ? 'belum ada pembanding' : `${r.selisihPersen > 0 ? '+' : ''}${r.selisihPersen}% dari sebelumnya`, nada: (r.selisihPersen !== null && Math.abs(r.selisihPersen) > 30 ? 'ingat' : 'netral') as Nada },
    { label: 'Tingkat sukses 30 hari', angka: r.suksesPersen === null ? '–' : `${r.suksesPersen}%`, catatan: `${r.jalanJadwal} jalan terjadwal, target 98%`, nada: (r.suksesPersen === null ? 'netral' : r.suksesPersen >= 98 ? 'baik' : 'gawat') as Nada },
    { label: 'Salinan di luar VPS', angka: r.salinanLuar.length ? r.salinanLuar.join(', ') : 'Tidak ada', catatan: 'dari backup penuh terakhir', nada: (r.salinanLuar.length ? 'baik' : 'gawat') as Nada },
    { label: 'Uji pulih terakhir', angka: r.ujiPulih ? (r.ujiPulih.lulus ? 'Lulus' : 'Gagal') : 'Belum pernah', catatan: r.ujiPulih ? new Date(r.ujiPulih.waktu).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : 'berjalan otomatis tiap tanggal 1', nada: (r.ujiPulih ? (r.ujiPulih.lulus ? 'baik' : 'gawat') : 'ingat') as Nada },
  ];
});
const kelasNada: Record<Nada, string> = {
  baik: 'border-emerald-200 bg-emerald-50/50',
  ingat: 'border-amber-200 bg-amber-50/60',
  gawat: 'border-red-200 bg-red-50/60',
  netral: 'border-stone-200 bg-white',
};
const titik: Record<string, string> = { ok: 'bg-emerald-500', belum: 'bg-stone-300', galat: 'bg-red-500', perlu_hubung: 'bg-red-500' };
const warnaKalender = (s: string | null) => (s === 'sukses' ? 'bg-emerald-400' : s === 'sebagian' ? 'bg-amber-400' : s === 'gagal' ? 'bg-red-500' : 'bg-stone-200');
const lencana = (s: string) =>
  s === 'sukses' ? 'bg-emerald-100 text-emerald-800' : s === 'sebagian' ? 'bg-amber-100 text-amber-800' : s === 'gagal' ? 'bg-red-100 text-red-700'
    : s === 'berjalan' || s === 'antri' ? 'bg-sky-100 text-sky-800' : 'bg-stone-100 text-stone-600';

const peringatan = computed(() => {
  const k = props.kondisi;
  const out: string[] = [];
  if (!k.siap) out.push('Sandi arsip belum diatur, jadi belum ada backup yang berjalan. Atur di Pengaturan Backup.');
  if (!k.aesDidukung) out.push('Ekstensi zip PHP di server ini tidak mendukung AES-256. Perbarui paket php-zip/libzip.');
  if (!k.mailer) out.push('Mailer masih "log": pemberitahuan backup gagal tidak akan terkirim lewat surel. Isi MAIL_* di .env.');
  for (const t of props.tujuan) if (t.status === 'perlu_hubung') out.push(`${t.nama} perlu dihubungkan ulang di Pengaturan Backup.`);
  return out;
});

/* ── saringan riwayat ── */
const saring = ref({ ...props.saring });
function terapkan() {
  router.get('/admin/backup', Object.fromEntries(Object.entries(saring.value).filter(([, v]) => v)), { preserveScroll: true, preserveState: true });
}
function togglePermanen(b: Baris) {
  router.patch(`/admin/backup/${b.kode}/simpan`, {}, { preserveScroll: true });
}

/* ── grafik ── */
const kanvas = ref<HTMLCanvasElement | null>(null);
let grafik: any = null;
function gambar() {
  const siap = (window as any).eqChartSiap;
  if (typeof siap !== 'function' || !kanvas.value || !props.seri.length) return;
  siap(() => {
    const C = (window as any).Chart;
    if (!C || !kanvas.value) return;
    grafik?.destroy();
    const d = props.seri;
    grafik = new C(kanvas.value, {
      type: 'bar',
      data: {
        labels: d.map((x) => x.tanggal),
        datasets: [
          { label: 'Ukuran arsip (MB)', data: d.map((x) => x.mb), backgroundColor: 'rgba(120,113,108,.45)', borderRadius: 4, maxBarThickness: 22, yAxisID: 'y' },
          { type: 'line', label: 'Durasi (menit)', data: d.map((x) => x.menit), borderColor: '#13806B', backgroundColor: '#13806B', pointRadius: 2, borderWidth: 1.5, tension: 0.25, yAxisID: 'y1' },
        ],
      },
      options: {
        responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        scales: {
          y: { beginAtZero: true, title: { display: true, text: 'MB' } },
          y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'menit' } },
        },
        plugins: {
          tooltip: { callbacks: { footer: (x: any[]) => { const it = d[x[0]?.dataIndex ?? 0]; return it?.berkas ? `${it.berkas} berkas · ${it.kode}` : ''; } } },
        },
      },
    });
  });
}
onMounted(() => { nextTick(gambar); mulaiPantau(); });
watch(() => props.seri, () => nextTick(gambar));
onBeforeUnmount(() => { grafik?.destroy(); window.clearInterval(pengatur); });
</script>

<template>
  <Head title="Backup Data" />

  <div class="space-y-5">
    <div v-if="peringatan.length" class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-[12.5px] text-amber-900 space-y-1">
      <p v-for="(p, i) in peringatan" :key="i">{{ p }}</p>
    </div>

    <!-- Aksi -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
          <h3 class="text-[14px] font-bold text-cam-ink">Apakah data aman hari ini?</h3>
          <p class="text-[11.5px] text-stone-500 mt-1 max-w-2xl leading-relaxed">
            Arsip ZIP AES-256 berisi basis data, seluruh berkas unggahan, dan .env terenkripsi. Salinan dikirim ke tujuan yang aktif;
            pemulihan hanya lewat <span class="font-mono">php artisan backup:pulihkan</span> di server.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Link href="/admin/backup/pengaturan" class="eq-btn-lain text-[12px]">Pengaturan</Link>
          <select v-model="form.profil" class="rounded-xl border-stone-200 text-[12px] py-1.5" aria-label="Profil backup">
            <option value="penuh">Penuh</option>
            <option value="db">Basis data saja</option>
            <option value="berkas">Berkas saja</option>
          </select>
          <button type="button" class="eq-btn-utama text-[12px]" :disabled="form.processing || !props.kondisi.siap || props.kondisi.berjalan" @click="jalankan">
            Backup sekarang
          </button>
        </div>
      </div>
      <p v-if="form.errors.profil" class="text-[11.5px] text-red-600 mt-2">{{ form.errors.profil }}</p>

      <div v-if="aktif" class="mt-4 rounded-xl border border-sky-200 bg-sky-50/60 p-3.5">
        <div class="flex items-center justify-between text-[12px] text-sky-800">
          <span><b>{{ label[progres?.status ?? aktif.status] }}</b> · {{ progres?.tahap ?? aktif.tahap ?? 'Menunggu giliran (paling lambat satu menit)' }}</span>
          <span class="num font-semibold">{{ progres?.persen ?? aktif.persen }}%</span>
        </div>
        <div class="mt-2 h-2 rounded-full bg-sky-100 overflow-hidden">
          <div class="h-full bg-sky-500 transition-all" :style="{ width: (progres?.persen ?? aktif.persen) + '%' }" />
        </div>
      </div>
    </section>

    <!-- KPI -->
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      <div v-for="k in kpi" :key="k.label" class="rounded-2xl border p-4" :class="kelasNada[k.nada]">
        <p class="text-[11.5px] text-stone-500">{{ k.label }}</p>
        <p class="mt-1 text-[16px] font-bold text-cam-ink leading-snug break-words">{{ k.angka }}</p>
        <p class="mt-0.5 text-[11px] text-stone-500">{{ k.catatan }}</p>
      </div>
    </section>

    <div class="grid gap-5 lg:grid-cols-3">
      <!-- Grafik -->
      <section class="lg:col-span-2 bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Ukuran arsip dan durasi, 30 hari</h3>
        <p class="text-[11.5px] text-stone-500 mt-0.5">Batang ukuran backup penuh, garis lama prosesnya. Lonjakan atau penurunan tajam patut diperiksa.</p>
        <div v-if="props.seri.length" class="mt-3 h-64"><canvas ref="kanvas" /></div>
        <p v-else class="mt-6 mb-4 text-center text-[12.5px] text-stone-400">Belum ada backup penuh dalam 30 hari terakhir.</p>
      </section>

      <!-- Tujuan -->
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Kesehatan tujuan</h3>
        <ul class="mt-3 space-y-3">
          <li v-for="t in props.tujuan" :key="t.id" class="text-[12.5px]">
            <div class="flex items-center gap-2">
              <span class="h-2.5 w-2.5 rounded-full shrink-0" :class="t.aktif ? (titik[t.status] ?? 'bg-stone-300') : 'bg-stone-200'" />
              <span class="font-semibold text-cam-ink">{{ t.nama }}</span>
              <span v-if="!t.aktif" class="text-[11px] text-stone-400">nonaktif</span>
            </div>
            <p class="pl-[18px] text-[11px] text-stone-500">
              {{ t.terakhir ? 'Salinan terakhir ' + t.terakhir : 'Belum ada salinan' }} · {{ t.jumlah }} arsip
              <template v-if="t.akun"> · {{ t.akun }}</template>
            </p>
            <p v-if="t.pesan" class="pl-[18px] text-[11px] text-red-600">{{ t.pesan }}</p>
            <div v-if="t.kuota?.persen != null" class="pl-[18px] mt-1">
              <div class="h-1.5 rounded-full bg-stone-100 overflow-hidden">
                <div class="h-full" :class="(t.kuota.persen ?? 0) > 85 ? 'bg-red-500' : 'bg-stone-400'" :style="{ width: t.kuota.persen + '%' }" />
              </div>
              <p class="text-[10.5px] text-stone-400 mt-0.5">{{ t.kuota.terpakai }} dari {{ t.kuota.batas }} terpakai</p>
            </div>
          </li>
        </ul>
        <Link href="/admin/backup/pengaturan" class="mt-4 inline-block text-[11.5px] font-semibold text-cam-lime-deep hover:underline">Atur tujuan dan retensi →</Link>
      </section>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
      <!-- Kalender -->
      <section class="lg:col-span-2 bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h3 class="text-[14px] font-bold text-cam-ink">Kalender status 30 hari</h3>
          <span class="text-[11px] text-stone-500 flex items-center gap-3">
            <span class="flex items-center gap-1"><i class="h-2.5 w-2.5 rounded bg-emerald-400" /> sukses</span>
            <span class="flex items-center gap-1"><i class="h-2.5 w-2.5 rounded bg-amber-400" /> sebagian</span>
            <span class="flex items-center gap-1"><i class="h-2.5 w-2.5 rounded bg-red-500" /> gagal</span>
            <span class="flex items-center gap-1"><i class="h-2.5 w-2.5 rounded bg-stone-200" /> tidak ada</span>
          </span>
        </div>
        <div class="mt-3 grid gap-1.5" style="grid-template-columns: repeat(15, minmax(0, 1fr));">
          <div v-for="h in props.kalender" :key="h.tanggal" class="aspect-square rounded" :class="warnaKalender(h.status)"
               :title="`${h.label}: ${h.status ? label[h.status] : 'tidak ada backup'} (${h.jumlah} jalan)`" />
        </div>
        <div class="mt-4 text-[11.5px] text-stone-500">
          Ruang disk VPS: <b class="text-cam-ink">{{ props.kondisi.disk.sisa ?? '?' }}</b> kosong dari {{ props.kondisi.disk.total ?? '?' }}
          <span v-if="props.kondisi.disk.persen !== null" :class="props.kondisi.disk.persen > 85 ? 'text-red-600 font-semibold' : ''">({{ props.kondisi.disk.persen }}% terpakai)</span>
        </div>
      </section>

      <!-- Jadwal -->
      <section class="bg-white rounded-2xl shadow-card border border-stone-100 p-5">
        <h3 class="text-[14px] font-bold text-cam-ink">Jadwal</h3>
        <ul class="mt-3 space-y-2.5 text-[12.5px]">
          <li v-for="j in props.jadwal" :key="j.id">
            <span class="font-semibold text-cam-ink">{{ j.nama }}</span>
            <span v-if="!j.aktif" class="text-[11px] text-stone-400"> · nonaktif</span>
            <p class="text-[11px] text-stone-500">
              <span class="font-mono">{{ j.ekspresi_cron }}</span>
              <template v-if="j.berikutnya"> · berikutnya {{ j.berikutnya }}</template>
            </p>
          </li>
          <li v-if="!props.jadwal.length" class="text-stone-400">Belum ada jadwal.</li>
        </ul>
      </section>
    </div>

    <!-- Riwayat -->
    <section class="bg-white rounded-2xl shadow-card border border-stone-100">
      <div class="flex flex-wrap items-center justify-between gap-3 p-5 pb-3">
        <h3 class="text-[14px] font-bold text-cam-ink">Riwayat jalan <span class="text-stone-400 font-normal text-[12px]">({{ props.riwayat.halaman.total }})</span></h3>
        <div class="flex flex-wrap gap-2">
          <select v-model="saring.status" class="rounded-xl border-stone-200 text-[12px] py-1.5" aria-label="Saring status" @change="terapkan">
            <option value="">Semua status</option>
            <option v-for="(l, k) in label" :key="k" :value="k">{{ l }}</option>
          </select>
          <select v-model="saring.profil" class="rounded-xl border-stone-200 text-[12px] py-1.5" aria-label="Saring profil" @change="terapkan">
            <option value="">Semua profil</option>
            <option value="penuh">Penuh</option>
            <option value="db">Basis data saja</option>
            <option value="berkas">Berkas saja</option>
          </select>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-[12.5px]">
          <thead class="text-left text-[11px] uppercase tracking-wide text-stone-400 border-y border-stone-100">
            <tr>
              <th class="px-5 py-2">Waktu</th><th class="px-3 py-2">Profil</th><th class="px-3 py-2">Pemicu</th>
              <th class="px-3 py-2">Status</th><th class="px-3 py-2">Ukuran</th><th class="px-3 py-2">Durasi</th>
              <th class="px-3 py-2">Tujuan</th><th class="px-5 py-2 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="b in props.riwayat.baris" :key="b.kode" class="border-b border-stone-50 align-top">
              <td class="px-5 py-2.5 whitespace-nowrap">{{ b.waktu }}<span v-if="b.permanen" class="ml-1 text-[10.5px] text-cam-lime-deep font-semibold">permanen</span></td>
              <td class="px-3 py-2.5">{{ b.profilLabel }}</td>
              <td class="px-3 py-2.5 text-stone-500">{{ b.pemicu }}</td>
              <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="lencana(b.status)">{{ label[b.status] ?? b.status }}</span></td>
              <td class="px-3 py-2.5 num whitespace-nowrap">{{ b.ukuran ?? '–' }}</td>
              <td class="px-3 py-2.5 whitespace-nowrap">{{ b.durasi ?? '–' }}</td>
              <td class="px-3 py-2.5">
                <span v-for="s in b.salinan" :key="s.tujuan" class="mr-1.5 inline-flex items-center gap-1 text-[11px]" :title="s.galat ?? ''">
                  <i class="h-2 w-2 rounded-full" :class="s.status === 'sukses' ? 'bg-emerald-500' : s.status === 'gagal' ? 'bg-red-500' : 'bg-stone-300'" />{{ s.tujuan }}
                </span>
              </td>
              <td class="px-5 py-2.5 text-right whitespace-nowrap">
                <Link :href="`/admin/backup/${b.kode}`" class="text-[11.5px] font-semibold text-cam-lime-deep hover:underline">Rinci</Link>
                <a v-if="b.lokal" :href="`/admin/backup/${b.kode}/unduh`" class="ml-3 text-[11.5px] font-semibold text-cam-lime-deep hover:underline">Unduh</a>
                <button v-if="b.status === 'sukses' || b.status === 'sebagian'" type="button" class="ml-3 text-[11.5px] text-stone-500 hover:underline" @click="togglePermanen(b)">
                  {{ b.permanen ? 'Lepas permanen' : 'Simpan permanen' }}
                </button>
              </td>
            </tr>
            <tr v-if="!props.riwayat.baris.length">
              <td colspan="8" class="px-5 py-10 text-center text-stone-400">Belum ada backup.</td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav v-if="props.riwayat.halaman.akhir > 1" class="p-5 flex flex-wrap gap-1.5">
        <component v-for="(t, i) in props.riwayat.halaman.tautan" :key="i" :is="t.url ? Link : 'span'" :href="t.url ?? undefined"
                   class="px-3 py-1.5 rounded-lg text-[12px] font-semibold border transition"
                   :class="t.aktif ? 'border-transparent bg-cam-ink text-white' : t.url ? 'border-stone-200 text-stone-600 hover:bg-stone-50' : 'border-stone-100 text-stone-300'"
                   v-html="t.label" />
      </nav>
    </section>
  </div>
</template>
