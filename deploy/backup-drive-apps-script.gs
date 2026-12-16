/**
 * Backup ke Google Drive lewat Apps Script (tanpa Google Cloud Console).
 * ==========================================================================
 * 1. Buka script.google.com dengan akun Google tempat backup disimpan, buat
 *    proyek baru, hapus isinya, lalu tempel seluruh berkas ini.
 * 2. Isi RAHASIA dengan kata rahasia yang tampil di formulir tujuan aplikasi
 *    (sama persis), dan FOLDER_ID dengan ID folder Drive tujuan: bagian
 *    terakhir alamat folder, sesudah /folders/.
 * 3. Simpan, lalu Terapkan > Penerapan baru > jenis Aplikasi web.
 *    Jalankan sebagai: Saya. Yang memiliki akses: Siapa saja.
 *    Izinkan akses saat diminta (Lanjutan > buka proyek bila Google
 *    memperingatkan aplikasi belum diverifikasi; ini skrip Anda sendiri).
 * 4. Salin URL aplikasi web (berakhir /exec) ke formulir tujuan di aplikasi.
 *
 * Skrip hanya bekerja di dalam FOLDER_ID: membuat berkas baru di sana,
 * membaca ukuran dan SHA-256-nya, mengunduh potongannya untuk uji pulih,
 * dan memindahkan berkas lama ke Sampah (bukan hapus permanen, jadi masih
 * bisa dipulihkan 30 hari). Setiap permintaan wajib membawa RAHASIA.
 * Backup yang dikirim sudah terenkripsi (ZIP AES), jadi isi folder tidak terbaca
 * tanpa sandi enkripsi backup.
 * ==========================================================================
 */
const RAHASIA = 'GANTI_DENGAN_KATA_RAHASIA_DARI_APLIKASI';
const FOLDER_ID = 'GANTI_DENGAN_ID_FOLDER_DRIVE';

const DRIVE_API = 'https://www.googleapis.com/drive/v3/files/';
const UPLOAD_API = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true';
const POTONG_MAKS = 8 * 1024 * 1024;

function doPost(e) {
  try {
    const m = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    if (RAHASIA.length < 24 || RAHASIA.indexOf('GANTI_') === 0) throw new Error('RAHASIA di skrip belum diisi (minimal 24 karakter).');
    if (!sama(String(m.rahasia || ''), RAHASIA)) {
      Utilities.sleep(1000);
      return keluar({ ok: false, galat: 'Kata rahasia tidak cocok dengan skrip.' });
    }
    let hasil;
    switch (m.aksi) {
      case 'uji':    hasil = { folder: folder().getName(), versi: 1 }; break;
      case 'mulai':  hasil = mulai(String(m.nama || ''), Number(m.ukuran)); break;
      case 'info':   hasil = info(String(m.id || '')); break;
      case 'hapus':  hasil = hapus(String(m.id || '')); break;
      case 'potong': hasil = potong(String(m.id || ''), Number(m.mulai), Number(m.panjang)); break;
      default: throw new Error('Aksi tidak dikenal.');
    }
    return keluar(Object.assign({ ok: true }, hasil));
  } catch (err) {
    return keluar({ ok: false, galat: String((err && err.message) || err) });
  }
}

function doGet() {
  return keluar({ ok: false, galat: 'Gunakan POST.' });
}

function folder() {
  return DriveApp.getFolderById(FOLDER_ID);
}

function mulai(nama, ukuran) {
  if (!/^[A-Za-z0-9._-]{1,150}$/.test(nama)) throw new Error('Nama berkas tidak sah.');
  if (!(ukuran > 0)) throw new Error('Ukuran berkas tidak sah.');
  folder();
  const r = UrlFetchApp.fetch(UPLOAD_API, {
    method: 'post',
    contentType: 'application/json; charset=UTF-8',
    headers: {
      Authorization: 'Bearer ' + ScriptApp.getOAuthToken(),
      'X-Upload-Content-Type': 'application/octet-stream',
      'X-Upload-Content-Length': String(ukuran),
    },
    payload: JSON.stringify({ name: nama, parents: [FOLDER_ID] }),
    muteHttpExceptions: true,
  });
  const h = r.getHeaders();
  const sesi = h.Location || h.location;
  if (r.getResponseCode() !== 200 || !sesi) throw new Error('Drive menolak sesi unggah: ' + r.getResponseCode() + ' ' + r.getContentText().slice(0, 200));
  return { sesi: sesi };
}

function berkas(id) {
  if (!/^[A-Za-z0-9_-]{10,200}$/.test(id)) throw new Error('ID berkas tidak sah.');
  const r = UrlFetchApp.fetch(DRIVE_API + id + '?supportsAllDrives=true&fields=id,name,size,sha256Checksum,parents,trashed', {
    headers: { Authorization: 'Bearer ' + ScriptApp.getOAuthToken() },
    muteHttpExceptions: true,
  });
  if (r.getResponseCode() === 404) return null;
  if (r.getResponseCode() !== 200) throw new Error('Drive: ' + r.getResponseCode() + ' ' + r.getContentText().slice(0, 200));
  const f = JSON.parse(r.getContentText());
  if (!f.parents || f.parents.indexOf(FOLDER_ID) < 0) throw new Error('Berkas ini bukan di folder backup.');
  return f;
}

function info(id) {
  const f = berkas(id);
  if (!f || f.trashed) return { ada: false };
  return { ada: true, nama: f.name, ukuran: Number(f.size), sha256: f.sha256Checksum || null };
}

function hapus(id) {
  const f = berkas(id);
  if (f && !f.trashed) DriveApp.getFileById(id).setTrashed(true);
  return { dihapus: true };
}

function potong(id, mulai, panjang) {
  const f = berkas(id);
  if (!f || f.trashed) throw new Error('Berkas tidak ada di folder backup.');
  if (!(mulai >= 0) || !(panjang > 0) || panjang > POTONG_MAKS) throw new Error('Rentang tidak sah.');
  const r = UrlFetchApp.fetch(DRIVE_API + id + '?alt=media&supportsAllDrives=true', {
    headers: { Authorization: 'Bearer ' + ScriptApp.getOAuthToken(), Range: 'bytes=' + mulai + '-' + (mulai + panjang - 1) },
    muteHttpExceptions: true,
  });
  if (r.getResponseCode() !== 206 && r.getResponseCode() !== 200) throw new Error('Drive: ' + r.getResponseCode());
  return { data: Utilities.base64Encode(r.getContent()) };
}

function sama(a, b) {
  let beda = a.length ^ b.length;
  for (let i = 0; i < b.length; i++) beda |= (a.charCodeAt(i % (a.length || 1)) || 0) ^ b.charCodeAt(i);
  return beda === 0;
}

function keluar(isi) {
  return ContentService.createTextOutput(JSON.stringify(isi)).setMimeType(ContentService.MimeType.JSON);
}
