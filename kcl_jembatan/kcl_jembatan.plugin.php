<?php
/**
 * Plugin Name: SLiMS Bridge
 * Plugin URI: https://github.com/abdhamidbustamin/slims-bridge
 * Description: API JSON baca-saja bertoken untuk aplikasi lain (anggota, tanggungan pinjaman & denda, kunjungan, statistik, sirkulasi, eksemplar, katalog per klasifikasi). Tidak pernah menulis data perpustakaan.
 * Version: 1.2.1
 * Author: Kampus Cerdas LTE — IAIN Parepare
 * Author URI: https://kampuscerdas.com
 */

/*
 * SLiMS Bridge (dulu "KCL Jembatan", berganti nama tampilan di 1.2.1). Folder
 * `kcl_jembatan`, rute `kcl/…`, header `X-KCL-Token`, tabel `kcl_jembatan_*`,
 * dan namespace `KclJembatan` SENGAJA dipertahankan: SLiMS mengenali plugin dari
 * md5(path)-nya, dan klien yang sudah ada (Kampus Cerdas LTE) tidak perlu diubah.
 *
 * 🔴 BACA-SAJA. Tidak ada satu pun rute yang menulis ke tabel inti SLiMS
 * (member, loan, item, fines, visitor_count). Satu-satunya penulisan plugin
 * ini adalah ke dua tabelnya sendiri: `kcl_jembatan_setting` & `kcl_jembatan_log`.
 *
 * Diuji pada SLiMS v9.8.0 (hook `custom_api_route` di `api/v1/routes.php`).
 * PRD asal: `.ai-docs/PRD_E_PERPUS_SLIMS.md` (repo Kampus Cerdas LTE).
 */

defined('INDEX_AUTH') or die('Direct access not allowed!');

require_once __DIR__ . '/src/Pengaturan.php';
require_once __DIR__ . '/src/Kueri.php';
require_once __DIR__ . '/src/Api.php';

$plugin = \SLiMS\Plugins::getInstance();

// Rute API: index.php?p=api/kcl/<rute>
$plugin->register('custom_api_route', function ($router) {
    \KclJembatan\Api::daftarkanRute($router);
});

// Halaman pengaturan token di menu Sistem (hanya pemegang hak tulis modul Sistem).
$plugin->registerMenu('system', 'SLiMS Bridge', __DIR__ . '/pages/pengaturan.php', 'Token API baca-saja untuk aplikasi lain');
