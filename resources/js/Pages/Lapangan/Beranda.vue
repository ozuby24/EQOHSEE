<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import LapanganLayout from '../../Layouts/LapanganLayout.vue';
import IkonLapangan from '../../Components/IkonLapangan.vue';
import BilahLuring from '../../Components/BilahLuring.vue';
import type { NamaIkon } from '../../lapangan/ikon';

defineOptions({ layout: LapanganLayout });

type Peringatan = { jenis: 'air' | 'lereng'; kode: string; level: 'waspada' | 'siaga'; judul: string; ket: string; persen: number | null; kaki: string | null; url: string | null };
type Tindakan = { jenis: 'hazard' | 'izin' | 'p2h'; kode: string; judul: string; ket: string; nada: 'bahaya' | 'waspada' | 'netral'; url: string };

const p = defineProps<{
  saya: { nama: string; depan: string; inisial: string; jabatan: string | null; perusahaan: string | null };
  waktu: { tanggal: string; shift: string; salam: string };
  site: string | null;
  cuaca: { hujanMm: number; tempat: string } | null;
  angka: { tanpaLti: number | null; perlu: number; peringatan: number };
  peringatan: Peringatan[];
  tindakan: Tindakan[];
  ringkasan?: Ringkasan;
}>();

type Ringkasan = {
  bahaya: { total: number; ditutup: number; persen: number | null; terbuka: number; lewat: number;
    risiko: { Tinggi: number; Sedang: number; Rendah: number }; tren: { label: string; n: number; kini: boolean }[] } | null;
  p2h: { shift: string; total: number; sudah: number; ditahan: number } | null;
  izin: { hariIni: number; aktif: number; gas: number } | null;
  saya: { laporanBulan: number; sertifikat: number; kursus: number } | null;
  bulan: string;
};

const IKON_TINDAKAN: Record<Tindakan['jenis'], NamaIkon> = { hazard: 'bahaya', izin: 'api', p2h: 'tugas' };

const hujan = computed(() => {
  if (!p.cuaca) return null;
  const mm = Number(p.cuaca.hujanMm);
  return mm > 0 ? `Hujan ${mm.toLocaleString('id-ID', { maximumFractionDigits: 1 })} mm/jam` : 'Tidak hujan';
});

const r = computed(() => p.ringkasan ?? null);
const bahaya = computed(() => r.value?.bahaya ?? null);

/* Batang tren: tinggi relatif terhadap hari tersibuk, minimal sebaris
   tipis supaya hari tanpa laporan tetap terbaca sebagai "nol", bukan
   sebagai data yang hilang. */
const trenMaks = computed(() => Math.max(1, ...(bahaya.value?.tren ?? []).map((t) => t.n)));
const tinggiBatang = (n: number) => (n === 0 ? 4 : Math.max(10, Math.round((n / trenMaks.value) * 100)));

const risikoTotal = computed(() => {
  const x = bahaya.value?.risiko;
  return x ? x.Tinggi + x.Sedang + x.Rendah : 0;
});
const RISIKO = [
  { kunci: 'Tinggi', label: 'Tinggi', warna: 'var(--bahaya)' },
  { kunci: 'Sedang', label: 'Sedang', warna: 'var(--waspada)' },
  { kunci: 'Rendah', label: 'Rendah', warna: 'var(--aman)' },
] as const;

const p2hPersen = computed(() => {
  const x = r.value?.p2h;
  return x && x.total ? Math.round((x.sudah / x.total) * 100) : 0;
});
const p2hBelum = computed(() => {
  const x = r.value?.p2h;
  return x ? Math.max(0, x.total - x.sudah - x.ditahan) : 0;
});

const bilangan = (n: number | null | undefined) => (n === null || n === undefined ? '—' : n.toLocaleString('id-ID'));

const angkaLti = computed(() => (p.angka.tanpaLti === null ? '—' : p.angka.tanpaLti.toLocaleString('id-ID')));
</script>

<template>
  <Head title="Beranda lapangan" />

  <header class="kepala">
    <div class="sapa">
      <span class="avatar">{{ saya.inisial || '·' }}</span>
      <div class="sapa-isi">
        <div class="lp-mono waktu">{{ waktu.tanggal }} · {{ waktu.shift.toUpperCase() }}</div>
        <h1>{{ waktu.salam }}, {{ saya.depan }}</h1>
        <div v-if="saya.jabatan || saya.perusahaan" class="peran">{{ [saya.jabatan, saya.perusahaan].filter(Boolean).join(' · ') }}</div>
      </div>
      <Link href="/lapangan/tugas" class="lonceng" :aria-label="`${angka.perlu} perlu tindakan`">
        <IkonLapangan nama="lonceng" :tebal="1.8" />
        <span v-if="angka.perlu" class="lonceng-n">{{ angka.perlu > 99 ? '99+' : angka.perlu }}</span>
      </Link>
    </div>

    <div class="situs">
      <span v-if="site" class="situs-chip"><IkonLapangan nama="pin" :tebal="2" class="sorot" />{{ site }}</span>
      <span v-if="hujan" class="cuaca"><IkonLapangan :nama="Number(cuaca?.hujanMm) > 0 ? 'hujan' : 'awan'" :tebal="1.8" />{{ hujan }}</span>
    </div>

    <BilahLuring gelap />

    <div class="angka">
      <div>
        <div class="angka-n">{{ angkaLti }}</div>
        <div class="angka-k">{{ angka.tanpaLti === null ? 'Belum ada catatan LTI' : 'Hari tanpa LTI' }}</div>
      </div>
      <div>
        <div class="angka-n" :class="{ sorot: angka.perlu > 0 }">{{ angka.perlu }}</div>
        <div class="angka-k">Perlu tindakan</div>
      </div>
      <div>
        <div class="angka-n" :class="{ sorot: angka.peringatan > 0 }">{{ angka.peringatan }}</div>
        <div class="angka-k">Peringatan site</div>
      </div>
    </div>
  </header>

  <section v-if="r && (r.p2h || r.izin)" aria-labelledby="judul-shift">
    <div class="lp-bagian" style="padding-top:18px">
      <h2 id="judul-shift">Keadaan shift</h2>
      <span v-if="r.p2h" class="lp-mono lp-hitung">SHIFT {{ r.p2h.shift.toUpperCase() }}</span>
    </div>
    <div class="lp-kartu lp-daftar">
      <Link v-if="r.p2h" href="/lapangan/p2h" class="lp-baris">
        <span class="lp-petak" :class="r.p2h.ditahan ? 'nada-bahaya' : 'nada-jingga'"><IkonLapangan nama="truk" /></span>
        <span class="lp-baris-isi">
          <span class="shift-atas">
            <span class="lp-baris-judul">P2H unit</span>
            <span class="lp-mono shift-angka">{{ r.p2h.sudah }}/{{ r.p2h.total }}</span>
          </span>
          <span class="meter" role="img" :aria-label="`${p2hPersen} persen unit sudah diperiksa shift ini`">
            <span :style="{ width: p2hPersen + '%' }"></span>
          </span>
          <span class="lp-baris-ket" :class="r.p2h.ditahan ? 'nada-bahaya' : ''" style="display:block">
            {{ p2hBelum ? `${p2hBelum} belum diperiksa` : 'Semua unit sudah diperiksa' }}<template v-if="r.p2h.ditahan"> · {{ r.p2h.ditahan }} ditahan</template>
          </span>
        </span>
        <IkonLapangan nama="kanan" :tebal="2.2" class="lp-baris-panah" />
      </Link>
      <Link v-if="r.izin" href="/lapangan/izin" class="lp-baris">
        <span class="lp-petak" :class="r.izin.gas ? 'nada-bahaya' : 'nada-biru'"><IkonLapangan nama="izin" /></span>
        <span class="lp-baris-isi">
          <span class="shift-atas">
            <span class="lp-baris-judul">Izin kerja hari ini</span>
            <span class="lp-mono shift-angka">{{ r.izin.aktif }} aktif</span>
          </span>
          <span class="lp-baris-ket" :class="r.izin.gas ? 'nada-bahaya' : ''" style="display:block">
            <template v-if="r.izin.gas">{{ r.izin.gas }} perlu uji gas ulang</template>
            <template v-else-if="r.izin.hariIni">{{ r.izin.hariIni }} izin terjadwal · uji gas terkini</template>
            <template v-else>Tidak ada izin terjadwal hari ini</template>
          </span>
        </span>
        <IkonLapangan nama="kanan" :tebal="2.2" class="lp-baris-panah" />
      </Link>
    </div>
  </section>

  <section aria-labelledby="judul-peringatan">
    <div class="lp-bagian" style="padding-top:18px"><h2 id="judul-peringatan">Peringatan site</h2></div>
    <div v-if="peringatan.length" class="geser-kartu lp-geser">
      <component :is="w.url ? 'a' : 'div'" v-for="w in peringatan" :key="w.kode + w.judul" :href="w.url ?? undefined"
                 class="lp-kartu peringatan" :class="w.level === 'siaga' ? 'nada-bahaya' : 'nada-waspada'">
        <div class="peringatan-kepala">
          <span class="lp-petak kecil" :class="w.level === 'siaga' ? 'nada-bahaya' : 'nada-waspada'">
            <IkonLapangan :nama="w.jenis === 'air' ? 'air' : 'lereng'" :tebal="2" />
          </span>
          <span class="lp-mono peringatan-kode">{{ w.kode }}</span>
          <span class="lp-pil" :class="w.level === 'siaga' ? 'nada-bahaya' : 'nada-waspada'">{{ w.level === 'siaga' ? 'Siaga' : 'Waspada' }}</span>
        </div>
        <div class="peringatan-judul">{{ w.judul }}</div>
        <div class="peringatan-ket">{{ w.ket }}</div>
        <template v-if="w.persen !== null">
          <div class="isi-bar" role="img" :aria-label="`Terisi ${Math.round(w.persen)} persen, batas siaga 90 persen`">
            <span :style="{ width: w.persen + '%', background: w.level === 'siaga' ? 'var(--bahaya)' : 'var(--waspada)' }"></span>
            <i></i>
          </div>
          <div class="lp-mono peringatan-kaki"><span>{{ w.kaki || '' }}</span><span>siaga 90%</span></div>
        </template>
        <div v-else-if="w.kaki" class="lp-mono peringatan-kaki"><span>{{ w.kaki }}</span></div>
      </component>
    </div>
    <div v-else class="lp-kartu tenang">
      <span class="lp-petak nada-aman"><IkonLapangan nama="perisai" /></span>
      <div>
        <div class="tenang-judul">Tidak ada peringatan</div>
        <div class="tenang-ket">Kolam di bawah 70% kapasitas dan lereng di bawah ambang waspada.</div>
      </div>
    </div>
  </section>

  <section aria-labelledby="judul-tindakan">
    <div class="lp-bagian">
      <h2 id="judul-tindakan">Perlu tindakan Anda</h2>
      <Link v-if="angka.perlu > tindakan.length" href="/lapangan/tugas">Lihat semua {{ angka.perlu }}</Link>
      <span v-else class="lp-mono lp-hitung">{{ angka.perlu }}</span>
    </div>
    <div v-if="tindakan.length" class="lp-kartu lp-daftar">
      <Link v-for="t in tindakan" :key="t.kode + t.judul" :href="t.url" class="lp-baris">
        <span class="lp-petak" :class="'nada-' + t.nada"><IkonLapangan :nama="IKON_TINDAKAN[t.jenis]" /></span>
        <span class="lp-baris-isi">
          <span class="lp-mono lp-baris-kode" style="display:block">{{ t.kode }}</span>
          <span class="lp-baris-judul" style="display:block">{{ t.judul }}</span>
          <span class="lp-baris-ket" :class="'nada-' + t.nada" style="display:block">{{ t.ket }}</span>
        </span>
        <IkonLapangan nama="kanan" :tebal="2.2" class="lp-baris-panah" />
      </Link>
    </div>
    <div v-else class="lp-kosong"><strong>Tidak ada yang menunggu Anda</strong>Laporan, uji gas, dan P2H shift ini sudah beres.</div>
  </section>

  <section v-if="bahaya" aria-labelledby="judul-kinerja">
    <div class="lp-bagian">
      <h2 id="judul-kinerja">Kinerja keselamatan</h2>
      <span class="lp-mono lp-hitung">30 HARI</span>
    </div>
    <div class="lp-kartu kinerja">
      <dl class="kpi">
        <div>
          <dt>Laporan bahaya</dt>
          <dd class="lp-angka">{{ bilangan(bahaya.total) }}</dd>
        </div>
        <div>
          <dt>Ditutup</dt>
          <dd class="lp-angka">{{ bahaya.persen === null ? '—' : bahaya.persen + '%' }}<small v-if="bahaya.total">{{ bahaya.ditutup }} dari {{ bahaya.total }}</small></dd>
        </div>
        <div>
          <dt>Masih terbuka</dt>
          <dd class="lp-angka">{{ bilangan(bahaya.terbuka) }}</dd>
        </div>
        <div>
          <dt>Lewat tenggat</dt>
          <dd class="lp-angka" :class="{ merah: bahaya.lewat > 0 }">{{ bilangan(bahaya.lewat) }}</dd>
        </div>
      </dl>

      <div class="tren" role="img"
           :aria-label="'Laporan bahaya 7 hari terakhir: ' + bahaya.tren.map((t) => `${t.label} ${t.n}`).join(', ')">
        <div class="tren-judul"><span>Laporan per hari</span><span class="lp-mono">7 HARI</span></div>
        <div class="tren-batang">
          <div v-for="(t, i) in bahaya.tren" :key="i" class="tren-kolom" :class="{ kini: t.kini }">
            <span class="tren-n lp-mono">{{ t.n || '' }}</span>
            <span class="tren-isi" :style="{ height: tinggiBatang(t.n) + '%' }"></span>
            <span class="tren-hari">{{ t.kini ? 'Ini' : t.label }}</span>
          </div>
        </div>
      </div>

      <div class="risiko">
        <div class="tren-judul"><span>Risiko laporan terbuka</span><span class="lp-mono">{{ risikoTotal }}</span></div>
        <div v-if="risikoTotal" class="risiko-bar" role="img"
             :aria-label="RISIKO.map((x) => `${x.label} ${bahaya!.risiko[x.kunci]}`).join(', ')">
          <span v-for="x in RISIKO" v-show="bahaya.risiko[x.kunci] > 0" :key="x.kunci"
                :style="{ flexGrow: bahaya.risiko[x.kunci], background: x.warna }"></span>
        </div>
        <div v-else class="risiko-kosong">Tidak ada laporan terbuka.</div>
        <ul class="risiko-legenda">
          <li v-for="x in RISIKO" :key="x.kunci"><i :style="{ background: x.warna }"></i>{{ x.label }} <b class="lp-mono">{{ bahaya.risiko[x.kunci] }}</b></li>
        </ul>
      </div>
    </div>
  </section>

  <section v-if="r?.saya" aria-labelledby="judul-saya">
    <div class="lp-bagian">
      <h2 id="judul-saya">Catatan saya</h2>
      <Link href="/lapangan/tugas">Laporan saya</Link>
    </div>
    <div class="lp-kartu saya">
      <Link href="/lapangan/tugas">
        <b class="lp-angka">{{ bilangan(r.saya.laporanBulan) }}</b>
        <span>Laporan {{ r.bulan }}</span>
      </Link>
      <Link href="/lapangan/sertifikat">
        <b class="lp-angka">{{ bilangan(r.saya.sertifikat) }}</b>
        <span>Sertifikat</span>
      </Link>
      <Link href="/lapangan/sertifikat">
        <b class="lp-angka">{{ bilangan(r.saya.kursus) }}</b>
        <span>Pelatihan berjalan</span>
      </Link>
    </div>
  </section>

  <section aria-labelledby="judul-pintasan">
    <div class="lp-bagian"><h2 id="judul-pintasan">Pintasan</h2></div>
    <div class="pintasan">
      <Link href="/lapangan/lapor" class="lp-kartu">
        <span class="lp-petak nada-bahaya"><IkonLapangan nama="bahaya" /></span>
        <span><strong>Lapor bahaya</strong><small>Matriks 5×5, bisa luring</small></span>
      </Link>
      <Link href="/lapangan/p2h" class="lp-kartu">
        <span class="lp-petak nada-jingga"><IkonLapangan nama="truk" /></span>
        <span><strong>P2H unit</strong><small>{{ r?.p2h ? `${p2hBelum} belum diperiksa` : 'Pemeriksaan pra-operasi' }}</small></span>
      </Link>
      <Link href="/lapangan/izin" class="lp-kartu">
        <span class="lp-petak nada-biru"><IkonLapangan nama="izin" /></span>
        <span><strong>Izin kerja</strong><small>{{ r?.izin ? `${r.izin.aktif} aktif hari ini` : 'Uji gas & penutupan' }}</small></span>
      </Link>
      <Link href="/lapangan/sertifikat" class="lp-kartu">
        <span class="lp-petak nada-aman"><IkonLapangan nama="sertifikat" /></span>
        <span><strong>Sertifikat</strong><small>Kartu & verifikasi</small></span>
      </Link>
    </div>
  </section>

  <p class="kaki lp-mono">EQOHSEE · MODE LAPANGAN<template v-if="site"> · {{ site.toUpperCase() }}</template></p>
</template>

<style scoped>
.kepala { background: var(--ink); padding: calc(env(safe-area-inset-top, 0px) + 14px) 0 18px; color: #FFFFFF; }
.sapa { display: flex; align-items: center; gap: 12px; padding: 0 20px; }
.avatar { width: 44px; height: 44px; border-radius: 22px; background: #123A34; border: 1px solid rgba(255, 255, 255, .14); display: grid; place-items: center; font-size: 15px; font-weight: 700; flex: none; }
.sapa-isi { flex: 1; min-width: 0; }
.waktu { font-size: 11px; letter-spacing: .06em; color: rgba(255, 255, 255, .66); }
h1 { margin: 3px 0 0; font-size: 20px; font-weight: 700; letter-spacing: -.01em; line-height: 1.15; overflow-wrap: anywhere; }
.lonceng { position: relative; width: 44px; height: 44px; border-radius: 22px; border: 1px solid rgba(255, 255, 255, .18); display: grid; place-items: center; flex: none; color: #FFFFFF; }
.lonceng svg { width: 21px; height: 21px; }
.lonceng-n { position: absolute; top: -3px; right: -3px; min-width: 20px; height: 20px; padding: 0 4px; border-radius: 10px; background: var(--sinyal); color: var(--ink); font-size: 11px; font-weight: 700; display: grid; place-items: center; border: 2px solid var(--ink); }

.situs { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 16px 20px 0; flex-wrap: wrap; }
.situs-chip { display: inline-flex; align-items: center; gap: 7px; min-height: 36px; padding: 0 12px 0 10px; border-radius: 18px; background: #0B2E29; border: 1px solid rgba(255, 255, 255, .12); font-size: 13.5px; font-weight: 600; max-width: 100%; }
.situs-chip svg { width: 16px; height: 16px; flex: none; }
/* Sorotan di atas kepala gelap: lime sinyal merek (9,2:1 pada #072420),
   bukan jingga identitas lama. */
.sorot { color: var(--sinyal); }
.cuaca { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: rgba(255, 255, 255, .76); white-space: nowrap; }
.cuaca svg { width: 17px; height: 17px; }

.angka { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 18px 20px 0; border-top: 1px solid rgba(255, 255, 255, .12); padding-top: 14px; }
.angka > div { padding: 0 12px; border-left: 1px solid rgba(255, 255, 255, .12); }
.angka > div:first-child { padding-left: 0; border-left: 0; }
.angka-n { font-size: 30px; font-weight: 700; font-stretch: 88%; line-height: 1; font-variant-numeric: tabular-nums; }
.angka-n.sorot { color: var(--sinyal); }
.angka-k { font-size: 12.5px; color: rgba(255, 255, 255, .68); margin-top: 6px; line-height: 1.25; }

.geser-kartu { padding: 12px 20px 2px; scroll-snap-type: x mandatory; }
.peringatan { flex: none; width: min(282px, 80vw); padding: 14px 16px; scroll-snap-align: start; display: block; }
.peringatan-kepala { display: flex; align-items: center; gap: 10px; }
.lp-petak.kecil { width: 32px; height: 32px; border-radius: 9px; }
.lp-petak.kecil svg { width: 18px; height: 18px; }
.peringatan-kode { font-size: 11.5px; font-weight: 500; color: var(--abu2); letter-spacing: .04em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.peringatan-kepala .lp-pil { margin-left: auto; }
.peringatan-judul { font-size: 19px; font-weight: 700; color: var(--ink); margin-top: 12px; letter-spacing: -.01em; }
.peringatan-ket { font-size: 13.5px; line-height: 1.45; color: var(--abu2); margin-top: 3px; }
.isi-bar { position: relative; height: 6px; border-radius: 3px; background: var(--garis3); margin-top: 12px; }
.isi-bar span { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 3px; }
.isi-bar i { position: absolute; left: 90%; top: -3px; width: 2px; height: 12px; background: var(--ink); }
.peringatan-kaki { display: flex; justify-content: space-between; gap: 8px; font-size: 10.5px; color: var(--abu3); margin-top: 8px; white-space: nowrap; }
.peringatan-kaki span:first-child { overflow: hidden; text-overflow: ellipsis; }

.tenang { margin: 12px 20px 0; padding: 14px 16px; display: flex; gap: 12px; align-items: center; }
.tenang-judul { font-size: 15px; font-weight: 700; color: var(--ink); }
.tenang-ket { font-size: 13px; line-height: 1.45; color: var(--abu2); margin-top: 2px; }

.peran { font-size: 12.5px; color: rgba(255, 255, 255, .62); margin-top: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* Keadaan shift */
.shift-atas { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.shift-atas .lp-baris-judul { margin-top: 0; }
.shift-angka { font-size: 12.5px; font-weight: 600; color: var(--ink); flex: none; }
.meter { display: block; height: 6px; border-radius: 3px; background: var(--garis3); margin: 7px 0 2px; overflow: hidden; }
.meter span { display: block; height: 100%; background: var(--jingga); border-radius: 3px; }

/* Kinerja keselamatan */
.kinerja { margin: 12px 20px 0; padding: 4px 16px 16px; }
.kpi { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); margin: 0; }
.kpi > div { padding: 12px 0; border-top: 1px solid var(--garis3); }
.kpi > div:nth-child(-n+2) { border-top: 0; }
.kpi > div:nth-child(even) { padding-left: 14px; border-left: 1px solid var(--garis3); }
.kpi dt { font-size: 12px; color: var(--abu3); font-weight: 600; }
.kpi dd { margin: 4px 0 0; font-size: 26px; font-weight: 700; font-stretch: 88%; color: var(--ink); line-height: 1; display: flex; align-items: baseline; gap: 6px; flex-wrap: wrap; }
.kpi dd small { font-size: 11.5px; font-weight: 600; color: var(--abu3); font-stretch: 100%; }
.kpi dd.merah { color: var(--bahaya-teks); }

.tren, .risiko { border-top: 1px solid var(--garis3); padding-top: 12px; margin-top: 2px; }
.risiko { margin-top: 14px; }
.tren-judul { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; font-size: 12.5px; font-weight: 700; color: var(--ink); }
.tren-judul .lp-mono { font-size: 11px; font-weight: 500; color: var(--abu3); letter-spacing: .04em; }
.tren-batang { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; height: 92px; margin-top: 10px; align-items: end; }
.tren-kolom { height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 4px; min-width: 0; }
.tren-n { font-size: 10.5px; color: var(--abu2); min-height: 13px; }
.tren-isi { width: 100%; max-width: 26px; border-radius: 5px 5px 2px 2px; background: #C9D6D2; flex: none; }
.tren-kolom.kini .tren-isi { background: var(--jingga); }
.tren-hari { font-size: 10.5px; color: var(--abu3); font-weight: 600; text-transform: capitalize; }
.tren-kolom.kini .tren-hari { color: var(--ink); font-weight: 700; }
/* Tinggi persen batang dihitung terhadap ruang di atas label hari. */
.tren-kolom { position: relative; }
.tren-kolom .tren-isi { max-height: calc(100% - 34px); }

.risiko-bar { display: flex; gap: 3px; height: 10px; margin-top: 10px; border-radius: 5px; overflow: hidden; }
.risiko-bar span { min-width: 6px; }
.risiko-kosong { font-size: 13px; color: var(--abu2); margin-top: 8px; }
.risiko-legenda { display: flex; flex-wrap: wrap; gap: 6px 14px; list-style: none; padding: 0; margin: 10px 0 0; font-size: 12.5px; color: var(--abu2); }
.risiko-legenda li { display: inline-flex; align-items: center; gap: 6px; }
.risiko-legenda i { width: 9px; height: 9px; border-radius: 3px; display: inline-block; }
.risiko-legenda b { color: var(--ink); font-weight: 600; }

/* Catatan saya */
.saya { margin: 12px 20px 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.saya a { padding: 14px 12px; display: flex; flex-direction: column; gap: 4px; min-height: 72px; border-left: 1px solid var(--garis3); }
.saya a:first-child { border-left: 0; }
.saya b { font-size: 24px; font-weight: 700; font-stretch: 88%; color: var(--ink); line-height: 1; }
.saya span { font-size: 12px; color: var(--abu3); font-weight: 600; line-height: 1.25; }

.pintasan { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; padding: 12px 20px 0; }
.pintasan a { display: flex; align-items: center; gap: 10px; padding: 12px; min-height: 64px; color: var(--ink); }
.pintasan a > span:last-child { min-width: 0; display: flex; flex-direction: column; }
.pintasan strong { font-size: 14px; font-weight: 700; }
.pintasan small { font-size: 11.5px; color: var(--abu3); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 340px) { .pintasan { grid-template-columns: minmax(0, 1fr); } }

.kaki { text-align: center; font-size: 10.5px; letter-spacing: .08em; color: var(--abu4); margin: 22px 20px 0; }
</style>
