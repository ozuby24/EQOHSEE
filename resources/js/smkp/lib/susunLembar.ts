/**
 * Pembagian berkas cetak panjang ke lembar A4 dari tinggi isi yang diukur:
 * blok dirender sekali di wadah ukur tersembunyi selebar A4 (`ukurEl`),
 * tiap blok/baris tabel diukur, lalu dibagi dengan bagiBlok. Dipakai Berita
 * Acara Tahap I dan Laporan Audit.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch, type ComputedRef } from 'vue';
import { alirSeksi, bagiBlok, bagiLembar, type PotonganBlok, type SeksiAlir, type UkuranBlok } from './halaman';
import type { BlokCetak } from './blokCetak';

/**
 * Jalankan `susun` setelah huruf wadah ukur termuat, lalu ulangi setiap kali
 * huruf baru selesai dimuat. Tata letak wadah ukur dipaksa lebih dulu agar
 * peramban mulai memuat hurufnya: `fonts.ready` yang ditunggu sebelum itu
 * sudah selesai, dan pengukuran pertama memakai huruf cadangan yang lebih
 * sempit — lembar lalu tercetak lebih panjang dari perkiraan.
 */
function ukurSetelahHuruf(ukurEl: { value: HTMLElement | null }, susun: () => Promise<void>) {
    const ulang = () => { void susun(); };
    onMounted(async () => {
        await nextTick();
        void ukurEl.value?.offsetHeight;
        await document.fonts?.ready;
        await susun();
        document.fonts?.addEventListener?.('loadingdone', ulang);
    });
    onBeforeUnmount(() => document.fonts?.removeEventListener?.('loadingdone', ulang));
}

/** Blok yang diukur: BlokCetak, atau blok halaman sendiri (surat Respon Manajemen) dengan `k` & `lekat`. */
type BlokUkur = { k: BlokCetak['k'] | (string & {}); lekat?: boolean };

// Judul, kalimat pengantar bertanda lekat, dan tanda tangan tidak dipisah dari blok sesudahnya.
const lekat = (b: BlokUkur | undefined) => !!b && (b.k === 'judul' || b.k === 'ttd' || ((b.k === 'teks' || b.k === 'daftar') && !!b.lekat));

/** `bawah`: ruang bawah lembar dalam mm (bawaan 16; surat Respon Manajemen menyisakan ruang kaki alamat). */
export function useSusunLembar(blok: ComputedRef<readonly BlokUkur[]>, opsi: { bawah?: number } = {}) {
    const ukurEl = shallowRef<HTMLElement | null>(null);
    const lembar = ref<PotonganBlok[][] | null>(null);

    async function susun() {
        await nextTick();
        const akar = ukurEl.value;
        const hal = akar?.querySelector<HTMLElement>('.smkp-lembar');
        const awal = akar?.querySelector<HTMLElement>('[data-awal]');
        if (!akar || !hal || !awal) return;
        const kotak = hal.getBoundingClientRect();
        const mm = kotak.width / 210;
        // Tinggi A4 − bantalan bawah (16 mm) − kop & bantalan atas; disisakan sedikit untuk pembulatan cetak.
        const ruang = 297 * mm - (opsi.bawah ?? 16) * mm - (awal.getBoundingClientRect().top - kotak.top) - 6;
        const ukuran: UkuranBlok[] = Array.from(akar.querySelectorAll<HTMLElement>('[data-blok]')).map((el, i) => {
            const tinggi = el.getBoundingClientRect().height;
            const tbl = el.querySelector<HTMLElement>('table[data-pecah]');
            if (!tbl) return { tinggi, lekat: lekat(blok.value[i]) };
            return {
                tinggi,
                kepala: tbl.querySelector('thead')?.getBoundingClientRect().height ?? 0,
                baris: Array.from(tbl.querySelectorAll(':scope > tbody > tr')).map((tr) => tr.getBoundingClientRect().height),
                jarak: tinggi - tbl.getBoundingClientRect().height,
            };
        });
        lembar.value = bagiBlok(ukuran, ruang);
    }

    ukurSetelahHuruf(ukurEl, susun);
    watch(blok, susun);

    return { ukurEl, lembar };
}

/**
 * Pembagian baris tabel formulir dari tinggi terukur: satu lembar contoh
 * berisi seluruh baris dirender tersembunyi — badan tabelnya bertanda
 * `data-baris`, penutupnya (jumlah, tanda tangan) `data-penutup`, dan bagian
 * yang hanya dicetak di lembar pertama (judul & identitas) `data-hanya-awal`.
 * Ruang baris = batas bawah isi lembar − puncak badan tabel (lembar
 * berikutnya mendapat tambahan setinggi bagian lembar pertama tadi);
 * penutup harus muat di lembar terakhir.
 */
export function useBarisLembar<T>(baris: ComputedRef<T[]>, lanskap = false) {
    const ukurEl = shallowRef<HTMLElement | null>(null);
    const halaman = shallowRef<T[][] | null>(null);

    async function susun() {
        await nextTick();
        const akar = ukurEl.value;
        const hal = akar?.querySelector<HTMLElement>('.smkp-lembar');
        const badan = akar?.querySelector<HTMLElement>('[data-baris]');
        if (!akar || !hal || !badan) return;
        const kotak = hal.getBoundingClientRect();
        const mm = kotak.width / (lanskap ? 297 : 210);
        // Batas bawah isi = tinggi lembar − bantalan bawah 16 mm; disisakan sedikit untuk pembulatan cetak.
        const ruang = (lanskap ? 210 : 297) * mm - 16 * mm - (badan.getBoundingClientRect().top - kotak.top) - 6;
        const tinggi = Array.from(badan.querySelectorAll(':scope > tr')).map((tr) => tr.getBoundingClientRect().height);
        const penutup = akar.querySelector<HTMLElement>('[data-penutup]')?.getBoundingClientRect().height ?? 0;
        const kepala = akar.querySelector<HTMLElement>('[data-hanya-awal]')?.getBoundingClientRect().height ?? 0;
        halaman.value = bagiLembar(baris.value.map((b, i) => ({ b, i })), (x) => tinggi[x.i] ?? 0, (k) => (k ? ruang + kepala : ruang), penutup)
            .map((h) => h.map((x) => x.b));
    }

    ukurSetelahHuruf(ukurEl, susun);
    watch(baris, susun);

    return { ukurEl, halaman };
}

/**
 * Formulir per butir (Formulir Ketidaksesuaian per temuan) yang seksinya
 * mengalir ke lembar sebanyak yang diperlukan: tiap grup selalu mulai di
 * lembar baru, seksinya ditempatkan berurutan menurut tinggi terukur
 * (`data-seksi="grup:seksi"` di wadah ukur, bertanda `data-awal` di puncak
 * isi lembar), dan seksi bertanda lekat tidak dipisah dari seksi sesudahnya.
 * Seksi teks bertanda `alir` yang tidak muat di sisa lembar mengisi sisa
 * lembar itu lalu berlanjut, tidak pindah utuh dan meninggalkan lembar
 * setengah kosong.
 *
 * `alir`: seksi satu sel teks ([data-teks]) yang dialirkan ke lembar berikutnya bila tidak muat (lib/halaman alirSeksi). */
export interface GrupSeksi { seksi: string[]; lekat?: string[]; alir?: string[] }

/** Potongan seksi teks yang dialirkan: isi selnya, judul "(lanjutan)", dan apakah membawa ekor (potongan terakhir). */
export interface Potongan { teks: string; lanjut: boolean; akhir: boolean }
export interface SeksiLembar { s: string; potongan?: Potongan }

/**
 * Salinan seksi terukur berisi `teks` (bukan DOM milik Vue, sehingga aman
 * diubah): judul [data-judul] diberi "(lanjutan)", sel [data-potong] tanpa
 * tinggi minimum kecuali potongan terakhir, ekor [data-ekor] hanya di
 * potongan terakhir. SeksiKetidaksesuaian menampilkan potongan dengan aturan
 * yang sama.
 */
function salinPotongan(el: HTMLElement, teks: string, lanjut: boolean, akhir: boolean): HTMLElement {
    const c = el.cloneNode(true) as HTMLElement;
    const isi = c.querySelector('[data-teks]');
    if (isi) isi.textContent = teks;
    if (lanjut) {
        const judul = c.querySelector('[data-judul]');
        if (judul) judul.textContent = `${judul.textContent ?? ''} (lanjutan)`;
    }
    const sel = c.querySelector<HTMLElement>('[data-potong]');
    if (sel && (lanjut || !akhir)) sel.style.height = 'auto';
    if (!akhir) c.querySelectorAll('[data-ekor]').forEach((e) => e.remove());
    return c;
}

export function useSeksiLembar(grup: ComputedRef<GrupSeksi[]>) {
    const ukurEl = shallowRef<HTMLElement | null>(null);
    const halaman = shallowRef<Array<{ grup: number; seksi: SeksiLembar[] }> | null>(null);

    async function susun() {
        await nextTick();
        const akar = ukurEl.value;
        const hal = akar?.querySelector<HTMLElement>('.smkp-lembar');
        const awal = akar?.querySelector<HTMLElement>('[data-awal]');
        if (!akar || !hal || !awal) return;
        const kotak = hal.getBoundingClientRect();
        const mm = kotak.width / 210;
        // Lembar lanjutan suatu grup diberi keterangan "(lanjutan)" (`data-lanjutan`); ruangnya disisihkan di semua lembar.
        const lanjutan = akar.querySelector<HTMLElement>('[data-lanjutan]')?.getBoundingClientRect().height ?? 0;
        const ruang = 297 * mm - 16 * mm - (awal.getBoundingClientRect().top - kotak.top) - lanjutan - 6;
        const elemen = new Map<string, HTMLElement>();
        akar.querySelectorAll<HTMLElement>('[data-seksi]').forEach((el) => elemen.set(el.dataset.seksi ?? '', el));

        const hasil: Array<{ grup: number; seksi: SeksiLembar[] }> = [];
        grup.value.forEach((g, gi) => {
            const el = g.seksi.map((s) => elemen.get(`${gi}:${s}`));
            const ukuran: SeksiAlir[] = g.seksi.map((s, i) => ({
                tinggi: el[i]?.getBoundingClientRect().height ?? 0,
                lekat: !!g.lekat?.includes(s),
                teks: g.alir?.includes(s) ? el[i]?.querySelector('[data-teks]')?.textContent ?? undefined : undefined,
            }));
            const ukur = (i: number, teks: string, lanjut: boolean, akhir: boolean) => {
                const x = el[i];
                if (!x?.parentElement) return 0;
                const c = salinPotongan(x, teks, lanjut, akhir);
                x.parentElement.appendChild(c);
                const t = c.getBoundingClientRect().height;
                c.remove();
                return t;
            };
            for (const h of alirSeksi(ukuran, ruang, ukur)) {
                hasil.push({
                    grup: gi,
                    seksi: h.map((p) => ({ s: g.seksi[p.i], potongan: p.teks !== undefined ? { teks: p.teks, lanjut: !!p.lanjut, akhir: !!p.akhir } : undefined })),
                });
            }
        });
        halaman.value = hasil;
    }

    ukurSetelahHuruf(ukurEl, susun);
    watch(grup, susun);

    return { ukurEl, halaman };
}
