<?php

namespace KclJembatan;

use PDO;
use PDOStatement;
use RuntimeException;
use SLiMS\DB;

/**
 * Seluruh kueri BACA-SAJA plugin. Semua nilai masuk lewat binding — tidak ada
 * rangkaian string dari input (pola `LoanController` bawaan SLiMS sengaja
 * tidak ditiru).
 *
 * ⚠️ Di produksi SLiMS memakai `PDO::ERRMODE_SILENT` (lihat `lib/Connection.php`),
 * jadi kegagalan kueri mengembalikan `false`, bukan melempar. {@see jalankan()}
 * mengubah `false` itu menjadi pengecualian supaya tidak terbaca sebagai "0 baris".
 *
 * Kolom data pribadi (alamat, tanggal lahir, telepon, surel, foto, PIN, sandi)
 * tidak pernah dipilih.
 */
final class Kueri
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? DB::getInstance();
    }

    /**
     * @param  array<string, array{0: mixed, 1: int}|mixed>  $param
     */
    private function jalankan(string $sql, array $param = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException('Gagal menyiapkan kueri.');
        }
        foreach ($param as $nama => $nilai) {
            if (is_array($nilai)) {
                $stmt->bindValue($nama, $nilai[0], $nilai[1]);
            } else {
                $stmt->bindValue($nama, $nilai, is_int($nilai) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
        }
        if ($stmt->execute() === false) {
            throw new RuntimeException('Gagal menjalankan kueri.');
        }

        return $stmt;
    }

    private function satu(string $sql, array $param = []): mixed
    {
        return $this->jalankan($sql, $param)->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    private function semua(string $sql, array $param = []): array
    {
        return $this->jalankan($sql, $param)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Rekap `nama|bulan` + `jumlah` dengan `jumlah` sebagai bilangan bulat. */
    private function rekap(string $sql, array $param = []): array
    {
        return array_map(function ($r) {
            $r['jumlah'] = (int) $r['jumlah'];

            return $r;
        }, $this->semua($sql, $param));
    }

    /** @return array{0: list<array<string,mixed>>, 1: int} */
    private function halaman(string $sqlData, string $sqlHitung, array $param, int $halaman, int $per): array
    {
        $total = (int) $this->satu($sqlHitung, $param);
        $param[':lim'] = [$per, PDO::PARAM_INT];
        $param[':off'] = [($halaman - 1) * $per, PDO::PARAM_INT];

        return [$this->semua($sqlData . ' LIMIT :lim OFFSET :off', $param), $total];
    }

    public function ping(): array
    {
        return [
            'versi_slims' => defined('SENAYAN_VERSION_TAG') ? SENAYAN_VERSION_TAG : null,
            'nama_slims' => defined('SENAYAN_VERSION') ? SENAYAN_VERSION : null,
            // `berubah_sejak` dibandingkan dalam zona waktu INI (bukan zona Kampus Cerdas).
            'zona_waktu' => date_default_timezone_get(),
            'waktu_server' => date('c'),
            'versi_php' => PHP_VERSION,
            'versi_db' => (string) $this->satu('SELECT VERSION()'),
        ];
    }

    /** Anggota — tanpa kolom pribadi. `berubah_sejak` membandingkan `member.last_update` (DATE). */
    public function anggota(int $halaman, int $per, ?string $berubahSejak): array
    {
        $where = '';
        $param = [];
        if ($berubahSejak !== null) {
            $where = 'WHERE m.last_update >= :bs';
            $param[':bs'] = substr($berubahSejak, 0, 10);
        }

        return $this->halaman(
            "SELECT m.member_id, m.member_name, m.member_type_id, t.member_type_name,
                    m.expire_date, m.is_pending, m.last_update
               FROM member m
               LEFT JOIN mst_member_type t ON t.member_type_id = m.member_type_id
               $where
              ORDER BY m.member_id",
            "SELECT COUNT(*) FROM member m $where",
            $param,
            $halaman,
            $per
        );
    }

    public function anggotaAda(string $memberId): bool
    {
        return (int) $this->satu('SELECT COUNT(*) FROM member WHERE member_id = :m', [':m' => $memberId]) > 0;
    }

    /**
     * Tanggungan satu anggota.
     *
     * ⚠️ Denda keterlambatan SLiMS baru tercatat di `fines` saat buku dikembalikan;
     * pinjaman terlambat yang belum kembali tampil lewat `terlambat_hari`, bukan saldo.
     */
    public function tanggungan(string $memberId): array
    {
        $pinjaman = $this->semua(
            "SELECT l.loan_id, l.item_code, b.title AS judul, l.loan_date, l.due_date,
                    GREATEST(DATEDIFF(CURDATE(), l.due_date), 0) AS terlambat_hari
               FROM loan l
               LEFT JOIN item i ON i.item_code = l.item_code
               LEFT JOIN biblio b ON b.biblio_id = i.biblio_id
              WHERE l.member_id = :m AND l.is_lent = 1 AND l.is_return = 0
              ORDER BY l.due_date",
            [':m' => $memberId]
        );
        $saldo = (int) $this->satu(
            'SELECT COALESCE(SUM(COALESCE(debet, 0)), 0) - COALESCE(SUM(COALESCE(credit, 0)), 0) FROM fines WHERE member_id = :m',
            [':m' => $memberId]
        );

        foreach ($pinjaman as &$p) {
            $p['loan_id'] = (int) $p['loan_id'];
            $p['terlambat_hari'] = (int) $p['terlambat_hari'];
        }
        unset($p);

        return [
            'member_id' => $memberId,
            'terdaftar' => $this->anggotaAda($memberId),
            'jml_pinjam_aktif' => count($pinjaman),
            'jml_terlambat' => count(array_filter($pinjaman, fn ($p) => $p['terlambat_hari'] > 0)),
            'saldo_denda' => $saldo,
            'bebas' => $pinjaman === [] && $saldo <= 0,
            'pinjaman_aktif' => $pinjaman,
        ];
    }

    /** Anggota yang MASIH punya pinjaman aktif atau saldo denda > 0. */
    public function tanggunganMassal(int $halaman, int $per): array
    {
        $dasar = "SELECT x.member_id,
                         SUM(x.pinjam) AS jml_pinjam_aktif,
                         SUM(x.telat) AS jml_terlambat,
                         SUM(x.denda) AS saldo_denda
                    FROM (
                        SELECT member_id, 1 AS pinjam, IF(due_date < CURDATE(), 1, 0) AS telat, 0 AS denda
                          FROM loan WHERE is_lent = 1 AND is_return = 0
                        UNION ALL
                        SELECT member_id, 0, 0, COALESCE(debet, 0) - COALESCE(credit, 0)
                          FROM fines
                    ) x
                   GROUP BY x.member_id
                  HAVING jml_pinjam_aktif > 0 OR saldo_denda > 0";

        [$baris, $total] = $this->halaman(
            "$dasar ORDER BY x.member_id",
            "SELECT COUNT(*) FROM ($dasar) y",
            [],
            $halaman,
            $per
        );

        return [array_map(fn ($r) => [
            'member_id' => $r['member_id'],
            'jml_pinjam_aktif' => (int) $r['jml_pinjam_aktif'],
            'jml_terlambat' => (int) $r['jml_terlambat'],
            'saldo_denda' => (int) $r['saldo_denda'],
        ], $baris), $total];
    }

    /**
     * Tanpa `berubah_sejak`: pinjaman aktif saja. Dengan `berubah_sejak`: semua
     * pinjaman yang berubah sejak waktu itu (termasuk yang sudah kembali).
     */
    public function pinjaman(int $halaman, int $per, ?string $berubahSejak): array
    {
        if ($berubahSejak !== null) {
            $where = 'WHERE COALESCE(last_update, input_date, loan_date) >= :bs';
            $param = [':bs' => $berubahSejak];
        } else {
            $where = 'WHERE is_lent = 1 AND is_return = 0';
            $param = [];
        }

        [$baris, $total] = $this->halaman(
            "SELECT loan_id, item_code, member_id, loan_date, due_date, renewed,
                    is_lent, is_return, return_date, last_update
               FROM loan $where ORDER BY loan_id",
            "SELECT COUNT(*) FROM loan $where",
            $param,
            $halaman,
            $per
        );

        return [array_map(function ($r) {
            foreach (['loan_id', 'renewed', 'is_lent', 'is_return'] as $k) {
                $r[$k] = (int) $r[$k];
            }

            return $r;
        }, $baris), $total];
    }

    public function denda(int $halaman, int $per): array
    {
        $dasar = 'SELECT member_id, SUM(COALESCE(debet, 0)) - SUM(COALESCE(credit, 0)) AS saldo_denda
                    FROM fines GROUP BY member_id HAVING saldo_denda <> 0';

        [$baris, $total] = $this->halaman("$dasar ORDER BY member_id", "SELECT COUNT(*) FROM ($dasar) y", [], $halaman, $per);

        return [array_map(fn ($r) => ['member_id' => $r['member_id'], 'saldo_denda' => (int) $r['saldo_denda']], $baris), $total];
    }

    /** Kunjungan `visitor_count` — TANPA nama pengunjung. `sampai` inklusif (sampai akhir hari). */
    public function kunjungan(int $halaman, int $per, string $dari, string $sampai): array
    {
        $where = 'WHERE checkin_date >= :dari AND checkin_date < DATE_ADD(:sampai, INTERVAL 1 DAY)';
        $param = [':dari' => $dari, ':sampai' => $sampai];

        [$baris, $total] = $this->halaman(
            "SELECT visitor_id, member_id, institution, room_code, checkin_date FROM visitor_count $where ORDER BY visitor_id",
            "SELECT COUNT(*) FROM visitor_count $where",
            $param,
            $halaman,
            $per
        );

        return [array_map(function ($r) {
            $r['visitor_id'] = (int) $r['visitor_id'];

            return $r;
        }, $baris), $total];
    }

    /**
     * Satu eksemplar menurut `item_code` (v1.1, untuk Shelving & Log Kerusakan e-Perpus). Pengarang digabung
     * (`GROUP_CONCAT`) supaya buku multi-pengarang tetap SATU baris; penerbit/pengarang kosong tidak menghilangkan baris
     * (`LEFT JOIN`). `sedang_dipinjam` dari `loan` aktif. Tidak ditemukan → `ditemukan: false` (bukan 404, supaya
     * Kampus Cerdas bisa membedakannya dari plugin lama yang belum punya rute ini).
     */
    public function item(string $itemCode): array
    {
        $baris = $this->semua(
            "SELECT i.item_id, i.item_code, i.biblio_id, b.title AS judul,
                    COALESCE(NULLIF(i.call_number, ''), b.call_number) AS nomor_panggil,
                    p.publisher_name AS penerbit, b.publish_year AS tahun_terbit,
                    (SELECT GROUP_CONCAT(a.author_name ORDER BY ba.level, a.author_name SEPARATOR '; ')
                       FROM biblio_author ba JOIN mst_author a ON a.author_id = ba.author_id
                      WHERE ba.biblio_id = b.biblio_id) AS pengarang,
                    i.item_status_id AS status_id, s.item_status_name AS status,
                    l.location_name AS lokasi, c.coll_type_name AS jenis_koleksi,
                    (SELECT COUNT(*) FROM loan ln WHERE ln.item_code = i.item_code AND ln.is_lent = 1 AND ln.is_return = 0) AS sedang_dipinjam
               FROM item i
               JOIN biblio b ON b.biblio_id = i.biblio_id
               LEFT JOIN mst_publisher p ON p.publisher_id = b.publisher_id
               LEFT JOIN mst_item_status s ON s.item_status_id = i.item_status_id
               LEFT JOIN mst_location l ON l.location_id = i.location_id
               LEFT JOIN mst_coll_type c ON c.coll_type_id = i.coll_type_id
              WHERE i.item_code = :kode
              LIMIT 1",
            [':kode' => $itemCode]
        );

        if ($baris === []) {
            return ['ditemukan' => false, 'item_code' => $itemCode];
        }

        $r = $baris[0];
        foreach (['item_id', 'biblio_id'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['sedang_dipinjam'] = (int) $r['sedang_dipinjam'] > 0;

        return ['ditemukan' => true] + $r;
    }

    // ------------------------------------------------------------------ v1.2 (U11)

    /**
     * Rekap sirkulasi per periode (v1.2, laporan sirkulasi e-Perpus, K16-A). `dari`/`sampai` inklusif (Y-m-d).
     *
     * - `pinjam`      = baris `loan` ber-`loan_date` di dalam rentang (satu baris = satu eksemplar dipinjam)
     * - `perpanjang`  = Σ `renewed` atas pinjaman itu — SLiMS memperpanjang dengan `renewed+1` pada baris yang sama
     *                   (tanpa stempel waktu perpanjangan), jadi perpanjangan dihitung pada periode PINJAMNYA
     * - `kembali`     = baris ber-`return_date` di dalam rentang (`is_return = 1`)
     * - `terlambat`   = pengembalian di dalam rentang yang `return_date > due_date`
     * - `peminjam`    = `member_id` berbeda di antara pinjaman rentang itu
     *
     * Filter memakai rentang (`kolom >= :dari AND kolom < :sampai+1`), bukan fungsi tanggal pada kolom, supaya indeks
     * terpakai bila ada. ⚠️ `loan.loan_date`/`return_date` TIDAK ber-indeks di skema bawaan SLiMS 9.8 (terukur 2026-12-06).
     *
     * @param  'hari'|'bulan'|'tahun'  $grup
     * @return array{ringkasan: array<string, int>, baris: list<array<string, int|string>>}
     */
    public function sirkulasi(string $dari, string $sampai, string $grup): array
    {
        $format = ['hari' => '%Y-%m-%d', 'bulan' => '%Y-%m', 'tahun' => '%Y'][$grup];
        $p = [':dari' => $dari, ':sampai' => $sampai];
        $pinjamDi = 'loan_date >= :dari AND loan_date < DATE_ADD(:sampai, INTERVAL 1 DAY)';
        $kembaliDi = 'is_return = 1 AND return_date >= :dari AND return_date < DATE_ADD(:sampai, INTERVAL 1 DAY)';

        $pinjam = $this->semua(
            "SELECT DATE_FORMAT(loan_date, '$format') AS periode, COUNT(*) AS pinjam, COALESCE(SUM(renewed), 0) AS perpanjang,
                    COUNT(DISTINCT member_id) AS peminjam
               FROM loan WHERE $pinjamDi GROUP BY periode",
            $p
        );
        $kembali = $this->semua(
            "SELECT DATE_FORMAT(return_date, '$format') AS periode, COUNT(*) AS kembali, SUM(return_date > due_date) AS terlambat
               FROM loan WHERE $kembaliDi GROUP BY periode",
            $p
        );

        $baris = [];
        foreach ($pinjam as $r) {
            $baris[$r['periode']] = ['periode' => $r['periode'], 'pinjam' => (int) $r['pinjam'], 'perpanjang' => (int) $r['perpanjang'],
                'peminjam' => (int) $r['peminjam'], 'kembali' => 0, 'terlambat' => 0];
        }
        foreach ($kembali as $r) {
            $baris[$r['periode']] ??= ['periode' => $r['periode'], 'pinjam' => 0, 'perpanjang' => 0, 'peminjam' => 0, 'kembali' => 0, 'terlambat' => 0];
            $baris[$r['periode']]['kembali'] = (int) $r['kembali'];
            $baris[$r['periode']]['terlambat'] = (int) $r['terlambat'];
        }
        ksort($baris);

        $ringkasan = [
            'pinjam' => array_sum(array_column($baris, 'pinjam')),
            'perpanjang' => array_sum(array_column($baris, 'perpanjang')),
            'kembali' => array_sum(array_column($baris, 'kembali')),
            'terlambat' => array_sum(array_column($baris, 'terlambat')),
            // peminjam unik SELURUH rentang ≠ Σ peminjam per periode (orang yang sama bisa meminjam tiap bulan)
            'peminjam' => (int) $this->satu("SELECT COUNT(DISTINCT member_id) FROM loan WHERE $pinjamDi", $p),
        ];

        return ['ringkasan' => $ringkasan, 'baris' => array_values($baris)];
    }

    /**
     * Agregat sirkulasi per anggota dalam rentang (v1.2) — Kampus Cerdas memetakan `member_id` ke mahasiswa/pegawai (NIM/NIP)
     * untuk rekap jenis kelamin, fakultas, prodi. TANPA nama anggota; `member_type_name` untuk rekap jenis anggota SLiMS.
     * Anggota yang hanya MENGEMBALIKAN dalam rentang ikut (pinjam 0).
     */
    public function sirkulasiAnggota(int $halaman, int $per, string $dari, string $sampai): array
    {
        $dasar = "SELECT x.member_id, t.member_type_name,
                         SUM(x.pinjam) AS pinjam, SUM(x.perpanjang) AS perpanjang, SUM(x.kembali) AS kembali, SUM(x.terlambat) AS terlambat
                    FROM (
                        SELECT member_id, 1 AS pinjam, renewed AS perpanjang, 0 AS kembali, 0 AS terlambat
                          FROM loan WHERE loan_date >= :dari1 AND loan_date < DATE_ADD(:sampai1, INTERVAL 1 DAY)
                        UNION ALL
                        SELECT member_id, 0, 0, 1, IF(return_date > due_date, 1, 0)
                          FROM loan WHERE is_return = 1 AND return_date >= :dari2 AND return_date < DATE_ADD(:sampai2, INTERVAL 1 DAY)
                    ) x
                    LEFT JOIN member m ON m.member_id = x.member_id
                    LEFT JOIN mst_member_type t ON t.member_type_id = m.member_type_id
                   GROUP BY x.member_id, t.member_type_name";
        $param = [':dari1' => $dari, ':sampai1' => $sampai, ':dari2' => $dari, ':sampai2' => $sampai];

        [$baris, $total] = $this->halaman("$dasar ORDER BY x.member_id", "SELECT COUNT(*) FROM ($dasar) y", $param, $halaman, $per);

        return [array_map(fn ($r) => [
            'member_id' => $r['member_id'],
            'member_type_name' => $r['member_type_name'],
            'pinjam' => (int) $r['pinjam'],
            'perpanjang' => (int) $r['perpanjang'],
            'kembali' => (int) $r['kembali'],
            'terlambat' => (int) $r['terlambat'],
        ], $baris), $total];
    }

    /**
     * Kelas klasifikasi untuk Katalog per Klasifikasi (v1.2, K30). Sumber: tabel NON-bawaan `mst_classification`
     * (`first_code`, `last_code`, `name` — dibuat aplikasi `library` di DB SLiMS produksi) bila ada; selain itu daftar
     * bawaan DDC (10 kelas utama) + notasi Islam 2X0–2X9. `kelas` = kunci saring `kcl/katalog`: satu digit (kelas utama,
     * mencakup 2X*) atau `2Xn`. Disertai jumlah judul per kelas (satu kueri GROUP BY).
     *
     * @return array{sumber: string, kelas: list<array{kelas: string, nama: string, jumlah_judul: int}>, tanpa_klasifikasi: int}
     */
    public function klasifikasi(): array
    {
        $daftar = [];
        $sumber = 'bawaan';

        if ((int) $this->satu("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'mst_classification'") > 0) {
            foreach ($this->semua('SELECT first_code, name FROM mst_classification ORDER BY first_code') as $r) {
                $kelas = self::kelasDariKode((string) $r['first_code']);
                if ($kelas !== null && ! isset($daftar[$kelas])) {
                    $daftar[$kelas] = trim((string) $r['name']);
                }
            }
            $sumber = $daftar === [] ? 'bawaan' : 'mst_classification';
        }
        if ($daftar === []) {
            $daftar = self::KELAS_BAWAAN;
        }

        $hitung = $this->semua(
            "SELECT UPPER(LEFT(TRIM(classification), 3)) AS k3, COUNT(*) AS n FROM biblio
              WHERE classification IS NOT NULL AND TRIM(classification) <> '' GROUP BY k3"
        );
        $jumlah = [];
        foreach ($hitung as $r) {
            $k3 = (string) $r['k3'];
            $n = (int) $r['n'];
            if (preg_match('/^\d/', $k3)) {
                $jumlah[$k3[0]] = ($jumlah[$k3[0]] ?? 0) + $n;
            }
            if (preg_match('/^\dX\d$/', $k3)) {
                $jumlah[$k3] = ($jumlah[$k3] ?? 0) + $n;
            }
        }

        uksort($daftar, fn ($a, $b) => strcmp(str_pad($a, 3, ' '), str_pad($b, 3, ' ')));
        $kelas = [];
        foreach ($daftar as $k => $nama) {
            $kelas[] = ['kelas' => (string) $k, 'nama' => $nama, 'jumlah_judul' => $jumlah[(string) $k] ?? 0];
        }

        return [
            'sumber' => $sumber,
            'kelas' => $kelas,
            'tanpa_klasifikasi' => (int) $this->satu("SELECT COUNT(*) FROM biblio WHERE classification IS NULL OR TRIM(classification) = ''"),
        ];
    }

    /**
     * Daftar bibliografi satu kelas (v1.2, K16-A): SATU baris per biblio — pengarang digabung `GROUP_CONCAT`, penerbit
     * `LEFT JOIN`, sehingga buku multi-pengarang tidak berganda dan buku tanpa pengarang/penerbit tidak hilang; jumlah total
     * = jumlah baris. Saring `classification LIKE 'k%'` (awalan — ramah indeks `biblio.classification`).
     *
     * @param  'judul'|'pengarang'|'klasifikasi'  $urut
     */
    public function katalog(int $halaman, int $per, string $kelas, string $urut): array
    {
        $where = 'WHERE b.classification LIKE :awal';
        $param = [':awal' => $kelas . '%'];
        $order = match ($urut) {
            'pengarang' => 'pengarang IS NULL, pengarang, b.title',
            'klasifikasi' => 'b.classification, b.title',
            default => 'b.title, b.biblio_id',
        };

        [$baris, $total] = $this->halaman(
            "SELECT b.biblio_id, b.title AS judul,
                    (SELECT GROUP_CONCAT(a.author_name ORDER BY ba.level, a.author_name SEPARATOR '; ')
                       FROM biblio_author ba JOIN mst_author a ON a.author_id = ba.author_id
                      WHERE ba.biblio_id = b.biblio_id) AS pengarang,
                    p.publisher_name AS penerbit, b.publish_year AS tahun_terbit, b.isbn_issn,
                    b.classification AS klasifikasi, b.call_number AS nomor_panggil, b.collation AS kolasi,
                    (SELECT COUNT(*) FROM item i WHERE i.biblio_id = b.biblio_id) AS eksemplar
               FROM biblio b
               LEFT JOIN mst_publisher p ON p.publisher_id = b.publisher_id
               $where
              ORDER BY $order",
            "SELECT COUNT(*) FROM biblio b $where",
            $param,
            $halaman,
            $per
        );

        return [array_map(function ($r) {
            $r['biblio_id'] = (int) $r['biblio_id'];
            $r['eksemplar'] = (int) $r['eksemplar'];

            return $r;
        }, $baris), $total];
    }

    /** Kelas DDC utama + notasi Islam (adaptasi DDC Indonesia) — dipakai bila `mst_classification` tidak ada. */
    public const KELAS_BAWAAN = [
        '0' => 'Karya Umum, Ilmu Komputer & Informasi',
        '1' => 'Filsafat & Psikologi',
        '2' => 'Agama',
        '2X0' => 'Islam (Umum)',
        '2X1' => "Al-Qur'an & Ilmu yang Berkaitan",
        '2X2' => 'Hadis & Ilmu yang Berkaitan',
        '2X3' => 'Aqaid & Ilmu Kalam',
        '2X4' => 'Fiqih',
        '2X5' => 'Akhlak & Tasawuf',
        '2X6' => 'Sosial & Budaya Islam',
        '2X7' => 'Filsafat & Perkembangan Islam',
        '2X8' => 'Aliran & Sekte dalam Islam',
        '2X9' => 'Sejarah Islam & Biografi',
        '3' => 'Ilmu Sosial',
        '4' => 'Bahasa',
        '5' => 'Ilmu Murni (Sains & Matematika)',
        '6' => 'Ilmu Terapan (Teknologi)',
        '7' => 'Kesenian, Hiburan & Olahraga',
        '8' => 'Kesusastraan',
        '9' => 'Geografi & Sejarah',
    ];

    /** `first_code` `mst_classification` → kunci kelas (`2X3` atau satu digit); bentuk lain diabaikan. */
    public static function kelasDariKode(string $kode): ?string
    {
        $kode = strtoupper(trim($kode));
        if (preg_match('/^(\dX\d)/', $kode, $m)) {
            return $m[1];
        }

        return preg_match('/^(\d)/', $kode, $m) ? $m[1] : null;
    }

    public function statistik(): array
    {
        $awal12 = date('Y-m-01', strtotime('first day of -11 months'));

        $angka = fn (string $sql, array $p = []) => (int) $this->satu($sql, $p);

        return [
            'judul' => $angka('SELECT COUNT(*) FROM biblio'),
            'eksemplar' => $angka('SELECT COUNT(*) FROM item'),
            'anggota' => $angka('SELECT COUNT(*) FROM member'),
            'anggota_aktif' => $angka('SELECT COUNT(*) FROM member WHERE expire_date >= CURDATE() AND is_pending = 0'),
            'pinjaman_aktif' => $angka('SELECT COUNT(*) FROM loan WHERE is_lent = 1 AND is_return = 0'),
            'pinjaman_terlambat' => $angka('SELECT COUNT(*) FROM loan WHERE is_lent = 1 AND is_return = 0 AND due_date < CURDATE()'),
            'judul_per_gmd' => $this->rekap(
                "SELECT COALESCE(g.gmd_name, '(tanpa GMD)') AS nama, COUNT(*) AS jumlah
                   FROM biblio b LEFT JOIN mst_gmd g ON g.gmd_id = b.gmd_id
                  GROUP BY nama ORDER BY jumlah DESC"
            ),
            'eksemplar_per_jenis_koleksi' => $this->rekap(
                "SELECT COALESCE(c.coll_type_name, '(tanpa jenis)') AS nama, COUNT(*) AS jumlah
                   FROM item i LEFT JOIN mst_coll_type c ON c.coll_type_id = i.coll_type_id
                  GROUP BY nama ORDER BY jumlah DESC"
            ),
            'sirkulasi_bulanan' => $this->rekap(
                "SELECT DATE_FORMAT(loan_date, '%Y-%m') AS bulan, COUNT(*) AS jumlah
                   FROM loan WHERE loan_date >= :awal GROUP BY bulan ORDER BY bulan",
                [':awal' => $awal12]
            ),
            'kunjungan_bulanan' => $this->rekap(
                "SELECT DATE_FORMAT(checkin_date, '%Y-%m') AS bulan, COUNT(*) AS jumlah
                   FROM visitor_count WHERE checkin_date >= :awal GROUP BY bulan ORDER BY bulan",
                [':awal' => $awal12]
            ),
        ];
    }
}
