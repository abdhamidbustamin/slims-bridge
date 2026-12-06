# Referensi API — SLiMS Bridge 1.2.1

## Dasar

| | |
|---|---|
| URL dasar | `https://<host-slims>/index.php?p=api/<rute>` — contoh `…/index.php?p=api/kcl/ping` |
| Metode | **`GET` saja** (metode lain → 404 dari router SLiMS) |
| Parameter | *query string* biasa, ditambahkan dengan `&`: `…?p=api/kcl/anggota&halaman=2&per_halaman=200` |
| Format | JSON UTF-8, `Cache-Control: no-store` |
| Zona waktu | waktu & tanggal dibandingkan dalam **zona waktu server SLiMS** (`zona_waktu` di `kcl/ping`) |

### Autentikasi

Kirim token di salah satu header berikut:

```
Authorization: Bearer <token>
X-KCL-Token: <token>
```

Token = 16–128 karakter heksadesimal (yang dibuat plugin: 64). Sebagian server Apache/CGI membuang header
`Authorization` — kirim keduanya bila ragu; `Authorization` diperiksa lebih dulu.

### Urutan gerbang setiap permintaan

| # | Pemeriksaan | Bila gagal |
|---|---|---|
| 1 | tabel plugin sudah dibuat (plugin aktif) | `503 belum_siap` |
| 2 | ≤ 120 permintaan/menit dari IP yang sama (semua status dihitung) | `429 terlalu_banyak` |
| 3 | token sudah dibuat di **Sistem › SLiMS Bridge** | `503 belum_dikonfigurasi` |
| 4 | IP pemanggil ada di daftar izin (bila daftar diisi; cocok persis, tanpa CIDR) | `403 ip_ditolak` |
| 5 | token cocok | `401 token_tidak_sah` |
| 6 | parameter sah | `422 parameter_tidak_sah` |
| — | galat kueri | `500 galat_server` (pesan umum, tanpa rincian SQL) |

⚠️ IP yang diperiksa adalah `REMOTE_ADDR` apa adanya. Bila SLiMS berada di balik *reverse proxy*/CDN, yang terlihat
adalah IP proxy — kosongkan daftar IP atau isi IP proxy.

### Bentuk jawaban

Sukses, rute **berhalaman**:

```json
{
  "data": [ { "...": "..." } ],
  "meta": { "halaman": 1, "per_halaman": 100, "total": 2350, "halaman_terakhir": 24, "dibuat_pada": "2026-12-06T08:35:10+07:00" }
}
```

Sukses, rute **tunggal**: `{"data": {…}, "meta": {"dibuat_pada": "…"}}`.

Galat:

```json
{ "galat": { "kode": "parameter_tidak_sah", "pesan": "`per_halaman` harus 1–500." } }
```

### Parameter bersama

| Parameter | Tipe | Bawaan | Aturan |
|---|---|---|---|
| `halaman` | bulat | `1` | ≥ 1 |
| `per_halaman` | bulat | `100` | 1–500 |
| `berubah_sejak` | waktu | — | `YYYY-MM-DD`, `YYYY-MM-DD HH:MM`, `YYYY-MM-DD HH:MM:SS`, atau dengan `T` sebagai pemisah |
| `dari`, `sampai` | tanggal | — | `YYYY-MM-DD`, tanggal sah, `sampai ≥ dari`, keduanya **inklusif** |

Bilangan bulat maksimal 6 digit; nilai lain → 422.

---

## `kcl/ping`

Memeriksa koneksi & versi. Gunakan `versi_plugin` untuk memastikan rute yang Anda butuhkan sudah ada
(rute yang belum ada di versi terpasang menjawab **404**).

Parameter: —

```json
{ "data": {
  "versi_slims": "v9.8.0", "nama_slims": "SLiMS 9 (Bulian D Ace)",
  "zona_waktu": "Asia/Jakarta", "waktu_server": "2026-12-06T08:35:10+07:00",
  "versi_php": "8.5.13", "versi_db": "8.0.40", "versi_plugin": "1.2.1"
} }
```

## `kcl/anggota` — berhalaman

| Parameter | Wajib | Keterangan |
|---|---|---|
| `halaman`, `per_halaman` | – | lihat parameter bersama |
| `berubah_sejak` | – | hanya anggota dengan `member.last_update ≥` **tanggal** itu (bagian jam diabaikan, kolomnya DATE) |

Urut `member_id`. Bidang per baris:

| Bidang | Keterangan |
|---|---|
| `member_id` | ID anggota SLiMS (umumnya NIM/NIP) |
| `member_name` | nama anggota |
| `member_type_id`, `member_type_name` | jenis keanggotaan |
| `expire_date` | tanggal kedaluwarsa keanggotaan |
| `is_pending` | `1` = keanggotaan ditangguhkan |
| `last_update` | tanggal terakhir berubah |

Tidak pernah dikeluarkan: alamat, tanggal lahir, telepon, surel, foto, PIN, sandi.

## `kcl/tanggungan/{member_id}` — tunggal

Status bebas pustaka satu anggota. `{member_id}`: 1–20 karakter `A-Z a-z 0-9 . _ -` (selain itu 422).
Contoh: `…?p=api/kcl/tanggungan/2120203874201011`.

| Bidang | Keterangan |
|---|---|
| `member_id` | yang diminta |
| `terdaftar` | `false` bila ID tidak ada di SLiMS (anggota tak terdaftar tetap bisa `bebas: true`) |
| `jml_pinjam_aktif` | eksemplar yang belum dikembalikan |
| `jml_terlambat` | dari pinjaman aktif, yang sudah lewat jatuh tempo |
| `saldo_denda` | Σ `fines.debet` − Σ `fines.credit` (bulat, rupiah) |
| `bebas` | `true` ⇔ tidak ada pinjaman aktif **dan** `saldo_denda ≤ 0` |
| `pinjaman_aktif[]` | `loan_id`, `item_code`, `judul`, `loan_date`, `due_date`, `terlambat_hari` |

⚠️ SLiMS baru mencatat denda keterlambatan ke `fines` saat buku **dikembalikan**. Keterlambatan buku yang masih
dipinjam terlihat dari `terlambat_hari`, belum dari `saldo_denda`.

## `kcl/tanggungan` — berhalaman

Anggota yang masih punya pinjaman aktif **atau** saldo denda > 0. Bidang: `member_id`, `jml_pinjam_aktif`,
`jml_terlambat`, `saldo_denda`. Parameter: `halaman`, `per_halaman`.

## `kcl/pinjaman` — berhalaman

| Parameter | Keterangan |
|---|---|
| (tanpa `berubah_sejak`) | hanya pinjaman **aktif** (`is_lent = 1`, `is_return = 0`) |
| `berubah_sejak` | **semua** pinjaman (termasuk yang sudah kembali) dengan `COALESCE(last_update, input_date, loan_date) ≥` waktu itu — untuk sinkron bertahap |

Bidang: `loan_id`, `item_code`, `member_id`, `loan_date`, `due_date`, `renewed` (berapa kali diperpanjang),
`is_lent`, `is_return`, `return_date`, `last_update`. Urut `loan_id`.

## `kcl/denda` — berhalaman

Saldo denda per anggota yang ≠ 0 (negatif = kelebihan bayar). Bidang: `member_id`, `saldo_denda`.

## `kcl/kunjungan` — berhalaman

| Parameter | Wajib | Keterangan |
|---|---|---|
| `dari`, `sampai` | ✔ | rentang ≤ **366 hari** |
| `halaman`, `per_halaman` | – | |

Baris `visitor_count` **tanpa nama pengunjung**: `visitor_id`, `member_id` (kosong untuk tamu non-anggota),
`institution`, `room_code`, `checkin_date`. Urut `visitor_id`.

## `kcl/statistik` — tunggal

Parameter: —

| Bidang | Keterangan |
|---|---|
| `judul`, `eksemplar`, `anggota` | jumlah baris `biblio`, `item`, `member` |
| `anggota_aktif` | belum kedaluwarsa dan tidak ditangguhkan |
| `pinjaman_aktif`, `pinjaman_terlambat` | |
| `judul_per_gmd[]` | `{nama, jumlah}` |
| `eksemplar_per_jenis_koleksi[]` | `{nama, jumlah}` |
| `sirkulasi_bulanan[]`, `kunjungan_bulanan[]` | `{bulan: "YYYY-MM", jumlah}` — 12 bulan terakhir termasuk bulan berjalan |

## `kcl/statistik/sirkulasi` — tunggal (≥ 1.2)

| Parameter | Wajib | Keterangan |
|---|---|---|
| `dari`, `sampai` | ✔ | rentang ≤ **731 hari** |
| `grup` | – | `hari` \| `bulan` (bawaan) \| `tahun` |

```json
{ "data": {
  "ringkasan": { "pinjam": 4, "perpanjang": 1, "kembali": 3, "terlambat": 2, "peminjam": 3 },
  "baris": [ { "periode": "2026-11", "pinjam": 3, "perpanjang": 1, "peminjam": 2, "kembali": 1, "terlambat": 1 } ]
} }
```

| Bidang | Definisi |
|---|---|
| `pinjam` | baris `loan` dengan `loan_date` di rentang/periode |
| `perpanjang` | Σ `renewed` pinjaman itu — SLiMS tidak menyimpan waktu perpanjangan, jadi dihitung pada periode pinjamnya |
| `kembali` | baris dengan `return_date` di rentang/periode |
| `terlambat` | dari yang kembali, `return_date > due_date` |
| `peminjam` | `member_id` unik; di `ringkasan` = unik **seluruh** rentang (bukan jumlah per periode) |

`periode` berformat `YYYY-MM-DD` / `YYYY-MM` / `YYYY`; periode tanpa aktivitas tidak muncul.

⚠️ `loan.loan_date`/`return_date` tidak ber-indeks di skema bawaan SLiMS 9.8 — rentang panjang pada data besar
berarti pemindaian tabel `loan`.

## `kcl/statistik/sirkulasi-anggota` — berhalaman (≥ 1.2)

Parameter: `dari`, `sampai` (wajib, ≤ 731 hari), `halaman`, `per_halaman`.
Bidang: `member_id`, `member_type_name`, `pinjam`, `perpanjang`, `kembali`, `terlambat` — **tanpa nama**.
Anggota yang hanya mengembalikan di rentang itu ikut dengan `pinjam: 0`.

## `kcl/item/{item_code}` — tunggal (≥ 1.1)

`{item_code}`: 1–20 karakter `A-Z a-z 0-9 . _ -`.

| Bidang | Keterangan |
|---|---|
| `ditemukan` | `false` → hanya `item_code` yang ikut (HTTP tetap **200**; 404 berarti plugin < 1.1) |
| `item_id`, `item_code`, `biblio_id` | |
| `judul`, `penerbit`, `tahun_terbit` | |
| `pengarang` | semua pengarang digabung `; ` |
| `nomor_panggil` | nomor panggil eksemplar, atau milik bibliografi bila kosong |
| `status_id`, `status` | status eksemplar SLiMS |
| `lokasi`, `jenis_koleksi` | |
| `sedang_dipinjam` | boolean |

## `kcl/klasifikasi` — tunggal (≥ 1.2)

Parameter: —

| Bidang | Keterangan |
|---|---|
| `sumber` | `mst_classification` bila tabel (non-bawaan) itu ada & berisi; selain itu `bawaan` |
| `kelas[]` | `{kelas, nama, jumlah_judul}` — `kelas` = satu digit `0`–`9` atau `2X0`–`2X9` |
| `tanpa_klasifikasi` | jumlah judul dengan `classification` kosong |

Daftar `bawaan` = 10 kelas utama DDC + 10 subkelas notasi Islam (adaptasi DDC Indonesia, `2X0`–`2X9`).
Hitungan kelas `2` mencakup seluruh `2X*`. Kode huruf kecil (`2x4.1`) dihitung sama dengan `2X4`.

## `kcl/katalog` — berhalaman (≥ 1.2)

| Parameter | Wajib | Keterangan |
|---|---|---|
| `kelas` | ✔ | `0`–`9` atau `2X0`–`2X9` (huruf kecil diterima); saring awalan `biblio.classification` |
| `urut` | – | `judul` (bawaan) \| `pengarang` \| `klasifikasi` |
| `halaman`, `per_halaman` | – | |

Satu baris per bibliografi: `biblio_id`, `judul`, `pengarang` (digabung `; `), `penerbit`, `tahun_terbit`,
`isbn_issn`, `klasifikasi`, `nomor_panggil`, `kolasi`, `eksemplar` (jumlah item). `meta.total` = jumlah judul.

---

## Kode galat

| HTTP | `kode` | Penyebab & tindakan |
|---|---|---|
| 401 | `token_tidak_sah` | token tidak dikirim/salah/bukan heksadesimal — periksa header, putar ulang token bila perlu |
| 403 | `ip_ditolak` | IP pemanggil tidak ada di daftar — tambahkan di **Sistem › SLiMS Bridge** |
| 404 | (HTML/JSON router SLiMS) | rute tidak ada di versi plugin terpasang, plugin tidak aktif, atau metode bukan GET |
| 422 | `parameter_tidak_sah` | `pesan` menyebut parameter yang salah |
| 429 | `terlalu_banyak` | > 120 permintaan/menit per IP — beri jeda, kurangi paralelisme |
| 500 | `galat_server` | kueri gagal (cek log PHP SLiMS) |
| 503 | `belum_siap` / `belum_dikonfigurasi` | migration plugin belum jalan / token belum dibuat |

## Batasan yang perlu diketahui

- **Satu token aktif** untuk semua klien. Bila lebih dari satu aplikasi memakainya, memutar token memutus semuanya
  sekaligus — catat siapa saja pemakainya.
- Tidak ada CORS: API dirancang untuk dipanggil **antar-server**.
- Penomoran halaman memakai `LIMIT/OFFSET`; untuk sinkron besar, iterasi sampai `halaman_terakhir` dan beri jeda
  agar tidak menyentuh batas 120/menit.
