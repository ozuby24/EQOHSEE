<script setup lang="ts">
/*
  Kalkulator skor — mesin yang sama dengan rekam klinis, tanpa menyimpan
  apa pun dan tanpa membuat tugas.

  Isiannya dikirim lewat KUERI (GET), jadi setiap hasil punya alamat:
  tautannya dapat disalin ke catatan atau dikirim ke rekan sejawat dan
  dibuka ulang dengan isian yang sama. Kebijakan rentang dapat dicoba
  di sini tanpa mengubah setelan modul.
*/
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import Ikon from '../../Components/Energi/Ikon.vue';
import PilihPerusahaan from '../../Components/Energi/PilihPerusahaan.vue';
import IsianObservasi from '../../Components/Mohis/IsianObservasi.vue';
import PetaRahma from '../../Components/Mohis/PetaRahma.vue';
import { n } from '../../energi';
import { namaData, PITA_PRIORITAS, PITA_RAHMA, teksPeringatan, teksTumpang, type KamusObservasi } from './bantu';
import './mohis.css';

const props = propHalaman();
const kamus = computed<KamusObservasi[]>(() => props.kamus ?? []);
const kamusPeta = computed(() => new Map(kamus.value.map(k => [k.kode, k])));
const hasil = computed<any[]>(() => props.hasil ?? []);
const labelPrioritas = computed<Record<string, string>>(() => props.labelPrioritas ?? {});
const labelStatus = computed<Record<string, string>>(() => props.labelStatus ?? {});
const galat = computed<Record<string, string>>(() => props.galat ?? {});

/* ── isian, diawali dari kueri ── */
const konteks = reactive({
  jk: (props.konteks?.jk ?? '') as string,
  usia: props.konteks?.usia === null || props.konteks?.usia === undefined ? '' : String(props.konteks.usia),
  kritis: !!props.konteks?.kritis,
  kebijakan: (props.konteks?.kebijakan ?? 'tidak_dihitung') as string,
});
const obs = reactive<Record<string, { nilai: string; satuan: string }>>({});
function isiDariKueri() {
  for (const k of kamus.value) {
    const i = props.isian?.[k.kode];
    obs[k.kode] = { nilai: i?.nilai ?? '', satuan: (i?.satuan && k.satuan.includes(i.satuan)) ? i.satuan : (k.satuan?.[0] ?? '') };
  }
}
isiDariKueri();

const sibuk = ref(false);
const jumlahTerisi = computed(() => kamus.value.filter(k => (obs[k.kode]?.nilai ?? '').trim() !== '').length);

function kueri(): Record<string, string> {
  const q: Record<string, string> = {};
  if (props.perusahaan) q.perusahaan = String(props.perusahaan);
  if (konteks.jk) q.jk = konteks.jk;
  if (konteks.usia.trim()) q.usia = konteks.usia.trim();
  if (konteks.kritis) q.kritis = '1';
  q.kebijakan = konteks.kebijakan;
  for (const k of kamus.value) {
    const o = obs[k.kode];
    if (!o || o.nilai.trim() === '') continue;
    q[k.kode] = o.nilai.trim();
    if (!k.opsi && o.satuan && o.satuan !== k.satuan[0]) q[`satuan_${k.kode}`] = o.satuan;
  }

  return q;
}
function hitung() {
  router.get(window.location.pathname, kueri(), {
    preserveScroll: true, preserveState: true,
    onStart: () => { sibuk.value = true; },
    onFinish: () => { sibuk.value = false; },
  });
}
function bersihkan() {
  for (const k of kamus.value) obs[k.kode] = { nilai: '', satuan: k.satuan?.[0] ?? '' };
  Object.assign(konteks, { jk: '', usia: '', kritis: false });
  const q: Record<string, string> = props.perusahaan ? { perusahaan: String(props.perusahaan) } : {};
  router.get(window.location.pathname, q, { preserveScroll: true });
}

/** Kasus contoh fiktif — pekerja laki-laki 48 tahun dengan beberapa faktor risiko. */
const CONTOH: Record<string, [string, string?]> = {
  TD_SIS: ['146'], TD_DIA: ['92'], TINGGI: ['168'], BERAT: ['81'], LP: ['97'],
  MEROKOK: ['AKTIF'], DM: ['TIDAK'], AKTIVITAS: ['RINGAN'], TERAPI_HT: ['TIDAK'], TERAPI_LIPID: ['TIDAK'],
  GDP: ['6,4', 'mmol/L'], TG: ['212'], HDL: ['37'], ALT: ['48'], AST: ['39'], TROMBOSIT: ['228'], KREATININ: ['1,08'], UACR: ['42'],
  STOP_BANG: ['5'], ESS: ['11'],
};
function isiContoh() {
  for (const k of kamus.value) obs[k.kode] = { nilai: '', satuan: k.satuan?.[0] ?? '' };
  for (const [kode, [nilai, satuan]] of Object.entries(CONTOH)) {
    if (!obs[kode]) continue;
    obs[kode].nilai = nilai;
    if (satuan && kamusPeta.value.get(kode)?.satuan.includes(satuan)) obs[kode].satuan = satuan;
  }
  Object.assign(konteks, { jk: 'L', usia: '48', kritis: true });
  hitung();
}

const disalin = ref(false);
async function salinTautan() {
  try {
    await navigator.clipboard.writeText(window.location.href);
    disalin.value = true;
    setTimeout(() => { disalin.value = false; }, 2000);
  } catch {
    disalin.value = false;
  }
}

/* ── hasil ── */
const rahma = computed(() => hasil.value.find(h => h.kode === 'RAHMA') ?? null);
const lain = computed(() => hasil.value.filter(h => h.kode !== 'RAHMA'));
const dihitung = computed(() => hasil.value.filter(h => h.status === 'dihitung').length);
const tertinggi = computed(() => {
  const urut = ['URGENT_CLINICAL_REVIEW', 'HIGH_PRIORITY', 'REVIEW_REQUIRED', 'LOWER_PRIORITY'];

  return hasil.value.map(h => h.prioritas).filter(Boolean).sort((a, b) => urut.indexOf(a) - urut.indexOf(b))[0] ?? null;
});
const labelKode = (k: string) => namaData(k, kamusPeta.value);
const PITA_TINGKAT: Record<number, string> = { 0: 'mh-hijau', 1: 'mh-hijau', 2: 'mh-emas', 3: 'mh-jingga', 4: 'mh-merah' };
const pitaSkor = (s: any) => (s.prioritas ? PITA_PRIORITAS[s.prioritas] : PITA_TINGKAT[s.tingkat ?? 0] ?? 'mh-abu');
</script>

<template>
  <Head title="MOHIS — Kalkulator Skor" />
  <div class="mh-hal space-y-4">
    <section class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="mh-kepala-panel">MOHIS · Klinis</p>
        <h1 class="text-[20px] font-black text-cam-ink leading-tight">Kalkulator Skor</h1>
        <p class="text-[12px] text-stone-500">Mesin skor yang sama dengan rekam klinis. Tidak menyimpan apa pun dan tidak membuat tugas.</p>
      </div>
      <PilihPerusahaan :daftar="props.daftarPerusahaan" :terpilih="props.perusahaan" kosong="Semua perusahaan" />
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.08fr)] items-start">
      <form class="space-y-3 min-w-0" novalidate @submit.prevent="hitung">
        <Kartu judul="Konteks pekerja" ikon="user-check" warna="toska">
          <template #aksi>
            <button type="button" class="eq-btn-mini" @click="isiContoh">Isi kasus contoh</button>
          </template>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="mh-label">Jenis kelamin
              <select v-model="konteks.jk" class="mh-isian kecil">
                <option value="">Tidak diisi</option>
                <option value="L">Laki-laki</option>
                <option value="P">Perempuan</option>
              </select>
            </label>
            <label class="mh-label">Usia (tahun)
              <input v-model="konteks.usia" type="number" min="15" max="80" step="1" class="mh-isian kecil" :class="{ salah: galat.usia }" placeholder="15–80">
              <span v-if="galat.usia" class="mh-galat">{{ galat.usia }}</span>
            </label>
            <label class="mh-label sm:col-span-2">Kebijakan nilai di luar rentang tabel JCS
              <select v-model="konteks.kebijakan" class="mh-isian kecil">
                <option v-for="(l, k) in props.kebijakanOpsi ?? {}" :key="k" :value="k">{{ l }}</option>
              </select>
            </label>
            <label class="inline-flex items-center gap-2 text-[12px] font-bold text-stone-600 sm:col-span-2 min-h-[28px]">
              <input v-model="konteks.kritis" type="checkbox" class="rounded">Pekerja safety-critical (menaikkan prioritas STOP-BANG &amp; ESS)
            </label>
          </div>
        </Kartu>

        <IsianObservasi :kamus="kamus" :obs="obs" :galat="galat" :buka-awal="4" />

        <div class="mh-kirim">
          <p class="text-[12px] font-bold text-stone-600"><b class="num text-cam-ink text-[16px]">{{ jumlahTerisi }}</b> observasi terisi</p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="eq-btn-lain" @click="bersihkan">Bersihkan</button>
            <button type="submit" class="eq-btn-utama" :disabled="sibuk || !jumlahTerisi">{{ sibuk ? 'Menghitung…' : 'Hitung skor' }}</button>
          </div>
        </div>
      </form>

      <div class="space-y-4 min-w-0 xl:sticky xl:top-4">
        <Kartu judul="Hasil" :ket="hasil.length ? `${dihitung} dari ${hasil.length} skor dapat dihitung` : 'Isi observasi lalu tekan Hitung skor'" ikon="calculator" warna="ungu">
          <template v-if="hasil.length" #aksi>
            <button type="button" class="eq-btn-mini inline-flex items-center gap-1.5" @click="salinTautan">
              <Ikon :nama="disalin ? 'check' : 'link-2'" :ukuran="13" />{{ disalin ? 'Tautan disalin' : 'Salin tautan hasil' }}
            </button>
          </template>

          <div v-if="tertinggi" class="mh-catatan mb-3 flex flex-wrap items-center gap-2">
            Prioritas tertinggi <span class="mh-pita" :class="PITA_PRIORITAS[tertinggi]">{{ labelPrioritas[tertinggi] }}</span>
            <span class="text-[11px]">{{ tertinggi === 'LOWER_PRIORITY' ? '— pada rekam klinis tidak membuat tugas tindak lanjut.' : '— pada rekam klinis, hasil ini membuat tugas tindak lanjut di antrean.' }}</span>
          </div>

          <!-- Dua kolom hanya bila kartunya lebar: halaman ini sudah dua kolom
               mulai xl, dan matriks 3×3 di bawah ~300 px memotong pitanya. -->
          <div class="grid gap-4 2xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start">
            <PetaRahma :sel="props.matriks ?? []" acuan :sorot="rahma && rahma.status === 'dihitung' ? { x: rahma.sumbu_x, y: rahma.sumbu_y } : null" />
            <div v-if="rahma" class="mh-skor">
              <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                <div class="min-w-0">
                  <p class="font-extrabold text-cam-ink">{{ rahma.nama }}</p>
                  <p class="text-[10.5px] text-stone-500 mh-kode">{{ rahma.versi }}</p>
                </div>
                <span v-if="rahma.status === 'dihitung'" class="mh-pita" :class="PITA_RAHMA[rahma.kategori]">{{ rahma.kategori }}</span>
                <span v-else class="mh-pita mh-abu">{{ labelStatus[rahma.status] ?? rahma.status }}</span>
              </div>
              <table v-if="rahma.rincian?.komponen?.length" class="mh-rinci mt-2"><tbody>
                <tr v-for="(k, i) in rahma.rincian.komponen" :key="i"><td>{{ k.k }}</td><td class="num">{{ k.nilai }}</td><td class="num font-black">{{ k.poin }}</td></tr>
              </tbody></table>
              <p v-if="rahma.rincian?.saran" class="mh-catatan mt-2"><b>Saran:</b> {{ rahma.rincian.saran }}</p>
              <p v-for="(w, i) in rahma.rincian?.overlap ?? []" :key="'t' + i" class="mh-petunjuk mt-2">{{ teksTumpang(w) }}</p>
              <p v-if="rahma.rincian?.hilang?.length" class="mh-catatan peringatan mt-2">Data kurang: {{ rahma.rincian.hilang.map(labelKode).join(', ') }}</p>
              <p v-for="(w, i) in rahma.rincian?.peringatan ?? []" :key="i" class="mh-catatan peringatan mt-2">{{ teksPeringatan(w) }}</p>
              <p v-if="rahma.rincian?.catatan" class="mh-petunjuk mt-2">{{ rahma.rincian.catatan }}</p>
            </div>
            <p v-else class="mh-kosong">RAHMA membutuhkan tekanan darah, lingkar perut, gula darah, lipid, usia, dan status merokok.</p>
          </div>
        </Kartu>

        <div v-if="lain.length" class="grid gap-3 sm:grid-cols-2">
          <div v-for="s in lain" :key="s.kode" class="mh-skor">
            <!-- flex-wrap: pita kategori yang panjang turun ke baris berikut; tanpanya
                 judul ber-min-w-0 terjepit sampai satu huruf per baris. -->
            <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
              <div class="min-w-0">
                <p class="font-extrabold text-cam-ink text-[12.5px] leading-snug">{{ s.nama }}</p>
                <p class="text-[10.5px] text-stone-500 mh-kode">{{ s.versi }}</p>
              </div>
              <span v-if="s.status === 'dihitung' && s.kategori" class="mh-pita polos shrink-0" :class="pitaSkor(s)">{{ s.kategori }}</span>
              <span v-else-if="s.status !== 'dihitung'" class="mh-pita polos mh-abu shrink-0">{{ labelStatus[s.status] ?? s.status }}</span>
            </div>
            <p v-if="s.status === 'dihitung' && s.nilai !== null" class="text-[20px] font-black text-cam-ink num mt-1 leading-tight">{{ n(s.nilai, Number.isInteger(s.nilai) ? 0 : 2) }}</p>
            <p v-if="s.prioritas" class="mt-1"><span class="mh-pita polos" :class="PITA_PRIORITAS[s.prioritas]">{{ labelPrioritas[s.prioritas] }}</span></p>
            <table v-if="s.rincian?.komponen?.length" class="mh-rinci mt-1.5"><tbody>
              <tr v-for="(k, i) in s.rincian.komponen" :key="i"><td>{{ k.k }}</td><td class="num">{{ k.nilai }}</td><td class="num font-black">{{ k.poin ?? '' }}</td></tr>
            </tbody></table>
            <p v-if="s.rincian?.hilang?.length" class="mh-petunjuk mt-1.5">Data kurang: {{ s.rincian.hilang.map(labelKode).join(', ') }}</p>
            <p v-for="(w, i) in s.rincian?.peringatan ?? []" :key="i" class="mh-petunjuk mt-1 text-amber-700">{{ teksPeringatan(w) }}</p>
            <p v-if="s.rincian?.saran" class="mh-petunjuk mt-1">{{ s.rincian.saran }}</p>
            <p v-if="s.rincian?.catatan" class="mh-petunjuk mt-1 opacity-80">{{ s.rincian.catatan }}</p>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.mh-kirim { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 16px; border-radius: 16px; background: #fff; border: 1px solid #E7E5E4; }
.mh-skor { border: 1px solid #E7E5E4; border-radius: 14px; padding: 11px 13px; background: #fff; }
.mh-rinci { width: 100%; font-size: 11.5px; border-collapse: collapse; }
.mh-rinci td { padding: 3px 0; border-top: 1px dashed #E7E5E4; color: #44403C; }
.mh-rinci td + td { text-align: right; padding-left: 8px; white-space: nowrap; }
:root[data-tema="gelap"] .mh-kirim { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .mh-skor { background: #141F23; border-color: #26363C; }
:root[data-tema="gelap"] .mh-rinci td { border-top-color: #2E373C; color: #C8D3D7; }
</style>
