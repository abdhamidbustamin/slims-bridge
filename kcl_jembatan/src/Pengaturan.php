<?php

namespace KclJembatan;

use PDO;
use SLiMS\DB;

/**
 * Penyimpanan pengaturan plugin di tabel `kcl_jembatan_setting` (kunci → nilai).
 *
 * 🔴 Token TIDAK PERNAH disimpan apa adanya — hanya hash SHA-256-nya. Nilai asli
 * ditampilkan SEKALI saat dibuat, lalu disalin pengelola ke `.env` Kampus Cerdas
 * (`SLIMS_TOKEN`). Kehilangan token = buat token baru (token lama otomatis gugur).
 */
final class Pengaturan
{
    public const KUNCI_TOKEN = 'token_hash';
    public const KUNCI_TOKEN_DIBUAT = 'token_dibuat';
    public const KUNCI_IP = 'ip_diizinkan';

    /** Panjang token mentah dalam byte (hasil heksadesimal 2× ini). */
    private const PANJANG_TOKEN = 32;

    public static function ambil(string $kunci): ?string
    {
        $stmt = DB::getInstance()->prepare('SELECT nilai FROM kcl_jembatan_setting WHERE kunci = :k');
        $stmt->execute(['k' => $kunci]);
        $nilai = $stmt->fetchColumn();

        return $nilai === false ? null : (string) $nilai;
    }

    public static function simpan(string $kunci, string $nilai): void
    {
        $stmt = DB::getInstance()->prepare(
            'INSERT INTO kcl_jembatan_setting (kunci, nilai, diperbarui) VALUES (:k, :v, NOW())
             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), diperbarui = NOW()'
        );
        $stmt->execute(['k' => $kunci, 'v' => $nilai]);
    }

    public static function tabelSiap(): bool
    {
        try {
            DB::getInstance()->query('SELECT 1 FROM kcl_jembatan_setting LIMIT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Membuat token baru, menyimpan hash-nya, dan mengembalikan nilai mentahnya
     * (satu-satunya kesempatan nilai itu terlihat).
     */
    public static function buatToken(): string
    {
        $token = bin2hex(random_bytes(self::PANJANG_TOKEN));
        self::simpan(self::KUNCI_TOKEN, hash('sha256', $token));
        self::simpan(self::KUNCI_TOKEN_DIBUAT, date('Y-m-d H:i:s'));

        return $token;
    }

    public static function tokenTerpasang(): bool
    {
        return (string) self::ambil(self::KUNCI_TOKEN) !== '';
    }

    public static function tokenCocok(string $token): bool
    {
        $hash = (string) self::ambil(self::KUNCI_TOKEN);
        if ($hash === '' || $token === '') {
            return false;
        }

        return hash_equals($hash, hash('sha256', $token));
    }

    /** @return list<string> */
    public static function daftarIp(): array
    {
        $mentah = (string) self::ambil(self::KUNCI_IP);

        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $mentah) ?: [])));
    }

    /** Kosong = semua IP boleh (tetap wajib token). */
    public static function ipDiizinkan(string $ip): bool
    {
        $daftar = self::daftarIp();

        return $daftar === [] || in_array($ip, $daftar, true);
    }

    /**
     * Menyimpan daftar IP setelah divalidasi satu per satu.
     *
     * @return list<string> IP yang ditolak karena bentuknya tidak sah
     */
    public static function simpanDaftarIp(string $mentah): array
    {
        $sah = [];
        $ditolak = [];
        foreach (array_filter(array_map('trim', preg_split('/[\s,]+/', $mentah) ?: [])) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $sah[] = $ip;
            } else {
                $ditolak[] = $ip;
            }
        }
        self::simpan(self::KUNCI_IP, implode(',', array_unique($sah)));

        return $ditolak;
    }

    /** Ringkasan untuk halaman pengaturan — tanpa nilai rahasia. */
    public static function ringkasanLog(): array
    {
        $db = DB::getInstance();
        $total = (int) $db->query('SELECT COUNT(*) FROM kcl_jembatan_log WHERE waktu >= NOW() - INTERVAL 1 DAY')->fetchColumn();
        $ditolak = (int) $db->query('SELECT COUNT(*) FROM kcl_jembatan_log WHERE waktu >= NOW() - INTERVAL 1 DAY AND status >= 400')->fetchColumn();
        $terakhir = $db->query('SELECT waktu, ip, rute, status FROM kcl_jembatan_log ORDER BY id DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC);

        return ['total_24j' => $total, 'ditolak_24j' => $ditolak, 'terakhir' => $terakhir];
    }
}
