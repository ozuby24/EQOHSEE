import { ref, watch, type Ref } from 'vue';

/**
 * Logo unggahan sering membawa tepi kosong yang tidak rata, sehingga tampak
 * bergeser pada kop, sampul, dan surat. Modul ini mencari kotak isi logo
 * (latar seragam atau transparan) lalu memangkasnya dengan ruang napas 2%,
 * seperti DBEST #24. Logo tanpa tepi kosong, berlatar tidak seragam, atau
 * dari asal lain (kanvas tercemar) dibiarkan apa adanya.
 */
export interface Kotak { x: number; y: number; w: number; h: number }

/** Alfa kanvas 0 (bening) sampai 255 (pekat). Sudut dianggap bening bila alfa ≤ 54. */
const BENING = 54;
/** Piksel dengan alfa ≤ 34 tidak dihitung sebagai isi. */
const ISI_ALFA = 34;

/**
 * Kotak isi pada piksel RGBA berukuran w × h, atau null bila latar tidak
 * seragam atau gambar kosong. Fungsi murni agar mudah diuji.
 */
export function kotakIsi(px: Uint8ClampedArray, w: number, h: number): Kotak | null {
    if (w < 8 || h < 8 || px.length < w * h * 4) return null;
    const warna = (x: number, y: number) => {
        const i = (y * w + x) * 4;
        return [px[i], px[i + 1], px[i + 2], px[i + 3]] as const;
    };
    const sudut = [warna(0, 0), warna(w - 1, 0), warna(0, h - 1), warna(w - 1, h - 1)];
    const bening = sudut.filter((c) => c[3] <= BENING).length >= 3;
    const latar = sudut[0];
    const beda = (c: readonly number[]) => Math.abs(c[0] - latar[0]) + Math.abs(c[1] - latar[1]) + Math.abs(c[2] - latar[2]);
    if (!bening && sudut.some((c) => beda(c) > 60 || c[3] <= BENING)) return null;

    let x0 = w, y0 = h, x1 = -1, y1 = -1;
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const c = warna(x, y);
            if (c[3] <= ISI_ALFA || (!bening && beda(c) <= 48)) continue;
            if (x < x0) x0 = x;
            if (x > x1) x1 = x;
            if (y < y0) y0 = y;
            if (y > y1) y1 = y;
        }
    }
    return x1 < 0 ? null : { x: x0, y: y0, w: x1 - x0 + 1, h: y1 - y0 + 1 };
}

/**
 * Kotak potong pada ukuran asli gambar (sudah termasuk ruang napas 2%), atau
 * null bila logo sudah rapat (≥ 97% di kedua sisi) atau tidak dapat dibaca.
 */
export function kotakPotong(img: CanvasImageSource & { naturalWidth: number; naturalHeight: number }): Kotak | null {
    const w = img.naturalWidth, h = img.naturalHeight;
    if (w < 8 || h < 8) return null;
    const s = Math.min(1, 400 / Math.max(w, h));
    const kw = Math.max(1, Math.round(w * s)), kh = Math.max(1, Math.round(h * s));
    const kanvas = document.createElement('canvas');
    kanvas.width = kw;
    kanvas.height = kh;
    const ctx = kanvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) return null;
    ctx.drawImage(img, 0, 0, kw, kh);
    let px: Uint8ClampedArray;
    try {
        px = ctx.getImageData(0, 0, kw, kh).data;
    } catch {
        return null;   // kanvas tercemar (gambar lintas asal)
    }
    const k = kotakIsi(px, kw, kh);
    if (!k) return null;
    const napas = Math.ceil(0.02 * Math.max(w, h));
    const ax = Math.max(0, Math.floor(k.x / s) - napas);
    const ay = Math.max(0, Math.floor(k.y / s) - napas);
    const bx = Math.min(w, Math.ceil((k.x + k.w) / s) + napas);
    const by = Math.min(h, Math.ceil((k.y + k.h) / s) + napas);
    if (bx - ax >= w * 0.97 && by - ay >= h * 0.97) return null;
    return { x: ax, y: ay, w: bx - ax, h: by - ay };
}

/** Gambar logo yang sudah dipotong ke kanvas, sisi terpanjang ≤ `maks` px. */
export function kanvasLogo(img: HTMLImageElement, maks = 1200): HTMLCanvasElement {
    const k = kotakPotong(img) ?? { x: 0, y: 0, w: img.naturalWidth, h: img.naturalHeight };
    const s = Math.min(1, maks / Math.max(k.w, k.h));
    const kanvas = document.createElement('canvas');
    kanvas.width = Math.max(1, Math.round(k.w * s));
    kanvas.height = Math.max(1, Math.round(k.h * s));
    kanvas.getContext('2d')?.drawImage(img, k.x, k.y, k.w, k.h, 0, 0, kanvas.width, kanvas.height);
    return kanvas;
}

const simpanan = new Map<string, Promise<string>>();

/** Alamat logo yang sudah dirapikan (data URL PNG), atau alamat asli bila tidak perlu atau gagal. */
export function rapikanLogo(url: string): Promise<string> {
    let janji = simpanan.get(url);
    if (!janji) {
        janji = (async () => {
            try {
                const img = new Image();
                img.decoding = 'async';
                img.src = url;
                await img.decode();
                if (!kotakPotong(img)) return url;
                return kanvasLogo(img).toDataURL('image/png');
            } catch {
                return url;
            }
        })();
        simpanan.set(url, janji);
    }
    return janji;
}

/**
 * Logo yang tampil di halaman cetak: mula-mula alamat asli, lalu diganti
 * versi yang sudah dipangkas begitu selesai diproses. Tinggi logo di kop
 * tetap, jadi pergantian ini tidak menggeser susunan lembar.
 */
export function useLogoRapi(sumber: () => string | null | undefined): Ref<string | null> {
    const hasil = ref<string | null>(sumber() ?? null);
    watch(sumber, async (url) => {
        hasil.value = url ?? null;
        if (!url) return;
        const rapi = await rapikanLogo(url);
        if (sumber() === url) hasil.value = rapi;
    }, { immediate: true });
    return hasil;
}
