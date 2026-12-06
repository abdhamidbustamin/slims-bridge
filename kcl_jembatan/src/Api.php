<?php

namespace KclJembatan;

use InvalidArgumentException;
use SLiMS\DB;
use Throwable;

/**
 * Rute API `index.php?p=api/kcl/<rute>` — GET saja, wajib token.
 *
 * Urutan gerbang setiap permintaan:
 *   1. tabel plugin siap (migration sudah jalan) — bila belum: 503
 *   2. batas laju per IP (LAJU_MAKS per menit)      — bila lewat: 429
 *   3. token sudah dibuat di halaman pengaturan     — bila belum: 503
 *   4. IP ada di daftar izin (bila daftar diisi)    — bila tidak: 403
 *   5. token cocok (Bearer / X-KCL-Token)           — bila tidak: 401
 *
 * 🔴 Log hanya mencatat POLA rute (`kcl/tanggungan/{member_id}`), bukan nilai
 * NIM/NIP, dan tidak pernah mencatat token.
 */
final class Api
{
    public const VERSI = '1.2.1';

    private const LAJU_MAKS = 120;
    private const PER_HALAMAN_BAWAAN = 100;
    private const PER_HALAMAN_MAKS = 500;
    private const RENTANG_KUNJUNGAN_MAKS_HARI = 366;
    private const RENTANG_SIRKULASI_MAKS_HARI = 731;

    public static function daftarkanRute($router): void
    {
        $router->map('GET', '/kcl/ping', fn () => self::layani('kcl/ping', fn (Kueri $k) => [
            'data' => $k->ping() + ['versi_plugin' => self::VERSI],
        ]));

        $router->map('GET', '/kcl/anggota', fn () => self::layani('kcl/anggota', function (Kueri $k) {
            [$hal, $per] = self::halaman();

            return self::berhalaman($k->anggota($hal, $per, self::waktuOpsional('berubah_sejak')), $hal, $per);
        }));

        $router->map('GET', '/kcl/tanggungan', fn () => self::layani('kcl/tanggungan', function (Kueri $k) {
            [$hal, $per] = self::halaman();

            return self::berhalaman($k->tanggunganMassal($hal, $per), $hal, $per);
        }));

        $router->map('GET', '/kcl/tanggungan/[*:member_id]', fn ($member_id) => self::layani(
            'kcl/tanggungan/{member_id}',
            fn (Kueri $k) => ['data' => $k->tanggungan(self::memberId($member_id))]
        ));

        $router->map('GET', '/kcl/pinjaman', fn () => self::layani('kcl/pinjaman', function (Kueri $k) {
            [$hal, $per] = self::halaman();

            return self::berhalaman($k->pinjaman($hal, $per, self::waktuOpsional('berubah_sejak')), $hal, $per);
        }));

        $router->map('GET', '/kcl/denda', fn () => self::layani('kcl/denda', function (Kueri $k) {
            [$hal, $per] = self::halaman();

            return self::berhalaman($k->denda($hal, $per), $hal, $per);
        }));

        $router->map('GET', '/kcl/kunjungan', fn () => self::layani('kcl/kunjungan', function (Kueri $k) {
            [$hal, $per] = self::halaman();
            $dari = self::tanggalWajib('dari');
            $sampai = self::tanggalWajib('sampai');
            if ($sampai < $dari) {
                throw new InvalidArgumentException('`sampai` tidak boleh sebelum `dari`.');
            }
            if ((strtotime($sampai) - strtotime($dari)) / 86400 > self::RENTANG_KUNJUNGAN_MAKS_HARI) {
                throw new InvalidArgumentException('Rentang `dari`–`sampai` maksimal ' . self::RENTANG_KUNJUNGAN_MAKS_HARI . ' hari.');
            }

            return self::berhalaman($k->kunjungan($hal, $per, $dari, $sampai), $hal, $per);
        }));

        $router->map('GET', '/kcl/statistik', fn () => self::layani('kcl/statistik', fn (Kueri $k) => [
            'data' => $k->statistik(),
        ]));

        // v1.2 (2026-12-06): laporan sirkulasi & katalog per klasifikasi e-Perpus (PRD U11, K16-A/K30).
        $router->map('GET', '/kcl/statistik/sirkulasi', fn () => self::layani('kcl/statistik/sirkulasi', function (Kueri $k) {
            [$dari, $sampai] = self::rentang(self::RENTANG_SIRKULASI_MAKS_HARI);
            $grup = (string) ($_GET['grup'] ?? 'bulan');
            if (! in_array($grup, ['hari', 'bulan', 'tahun'], true)) {
                throw new InvalidArgumentException('`grup` harus hari, bulan, atau tahun.');
            }

            return ['data' => $k->sirkulasi($dari, $sampai, $grup)];
        }));

        $router->map('GET', '/kcl/statistik/sirkulasi-anggota', fn () => self::layani('kcl/statistik/sirkulasi-anggota', function (Kueri $k) {
            [$hal, $per] = self::halaman();
            [$dari, $sampai] = self::rentang(self::RENTANG_SIRKULASI_MAKS_HARI);

            return self::berhalaman($k->sirkulasiAnggota($hal, $per, $dari, $sampai), $hal, $per);
        }));

        $router->map('GET', '/kcl/klasifikasi', fn () => self::layani('kcl/klasifikasi', fn (Kueri $k) => [
            'data' => $k->klasifikasi(),
        ]));

        $router->map('GET', '/kcl/katalog', fn () => self::layani('kcl/katalog', function (Kueri $k) {
            [$hal, $per] = self::halaman();
            $kelas = strtoupper(trim((string) ($_GET['kelas'] ?? '')));
            if (! preg_match('/^(\d|\dX\d)$/', $kelas)) {
                throw new InvalidArgumentException('`kelas` wajib satu digit (0–9) atau berpola 2X0–2X9.');
            }
            $urut = (string) ($_GET['urut'] ?? 'judul');
            if (! in_array($urut, ['judul', 'pengarang', 'klasifikasi'], true)) {
                throw new InvalidArgumentException('`urut` harus judul, pengarang, atau klasifikasi.');
            }

            return self::berhalaman($k->katalog($hal, $per, $kelas, $urut), $hal, $per);
        }));

        // v1.1 (2026-12-06): satu eksemplar untuk Shelving & Log Kerusakan e-Perpus (PRD U10, K15-A).
        $router->map('GET', '/kcl/item/[*:item_code]', fn ($item_code) => self::layani(
            'kcl/item/{item_code}',
            fn (Kueri $k) => ['data' => $k->item(self::itemCode($item_code))]
        ));
    }

    /**
     * Gerbang + eksekusi + log + keluaran JSON. Tidak pernah kembali (exit).
     */
    private static function layani(string $rute, callable $kerja): never
    {
        $mulai = microtime(true);
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        [$status, $isi] = self::proses($ip, $kerja);

        self::catat($ip, $rute, $status, (int) round((microtime(true) - $mulai) * 1000));
        self::kirim($status, $isi);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private static function proses(string $ip, callable $kerja): array
    {
        if (! Pengaturan::tabelSiap()) {
            return [503, self::galat('belum_siap', 'Plugin SLiMS Bridge belum selesai dipasang (migration belum berjalan).')];
        }
        if (self::lewatBatasLaju($ip)) {
            return [429, self::galat('terlalu_banyak', 'Terlalu banyak permintaan. Coba lagi sebentar lagi.')];
        }
        if (! Pengaturan::tokenTerpasang()) {
            return [503, self::galat('belum_dikonfigurasi', 'Token API belum dibuat di Sistem › SLiMS Bridge.')];
        }
        if (! Pengaturan::ipDiizinkan($ip)) {
            return [403, self::galat('ip_ditolak', 'Alamat IP tidak diizinkan.')];
        }
        if (! Pengaturan::tokenCocok(self::tokenPermintaan())) {
            return [401, self::galat('token_tidak_sah', 'Token tidak ada atau tidak sah.')];
        }

        try {
            $hasil = $kerja(new Kueri());
            $hasil['meta'] = ($hasil['meta'] ?? []) + ['dibuat_pada' => date('c')];

            return [200, $hasil];
        } catch (InvalidArgumentException $e) {
            return [422, self::galat('parameter_tidak_sah', $e->getMessage())];
        } catch (Throwable) {
            return [500, self::galat('galat_server', 'Terjadi kesalahan saat membaca data.')];
        }
    }

    private static function tokenPermintaan(): string
    {
        $kepala = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        $kepala = array_change_key_case($kepala, CASE_LOWER);

        // Apache/CGI kerap membuang `Authorization` — `X-KCL-Token` adalah cadangannya.
        $auth = $kepala['authorization']
            ?? $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';
        if (preg_match('/^Bearer\s+([A-Fa-f0-9]{16,128})$/', trim((string) $auth), $m)) {
            return $m[1];
        }

        $cadangan = trim((string) ($kepala['x-kcl-token'] ?? $_SERVER['HTTP_X_KCL_TOKEN'] ?? ''));

        return preg_match('/^[A-Fa-f0-9]{16,128}$/', $cadangan) ? $cadangan : '';
    }

    private static function lewatBatasLaju(string $ip): bool
    {
        try {
            $stmt = DB::getInstance()->prepare('SELECT COUNT(*) FROM kcl_jembatan_log WHERE ip = :ip AND waktu >= NOW() - INTERVAL 1 MINUTE');
            $stmt->execute(['ip' => $ip]);

            return (int) $stmt->fetchColumn() >= self::LAJU_MAKS;
        } catch (Throwable) {
            return false;
        }
    }

    private static function catat(string $ip, string $rute, int $status, int $durasi): void
    {
        try {
            $stmt = DB::getInstance()->prepare(
                'INSERT INTO kcl_jembatan_log (waktu, ip, rute, status, durasi_ms) VALUES (NOW(), :ip, :rute, :status, :durasi)'
            );
            $stmt->execute(['ip' => substr($ip, 0, 45), 'rute' => $rute, 'status' => $status, 'durasi' => $durasi]);
        } catch (Throwable) {
            // log gagal tidak boleh menggagalkan jawaban
        }
    }

    private static function kirim(int $status, array $isi): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }

    private static function galat(string $kode, string $pesan): array
    {
        return ['galat' => ['kode' => $kode, 'pesan' => $pesan]];
    }

    // ---------------------------------------------------------------- parameter

    /** @return array{0: int, 1: int} */
    private static function halaman(): array
    {
        $hal = self::bulat('halaman', 1);
        $per = self::bulat('per_halaman', self::PER_HALAMAN_BAWAAN);
        if ($hal < 1) {
            throw new InvalidArgumentException('`halaman` minimal 1.');
        }
        if ($per < 1 || $per > self::PER_HALAMAN_MAKS) {
            throw new InvalidArgumentException('`per_halaman` harus 1–' . self::PER_HALAMAN_MAKS . '.');
        }

        return [$hal, $per];
    }

    /** @param array{0: list<array<string,mixed>>, 1: int} $hasil */
    private static function berhalaman(array $hasil, int $hal, int $per): array
    {
        [$baris, $total] = $hasil;

        return [
            'data' => $baris,
            'meta' => [
                'halaman' => $hal,
                'per_halaman' => $per,
                'total' => $total,
                'halaman_terakhir' => max(1, (int) ceil($total / $per)),
            ],
        ];
    }

    private static function bulat(string $nama, int $bawaan): int
    {
        $nilai = $_GET[$nama] ?? null;
        if ($nilai === null || $nilai === '') {
            return $bawaan;
        }
        if (! preg_match('/^\d{1,6}$/', (string) $nilai)) {
            throw new InvalidArgumentException("`$nama` harus bilangan bulat.");
        }

        return (int) $nilai;
    }

    /** `YYYY-MM-DD`, `YYYY-MM-DD HH:MM:SS`, atau `YYYY-MM-DDTHH:MM:SS` → `Y-m-d H:i:s`. */
    private static function waktuOpsional(string $nama): ?string
    {
        $nilai = trim((string) ($_GET[$nama] ?? ''));
        if ($nilai === '') {
            return null;
        }
        if (! preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}(?::\d{2})?))?$/', $nilai, $m) || ! self::tanggalSah($m[1])) {
            throw new InvalidArgumentException("`$nama` harus berformat YYYY-MM-DD atau YYYY-MM-DDTHH:MM:SS.");
        }
        $jam = $m[2] ?? '00:00:00';

        return $m[1] . ' ' . (strlen($jam) === 5 ? $jam . ':00' : $jam);
    }

    private static function tanggalWajib(string $nama): string
    {
        $nilai = trim((string) ($_GET[$nama] ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) || ! self::tanggalSah($nilai)) {
            throw new InvalidArgumentException("`$nama` wajib berformat YYYY-MM-DD.");
        }

        return $nilai;
    }

    /** `dari`/`sampai` wajib (YYYY-MM-DD), `sampai >= dari`, rentang ≤ $maks hari. @return array{0: string, 1: string} */
    private static function rentang(int $maks): array
    {
        $dari = self::tanggalWajib('dari');
        $sampai = self::tanggalWajib('sampai');
        if ($sampai < $dari) {
            throw new InvalidArgumentException('`sampai` tidak boleh sebelum `dari`.');
        }
        if ((strtotime($sampai) - strtotime($dari)) / 86400 > $maks) {
            throw new InvalidArgumentException("Rentang `dari`–`sampai` maksimal $maks hari.");
        }

        return [$dari, $sampai];
    }

    private static function tanggalSah(string $ymd): bool
    {
        [$y, $mo, $d] = array_map('intval', explode('-', $ymd));

        return checkdate($mo, $d, $y);
    }

    /** `item.item_code` SLiMS = VARCHAR(20); garis miring ditolak (memecah rute). */
    private static function itemCode(string $nilai): string
    {
        $nilai = trim(urldecode($nilai));
        if (! preg_match('/^[A-Za-z0-9._-]{1,20}$/', $nilai)) {
            throw new InvalidArgumentException('`item_code` tidak sah.');
        }

        return $nilai;
    }

    private static function memberId(string $nilai): string
    {
        $nilai = trim(urldecode($nilai));
        if (! preg_match('/^[A-Za-z0-9._-]{1,20}$/', $nilai)) {
            throw new InvalidArgumentException('`member_id` tidak sah.');
        }

        return $nilai;
    }
}
