# SLiMS Bridge

**API JSON baca-saja bertoken untuk SLiMS** — supaya aplikasi lain (SIAKAD, sistem akademik, portal kampus,
dasbor statistik, aplikasi bebas pustaka, dll.) bisa membaca data perpustakaan SLiMS **tanpa** akses langsung
ke basis datanya.

> *A read-only, token-protected JSON API plugin for [SLiMS](https://slims.web.id) (Senayan Library Management System).
> Lets other applications read members, loans, fines, visits, circulation statistics, items and the catalogue
> without direct database access. Documentation is in Indonesian.*

Dulu bernama **KCL Jembatan** — dibangun untuk integrasi e-Perpus [Kampus Cerdas LTE](https://kampuscerdas.com)
(IAIN Parepare), lalu dibuka agar bisa dipakai aplikasi mana pun.

| | |
|---|---|
| Versi | **1.3.0** — lihat [CHANGELOG](CHANGELOG.md) |
| Diuji pada | SLiMS **9.8.0** (Bulian), PHP 8.1+ (fitur `never`, `match`, *first-class callable*) |
| Sifat | **Baca-saja** — tidak pernah menulis ke tabel inti SLiMS |
| Lisensi | [MIT](LICENSE) |

## Apa yang bisa dibaca

| Rute | Isi |
|---|---|
| `kcl/ping` | versi SLiMS/PHP/DB/plugin, zona waktu & jam server |
| `kcl/anggota` | daftar anggota (tanpa data pribadi), bisa diambil hanya yang berubah |
| `kcl/tanggungan/{member_id}` | status **bebas pustaka** satu anggota: pinjaman aktif, keterlambatan, saldo denda |
| `kcl/tanggungan` | semua anggota yang masih punya pinjaman/denda |
| `kcl/pinjaman` | pinjaman aktif, atau semua pinjaman yang berubah sejak waktu tertentu |
| `kcl/denda` | saldo denda per anggota |
| `kcl/kunjungan` | catatan kunjungan (`visitor_count`) dalam rentang tanggal, tanpa nama |
| `kcl/statistik` | angka ringkas koleksi, anggota, sirkulasi & kunjungan 12 bulan |
| `kcl/statistik/sirkulasi` | rekap pinjam/perpanjang/kembali/terlambat per hari/bulan/tahun |
| `kcl/statistik/sirkulasi-anggota` | rekap sirkulasi per anggota (tanpa nama) |
| `kcl/item/{item_code}` | satu eksemplar menurut barcode/kode eksemplar |
| `kcl/klasifikasi` | kelas klasifikasi DDC (+ notasi Islam 2X0–2X9) beserta jumlah judul |
| `kcl/katalog` | daftar bibliografi satu kelas klasifikasi |

Parameter, bentuk jawaban, dan kode galat lengkap: **[docs/API.md](docs/API.md)**.

## Pasang cepat

1. Salin folder [`slims_bridge/`](slims_bridge) ke `<akar SLiMS>/plugins/slims_bridge/`.
   Sudah memasang versi lama di folder `kcl_jembatan`? Ikuti [INSTALASI §3](docs/INSTALASI.md#3-memperbarui-ke-versi-baru).
2. Admin SLiMS → **Sistem › Plugin** → aktifkan **SLiMS Bridge**.
3. **Sistem › SLiMS Bridge** → **Buat token** → salin token (tampil sekali) ke konfigurasi aplikasi Anda.
4. (Disarankan) isi **IP diizinkan** dengan IP server aplikasi klien.
5. Uji:

```bash
curl -H "Authorization: Bearer <TOKEN>" "https://perpus.contoh.ac.id/index.php?p=api/kcl/ping"
```

Panduan lengkap (prasyarat, pembaruan, pencopotan, pemecahan masalah): **[docs/INSTALASI.md](docs/INSTALASI.md)**.
Contoh klien PHP, Laravel, Python, Node.js: **[docs/CONTOH-KLIEN.md](docs/CONTOH-KLIEN.md)**.

## Keamanan singkat

- Token 64 heksadesimal; yang disimpan di SLiMS hanya hash SHA-256-nya, dibandingkan dengan `hash_equals`.
- Daftar IP opsional, batas 120 permintaan/menit per IP, hanya metode `GET`.
- Semua kueri *prepared statement*; parameter divalidasi pola sebelum dipakai.
- Kolom pribadi anggota (alamat, tanggal lahir, telepon, surel, foto, PIN, sandi) **tidak pernah** dikeluarkan.
- Log hanya mencatat pola rute (`kcl/tanggungan/{member_id}`), bukan nilai yang diminta, dan tidak pernah token.
- ⚠️ Panggil API **dari server** aplikasi Anda, jangan dari JavaScript peramban — token akan bocor ke pengguna.

## Tentang nama `kcl_…`

Sejak 1.3.0 foldernya `slims_bridge`. Awalan rute `kcl/`, header `X-KCL-Token`, tabel `kcl_jembatan_*`, dan
namespace `KclJembatan` sengaja dipertahankan dari nama lama ("KCL Jembatan"): klien yang sudah ada tetap jalan
tanpa diubah, dan token yang sudah dibuat tetap berlaku setelah pindah folder.

## Kontribusi

Laporan masalah dan *pull request* diterima. Prinsip yang dijaga: **baca-saja**, tanpa data pribadi anggota,
setiap rute baru wajib divalidasi dan diuji pada SLiMS 9.x.
