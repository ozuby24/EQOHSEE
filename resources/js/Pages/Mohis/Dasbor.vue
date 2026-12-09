<script setup lang="ts">
/*
  Dashboard MOHIS — agregat kesehatan kerja satu kohort.

  Yang dibaca lebih dulu: berapa pekerja yang MCU-nya masih berlaku,
  berapa temuan yang menunggu dokter, dan apakah tindak lanjutnya tepat
  waktu. Lalu peta risiko RAHMA 3×3, arah pergeserannya, tren per
  kuartal, kelayakan kerja, prevalensi faktor risiko per departemen,
  peta ginjal KDIGO, dan antrean ber-SLA.

  Semua angka dihitung dan DISAMARKAN di server (App\Support\Mohis\Agregat).
  Halaman ini tidak pernah menghitung ulang sel kecil: `null` berarti
  disamarkan dan ditulis "<ambang", tidak pernah nol.
*/
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Panggung from '../../Components/Energi/Panggung.vue';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import KartuGrafik from '../../Grafik/KartuGrafik.vue';
import PetaRahma from '../../Components/Mohis/PetaRahma.vue';
import AliranRahma from '../../Components/Mohis/AliranRahma.vue';
import TrenKuartal from '../../Components/Mohis/TrenKuartal.vue';
import PetaKdigo from '../../Components/Mohis/PetaKdigo.vue';
import PrevalensiDept from '../../Components/Mohis/PrevalensiDept.vue';
import BatangSegmen from '../../Components/Mohis/BatangSegmen.vue';
import { KEADAAN } from '../../Grafik/warna';
import { n, tgl } from '../../energi';
import { alamat, KATEGORI_RAHMA, PITA_PRIORITAS, samar, samarPersen, SUMBU_X, SUMBU_Y, WARNA_KELAYAKAN } from './bantu';
import './mohis.css';

const props = propHalaman();
const d = computed(() => props.dasbor ?? {});
const hak = computed<Record<string, boolean>>(() => props.hak ?? {});
const ambang = computed<number>(() => d.value.ambang ?? 5);
const kpi = computed(() => d.value.kpi ?? {});
const rahma = computed(() => d.value.rahma ?? { sel: [], kategori: [] });
const aliran = computed(() => d.value.aliran ?? { alir: [] });
const tren = computed<any[]>(() => d.value.tren ?? []);
const prevalensi = computed<any[]>(() => d.value.prevalensi ?? []);
const kdigo = computed(() => d.value.kdigo ?? { sel: [] });
const kelayakan = computed(() => d.value.kelayakan ?? { status: [] });
const antrean = computed<any[]>(() => d.value.antrean ?? []);
const statistik = computed(() => props.statistik ?? null);
const u = (jalur: string) => alamat(jalur, props.perusahaan);
const s = (v: number | null | undefined, des = 0) => samar(v, ambang.value, des);

const tampil = computed(() => !d.value.disupresi && (d.value.n ?? 0) > 0);

/* ── penyaring ── */
function saring(kunci: 'departemen' | 'site', e: Event) {
  const v = (e.target as HTMLSelectElement).value;
  const q = Object.fromEntries([...new URLSearchParams(window.location.search)].filter(([k]) => k !== kunci));
  router.get(window.location.pathname, v ? { ...q, [kunci]: v } : q, { preserveScroll: true });
}
function bersihkan() {
  const q = Object.fromEntries([...new URLSearchParams(window.location.search)].filter(([k]) => k === 'perusahaan'));
  router.get(window.location.pathname, q, { preserveScroll: true });
}
const adaSaring = computed(() => !!(d.value.saring?.departemen || d.value.saring?.site));

/* ── panggung ── */
const stat = computed(() => {
  const k = kpi.value;

  return [
    { label: 'MCU masih berlaku', ikon: 'heart-pulse', nilai: k.cakupan === null || k.cakupan === undefined ? '—' : n(k.cakupan, 1), satuan: '%',
      catatan: `${n(k.jatuh_tempo, 0)} pekerja tanpa MCU berlaku · ${n(k.segera, 0)} segera jatuh tempo` },
    { label: 'Review klinis segera', ikon: 'siren', nilai: s(k.urgent), satuan: 'tugas',
      catatan: `Prioritas tinggi ${s(k.tinggi)} · ${s(k.terbuka)} tugas berjalan` },
    { label: 'Tindak lanjut tepat waktu', ikon: 'hourglass', nilai: k.sla === null || k.sla === undefined ? '—' : n(k.sla, 1), satuan: '%',
      catatan: `Urgent & tinggi, 180 hari terakhir (${n(k.sla_n, 0)} tugas) · ${s(k.lewat)} lewat tenggat` },
    { label: 'PAK ditetapkan tahun ini', ikon: 'file-text', nilai: s(k.pak), satuan: 'kasus',
      catatan: `Rasio kelayakan kerja ${samarPersen(kelayakan.value.rasio)}` },
  ];
});
const lencana = computed(() => [
  d.value.disupresi ? `Kurang dari ${ambang.value} pekerja dalam kohort` : `${n(kpi.value.pekerja ?? d.value.n, 0)} pekerja dalam kohort`,
  ...(d.value.saring?.departemen ? [`Departemen ${d.value.saring.departemen}`] : []),
  ...(d.value.saring?.site ? [`Site ${d.value.saring.site}`] : []),
  d.value.klinis ? 'Tampilan klinis — sel kecil terbuka' : `Sel di bawah ${ambang.value} pekerja disamarkan`,
]);

/* ── RAHMA ── */
const selRahma = (x: number, y: number) => rahma.value.sel.find((c: any) => c.x === x && c.y === y);
function bukaKohort(kategori: string) {
  if (!hak.value.klinis) return;
  router.visit(u(`/mohis/kohort?rahma=${encodeURIComponent(kategori)}`));
}

/* ── kelayakan ── */
const LABEL_BELUM = 'Belum ada keputusan';
const segmenKelayakan = computed(() => [
  ...(kelayakan.value.status ?? []).map((x: any) => ({ kunci: x.status, label: x.label, n: x.n, warna: WARNA_KELAYAKAN[x.status] ?? KEADAAN.netral })),
  { kunci: 'belum', label: LABEL_BELUM, n: kelayakan.value.belum, warna: '#A8A29E', ket: 'Pekerja dalam kohort tanpa keputusan kelayakan aktif' },
]);

/* ── antrean ── */
const totalAntrean = computed(() => antrean.value.reduce((t, a) => t + (a.tepat ?? 0) + (a.lewat ?? 0), 0));

/* ── akses cepat ── warna tetap per tujuan, sama dengan ubin angka di halamannya. */
const akses = computed(() => [
  { hak: 'klinis', jalur: '/mohis/kohort', label: 'Kohort Pekerja', ket: 'Status MCU, RAHMA, tugas', ikon: 'users', warna: 'toska' },
  { hak: 'klinis', jalur: '/mohis/antrean', label: 'Antrean Tindak Lanjut', ket: 'Prioritas ber-SLA', ikon: 'list-checks', warna: 'oranye' },
  { hak: 'periksa', jalur: '/mohis/pemeriksaan/baru', label: 'Input Pemeriksaan', ket: 'Nilai mentah + satuan', ikon: 'stethoscope', warna: 'biru' },
  { hak: 'periksa', jalur: '/mohis/impor', label: 'Impor MCU', ket: 'Pratinjau sebelum diterapkan', ikon: 'file-spreadsheet', warna: 'ungu' },
  { hak: 'kelayakan', jalur: '/mohis/kelayakan', label: 'Kelayakan Kerja', ket: 'Fit, pembatasan, masa berlaku', ikon: 'shield-check', warna: 'hijau' },
  { hak: 'klinis', jalur: '/mohis/pak', label: 'Diagnosis PAK', ket: 'Tujuh langkah', ikon: 'file-text', warna: 'mawar' },
  { hak: 'pajanan', jalur: '/mohis/surveilans', label: 'Surveilans Pajanan', ket: 'SEG × agen, % NAB', ikon: 'waves', warna: 'amber' },
  { hak: 'atur', jalur: '/mohis/pengaturan', label: 'Pengaturan Modul', ket: 'Yang terkunci & dapat diubah', ikon: 'sliders-horizontal', warna: 'langit' },
].filter(a => hak.value[a.hak]));

/* ── gabungan: administrator yang melihat "Semua perusahaan" ──
   Dasbornya menjumlahkan semua perusahaan. Kartu perusahaan memindahkan
   perusahaan yang dilihat di seluruh aplikasi (sama dengan menu kanan
   atas), sehingga jam dan cuaca situsnya ikut tampil. */
type RingkasPerusahaan = { id: number; nama: string; contoh: boolean; pekerja: number; terakhir: string | null };
const gabungan = computed<{ perusahaan: RingkasPerusahaan[]; lainnya: number; jumlah: number; berisi: number; adaContoh: boolean } | null>(
  () => props.gabungan ?? null);
const WARNA_PT = ['toska', 'biru', 'ungu', 'amber', 'mawar', 'hijau', 'langit', 'oranye'];
function lihatPerusahaan(id: number) {
  router.post('/perusahaan-dilihat', { perusahaan: id });
}
</script>

<template>
  <Head title="MOHIS — Dashboard" />
  <div class="mh-hal space-y-5">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div class="flex flex-wrap items-end gap-3">
        <label class="mh-label">Departemen
          <select class="mh-isian kecil min-w-[170px]" :value="d.saring?.departemen ?? ''" @change="saring('departemen', $event)">
            <option value="">Semua departemen</option>
            <option v-for="x in d.pilihan?.departemen ?? []" :key="x" :value="x">{{ x }}</option>
          </select>
        </label>
        <label class="mh-label">Site
          <select class="mh-isian kecil min-w-[140px]" :value="d.saring?.site ?? ''" @change="saring('site', $event)">
            <option value="">Semua site</option>
            <option v-for="x in d.pilihan?.site ?? []" :key="x" :value="x">{{ x }}</option>
          </select>
        </label>
        <button v-if="adaSaring" type="button" class="eq-btn-lain" @click="bersihkan">Hapus penyaring</button>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <Panggung tema="mohis" judul="Kesehatan Kerja Tambang" :sub="`MOHIS · ${props.namaPerusahaan ?? 'Semua perusahaan'}`" :stat="tampil ? stat : []" :lencana="lencana" />

    <Kartu v-if="gabungan && !tampil && !d.disupresi" judul="MOHIS belum berisi data" ikon="database" warna="amber"
           :ket="`Belum ada pekerja MOHIS di ${n(gabungan.jumlah, 0)} perusahaan yang terdaftar`">
      <p class="mh-catatan">
        Grafik dasbor ini terisi dari data contoh: 52 pekerja rekaan di enam departemen, MCU satu sampai tiga kali per orang,
        pengukuran pajanan 24 bulan, dan lima kasus PAK. Muat sekali, lalu pilih perusahaannya.
      </p>
      <ol class="mh-mulai">
        <li class="mh-ak-toska"><span class="mh-mulai-no">1</span><span>
          <b>Muat data contoh</b>
          <small v-if="gabungan.adaContoh">Di Admin › Sistem bagian Data Contoh, tekan Muat data contoh atau Muat ulang pada perusahaan contoh.</small>
          <small v-else>Di Admin › Sistem, tandai satu perusahaan sebagai perusahaan contoh, lalu muat datanya di bagian Data Contoh.</small>
        </span></li>
        <li class="mh-ak-ungu"><span class="mh-mulai-no">2</span><span>
          <b>Pilih perusahaannya</b><small>Lewat kartu di bawah atau menu perusahaan di kanan atas. Jam dan cuaca situsnya ikut tampil.</small>
        </span></li>
        <li class="mh-ak-amber"><span class="mh-mulai-no">3</span><span>
          <b>Dasbor terisi</b><small>Matriks RAHMA, antrean tindak lanjut ber-SLA, kelayakan kerja, dan surveilans pajanan.</small>
        </span></li>
      </ol>
      <Link v-if="props.tautanContoh" :href="props.tautanContoh" class="eq-btn-utama mt-4 inline-flex">Buka Admin › Sistem</Link>
    </Kartu>

    <Kartu v-if="gabungan" judul="Dasbor per perusahaan" ikon="building-2" warna="biru"
           :ket="`${n(gabungan.berisi, 0)} dari ${n(gabungan.jumlah, 0)} perusahaan berisi data MOHIS`">
      <p v-if="tampil" class="mh-catatan mb-3">
        Angka di bawah menjumlahkan semua perusahaan dan memakai setelan umum modul. Dasbor satu perusahaan memakai setelannya sendiri
        (SLA, interval MCU, masa pengingat), jadi angkanya bisa berbeda. Pilih perusahaan untuk melihatnya, lengkap dengan jam dan cuaca situs.
      </p>
      <div class="mh-pt-grid">
        <button v-for="(p, i) in gabungan.perusahaan" :key="p.id" type="button" class="mh-pt" :title="`Buka dasbor ${p.nama}`"
                :class="[`mh-ak-${WARNA_PT[i % WARNA_PT.length]}`, { kosong: !p.pekerja }]" @click="lihatPerusahaan(p.id)">
          <span class="mh-pt-ikon"><Ikon nama="building-2" :ukuran="17" :tebal="2.1" /></span>
          <span class="min-w-0 flex-1">
            <b class="mh-pt-nama">{{ p.nama }}</b>
            <small v-if="p.pekerja">{{ n(p.pekerja, 0) }} pekerja aktif<template v-if="p.terakhir"> · MCU terakhir {{ tgl(p.terakhir) }}</template></small>
            <small v-else>Belum ada data MOHIS</small>
          </span>
          <span v-if="p.contoh" class="mh-pt-contoh">Contoh</span>
        </button>
      </div>
      <p v-if="gabungan.lainnya" class="mh-petunjuk mt-3">{{ n(gabungan.lainnya, 0) }} perusahaan lain dapat dipilih dari menu perusahaan di kanan atas.</p>
    </Kartu>

    <Kartu v-if="d.disupresi" judul="Kohort terlalu kecil untuk ditampilkan" ikon="lock" warna="ungu">
      <p class="mh-catatan kunci">
        Penyaring ini menyisakan kurang dari {{ ambang }} pekerja. Pada kelompok sekecil itu, angka agregat dapat ditelusuri
        balik ke orangnya, jadi seluruh dasbor disamarkan. Perluas departemen atau site untuk melihat angkanya.
      </p>
      <button v-if="adaSaring" type="button" class="eq-btn-utama mt-3" @click="bersihkan">Tampilkan seluruh kohort</button>
    </Kartu>

    <Kartu v-else-if="!tampil && !gabungan" judul="Belum ada pekerja di kohort ini" ikon="users" warna="toska">
      <p class="mh-catatan">Dasbor terisi setelah pekerja terdaftar dan pemeriksaan pertamanya masuk.</p>
      <p v-if="props.perusahaanContoh" class="mh-catatan mt-2">
        <b>{{ props.namaPerusahaan }}</b> adalah perusahaan contoh, tetapi data contoh MOHIS-nya belum dimuat. Muat dari Admin › Sistem, bagian Data Contoh.
      </p>
      <ol class="mh-mulai">
        <li class="mh-ak-toska"><span class="mh-mulai-no">1</span><span>
          <b>Daftarkan pekerja</b><small>Satu per satu di Kohort, atau sekaligus bersama hasil MCU lewat impor.</small>
        </span></li>
        <li class="mh-ak-biru"><span class="mh-mulai-no">2</span><span>
          <b>Masukkan hasil MCU</b><small>Ketik angka seperti di hasil lab dan pilih satuannya. Skor dihitung saat disimpan.</small>
        </span></li>
        <li class="mh-ak-amber"><span class="mh-mulai-no">3</span><span>
          <b>Dasbor terisi</b><small>Matriks RAHMA, antrean ber-SLA, dan kelayakan kerja muncul sesudah pemeriksaan pertama.</small>
        </span></li>
      </ol>
      <div class="flex flex-wrap gap-2 mt-4">
        <Link v-if="props.perusahaanContoh && props.tautanContoh" :href="props.tautanContoh" class="eq-btn-utama">Buka Admin › Sistem</Link>
        <Link v-if="hak.tambah" :href="u('/mohis/pekerja')" :class="props.perusahaanContoh ? 'eq-btn-lain' : 'eq-btn-utama'">Daftarkan pekerja</Link>
        <Link v-if="hak.periksa" :href="u('/mohis/impor')" class="eq-btn-lain">Impor hasil MCU</Link>
      </div>
    </Kartu>

    <template v-else-if="tampil">
      <section class="grid gap-4 xl:grid-cols-[minmax(0,1.12fr)_minmax(0,1fr)] items-start">
        <KartuGrafik judul="Matriks RAHMA 3×3" :angka="`${s(rahma.dinilai)} dinilai`"
                     :catatan="`Risiko kardiovaskular (JCS) × tingkat metabolik pada pemeriksaan terakhir tiap pekerja${hak.klinis ? ' — klik sel untuk membuka pekerjanya' : ''}`">
          <PetaRahma :sel="rahma.sel" :ambang="ambang" :total="rahma.dinilai" @pilih="c => bukaKohort(c.kategori)" />
          <p v-if="rahma.tidak_dihitung" class="mh-petunjuk mt-2">{{ n(rahma.tidak_dihitung, 0) }} pemeriksaan belum dapat diskor (data belum lengkap atau di luar rentang).</p>
          <template #tabel>
            <table class="mh-tabel">
              <thead><tr><th>Tingkat metabolik</th><th v-for="x in [1, 2, 3]" :key="x" class="text-right">{{ SUMBU_X[x] }}</th></tr></thead>
              <tbody>
                <tr v-for="y in [3, 2, 1]" :key="y">
                  <td class="font-bold">{{ SUMBU_Y[y] }}</td>
                  <td v-for="x in [1, 2, 3]" :key="x" class="text-right num">{{ s(selRahma(x, y)?.n) }} <span class="text-stone-500">· {{ selRahma(x, y)?.kategori }}</span></td>
                </tr>
              </tbody>
            </table>
            <table class="mh-tabel mt-3">
              <thead><tr><th>Kategori</th><th class="text-right">Pekerja</th><th class="text-right">Bagian</th></tr></thead>
              <tbody>
                <tr v-for="k in rahma.kategori" :key="k.kategori"><td>{{ k.kategori }}</td><td class="text-right num">{{ s(k.n) }}</td><td class="text-right num">{{ samarPersen(k.persen) }}</td></tr>
              </tbody>
            </table>
          </template>
        </KartuGrafik>

        <KartuGrafik judul="Pergeseran kategori RAHMA" :angka="aliran.pekerja === null || aliran.pekerja === undefined ? null : `${n(aliran.pekerja, 0)} pekerja`"
                     catatan="Pemeriksaan sebelumnya → terakhir, untuk pekerja yang sudah diperiksa dua kali atau lebih">
          <p v-if="aliran.disupresi" class="mh-catatan kunci">Pekerja dengan dua pemeriksaan berskor masih kurang dari {{ ambang }} — alirannya disamarkan.</p>
          <template v-else>
            <div class="grid grid-cols-3 gap-2 mb-3">
              <div class="mh-ringkas merah"><span>Memburuk</span><b class="num">{{ s(aliran.memburuk) }}</b></div>
              <div class="mh-ringkas hijau"><span>Membaik</span><b class="num">{{ s(aliran.membaik) }}</b></div>
              <div class="mh-ringkas"><span>Tetap</span><b class="num">{{ s(aliran.tetap) }}</b></div>
            </div>
            <AliranRahma :alir="aliran.alir" :ambang="ambang" :tinggi="250" />
          </template>
          <template #tabel>
            <table class="mh-tabel">
              <thead><tr><th>Dari</th><th>Ke</th><th class="text-right">Pekerja</th><th>Arah</th></tr></thead>
              <tbody>
                <tr v-for="(a, i) in aliran.alir" :key="i"><td>{{ a.dari }}</td><td>{{ a.ke }}</td><td class="text-right num">{{ s(a.n) }}</td><td>{{ a.arah > 0 ? 'memburuk' : a.arah < 0 ? 'membaik' : 'tetap' }}</td></tr>
                <tr v-if="!aliran.alir.length"><td colspan="4" class="mh-kosong">Tidak ada aliran.</td></tr>
              </tbody>
            </table>
          </template>
        </KartuGrafik>
      </section>

      <section class="grid gap-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] items-start">
        <KartuGrafik judul="Tren kategori RAHMA per kuartal" catatan="Sebaran kategori dari seluruh pemeriksaan berskor, delapan kuartal terakhir">
          <TrenKuartal :tren="tren" :ambang="ambang" />
          <template #tabel>
            <table class="mh-tabel">
              <thead><tr><th>Kuartal</th><th class="text-right">Pemeriksaan</th><th v-for="k in KATEGORI_RAHMA" :key="k" class="text-right">{{ k }}</th></tr></thead>
              <tbody>
                <tr v-for="q in tren" :key="q.label">
                  <td>{{ q.label }}</td>
                  <td class="text-right num">{{ q.disupresi ? `<${ambang}` : n(q.n, 0) }}</td>
                  <td v-for="k in KATEGORI_RAHMA" :key="k" class="text-right num">{{ samarPersen(q[k]) }}</td>
                </tr>
              </tbody>
            </table>
          </template>
        </KartuGrafik>

        <Kartu judul="Kelayakan kerja" :ket="`Keputusan aktif bertanda tangan dokter${kelayakan.kedaluwarsa ? ` · ${n(kelayakan.kedaluwarsa, 0)} melewati masa berlaku` : ''}`" ikon="shield-check" warna="hijau">
          <div class="flex items-baseline gap-2 mb-3">
            <b class="text-[28px] font-black text-cam-ink num leading-none">{{ samarPersen(kelayakan.rasio) }}</b>
            <span class="text-[11.5px] font-bold text-stone-500">layak bekerja (fit + fit dengan pembatasan) dari yang berkeputusan</span>
          </div>
          <BatangSegmen :segmen="segmenKelayakan" :ambang="ambang" />
          <p v-if="kelayakan.kedaluwarsa" class="mh-catatan peringatan mt-3">
            {{ n(kelayakan.kedaluwarsa, 0) }} keputusan sudah melewati tanggal berlakunya dan perlu diperbarui.
          </p>
          <p v-if="hak.kelayakan" class="mt-3 text-[11.5px]"><Link :href="u('/mohis/kelayakan')" class="mh-tautan">Buka kelayakan kerja</Link></p>
        </Kartu>
      </section>

      <KartuGrafik judul="Prevalensi faktor risiko per departemen" catatan="Pemeriksaan terakhir tiap pekerja. Satu skala warna untuk seluruh tabel — makin pekat makin tinggi. Klik judul kolom untuk mengurutkan.">
        <PrevalensiDept :baris="prevalensi" :ambang="ambang" />
        <template #tabel>
          <table class="mh-tabel">
            <thead><tr><th>Departemen</th><th class="text-right">Diperiksa</th><th class="text-right">RAHMA High+</th><th class="text-right">Sindrom metabolik</th><th class="text-right">IMT ≥ 25</th><th class="text-right">Hipertensi</th><th class="text-right">Perokok aktif</th></tr></thead>
            <tbody>
              <tr v-for="p in prevalensi" :key="p.departemen">
                <td>{{ p.departemen }}</td>
                <td class="text-right num">{{ p.disupresi ? `<${ambang}` : n(p.n, 0) }}</td>
                <td v-for="k in ['risiko', 'mets', 'obesitas', 'hipertensi', 'perokok']" :key="k" class="text-right num">{{ p.disupresi ? 'disamarkan' : samarPersen(p[k]) }}</td>
              </tr>
            </tbody>
          </table>
        </template>
      </KartuGrafik>

      <section class="grid gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] items-start">
        <KartuGrafik judul="Peta risiko ginjal KDIGO" :angka="`${s(kdigo.dinilai)} dinilai`"
                     catatan="Kategori eGFR (CKD-EPI 2021) × albuminuria (UACR) pada pemeriksaan terakhir">
          <PetaKdigo :sel="kdigo.sel" :ambang="ambang" :total="kdigo.dinilai" />
          <p v-if="kdigo.tanpa_uacr" class="mh-petunjuk mt-2">{{ n(kdigo.tanpa_uacr, 0) }} pekerja punya eGFR tetapi belum diperiksa UACR — belum dapat dipetakan.</p>
          <template #tabel>
            <table class="mh-tabel">
              <thead><tr><th>Kategori G</th><th class="text-right">A1</th><th class="text-right">A2</th><th class="text-right">A3</th></tr></thead>
              <tbody>
                <tr v-for="g in [1, 2, 3, 4, 5, 6]" :key="g">
                  <td>{{ kdigo.sel.find((c: any) => c.g === g)?.label_g }}</td>
                  <td v-for="a in [1, 2, 3]" :key="a" class="text-right num">{{ s(kdigo.sel.find((c: any) => c.g === g && c.a === a)?.n) }}</td>
                </tr>
              </tbody>
            </table>
          </template>
        </KartuGrafik>

        <Kartu judul="Antrean tindak lanjut" :ket="`${s(kpi.terbuka)} tugas berjalan · ${s(kpi.lewat)} lewat tenggat`" ikon="list-checks" warna="amber" rapat>
          <table class="mh-tabel">
            <thead><tr><th>Prioritas</th><th class="text-right">Dalam tenggat</th><th class="text-right">Lewat</th></tr></thead>
            <tbody>
              <tr v-for="a in antrean" :key="a.prioritas">
                <td><span class="mh-pita" :class="PITA_PRIORITAS[a.prioritas]">{{ a.label }}</span></td>
                <td class="text-right num font-bold">{{ s(a.tepat) }}</td>
                <td class="text-right num font-bold" :class="{ 'text-red-700': (a.lewat ?? 0) > 0 }">{{ s(a.lewat) }}</td>
              </tr>
              <tr v-if="!antrean.length || totalAntrean === 0 && antrean.every(a => a.tepat !== null && a.lewat !== null)">
                <td colspan="3" class="mh-kosong">Tidak ada tugas urgent, tinggi, atau tinjau yang berjalan.</td>
              </tr>
            </tbody>
          </table>
          <div class="px-5 pb-4 pt-2">
            <p class="mh-petunjuk">Prioritas rendah tidak ditampilkan di sini. Tenggat mengikuti SLA di Pengaturan Modul.</p>
            <Link v-if="hak.klinis" :href="u('/mohis/antrean')" class="eq-btn-utama mt-3 inline-flex">Buka antrean</Link>
          </div>
        </Kartu>
      </section>

      <Kartu v-if="statistik" judul="Terhubung ke OHSEC Statistik" :ket="`Indikator Kepdirjen 185/2019 bulan ${statistik.bulan} yang diisi keputusan MOHIS`" ikon="chart-column" warna="biru">
        <div class="mh-angka">
          <div><span>Rasio kelayakan kerja</span><b class="num">{{ samarPersen(statistik.rasio_kelayakan, 2) }}</b><small>Pekerja layak ÷ tenaga kerja × 100</small></div>
          <div><span>FR PAK</span><b class="num">{{ statistik.fr_pak === null ? '—' : n(statistik.fr_pak, 2) }}</b><small>Kasus PAK ÷ tenaga kerja × 1 jt</small></div>
          <div><span>Tenaga kerja</span><b class="num">{{ s(statistik.tenaga) }}</b><small>Dari laporan jam kerja bulan ini</small></div>
          <div><span>PAK bulan ini</span><b class="num">{{ s(statistik.pak) }}</b><small>Ditetapkan dokter di MOHIS</small></div>
        </div>
      </Kartu>
    </template>

    <section v-if="akses.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <Link v-for="a in akses" :key="a.jalur" :href="u(a.jalur)" class="mh-akses" :class="`mh-ak-${a.warna}`">
        <span class="mh-akses-ikon"><Ikon :nama="a.ikon" :ukuran="18" :tebal="2.1" /></span>
        <span class="min-w-0">
          <b class="block text-[13px] font-extrabold text-cam-ink">{{ a.label }}</b>
          <small class="block text-[11px] text-stone-500 truncate">{{ a.ket }}</small>
        </span>
      </Link>
    </section>
  </div>
</template>

<style scoped>
.mh-ringkas { border-radius: 12px; padding: 8px 11px; background: #F5F5F4; }
.mh-ringkas span { display: block; font-size: 10.5px; font-weight: 800; color: #57534E; }
.mh-ringkas b { display: block; font-size: 19px; font-weight: 900; color: #10262E; line-height: 1.25; }
.mh-ringkas.merah { background: #FEF2F2; }
.mh-ringkas.merah span { color: #991B1B; }
.mh-ringkas.hijau { background: #F0FDF4; }
.mh-ringkas.hijau span { color: #166534; }
:root[data-tema="gelap"] .mh-ringkas { background: #1A2428; }
:root[data-tema="gelap"] .mh-ringkas span { color: #B4BEC3; }
:root[data-tema="gelap"] .mh-ringkas b { color: #E8EDEF; }
:root[data-tema="gelap"] .mh-ringkas.merah { background: #2E1A1A; }
:root[data-tema="gelap"] .mh-ringkas.merah span { color: #FCA5A5; }
:root[data-tema="gelap"] .mh-ringkas.hijau { background: #12301F; }
:root[data-tema="gelap"] .mh-ringkas.hijau span { color: #86EFAC; }
</style>
