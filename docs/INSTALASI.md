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
2. Salin **folder `kcl_jembatan/`** (bukan seluruh repo) ke:

   ```
   <akar-slims>/plugins/kcl_jembatan/
   ```

   Pastikan isinya langsung `kcl_jembatan.plugin.php`, `src/`, `pages/`, `migration/` — bukan folder bersarang
   `plugins/kcl_jembatan/kcl_jembatan/`.
3. Masuk admin SLiMS → **Sistem › Plugin** → cari **SLiMS Bridge** → aktifkan.
   Aktivasi menjalankan migration yang membuat dua tabel: `kcl_jembatan_setting` dan `kcl_jembatan_log`.
4. Buka **Sistem › SLiMS Bridge** → klik **Buat token**.
   Token 64 karakter tampil **sekali** — salin saat itu juga ke konfigurasi aplikasi klien.
   SLiMS hanya menyimpan hash SHA-256-nya; token yang hilang tidak bisa dilihat lagi, hanya bisa diputar (buat ulang).
5. (Disarankan) isi **IP diizinkan** dengan IP keluar server aplikasi klien (pisahkan koma/baris).
   Kosong = semua IP boleh, tetap wajib token.
6. Uji dari server klien:

   ```bash
   curl -s -H "Authorization: Bearer <TOKEN>" "https://perpus.contoh.ac.id/index.php?p=api/kcl/ping"
   ```

   Harapan: HTTP 200 dan `"versi_plugin":"1.2.1"`.

## 3. Memperbarui ke versi baru

1. Timpa isi `<akar-slims>/plugins/kcl_jembatan/` dengan versi baru (nama folder **tetap**).
2. **Jangan** menonaktifkan lalu mengaktifkan ulang plugin — lihat peringatan di §5.
3. Cek `kcl/ping` → `versi_plugin` sudah versi baru.

Pembaruan dari **KCL Jembatan 1.0–1.2.0** ke 1.2.1 cukup menimpa berkas: nama di menu berganti menjadi
**SLiMS Bridge**, token, daftar IP, dan log tetap.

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

- ⚠️ **Menonaktifkan plugin menghapus kedua tabelnya** (`down()`): token, daftar IP, dan log hilang.
  Setelah diaktifkan lagi, token harus dibuat ulang dan semua klien diperbarui.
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
| 403 | IP klien tidak terdaftar / terlihat IP proxy | perbaiki daftar IP |
| 503 `belum_siap` | tabel plugin belum dibuat | nonaktifkan lalu aktifkan ulang plugin (token akan hilang) |
| 503 `belum_dikonfigurasi` | token belum dibuat | **Sistem › SLiMS Bridge** → Buat token |
| 500 | kueri gagal | lihat log galat PHP server SLiMS |
| Halaman SLiMS error setelah pasang | PHP < 8.1 | naikkan versi PHP |

## 7. Mencopot

1. **Sistem › Plugin** → nonaktifkan **SLiMS Bridge** (tabel `kcl_jembatan_*` terhapus).
2. Hapus folder `<akar-slims>/plugins/kcl_jembatan/`.

Data inti SLiMS tidak tersentuh — plugin tidak pernah menulis ke tabel inti.
