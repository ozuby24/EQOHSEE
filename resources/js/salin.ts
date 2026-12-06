/**
 * Salin teks ke papan klip.
 *
 * Clipboard API hanya tersedia pada konteks aman (HTTPS atau localhost).
 * Pemasangan di jaringan lokal tambang kerap dibuka lewat HTTP dan
 * alamat IP — di sana `navigator.clipboard` tidak ada sama sekali, dan
 * tombol "Salin" yang diam-diam tidak menyalin apa pun lebih buruk
 * daripada tidak ada tombolnya. Karena itu ada jalan kedua lewat
 * textarea tersembunyi.
 *
 * @returns true bila teksnya benar-benar tersalin
 */
export async function salinTeks(teks: string): Promise<boolean> {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(teks);
      return true;
    }
  } catch {
    /* jatuh ke cara lama di bawah */
  }

  const t = document.createElement('textarea');
  t.value = teks;
  t.setAttribute('readonly', '');
  t.style.position = 'fixed';
  t.style.top = '0';
  t.style.opacity = '0';
  document.body.appendChild(t);
  t.select();

  let ok = false;
  try {
    ok = document.execCommand('copy');
  } catch {
    ok = false;
  }

  document.body.removeChild(t);
  return ok;
}
