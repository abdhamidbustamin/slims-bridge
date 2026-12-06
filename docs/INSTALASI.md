# Panduan Instalasi — SLiMS Bridge

## 1. Prasyarat

| | |
|---|---|
| SLiMS | **9.x** yang punya hook `custom_api_route` di `api/v1/routes.php` (diuji pada **9.8.0**) |
| PHP | 8.1 atau lebih baru |
| Hak akses | akun admin SLiMS dengan hak **tulis** modul **Sistem** |
| Server | akses berkas ke folder `plugins/` SLiMS (SFTP/SSH/panel hosting) |

Periksa hook-nya ada:

```bash
grep -n "custom_api_route" <akar-slims>/api/v1/routes.php
```

Bila tidak ada keluaran, versi SLiMS Anda belum mendukung plugin ini.

## 2. Memasang

1. Unduh rilis terbaru (atau `git clone https://github.com/abdhamidbustamin/slims-bridge.git`).
2. Salin **folder `slims_bridge/`** (bukan seluruh repo) ke:

   ```
   <akar-slims>/plugins/slims_bridge/
   ```

   Pastikan isinya langsung `slims_bridge.plugin.php`, `src/`, `pages/`, `migration/` — bukan folder bersarang
   `plugins/slims_bridge/slims_bridge/`.
3. Masuk admin SLiMS → **Sistem › Plugin** → cari **SLiMS Bridge** → aktifkan.
   Aktivasi menjalankan migration yang membuat dua tabel: `kcl_jembatan_setting` dan `kcl_jembatan_log`
   (nama tabel dipertahankan dari nama lama plugin).
4. Buka **Sistem › SLiMS Bridge** → klik **Buat token**.
   Token 64 karakter tampil **sekali** — salin saat itu juga ke konfigurasi aplikasi klien.
   SLiMS hanya menyimpan hash SHA-256-nya; token yang hilang tidak bisa dilihat lagi, hanya bisa diputar (buat ulang).
5. (Disarankan) isi **IP diizinkan** dengan IP keluar server aplikasi klien (pisahkan koma/baris).
   Kosong = semua IP boleh, tetap wajib token.
6. Uji dari server klien:

   ```bash
   curl -s -H "Authorization: Bearer <TOKEN>" "https://perpus.contoh.ac.id/index.php?p=api/kcl/ping"
   ```

   Harapan: HTTP 200 dan `"versi_plugin":"1.3.0"`.

## 3. Memperbarui ke versi baru

### 3a. Dari 1.3.0 ke atas (folder `slims_bridge`)

1. Timpa isi `<akar-slims>/plugins/slims_bridge/` dengan versi baru (nama folder **tetap**).
2. Tidak perlu mematikan/menghidupkan ulang plugin.
3. Cek `kcl/ping` → `versi_plugin` sudah versi baru.

### 3b. Dari KCL Jembatan / SLiMS Bridge ≤ 1.2.1 (folder lama `kcl_jembatan`)

SLiMS mengenali plugin dari jalur foldernya, jadi folder baru tampil sebagai plugin **baru**. Token tetap bisa dipakai,
asal tabelnya tidak ikut dihapus:

1. **Sistem › Plugin** → matikan plugin lama. SLiMS bertanya
   *"Plugin has been disabled. Run Migration too? …"* → pilih **Cancel**.
   (OK = tabel token & log **dihapus**.)
2. Hapus folder `<akar-slims>/plugins/kcl_jembatan/`.
3. Salin `slims_bridge/` ke `<akar-slims>/plugins/slims_bridge/`.
4. **Sistem › Plugin** → aktifkan **SLiMS Bridge** (versi 1.3.0). Tabel lama dipakai ulang.
5. `kcl/ping` dengan token lama → HTTP 200, `versi_plugin` 1.3.0. Klien tidak perlu diubah.

🔴 Jangan biarkan folder lama dan baru **sama-sama aktif** — kelas PHP-nya sama. Versi 1.3.0 melewati dirinya bila
salinan lain sudah termuat, tetapi folder lama tidak punya penjaga itu dan bisa membuat SLiMS berhenti dengan galat fatal.

## 4. Menyambungkan aplikasi klien

Simpan tiga nilai di konfigurasi aplikasi (bukan di kode, bukan di JavaScript peramban):

| Nilai | Contoh |
|---|---|
| URL dasar SLiMS | `https://perpus.contoh.ac.id` |
| Token | 64 heksadesimal dari langkah 2.4 |
| Batas waktu | 20 detik |

Contoh kode: [CONTOH-KLIEN.md](CONTOH-KLIEN.md). Kampus Cerdas LTE memakai `SLIMS_BASE_URL`, `SLIMS_TOKEN`,
`SLIMS_TIMEOUT` di `.env`.

## 5. Peringatan

- ⚠️ **Mematikan plugin** → SLiMS bertanya *"Run Migration too?"*. **OK** menghapus kedua tabel plugin (token,
  daftar IP, log); **Cancel** hanya menonaktifkan dan data tetap. Perintah CLI SLiMS `plugin:deactivate`
  bawaannya `--rundown=true` (menghapus tabel) — jangan dipakai untuk plugin ini.
- ⚠️ **Satu token untuk semua klien.** Memutar token memutus semua aplikasi yang memakainya.
- ⚠️ Sebagian Apache/CGI membuang header `Authorization` → klien kirim juga `X-KCL-Token: <token>`.
- ⚠️ Di balik *reverse proxy*/CDN, IP yang terlihat adalah IP proxy (lihat [API.md](API.md#urutan-gerbang-setiap-permintaan)).
- ⚠️ Zona waktu: `berubah_sejak` dibandingkan dalam zona waktu server SLiMS (`kcl/ping` → `zona_waktu`).

## 6. Pemecahan masalah

| Gejala | Penyebab | Tindakan |
|---|---|---|
| 404 untuk semua rute | plugin belum aktif, atau URL salah | pastikan `index.php?p=api/kcl/ping`, aktifkan plugin |
| 404 hanya rute tertentu | versi plugin lama | cek `versi_plugin` di `kcl/ping`, perbarui |
| 401 padahal token benar | header `Authorization` dibuang server | kirim `X-KCL-Token` |
| 401 sesudah pindah folder | tabel terhapus karena *Run Migration* dijawab OK | buat token baru, perbarui klien |
| 403 | IP klien tidak terdaftar / terlihat IP proxy | perbaiki daftar IP |
| 503 `belum_siap` | tabel plugin tidak ada | matikan → *Run Migration* **OK** (tabel memang sudah tidak ada) → aktifkan lagi → buat token baru |
| 503 `belum_dikonfigurasi` | token belum dibuat | **Sistem › SLiMS Bridge** → Buat token |
| 500 | kueri gagal | lihat log galat PHP server SLiMS |
| Galat fatal *Cannot declare class KclJembatan…* | folder lama & baru sama-sama aktif | ikuti §3b: matikan & hapus folder `kcl_jembatan` |
| Halaman SLiMS error setelah pasang | PHP < 8.1 | naikkan versi PHP |

## 7. Mencopot

1. **Sistem › Plugin** → matikan **SLiMS Bridge** → *Run Migration too?* → **OK** bila tabel `kcl_jembatan_*`
   ingin ikut dihapus.
2. Hapus folder `<akar-slims>/plugins/slims_bridge/`.

Data inti SLiMS tidak tersentuh — plugin tidak pernah menulis ke tabel inti.
