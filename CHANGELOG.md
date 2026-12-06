# Riwayat Versi

## 1.2.1 — 2026-12-06
- Berganti nama tampilan **KCL Jembatan → SLiMS Bridge** (menu Sistem, halaman pengaturan, pesan galat 503).
- Folder `kcl_jembatan`, rute `kcl/…`, header `X-KCL-Token`, dan tabel `kcl_jembatan_*` tidak berubah — pembaruan
  cukup menimpa berkas, token tetap berlaku.
- Dirilis terbuka (MIT) beserta dokumentasi instalasi, referensi API, dan contoh klien.

## 1.2.0 — 2026-12-06
- Rute baru: `kcl/statistik/sirkulasi`, `kcl/statistik/sirkulasi-anggota`, `kcl/klasifikasi`, `kcl/katalog`.
- Halaman pengaturan: satu tombol kirim per formulir, baris status sejajar dengan formulir.

## 1.1.0 — 2026-12-06
- Rute baru: `kcl/item/{item_code}` (eksemplar menurut kode; tidak ditemukan → 200 `ditemukan: false`).

## 1.0.0 — 2026-12-05
- Rilis awal: `kcl/ping`, `kcl/anggota`, `kcl/tanggungan`, `kcl/tanggungan/{member_id}`, `kcl/pinjaman`,
  `kcl/denda`, `kcl/kunjungan`, `kcl/statistik`. Token SHA-256, daftar IP, batas 120/menit, log pola rute.
