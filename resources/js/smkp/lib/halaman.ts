/**
 * Pembagian baris tabel berkas cetak ke lembar A4.
 *
 * Setiap lembar mencetak kopnya sendiri (nomor halaman ikut berubah), jadi
 * tabel panjang tidak boleh dibiarkan meluber ke halaman fisik berikutnya
 * tanpa kop. Tinggi tiap baris diperkirakan dari jumlah baris teks pada sel
 * terpanjangnya — nama kriteria SMKP mengikuti teks resmi Kepdirjen dan
 * cukup panjang untuk terlipat dua atau tiga baris.
 */

/** Perkiraan jumlah baris teks bila `teks` dilipat per kata pada `lebar` karakter. */
export function jumlahBaris(teks: string | null | undefined, lebar: number): number {
    let n = 0;
    for (const paragraf of String(teks ?? '').split('\n')) {
        let baris = 1, isi = 0;
        for (const kata of paragraf.split(/\s+/).filter(Boolean)) {
            if (isi === 0) isi = kata.length;
            else if (isi + 1 + kata.length <= lebar) isi += 1 + kata.length;
            else { baris++; isi = kata.length; }
            while (isi > lebar) { baris++; isi -= lebar; }
        }
        n += baris;
    }
    return Math.max(1, n);
}

/**
 * Isi lembar demi lembar sampai ruangnya habis. `ruang(i)` = tinggi yang
 * tersedia untuk baris tabel pada lembar ke-i (px); `ekor` = tinggi penutup
 * yang harus muat di lembar terakhir (baris total, tanda tangan) — bila tidak
 * muat, penutup mendapat lembar sendiri.
 */
export function bagiLembar<T>(baris: T[], tinggi: (b: T) => number, ruang: (lembarKe: number) => number, ekor = 0): T[][] {
    const hasil: T[][] = [[]];
    let pakai = 0;
    for (const b of baris) {
        const t = tinggi(b);
        if (hasil[hasil.length - 1].length && pakai + t > ruang(hasil.length - 1)) {
            hasil.push([]);
            pakai = 0;
        }
        hasil[hasil.length - 1].push(b);
        pakai += t;
    }
    if (ekor && pakai + ekor > ruang(hasil.length - 1)) hasil.push([]);
    return hasil;
}

/**
 * Potong teks panjang per kata menjadi bagian yang masing-masing paling
 * banyak `maksBaris` baris pada `lebar` karakter — untuk isian yang lebih
 * tinggi daripada satu lembar sehingga harus berlanjut ke lembar berikutnya.
 */
export function potongTeks(teks: string | null | undefined, lebar: number, maksBaris: number): string[] {
    const token = String(teks ?? '').split(/(\n)|[ \t]+/).filter((t) => t !== undefined && t !== '');
    const hasil: string[] = [];
    let kini = '';
    for (const t of token) {
        const calon = t === '\n' ? `${kini}\n` : kini === '' || kini.endsWith('\n') ? `${kini}${t}` : `${kini} ${t}`;
        if (t !== '\n' && kini.trim() !== '' && jumlahBaris(calon, lebar) > maksBaris) {
            hasil.push(kini.trim());
            kini = t;
        } else {
            kini = calon;
        }
    }
    if (kini.trim() !== '' || !hasil.length) hasil.push(kini.trim());
    return hasil;
}

/**
 * Ukuran satu blok berkas cetak hasil pengukuran DOM (px). Tabel yang boleh
 * terbelah antar lembar membawa tinggi kepala dan tiap barisnya; kepala
 * tabel dicetak ulang di lembar lanjutan.
 */
export interface UkuranBlok {
    /** Tinggi seluruh blok, termasuk jarak bawahnya. */
    tinggi: number;
    kepala?: number;
    baris?: number[];
    /** Jarak bawah blok — hanya terpakai setelah baris terakhir tabel. */
    jarak?: number;
    /** Judul: harus selembar dengan awal blok sesudahnya. */
    lekat?: boolean;
}

/** Blok ke-`i` (atau baris `dari`..`sampai` tabelnya) pada satu lembar. */
export interface PotonganBlok { i: number; dari?: number; sampai?: number }

/** Bagi blok yang sudah diukur ke lembar-lembar dengan ruang isi `ruang` px. */
export function bagiBlok(ukuran: UkuranBlok[], ruang: number): PotonganBlok[][] {
    const hasil: PotonganBlok[][] = [[]];
    let pakai = 0;
    const kini = () => hasil[hasil.length - 1];
    const baru = () => { if (kini().length) { hasil.push([]); pakai = 0; } };
    // Tabel pendek (≤ sepertiga lembar) tidak dibelah — pindah utuh bila tak muat.
    const tabel = (u: UkuranBlok | undefined): u is UkuranBlok & { baris: number[] } => !!u?.baris?.length && u.tinggi > ruang / 3;
    // Tinggi minimum awal blok ke-j: kepala + baris pertama untuk tabel; judul ikut menyeret blok sesudahnya.
    const awal = (j: number): number => {
        const u = ukuran[j];
        if (!u) return 0;
        if (tabel(u)) return (u.kepala ?? 0) + u.baris[0] + (u.baris.length === 1 ? u.jarak ?? 0 : 0);
        return u.tinggi + (u.lekat ? awal(j + 1) : 0);
    };

    ukuran.forEach((u, i) => {
        if (!tabel(u)) {
            if (pakai + awal(i) > ruang) baru();
            kini().push({ i });
            pakai += u.tinggi;
            return;
        }
        const n = u.baris.length;
        let dari = 0;
        let kepala = true;
        for (let r = 0; r < n;) {
            const t = u.baris[r] + (kepala ? u.kepala ?? 0 : 0) + (r === n - 1 ? u.jarak ?? 0 : 0);
            // Baris yang tak muat pindah ke lembar baru — kecuali lembarnya memang masih kosong.
            if (pakai + t > ruang && (r > dari || kini().length)) {
                if (r > dari) kini().push({ i, dari, sampai: r });
                baru();
                dari = r;
                kepala = true;
                continue;
            }
            pakai += t;
            kepala = false;
            r++;
        }
        kini().push({ i, dari, sampai: n });
    });

    return hasil.filter((h) => h.length);
}

/*
 * Aliran seksi teks (port DBEST #48): seksi satu sel teks yang tidak muat di
 * sisa lembar dipotong per kata mengikuti tinggi terukur — sisa lembar diisi
 * sampai batas bawah, lanjutannya di lembar berikutnya. Potongan pertama
 * sedikitnya AWAL_KATA kata dan potongan berikutnya sedikitnya AKHIR_KATA kata;
 * teks yang lebih pendek diperlakukan utuh. Seksi lekat sebelum seksi teks
 * cukup ditemani awal teksnya, sehingga judul dan tabel uraian tidak lagi
 * pindah ke lembar sendiri yang hampir kosong.
 */
export const AWAL_KATA = 24;
export const AKHIR_KATA = 12;

export interface SeksiAlir {
    /** Tinggi seksi utuh, termasuk jarak bawahnya. */
    tinggi: number;
    /** Harus selembar dengan awal seksi sesudahnya. */
    lekat?: boolean;
    /** Isi sel teks seksi yang boleh dialirkan; undefined = seksi utuh. */
    teks?: string;
}

/** Seksi ke-`i` pada satu lembar; `teks` hanya ada bila seksi dipotong. */
export interface PotonganSeksi { i: number; teks?: string; lanjut?: boolean; akhir?: boolean }

/** Tinggi potongan seksi ke-`i` berisi `teks`: `lanjut` = judul "(lanjutan)", `akhir` = membawa ekor & tinggi minimum sel. */
export type UkurPotongan = (i: number, teks: string, lanjut: boolean, akhir: boolean) => number;

const token = (teks: string) => teks.split(/(\s+)/);
const jumlahKata = (teks: string) => Math.ceil(token(teks).length / 2);

export function alirSeksi(u: SeksiAlir[], ruang: number, ukur: UkurPotongan): PotonganSeksi[][] {
    const alir = u.map((x) => x.teks !== undefined && (jumlahKata(x.teks) >= AWAL_KATA + AKHIR_KATA || x.tinggi > ruang));
    const tinggiAwal = new Map<number, number>();

    // Tinggi minimum awal seksi ke-j: seksi lekat menyeret seksi sesudahnya; seksi teks yang dialirkan cukup AWAL_KATA kata pertamanya.
    const awal = (j: number): number => {
        const x = u[j];
        if (!x) return 0;
        if (alir[j]) {
            if (!tinggiAwal.has(j)) tinggiAwal.set(j, ukur(j, token(x.teks ?? '').slice(0, 2 * AWAL_KATA - 1).join(''), false, false));
            return tinggiAwal.get(j) ?? 0;
        }
        return x.tinggi + (x.lekat ? awal(j + 1) : 0);
    };

    /**
     * Potongan terpanjang (per kata) yang muat dalam `sisa` px dan menyisakan AKHIR_KATA kata; null bila kurang
     * dari AWAL_KATA kata. `longgar` (lembar masih kosong, teks tetap tak muat): cukup sepatah kata per potongan.
     */
    const potong = (i: number, teks: string, lanjut: boolean, sisa: number, longgar: boolean) => {
        const minAwal = longgar ? 1 : AWAL_KATA;
        const minAkhir = longgar ? 1 : AKHIR_KATA;
        const tk = token(teks);
        const isi = (n: number) => tk.slice(0, 2 * n - 1).join('');
        let lo = 0;
        let hi = Math.ceil(tk.length / 2) - minAkhir;
        while (lo < hi) {
            const mid = Math.ceil((lo + hi) / 2);
            if (ukur(i, isi(mid), lanjut, false) <= sisa) lo = mid; else hi = mid - 1;
        }
        if (lo < minAwal) return null;
        // Daftar berbaris (dokumen bernomor, butir a), b)): potong di akhir baris terdekat, bukan di tengah butir.
        for (let j = lo; j >= Math.max(minAwal, lo - 40); j--) {
            if (/\n/.test(tk[2 * j - 1] ?? '')) { lo = j; break; }
        }
        return { teks: isi(lo), sisa: tk.slice(2 * lo).join('') };
    };

    const hasil: PotonganSeksi[][] = [[]];
    let pakai = 0;
    const kini = () => hasil[hasil.length - 1];
    const baru = () => { if (kini().length) { hasil.push([]); pakai = 0; } };

    u.forEach((x, i) => {
        if (!alir[i]) {
            if (pakai + awal(i) > ruang) baru();
            kini().push({ i });
            pakai += x.tinggi;
            return;
        }
        // Seksi teks: isi sisa lembar sampai batas bawah, lanjutannya di lembar berikutnya.
        let teks = x.teks ?? '';
        let lanjut = false;
        for (let aman = 0; aman < 200; aman++) {
            const tu = lanjut ? ukur(i, teks, true, true) : x.tinggi;
            const utuh: PotonganSeksi = lanjut ? { i, teks, lanjut: true, akhir: true } : { i };
            if (pakai + tu <= ruang) { kini().push(utuh); pakai += tu; return; }
            const p = potong(i, teks, lanjut, ruang - pakai, false) ?? (kini().length ? null : potong(i, teks, lanjut, ruang, true));
            if (!p) {
                if (!kini().length) { kini().push(utuh); pakai += tu; return; }
                baru();
                continue;
            }
            kini().push({ i, teks: p.teks, lanjut, akhir: false });
            baru();
            teks = p.sisa;
            lanjut = true;
        }
    });

    return hasil.filter((h) => h.length);
}
