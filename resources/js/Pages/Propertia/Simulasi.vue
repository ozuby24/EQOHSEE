<script setup lang="ts">
/*
  Simulasi KPR — kalkulator yang sama dengan website PROPERTIA.

  Angsuran anuitas: P · r(1+r)^n / ((1+r)^n − 1), r bunga per bulan.
  Bank umumnya mensyaratkan angsuran paling banyak sepertiga
  penghasilan, sehingga penghasilan minimal = 3 × angsuran.
*/
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { propHalaman } from '../../halaman';
import Kartu from '../../Components/Energi/Kartu.vue';
import NavGrup from '../../Components/Aplikasi/NavGrup.vue';
import { n } from '../../energi';

const props = propHalaman();
const app = computed(() => props.aplikasi);

const harga = ref<number>(Number(props.tipe?.[0]?.harga_dasar ?? 450000000));
const dp = ref(10);
const bunga = ref<number>(Number(props.bank?.[0]?.bunga ?? 7.5));
const tahun = ref(15);
const tipe = ref('');
const bank = ref('');

watch(tipe, t => { const x = (props.tipe ?? []).find((y: any) => y.nama === t); if (x?.harga_dasar) harga.value = Number(x.harga_dasar); });
watch(bank, b => { const x = (props.bank ?? []).find((y: any) => y.nama === b); if (x?.bunga) bunga.value = Number(x.bunga); });

const uangMuka = computed(() => Math.round(harga.value * dp.value / 100));
const pokok = computed(() => Math.max(0, harga.value - uangMuka.value));
const angsuran = computed(() => {
  const nb = tahun.value * 12;
  const r = bunga.value / 100 / 12;
  if (pokok.value <= 0 || nb <= 0) return 0;
  if (r <= 0) return Math.round(pokok.value / nb);
  const f = Math.pow(1 + r, nb);
  return Math.round(pokok.value * r * f / (f - 1));
});
const totalBayar = computed(() => angsuran.value * tahun.value * 12);
const totalBunga = computed(() => Math.max(0, totalBayar.value - pokok.value));
const minPenghasilan = computed(() => angsuran.value * 3);
const rupiah = (v: number) => 'Rp ' + n(v, 0);

const teks = computed(() => `Simulasi KPR${tipe.value ? ' ' + tipe.value : ''}\nHarga: ${rupiah(harga.value)}\nDP ${dp.value}%: ${rupiah(uangMuka.value)}\n`
  + `Plafon: ${rupiah(pokok.value)}\nBunga ${n(bunga.value, 2)}%/tahun, tenor ${tahun.value} tahun\nEstimasi angsuran: ${rupiah(angsuran.value)}/bulan\n`
  + `Penghasilan minimal: ${rupiah(minPenghasilan.value)}/bulan`);
const disalin = ref(false);
async function salin() {
  try { await navigator.clipboard.writeText(teks.value); disalin.value = true; setTimeout(() => { disalin.value = false; }, 1800); } catch { /* peramban menolak akses papan klip */ }
}
</script>

<template>
  <Head title="Simulasi KPR · PROPERTIA" />
  <div class="space-y-4">
    <section class="flex flex-wrap items-center gap-3">
      <NavGrup :aplikasi="app.kunci" :nav="props.nav" grup="Penjualan" aktif="_simulasi" :tambahan="props.halaman?.Penjualan ?? []" />
    </section>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start">
      <Kartu judul="Data simulasi" :ket="props.subjudul" ikon="calculator" warna="biru">
        <div class="grid gap-3 sm:grid-cols-2">
          <label v-if="(props.tipe ?? []).length" class="sm-label sm:col-span-2">Tipe rumah
            <select v-model="tipe" class="sm-i"><option value="">— isi harga sendiri —</option>
              <option v-for="t in props.tipe" :key="t.nama" :value="t.nama">{{ t.nama }}{{ t.proyek ? ` · ${t.proyek}` : '' }} — {{ rupiah(t.harga_dasar ?? 0) }}</option>
            </select>
          </label>
          <label class="sm-label sm:col-span-2">Harga rumah (Rp)
            <input v-model.number="harga" type="number" min="0" step="1000000" class="sm-i num">
          </label>
          <label class="sm-label">Uang muka (%)
            <input v-model.number="dp" type="range" min="0" max="50" step="1"><span class="num">{{ dp }}% · {{ rupiah(uangMuka) }}</span>
          </label>
          <label class="sm-label">Tenor (tahun)
            <input v-model.number="tahun" type="range" min="1" max="30" step="1"><span class="num">{{ tahun }} tahun</span>
          </label>
          <label v-if="(props.bank ?? []).length" class="sm-label">Bank
            <select v-model="bank" class="sm-i"><option value="">— bunga manual —</option>
              <option v-for="b in props.bank" :key="b.nama" :value="b.nama">{{ b.nama }}{{ b.bunga ? ` · ${n(b.bunga, 2)}%` : '' }}</option>
            </select>
          </label>
          <label class="sm-label">Bunga (% per tahun)
            <input v-model.number="bunga" type="number" min="0" max="50" step="0.05" class="sm-i num">
          </label>
        </div>
      </Kartu>

      <section class="sm-hasil">
        <p class="text-[12px] font-bold uppercase tracking-wide text-sky-200">Estimasi angsuran per bulan</p>
        <p class="sm-angka num">{{ rupiah(angsuran) }}</p>
        <dl class="sm-rinci">
          <dt>Plafon KPR</dt><dd class="num">{{ rupiah(pokok) }}</dd>
          <dt>Total bunga</dt><dd class="num">{{ rupiah(totalBunga) }}</dd>
          <dt>Total dibayar</dt><dd class="num">{{ rupiah(totalBayar) }}</dd>
          <dt>Penghasilan minimal</dt><dd class="num">{{ rupiah(minPenghasilan) }}</dd>
        </dl>
        <p class="text-[11.5px] text-sky-100/80 mt-3">Bunga tetap sepanjang tenor. Penawaran bank sering memakai bunga promo beberapa tahun pertama lalu floating — anggap angka ini perkiraan.</p>
        <button type="button" class="sm-salin" @click="salin">{{ disalin ? 'Tersalin ✓' : 'Salin untuk WhatsApp' }}</button>
      </section>
    </div>
  </div>
</template>

<style scoped>
.sm-label { display: flex; flex-direction: column; gap: 5px; font-size: 11.5px; font-weight: 700; color: #57534E; }
.sm-i { border-radius: 10px; border: 1px solid #E7E5E4; font-size: 13px; padding: 7px 10px; background: #fff; }
.sm-label input[type=range] { accent-color: #0466C8; }
.sm-hasil { border-radius: 20px; padding: 22px 24px; color: #fff; background: linear-gradient(135deg, #031D40 0%, #08305F 45%, #0466C8 100%); box-shadow: 0 18px 40px -24px rgba(3, 29, 64, .8); }
.sm-angka { font-size: clamp(30px, 5vw, 40px); font-weight: 900; letter-spacing: -.02em; margin-top: 4px; color: #35EA89; }
.sm-rinci { display: grid; grid-template-columns: 1fr auto; gap: 8px 16px; margin-top: 16px; font-size: 13px; }
.sm-rinci dt { color: rgba(224, 240, 255, .8); }
.sm-rinci dd { font-weight: 800; text-align: right; }
.sm-salin { margin-top: 16px; padding: 9px 16px; border-radius: 12px; background: #12BD76; color: #031D40; font-weight: 800; font-size: 13px; }
:root[data-tema="gelap"] .sm-label { color: #B4BEC3; }
:root[data-tema="gelap"] .sm-i { background: #1B2124; border-color: #2E373C; color: #E8EDEF; }
</style>
