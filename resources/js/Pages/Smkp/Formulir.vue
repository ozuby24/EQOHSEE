<script setup lang="ts">
/**
 * Pusat berkas audit SMKP (port DBEST #56): seluruh berkas resmi urut alur
 * audit (Tahap I, Tahap II, pelaporan) dengan tautan isian, cetak, dan Word
 * bila tersedia, beserta penanda tangannya. Uraian kesesuaian & OFI
 * disunting di halaman Kesesuaian & OFI.
 */
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import KepalaAudit from '../../Components/Smkp/KepalaAudit.vue';
import Ikon from '../../Components/Smkp/Ikon.vue';
import type { RingkasAudit } from '../../smkp/types';

const props = defineProps<{
  audit: RingkasAudit;
  ringkas: {
    kecukupan: { siap: boolean; belum: number };
    rencana: { terisi: number; total: number };
    hadir: { pembukaan: number; penutupan: number };
    penilaian: { terisi: number; total: number };
    kesesuaian: number;
    rekomendasi: number;
    ketidaksesuaian: number;
    kategori: Record<string, number>;
    rtl: number;
    laporan: boolean;
    respon: { teks: string; siap: boolean };
  };
  /** Penanda tangan dari server (App\Support\SmkpTtd), dalam sebutan singkat. */
  penanda: { beritaAcara: string[]; rencana: string[]; auditi: string; diketahui: string[]; respon: string };
  bisaSunting: boolean;
}>();

interface Berkas {
  judul: string;
  ket: string;
  status: string;
  lengkap: boolean;
  /** Halaman isian; null bila tersusun otomatis dari data lain. */
  isi: string | null;
  cetak: string;
  word?: string;
  ttd: string;
}

const id = props.audit.id;
const cetak = (jenis: string) => `/smkp/${id}/formulir/${jenis}/cetak`;

const kategoriTeks = computed(() => {
  const k = props.ringkas.kategori;
  return (['kritikal', 'mayor', 'minor'] as const).filter((x) => k[x]).map((x) => `${k[x]} ${x}`).join(' · ') || 'belum ada temuan';
});

const KELOMPOK = computed<Array<{ judul: string; ket: string; berkas: Berkas[] }>>(() => {
  const r = props.ringkas;
  const p = props.penanda;
  const hadir = (rapat: 'pembukaan' | 'penutupan', judul: string): Berkas => ({
    judul, ket: 'Nama, jabatan, perusahaan, dan tanda tangan peserta rapat.',
    status: `${r.hadir[rapat]} peserta`, lengkap: r.hadir[rapat] > 0,
    isi: `/smkp/${id}/rapat`, cetak: `/smkp/${id}/daftar-hadir/${rapat}`, ttd: 'Peserta rapat',
  });

  return [
    { judul: 'Tahap I', ket: 'Permulaan audit, tinjauan kecukupan dokumentasi, dan penyiapan Rencana Audit.', berkas: [
      { judul: 'Berita Acara Tahap I', ket: 'Hasil pelaksanaan tahapan awal: kontak awal, kelayakan, kecukupan dokumentasi, dan Rencana Audit.',
        status: r.kecukupan.siap ? 'Kecukupan dokumentasi tuntas' : `${r.kecukupan.belum} elemen belum ditinjau`, lengkap: r.kecukupan.siap,
        isi: `/smkp/${id}/tahap-1`, cetak: `/smkp/${id}/berita-acara`, word: `/smkp/${id}/berita-acara?unduh=word`, ttd: p.beritaAcara.join(', ') },
      { judul: 'Rencana Audit', ket: 'Tujuan, kriteria, ruang lingkup, tim, susunan kegiatan, metode & sampel, dan pengesahan.',
        status: `${r.rencana.terisi}/${r.rencana.total} komponen`, lengkap: r.rencana.terisi === r.rencana.total,
        isi: `/smkp/${id}/rencana`, cetak: `/smkp/${id}/rencana/cetak`, word: `/smkp/${id}/rencana/cetak?unduh=word`, ttd: p.rencana.join(', ') },
    ] },
    { judul: 'Tahap II', ket: 'Audit lapangan dan formulir Kepdirjen Minerba 185.K/37.04/DJB/2019.', berkas: [
      hadir('pembukaan', 'Daftar Hadir Rapat Pembukaan'),
      { judul: 'Formulir Kriteria Audit (Penilaian SMKP)', ket: 'Nilai tiap sub elemen dan sub-sub elemen, total & persentase nilai elemen berbobot.',
        status: `${r.penilaian.terisi}/${r.penilaian.total} butir dinilai`, lengkap: r.penilaian.total > 0 && r.penilaian.terisi === r.penilaian.total,
        isi: `/smkp/${id}/elemen/I`, cetak: cetak('penilaian'), ttd: 'Lead Auditor' },
      { judul: 'Formulir Kesesuaian', ket: 'Tersusun otomatis dari butir bernilai penuh, ditambah uraian tambahan auditor.',
        status: `${r.kesesuaian} uraian`, lengkap: r.kesesuaian > 0,
        isi: `/smkp/${id}/kesesuaian-ofi`, cetak: cetak('kesesuaian'), ttd: `Auditor, ${p.auditi}` },
      { judul: 'Formulir Ketidaksesuaian & Tindak Lanjut', ket: 'Satu formulir per temuan: uraian, lokasi, bukti, kategori, tindak lanjut auditi, verifikasi auditor.',
        status: `${r.ketidaksesuaian} temuan`, lengkap: r.ketidaksesuaian > 0,
        isi: `/smkp/${id}/temuan`, cetak: cetak('ketidaksesuaian'), ttd: `Auditor, ${p.auditi}; perbaikan ${p.auditi}; verifikasi Lead Auditor` },
      { judul: 'Rekapitulasi Ketidaksesuaian', ket: 'Daftar seluruh ketidaksesuaian beserta jumlah temuan kritikal, mayor, dan minor.',
        status: kategoriTeks.value, lengkap: r.ketidaksesuaian > 0, isi: null, cetak: cetak('rekapitulasi'), ttd: 'Lead Auditor' },
      { judul: 'Rekomendasi & Peluang untuk Perbaikan', ket: 'OFI dari kesesuaian yang berjustifikasi, ditambah rekomendasi lain per elemen dan sub elemen.',
        status: `${r.rekomendasi} uraian`, lengkap: r.rekomendasi > 0,
        isi: `/smkp/${id}/kesesuaian-ofi#rekomendasi`, cetak: cetak('rekomendasi'), ttd: 'Auditor' },
      hadir('penutupan', 'Daftar Hadir Rapat Penutupan'),
    ] },
    { judul: 'Pelaporan', ket: 'Tindak lanjut ketidaksesuaian, Respon Manajemen, dan Laporan Audit.', berkas: [
      { judul: 'Rencana Tindak Lanjut Ketidaksesuaian', ket: 'Akar permasalahan, tindakan koreksi, penanggung jawab, dan batas waktu tiap ketidaksesuaian.',
        status: `${r.rtl}/${r.ketidaksesuaian} terisi`, lengkap: r.ketidaksesuaian > 0 && r.rtl === r.ketidaksesuaian,
        isi: `/smkp/${id}/temuan`, cetak: cetak('tindak-lanjut'), ttd: 'Auditor' },
      { judul: 'Respon Manajemen', ket: 'Tanggapan dan komitmen manajemen auditi atas hasil audit, dalam format surat berkop perusahaan.',
        status: r.respon.teks, lengkap: r.respon.siap,
        isi: `/smkp/${id}/respon`, cetak: `/smkp/${id}/respon/cetak`, word: `/smkp/${id}/respon/cetak?unduh=word`, ttd: p.respon },
      { judul: 'Laporan Audit', ket: 'Laporan internal audit penerapan SMKP Minerba sesuai Kepdirjen 185.',
        status: r.laporan ? 'Tanggal laporan terisi' : 'Tanggal laporan belum diisi', lengkap: r.laporan,
        isi: `/smkp/${id}/laporan/isian`, cetak: `/smkp/${id}/laporan`, word: `/smkp/${id}/laporan?unduh=word`,
        ttd: `Tim auditor; diketahui ${p.diketahui.join(', ')}` },
    ] },
  ];
});

// Nomor urut berkas lintas kelompok.
const awalNomor = computed(() => KELOMPOK.value.reduce<number[]>((a, k, i) => [...a, i ? a[i - 1] + KELOMPOK.value[i - 1].berkas.length : 0], []));
</script>

<template>
  <div class="smkp-ui">
    <Head title="Formulir Audit" />
    <KepalaAudit :audit="audit" aktif="formulir" :bisa-sunting="bisaSunting" />

    <section class="kartu">
      <div class="kartu-kepala">
        <div>
          <h2 class="kartu-judul">Berkas Audit SMKP</h2>
          <p class="kartu-sub">Seluruh berkas resmi audit ini, urut alur audit. Isinya diambil dari isian audit, jadi tidak perlu diketik ulang.
            Uraian kesesuaian dan OFI disunting di <Link :href="`/smkp/${id}/kesesuaian-ofi`" class="font-semibold text-teal-700 hover:underline">Kesesuaian &amp; OFI</Link>.</p>
        </div>
      </div>

      <template v-for="(k, ki) in KELOMPOK" :key="k.judul">
        <div class="border-t border-slate-100 bg-slate-50/70 px-5 sm:px-6 py-2">
          <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">{{ k.judul }}</p>
          <p class="text-[12px] text-slate-500">{{ k.ket }}</p>
        </div>
        <ol class="divide-y divide-slate-100">
          <li v-for="(f, fi) in k.berkas" :key="f.judul"
              class="grid grid-cols-[36px_1fr] lg:grid-cols-[36px_1fr_190px_252px] items-center gap-x-4 gap-y-2 px-5 sm:px-6 py-4">
            <span class="grid place-items-center w-9 h-9 rounded-lg bg-navy-50 text-navy-800 text-[13px] font-bold tabular-nums">{{ awalNomor[ki] + fi + 1 }}</span>
            <div class="min-w-0">
              <p class="text-[14px] font-semibold text-navy-900">{{ f.judul }}</p>
              <p class="text-[12.5px] text-slate-500 leading-snug">{{ f.ket }}</p>
              <p class="mt-1 inline-flex items-start gap-1.5 text-[12px] text-slate-600">
                <Ikon nama="pensil" class="mt-0.5 w-3.5 h-3.5 shrink-0 text-slate-400" /><span>Tanda tangan: {{ f.ttd }}</span>
              </p>
            </div>
            <span class="col-start-2 lg:col-start-auto inline-flex items-center gap-1.5 text-[12.5px] font-medium" :class="f.lengkap ? 'text-hijau-700' : 'text-slate-500'">
              <Ikon :nama="f.lengkap ? 'centang-bulat' : 'jam'" class="w-4 h-4 shrink-0" />{{ f.status }}
            </span>
            <div class="col-start-2 lg:col-start-auto flex flex-wrap gap-2 lg:justify-end">
              <Link v-if="f.isi" :href="f.isi" class="btn-garis btn-kecil"><Ikon nama="pensil" class="w-4 h-4" /> Isi</Link>
              <a :href="f.cetak" target="_blank" rel="noopener" class="btn-garis btn-kecil"><Ikon nama="cetak" class="w-4 h-4" /> Cetak</a>
              <a v-if="f.word" :href="f.word" target="_blank" rel="noopener" class="btn-garis btn-kecil" :title="`Unduh ${f.judul} sebagai dokumen Word (.docx)`"><Ikon nama="unduh" class="w-4 h-4" /> Word</a>
            </div>
          </li>
        </ol>
      </template>
    </section>
  </div>
</template>
