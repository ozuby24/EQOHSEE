/**
 * Bantu bersama halaman MOHIS.
 *
 * Satu aturan yang berlaku di seluruh modul: NULL pada angka agregat
 * berarti DISAMARKAN (sel kecil di bawah ambang supresi), bukan nol dan
 * bukan "tidak ada data". Keduanya ditulis berbeda — "<5" dan "—" — dan
 * tidak pernah diganti nol. Dasbor yang menulis nol untuk sel yang
 * disamarkan melaporkan bahwa departemen itu bebas hipertensi, padahal
 * yang terjadi hanyalah anggotanya terlalu sedikit untuk ditampilkan.
 */
import { nextTick, watch, type Ref } from 'vue';
import { KEADAAN } from '../../Grafik/warna';
import { n } from '../../energi';

export { alamat, hariIni } from '../Statistik/bantu';

/** Urutan kategori RAHMA — dari teringan. */
export const KATEGORI_RAHMA = ['Low', 'Medium', 'High', 'Critical'] as const;

/**
 * Kategori RAHMA adalah KEADAAN (makin berat makin mendesak), jadi
 * warnanya warna keadaan — dan selalu disertai labelnya.
 */
export const WARNA_RAHMA: Record<string, string> = {
  Low: KEADAAN.baik, Medium: KEADAAN.ingat, High: KEADAAN.serius, Critical: KEADAAN.gawat,
};

/** Kelas pita (lencana) per keadaan. */
export const PITA_RAHMA: Record<string, string> = {
  Low: 'mh-hijau', Medium: 'mh-emas', High: 'mh-jingga', Critical: 'mh-merah',
};

export const PITA_PRIORITAS: Record<string, string> = {
  URGENT_CLINICAL_REVIEW: 'mh-merah', HIGH_PRIORITY: 'mh-jingga', REVIEW_REQUIRED: 'mh-emas', LOWER_PRIORITY: 'mh-abu',
};

export const WARNA_PRIORITAS: Record<string, string> = {
  URGENT_CLINICAL_REVIEW: KEADAAN.gawat, HIGH_PRIORITY: KEADAAN.serius, REVIEW_REQUIRED: KEADAAN.ingat, LOWER_PRIORITY: KEADAAN.netral,
};

/** Status kelayakan kerja — urutan dari layak penuh sampai tidak layak. */
export const URUT_KELAYAKAN = ['fit', 'fit_with_restrictions', 'temporarily_unfit', 'unfit'] as const;

export const WARNA_KELAYAKAN: Record<string, string> = {
  fit: KEADAAN.baik, fit_with_restrictions: KEADAAN.ingat, temporarily_unfit: KEADAAN.serius, unfit: KEADAAN.gawat,
};

export const PITA_KELAYAKAN: Record<string, string> = {
  fit: 'mh-hijau', fit_with_restrictions: 'mh-emas', temporarily_unfit: 'mh-jingga', unfit: 'mh-merah',
};

/** Kelas pajanan terhadap NAB. */
export const WARNA_KELAS: Record<string, string> = { aman: KEADAAN.baik, waspada: KEADAAN.ingat, lampau: KEADAAN.gawat };
export const PITA_KELAS: Record<string, string> = { aman: 'mh-hijau', waspada: 'mh-emas', lampau: 'mh-merah' };

/** Sumbu matriks RAHMA. */
export const SUMBU_X = ['', 'JCS rendah', 'JCS sedang', 'JCS tinggi'];
export const SUMBU_X_KET = ['', 'Σ poin ≤ 1', 'Σ poin 2–4', 'Σ poin ≥ 5'];
export const SUMBU_Y = ['', 'Non-MetS', 'Obesitas sentral', 'Sindrom metabolik'];
export const SUMBU_Y_KET = ['', 'tanpa obesitas sentral', 'risiko metabolik dini', '≥ 3 kriteria'];

/**
 * Angka agregat yang mungkin disamarkan. `null` = di bawah ambang,
 * `undefined` = tidak ada.
 */
export function samar(v: number | null | undefined, ambang: number, d = 0): string {
  if (v === undefined) return '—';
  if (v === null) return `<${ambang}`;

  return n(v, d);
}

export function samarPersen(v: number | null | undefined, d = 1): string {
  if (v === null || v === undefined) return '—';

  return n(v, d) + '%';
}

/** Tanggal + jam dari ISO-8601, waktu lokal peramban. */
export function tglJam(v: string | null | undefined): string {
  if (!v) return '—';
  const d = new Date(v);
  if (isNaN(d.getTime())) return '—';

  return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

/** Sisa waktu terhadap tenggat, dibaca manusia: "lewat 5 jam", "2 hari lagi". */
export function sisaWaktu(jam: number | null | undefined): string {
  if (jam === null || jam === undefined) return '—';
  if (jam < 0) {
    const j = -jam;

    return j < 48 ? `lewat ${Math.max(1, Math.round(j))} jam` : `lewat ${Math.round(j / 24)} hari`;
  }

  return jam < 48 ? `${Math.max(1, Math.round(jam))} jam lagi` : `${Math.round(jam / 24)} hari lagi`;
}

/** Usia dari tanggal lahir 'YYYY-MM-DD' pada tanggal acuan. */
export function usiaPada(lahir: string | null | undefined, acuan: string): number | null {
  if (!lahir || !/^\d{4}-\d{2}-\d{2}$/.test(lahir) || !/^\d{4}-\d{2}-\d{2}$/.test(acuan)) return null;
  const [ly, lm, ld] = lahir.split('-').map(Number);
  const [ay, am, ad] = acuan.split('-').map(Number);

  return ay - ly - (am < lm || (am === lm && ad < ld) ? 1 : 0);
}

/** Bulan pendek dari 'YYYY-MM': "Mar 26". */
export function bulanPendek(ym: string): string {
  if (!/^\d{4}-\d{2}$/.test(ym)) return ym;
  const d = new Date(`${ym}-01T00:00:00`);

  return d.toLocaleDateString('id-ID', { month: 'short' }).replace('.', '') + ' ' + ym.slice(2, 4);
}

/** Satu entri kamus observasi dari server (MohisController::kamusObservasi). */
export type KamusObservasi = {
  kode: string; l: string; g: string; satuan: string[]; opsi: Record<string, string> | null;
  min: number | null; maks: number | null; des: number | null; bulat: boolean;
};

/**
 * Angka dari isian formulir — menerima koma desimal ("5,4") dan titik
 * ribuan ("1.250,5"). Hanya untuk pratinjau di peramban; server membaca
 * isian aslinya sendiri. `null` bila bukan angka.
 */
export function angkaIsian(s: string | null | undefined): number | null {
  const t = String(s ?? '').trim().replace(/\s/g, '');
  if (!t) return null;
  const v = Number(/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(t) ? t.replace(/\./g, '').replace(',', '.') : t.replace(',', '.'));

  return isFinite(v) ? v : null;
}

/*
  Kode yang dikirim mesin skor dibaca manusia di sini. Kode mentah tidak
  pernah tampil di layar; kode baru yang belum terdaftar tampil apa
  adanya supaya tetap terlihat dan segera ditambahkan ke daftar ini.
*/
const PERINGATAN: Record<string, string> = {
  'out_of_study_range_warning:usia': 'Usia di luar rentang studi JCS (25–64 tahun).',
  'out_of_study_range_warning:bmi': 'IMT di bawah rentang studi JCS (< 13,79 kg/m²).',
  BMI_OUT_OF_COHORT_RANGE: 'IMT di atas rentang kohort studi JCS (> 35,58 kg/m²) — tafsirkan dengan hati-hati.',
  'out_of_range_warning:usia': 'Usia di luar rentang validasi skor ini.',
  low_quality_test: 'Mutu uji rendah — hasil tidak dipakai untuk pemicu otomatis maupun pembanding.',
};
export const teksPeringatan = (w: string) => PERINGATAN[w] ?? w;

const TUMPANG: Record<string, string> = {
  BLOOD_PRESSURE: 'Tekanan darah ikut dihitung di kedua sumbu (JCS dan MetS).',
  DIABETES_GLUCOSE: 'Gula darah/diabetes ikut dihitung di kedua sumbu (JCS dan MetS).',
};
export const teksTumpang = (w: string) => TUMPANG[w] ?? w;

/** Data yang dibutuhkan skor tetapi bukan observasi MCU (diambil dari data pekerja). */
const DATA_LAIN: Record<string, string> = { USIA: 'Usia', JENIS_KELAMIN: 'Jenis kelamin' };
/** Nama data yang kurang: label kamus bila ada, lalu data pekerja, lalu kodenya. */
export function namaData(kode: string, kamus: Map<string, { l: string }>): string {
  return kamus.get(kode)?.l ?? DATA_LAIN[kode] ?? kode;
}

/** Kelas hasil ukur terhadap NAB — sama dengan SurveilansController::kelas (action level 50 %). */
export function kelasRasio(r: number | null | undefined): 'aman' | 'waspada' | 'lampau' | null {
  if (r === null || r === undefined || !isFinite(r)) return null;

  return r > 1 ? 'lampau' : (r >= 0.5 ? 'waspada' : 'aman');
}
export const LABEL_KELAS: Record<string, string> = { aman: '< 50% NAB', waspada: 'Action level', lampau: 'Melampaui NAB' };

/**
 * Rasio NAB sebagai persen, satu format untuk seluruh modul. Nilai di
 * atas nol yang akan terbulatkan menjadi "0%" ditulis "< 1%": bising
 * kantor 57 dBA (dosis 0,2 %) bukan pajanan nol.
 */
export function persenNab(r: number | null | undefined): string {
  if (r === null || r === undefined || !isFinite(r)) return '—';

  return r > 0 && r < 0.005 ? '< 1%' : `${n(r * 100, 0)}%`;
}

/**
 * Hasil ukur pajanan: desimal mengikuti besarannya. Dua desimal tetap
 * menulis silika 0,021 mg/m³ sebagai "0,02" di samping NAB 0,025 —
 * pembaca lalu menghitung 80 %, padahal rasionya 84 %.
 */
export function angkaUkur(v: number | null | undefined): string {
  if (v === null || v === undefined || !isFinite(v)) return '—';
  const a = Math.abs(v);

  return n(v, a > 0 && a < 0.1 ? 3 : a < 10 ? 2 : 1);
}

/** NAB: angka ketetapan, tanpa nol di belakang (85, 3, 0,5, 0,025). */
export function angkaNab(v: number | null | undefined): string {
  if (v === null || v === undefined || !isFinite(v)) return '—';

  return v.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
}

/**
 * Panel samping (role=dialog): saat dibuka fokus pindah ke isian
 * pertama — supaya Esc dan Tab bekerja di dalamnya — dan saat ditutup
 * kembali ke tombol yang membukanya, bukan ke awal halaman.
 */
export function fokusPanel(buka: Ref<unknown>, wadah: Ref<HTMLElement | null>, pemilih = 'select, input, textarea'): void {
  let pemicu: HTMLElement | null = null;
  watch(() => !!buka.value, async (ya, tadi) => {
    if (ya && !tadi) {
      pemicu = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      await nextTick();
      wadah.value?.querySelector<HTMLElement>(pemilih)?.focus();
    } else if (!ya && tadi) {
      const p = pemicu;
      pemicu = null;
      if (p?.isConnected) p.focus();
    }
  });
}
