/**
 * Lokasi dari Ruang Lingkup Audit untuk kolom Area susunan kegiatan (port
 * DBEST #31). Cermin App\Support\SmkpSusunan::lokasiLingkup: baris yang
 * diakhiri titik dua adalah kategori area, baris lain objeknya; penanda
 * butir dibuang; unik tanpa membedakan huruf besar.
 */
export function lokasiLingkup(ruangLingkup: string | null | undefined): string[] {
    const out: string[] = [];
    const ada = new Set<string>();
    for (const b of String(ruangLingkup ?? '').split(/\r\n|\r|\n/)) {
        const t = b.replace(/^\s*(?:[-•*·]|\d+[.)])\s+/u, '').trim().replace(/\s*:\s*$/u, '').replace(/\s+/gu, ' ').trim();
        if (!t || t.length > 300 || ada.has(t.toLowerCase())) continue;
        ada.add(t.toLowerCase());
        out.push(t);
    }
    return out;
}

/** Bagian isian Area (dipisah titik koma) yang tidak tercantum di ruang lingkup. */
export function areaDiLuar(area: string | null | undefined, lokasi: string[]): string[] {
    if (!lokasi.length) return [];
    const kenal = new Set(lokasi.map((x) => x.toLowerCase()));
    return String(area ?? '').split(';').map((x) => x.trim().replace(/\s+/gu, ' ')).filter((x) => x && !kenal.has(x.toLowerCase()));
}
