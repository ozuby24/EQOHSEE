/** Bantuan tampilan membership Cloud (harga, status, lencana). */

export function rupiah(n: number | null | undefined): string {
  return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
}

/** Rp149rb · Rp1,49jt — untuk kartu harga yang ringkas. */
export function rupiahRingkas(n: number | null | undefined): string {
  const v = Number(n || 0);
  if (v >= 1_000_000) return `Rp${(v / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 })}jt`;
  if (v >= 1_000) return `Rp${Math.round(v / 1_000).toLocaleString('id-ID')}rb`;

  return `Rp${v.toLocaleString('id-ID')}`;
}

export function tanggal(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso.length <= 10 ? `${iso}T00:00:00` : iso);

  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
}

export const WARNA_STATUS: Record<string, string> = {
  uji_coba: 'bg-sky-50 text-sky-800 border-sky-200',
  aktif: 'bg-emerald-50 text-emerald-800 border-emerald-200',
  tenggang: 'bg-amber-50 text-amber-800 border-amber-200',
  terbatas: 'bg-rose-50 text-rose-700 border-rose-200',
  berhenti: 'bg-stone-100 text-stone-600 border-stone-200',
  lunas: 'bg-emerald-50 text-emerald-800 border-emerald-200',
  menunggu_bayar: 'bg-amber-50 text-amber-800 border-amber-200',
  menunggu_verifikasi: 'bg-sky-50 text-sky-800 border-sky-200',
  ditolak: 'bg-rose-50 text-rose-700 border-rose-200',
  batal: 'bg-stone-100 text-stone-600 border-stone-200',
  kedaluwarsa: 'bg-stone-100 text-stone-600 border-stone-200',
};

export interface PaketHarga {
  kode: string;
  slug: string;
  nama: string;
  sebutan: string;
  lencana: string;
  bulanan: number | null;
  tahunan: number | null;
  hemat: number;
  ujiCoba: number;
  beli: boolean;
  sorotan: string[];
  kuota: { pengguna: number; iup: number; iujp: number; modulAudit: number; aiKredit: number; penyimpananMb: number };
  unggulan: boolean;
}

export interface TambahanHarga {
  kode: string;
  nama: string;
  harga: number;
  tersedia: boolean;
  modul: string[];
  aktif?: boolean;
  boleh?: boolean;
  perkiraan?: number | null;
}

export interface RingkasHak {
  mode: 'cloud';
  paket: string;
  namaPaket: string;
  lencana: string | null;
  status: string | null;
  statusLabel: string | null;
  berakhir: string | null;
  sisaHari: number | null;
  iklan: boolean;
  demo: boolean;
  pemilik: boolean;
  workspace: boolean;
  pernahUjiCoba: boolean;
  /** Paket & lama uji coba workspace baru (Update 35: Silver 7 hari). */
  ujiCoba: { paket: string; nama: string; hari: number };
  /** Penawaran lanjut personal sesudah uji coba (Update 33). */
  penawaran?: PenawaranLanjut | null;
}

/** Konversi::penawaran() — kupon satu workspace, terpasang otomatis di checkout. */
export interface PenawaranLanjut {
  kode: string;
  label: string;
  berakhir: string | null;
  sisaHari: number;
  /** Paket yang dicoba (mis. "Silver") — tautan utama melanjutkannya. */
  paket: string;
  tautan: string;
  tautanGold: string;
}
