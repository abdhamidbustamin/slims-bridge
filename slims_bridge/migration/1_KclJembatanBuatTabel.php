<?php

/**
 * Tabel milik plugin KCL Jembatan (di basis data SLiMS).
 *
 * - `kcl_jembatan_setting` — kunci/nilai: hash token, waktu dibuat, daftar IP.
 * - `kcl_jembatan_log`     — jejak permintaan API (pola rute, IP, status, durasi).
 *
 * Nama kelas sengaja berawalan `KclJembatan` — Runner SLiMS memuat kelas migration
 * di ruang nama global, jadi nama generik bisa bentrok dengan plugin lain.
 *
 * ⚠️ `down()` menghapus kedua tabel: menonaktifkan plugin membuang token & log.
 */
class KclJembatanBuatTabel extends \SLiMS\Migration\Migration
{
    function up()
    {
        $db = \SLiMS\DB::getInstance();

        $db->exec(
            "CREATE TABLE IF NOT EXISTS `kcl_jembatan_setting` (
                `kunci` VARCHAR(50) NOT NULL,
                `nilai` TEXT NULL,
                `diperbarui` DATETIME NULL,
                PRIMARY KEY (`kunci`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->exec(
            "CREATE TABLE IF NOT EXISTS `kcl_jembatan_log` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `waktu` DATETIME NOT NULL,
                `ip` VARCHAR(45) NOT NULL,
                `rute` VARCHAR(60) NOT NULL,
                `status` SMALLINT UNSIGNED NOT NULL,
                `durasi_ms` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `kcl_jembatan_log_ip_waktu` (`ip`, `waktu`),
                KEY `kcl_jembatan_log_waktu` (`waktu`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    function down()
    {
        $db = \SLiMS\DB::getInstance();
        $db->exec('DROP TABLE IF EXISTS `kcl_jembatan_log`');
        $db->exec('DROP TABLE IF EXISTS `kcl_jembatan_setting`');
    }
}
