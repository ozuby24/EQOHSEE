/**
 * Pembagian lembar 'pecah' (port DBEST #55, smkp.cetak.susun mode 'pecah';
 * dipakai Laporan Audit): blok yang tidak muat di sisa lembar dibelah per
 * baris teks — paragraf, butir daftar/rincian, dan baris tabel (tiap sel
 * per baris tulisannya) — sehingga lembar terisi penuh, tidak lagi
 * menyisakan ruang kosong besar karena paragraf panjang pindah utuh.
 *
 * Tinggi & letak baris teks dibaca dari wadah ukur (blok dirender utuh,
 * selebar lembar); potongan dicetak ulang oleh BlokCetak lewat `bagian`
 * (lihat PotonganBlok di lib/halaman). Aturan sama dengan DBEST:
 * - judul & kalimat pengantar (lekat) selembar dengan awal blok sesudahnya;
 * - blok terbelah minimal 3 baris di lembar awalnya, potongan atas minimal
 *   2 baris, dan lanjutan satu baris saja ("janda") dihindari bila bisa;
 * - tabel pendek (≤ seperlima lembar) pindah utuh;
 * - gambar laporan yang tak muat dikecilkan secukupnya (paling kecil 70%
 *   tingginya), selebihnya pindah lembar;
 * - blok yang hanya kelebihan jarak bawahnya menjadi blok terakhir lembar
 *   tanpa jarak bawah.
 */
import { panjangIsi, type BlokCetak, type Isi } from './blokCetak';
import type { PotonganBlok } from './halaman';

/** Gambar boleh dikecilkan sampai 70% tingginya agar muat di sisa lembar. */
const KECIL = 0.7;

/** Kotak satu baris teks (relatif puncak blok) dan indeks huruf pertamanya. */
interface Garis { atas: number; bawah: number; mulai: number }

/** Satu potongan dalam antrean: yang dicetak, tingginya, dan letak isinya di blok asli. */
interface Antre {
    p: PotonganBlok;
    h: number;
    /** Paragraf/daftar: y asli (relatif puncak blok) awal isi potongan. */
    y0: number;
    /** Tabel: tinggi tercetak baris pertama bila melanjutkan baris yang terbelah. */
    hAwal?: number;
}

function tinggiBaris(el: Element): number {
    const cs = getComputedStyle(el);
    const v = parseFloat(cs.lineHeight);
    return Number.isNaN(v) ? (parseFloat(cs.fontSize) || 16) * 1.2 : v;
}

function simpulTeks(akar: Node): Text[] {
    const w = document.createTreeWalker(akar, NodeFilter.SHOW_TEXT);
    const out: Text[] = [];
    for (let n = w.nextNode(); n; n = w.nextNode()) if ((n as Text).data.length) out.push(n as Text);
    return out;
}

/**
 * Baris-baris teks `el` yang sudah tertata, relatif terhadap y layar `asal`.
 * `mulai` = indeks huruf (pada seluruh teks el, sama dengan indeks pada isi
 * blok) huruf pertama yang tampak di baris itu. Spasi tidak menentukan
 * baris: spasi di tepi baris diruntuhkan peramban.
 */
function garisTeks(el: Element, asal: number): Garis[] {
    const L = tinggiBaris(el);
    const r = document.createRange();
    const hasil: Garis[] = [];
    let g = 0;
    let tengahKini = -Infinity;
    for (const node of simpulTeks(el)) {
        const t = node.data;
        for (let k = 0; k < t.length; k++, g++) {
            if (/\s/.test(t[k])) continue;
            r.setStart(node, k);
            r.setEnd(node, k + 1);
            let kotak: DOMRect | null = null;
            for (const x of Array.from(r.getClientRects())) if (x.height > 0) { kotak = x; break; }
            if (!kotak) continue;
            const tengah = kotak.top + kotak.height / 2;
            if (tengah > tengahKini + L / 2) {
                hasil.push({ atas: tengah - L / 2 - asal, bawah: tengah + L / 2 - asal, mulai: g });
                tengahKini = tengah;
            }
        }
    }
    return hasil;
}

const teksIsi = (isi: Isi) => isi.map((r) => (typeof r === 'string' ? r : r.t)).join('');
/** Terbelah di pindah baris (baris berakhir keras): baris terakhir potongan atas tidak diratakan. */
const keras = (teks: string, potong: number) => /\n/.test(/\s*$/.exec(teks.slice(0, potong))?.[0] ?? '');

/** Indeks baris pertama potongan yang mulai di huruf `mulai`. */
const garisAwal = (g: Garis[], mulai: number | undefined) => {
    if (!mulai) return 0;
    const k = g.findIndex((x) => x.mulai >= mulai);
    return k < 0 ? g.length : k;
};

/**
 * Isi lembar demi lembar dari blok yang dirender utuh di wadah ukur (`el`,
 * urut `blok`); `ruang` = tinggi isi satu lembar (px).
 */
export function isiLembar(el: HTMLElement[], blok: BlokCetak[], ruang: number): PotonganBlok[][] {
    const puncak = el.map((e) => e.getBoundingClientRect().top);
    const L = el.length ? tinggiBaris(el[0]) : 27.6;
    const antri: Antre[] = el.map((e, i) => ({ p: { i }, h: e.getBoundingClientRect().height, y0: 0 }));
    const hasil: Antre[][] = [[]];
    let pakai = 0;
    const kini = () => hasil[hasil.length - 1];
    const baru = () => { if (kini().length) { hasil.push([]); pakai = 0; } };

    const lekat = (x: Antre) => {
        const b = blok[x.p.i];
        return !x.p.putus && (b.k === 'judul' || b.k === 'ttd' || ((b.k === 'teks' || b.k === 'daftar') && !!b.lekat));
    };
    const jarakBawah = (i: number) => parseFloat(getComputedStyle(el[i]).paddingBottom) || 0;
    const tabelEl = (i: number) => el[i].querySelector<HTMLTableElement>('table[data-pecah]');
    const kepala = (i: number) => tabelEl(i)?.tHead?.getBoundingClientRect().height ?? 0;
    const gambarEl = (i: number) => (blok[i].k === 'gambar' ? el[i].querySelector<HTMLImageElement>('img[data-gambar]') : null);

    // Paragraf & daftar selalu boleh dibelah; tabel hanya yang lebih tinggi dari seperlima lembar.
    const bolehPecah = (x: Antre) => {
        const k = blok[x.p.i].k;
        return k === 'teks' || k === 'daftar' || k === 'rincian' || (k === 'tabel' && x.h > ruang / 5);
    };

    // Tinggi minimum awal blok ke-j di lembar ini: lekat menyeret blok sesudahnya, blok terbelah cukup 3 baris.
    const awal = (j: number): number => {
        const y = antri[j];
        if (!y) return 0;
        if (lekat(y)) return y.h + awal(j + 1);
        const img = gambarEl(y.p.i);
        if (img) return y.h - (1 - KECIL) * img.getBoundingClientRect().height;
        if (bolehPecah(y)) return Math.min(y.h, (blok[y.p.i].k === 'tabel' ? kepala(y.p.i) : 0) + 3 * L + 10);
        return y.h;
    };

    /* ---------- gambar: dikecilkan secukupnya ---------- */
    const kecilkan = (x: Antre, sisa: number): Antre | null => {
        const b = blok[x.p.i];
        const img = gambarEl(x.p.i);
        if (!img || b.k !== 'gambar') return null;
        const hi = img.getBoundingClientRect().height;
        const sasaran = hi - (x.h - sisa);
        if (!(hi > 0) || sasaran < KECIL * hi) return null;
        const rasio = Math.max(1, b.lebar) / Math.max(1, b.tinggi);
        // Bingkai 1 px di tiap sisi ikut dalam lebar (box-sizing: border-box).
        const lebar = Math.max(1, Math.floor((sasaran - 2) * rasio) + 2);
        const baruH = (lebar - 2) / rasio + 2;
        return { p: { i: x.p.i, lebarGambar: lebar }, h: x.h - hi + baruH, y0: 0 };
    };

    /* ---------- paragraf ---------- */
    const pecahTeks = (x: Antre, sisa: number): [Antre, Antre] | null => {
        const b = blok[x.p.i];
        const p = el[x.p.i].querySelector(':scope > p');
        if (b.k !== 'teks' || !p) return null;
        const g = garisTeks(p, puncak[x.p.i]);
        const s = garisAwal(g, typeof x.p.mulai === 'number' ? x.p.mulai : undefined);
        let k = -1;
        for (let m = s; m < g.length; m++) if (g[m].bawah - x.y0 <= sisa + 0.5) k = m;
        // Potongan atas minimal 2 baris; lanjutan minimal 1 baris, 2 bila bisa (tanpa "janda").
        if (k < s + 1 || k >= g.length - 1) return null;
        if (g.length - 1 - k === 1 && k - 1 >= s + 1) k--;
        const teks = teksIsi(b.isi);
        const potong = g[k + 1].mulai;
        return [
            { p: { i: x.p.i, mulai: x.p.mulai, akhir: potong, putus: true, rata: !keras(teks, potong), lanjut: x.p.lanjut }, h: g[k].bawah - x.y0, y0: x.y0 },
            { p: { i: x.p.i, mulai: potong, lanjut: true }, h: el[x.p.i].getBoundingClientRect().height - g[k + 1].atas, y0: g[k + 1].atas },
        ];
    };

    /* ---------- daftar & rincian: antarbutir, atau di dalam butir per baris ---------- */
    const pecahDaftar = (x: Antre, sisa: number): [Antre, Antre] | null => {
        const b = blok[x.p.i];
        if (b.k !== 'daftar' && b.k !== 'rincian') return null;
        const daftar = el[x.p.i].querySelector(':scope > ol, :scope > ul');
        if (!daftar) return null;
        const atas = puncak[x.p.i];
        const isiButir = (n: number): Isi => (b.k === 'daftar' ? b.butir[n].isi : b.baris[n][1]);
        // Satuan potong: baris teks tiap butir; butir beranak (a., b.) satu satuan utuh.
        const unit: Array<Garis & { butir: number; lb: number }> = [];
        Array.from(daftar.children).forEach((li, n) => {
            const kotak = li.getBoundingClientRect();
            const tx = li.querySelector('.bc-tx');
            const g = tx && !li.querySelector('.bc-anak') ? garisTeks(tx, atas) : [];
            // Bawah tulisan label/nomor butir: potongan atas sebuah butir harus memuat seluruh labelnya.
            // Diukur dari baris tulisannya — kotak span ikut meregang setinggi butir di dalam flex.
            let lb = 0;
            for (const s of Array.from(li.querySelectorAll(':scope > span, :scope > div > span'))) {
                if (s.classList.contains('bc-tx')) continue;
                const gl = garisTeks(s, atas);
                if (gl.length) lb = Math.max(lb, gl[gl.length - 1].bawah);
            }
            if (!g.length) { unit.push({ atas: kotak.top - atas, bawah: kotak.bottom - atas, mulai: 0, butir: n, lb }); return; }
            g[0].atas = Math.min(g[0].atas, kotak.top - atas);
            g[g.length - 1].bawah = Math.max(g[g.length - 1].bawah, kotak.bottom - atas);
            g.forEach((x2, m) => unit.push({ ...x2, mulai: m ? x2.mulai : 0, butir: n, lb }));
        });
        const dari = x.p.dari ?? 0;
        const mulai = typeof x.p.mulai === 'number' ? x.p.mulai : 0;
        // Satuan pertama potongan ini: butir `dari`, mulai huruf `mulai` (lanjutan butir yang terbelah).
        const s = unit.findIndex((u) => u.butir > dari || (u.butir === dari && u.mulai >= mulai));
        if (s < 0) return null;
        const ok = (k: number) => {
            if (k + 1 >= unit.length) return false;
            const u = unit[k], v = unit[k + 1];
            if (u.butir !== v.butir) return true;
            // Di dalam butir: minimal 2 baris butir itu di atas (dan seluruh labelnya), minimal 1 di bawah.
            const di = unit.slice(s, k + 1).filter((w) => w.butir === u.butir).length;
            return di >= 2 && u.bawah >= u.lb - 1;
        };
        let k = -1;
        for (let m = s; m < unit.length; m++) if (unit[m].bawah - x.y0 <= sisa + 0.5 && ok(m)) k = m;
        if (k < 0) return null;
        // Lanjutan butir satu baris saja ("janda") dihindari bila potongan sebelumnya juga sah.
        const sisaButir = (m: number) => unit.filter((w, j) => j > m && w.butir === unit[m].butir).length;
        if (unit[k + 1].butir === unit[k].butir && sisaButir(k) === 1 && k - 1 >= s && ok(k - 1)) k--;
        const u = unit[k], v = unit[k + 1];
        const dalam = u.butir === v.butir;
        const teks = teksIsi(isiButir(u.butir));
        return [
            {
                p: { i: x.p.i, dari, mulai: x.p.mulai, sampai: u.butir + 1, akhir: dalam ? v.mulai : undefined, putus: true, rata: dalam && b.k === 'daftar' && !keras(teks, v.mulai), lanjut: x.p.lanjut },
                h: u.bawah - x.y0, y0: x.y0,
            },
            {
                p: { i: x.p.i, dari: v.butir, mulai: dalam ? v.mulai : undefined, lanjut: dalam },
                h: el[x.p.i].getBoundingClientRect().height - v.atas, y0: v.atas,
            },
        ];
    };

    /* ---------- tabel: antarbaris, atau satu baris dibelah per baris teks tiap sel ---------- */
    const pecahTabel = (x: Antre, sisa: number): [Antre, Antre] | null => {
        const b = blok[x.p.i];
        const tbl = tabelEl(x.p.i);
        if (b.k !== 'tabel' || !tbl) return null;
        const tr = Array.from(tbl.querySelectorAll<HTMLTableRowElement>(':scope > tbody > tr'));
        const kp = kepala(x.p.i);
        const tinggiTr = (r: number) => tr[r].getBoundingClientRect().height;
        const jarak = el[x.p.i].getBoundingClientRect().bottom - tbl.getBoundingClientRect().bottom;
        const dari = x.p.dari ?? 0;
        const sisaBaris = (r: number) => tr.slice(r).reduce((n, _, j) => n + tinggiTr(r + j), 0);
        let y = kp, k = -1;
        for (let r = dari; r < tr.length; r++) {
            const hr = r === dari && x.hAwal !== undefined ? x.hAwal : tinggiTr(r);
            if (y + hr > sisa + 0.5) { k = r; break; }
            y += hr;
        }
        if (k < 0) return null;
        const mulaiSel = k === dari && Array.isArray(x.p.mulai) ? x.p.mulai : undefined;
        const belah = belahBaris(tr[k], b.baris[k], sisa - y, mulaiSel);
        if (belah) {
            return [
                { p: { i: x.p.i, dari, sampai: k + 1, mulai: x.p.mulai, akhir: belah.akhir, rata: belah.rata, putus: true, lanjut: x.p.lanjut }, h: y + belah.atas, y0: 0, hAwal: x.hAwal },
                { p: { i: x.p.i, dari: k, mulai: belah.akhir, lanjut: true }, h: kp + belah.bawah + sisaBaris(k + 1) + jarak, y0: 0, hAwal: belah.bawah },
            ];
        }
        if (k === dari) return null;
        return [
            { p: { i: x.p.i, dari, sampai: k, mulai: x.p.mulai, putus: true, lanjut: x.p.lanjut }, h: y, y0: 0, hAwal: x.hAwal },
            { p: { i: x.p.i, dari: k }, h: kp + sisaBaris(k) + jarak, y0: 0 },
        ];
    };

    /**
     * Satu baris tabel dibelah per baris teks tiap sel: sel yang muat utuh
     * kosong di lanjutannya. `ruangBaris` = tinggi tersedia untuk baris ini,
     * `mulaiSel` = huruf awal tiap sel bila baris ini sudah terbelah.
     */
    function belahBaris(tr: HTMLTableRowElement, sel: Isi[], ruangBaris: number, mulaiSel?: number[]) {
        const td = Array.from(tr.cells);
        // Judul kelompok (satu sel selebar tabel) tidak dibelah.
        if (!td.length || td.length !== sel.length || (td.length === 1 && td[0].colSpan > 1)) return null;
        const atasTr = tr.getBoundingClientRect().top;
        const garis = td.map((c) => garisTeks(c, atasTr));
        const awalSel = garis.map((g, j) => garisAwal(g, mulaiSel?.[j]));
        const tinggiIsi = (j: number, dari: number, sampai: number) => (sampai > dari ? garis[j][sampai - 1].bawah - garis[j][dari].atas : 0);
        // Bantalan & garis sel: tinggi baris utuh dikurangi isi sel tertinggi.
        const tinggiPenuh = Math.max(0, ...garis.map((g, j) => tinggiIsi(j, 0, g.length)));
        const tambahan = Math.max(0, tr.getBoundingClientRect().height - tinggiPenuh);
        const coba = (ruang: number) => {
            if (ruang < 2 * L) return null;
            const akhir: number[] = [], rata: boolean[] = [];
            let atas = 0, bawah = 0, terpotong = false, satu = false;
            for (let j = 0; j < td.length; j++) {
                const g = garis[j], s = awalSel[j], n = panjangIsi(sel[j]);
                let m = s - 1;
                while (m + 1 < g.length && tinggiIsi(j, s, m + 2) <= ruang + 0.5) m++;
                if (s < g.length && m < s) return null; // baris pertama sel pun tak muat
                if (m + 1 < g.length) {
                    terpotong = true;
                    akhir.push(g[m + 1].mulai);
                    rata.push(!keras(teksIsi(sel[j]), g[m + 1].mulai));
                    bawah = Math.max(bawah, tinggiIsi(j, m + 1, g.length));
                    if (g.length - (m + 1) === 1) satu = true;
                } else {
                    akhir.push(n);
                    rata.push(false);
                }
                atas = Math.max(atas, tinggiIsi(j, s, m + 1));
            }
            return terpotong ? { akhir, rata, atas: atas + tambahan, bawah: bawah + tambahan, satu } : null;
        };
        const hasil = coba(ruangBaris - tambahan);
        // Lanjutan baris yang hanya satu baris teks ("janda"): dibelah satu baris lebih awal bila bisa.
        if (hasil?.satu) {
            const lebihAwal = coba(ruangBaris - tambahan - L);
            if (lebihAwal && !lebihAwal.satu) return lebihAwal;
        }
        return hasil;
    }

    const pecah = (x: Antre, sisa: number) => {
        const k = blok[x.p.i].k;
        return k === 'teks' ? pecahTeks(x, sisa) : k === 'tabel' ? pecahTabel(x, sisa) : pecahDaftar(x, sisa);
    };

    for (let i = 0; i < antri.length; i++) {
        let x = antri[i];
        const sisa = ruang - pakai;
        // Blok yang hanya kelebihan jarak bawahnya menjadi blok terakhir lembar tanpa jarak bawah.
        const jb = x.p.putus ? 0 : jarakBawah(x.p.i);
        if (x.h > sisa + 0.5 && !lekat(x) && jb > 0 && x.h - jb <= sisa + 0.5) {
            x = { ...x, p: { ...x.p, putus: true }, h: x.h - jb };
        }
        if (x.h <= sisa + 0.5) {
            if (lekat(x) && kini().length && x.h + awal(i + 1) > sisa + 0.5) baru();
            kini().push(x);
            pakai += x.h;
            continue;
        }
        const kc = kini().length && !lekat(x) ? kecilkan(x, sisa) : null;
        if (kc) {
            kini().push(kc);
            pakai += kc.h;
            continue;
        }
        const pot = (!lekat(x) || x.h > ruang) && bolehPecah(x) ? pecah(x, sisa) : null;
        if (pot) {
            kini().push(pot[0]);
            baru();
            antri.splice(i + 1, 0, pot[1]);
            continue;
        }
        if (kini().length) { baru(); i--; continue; }
        // Lembar masih kosong dan blok tak dapat dibelah lebih jauh: diletakkan apa adanya.
        kini().push(x);
        pakai += x.h;
    }
    return hasil.filter((h) => h.length).map((h) => h.map((x) => x.p));
}
