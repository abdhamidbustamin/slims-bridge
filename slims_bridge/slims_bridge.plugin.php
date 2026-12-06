<?php
/**
 * Plugin Name: SLiMS Bridge
 * Plugin URI: https://github.com/abdhamidbustamin/slims-bridge
 * Description: API JSON baca-saja bertoken untuk aplikasi lain (anggota, tanggungan pinjaman & denda, kunjungan, statistik, sirkulasi, eksemplar, katalog per klasifikasi). Tidak pernah menulis data perpustakaan.
 * Version: 1.3.0
 * Author: Kampus Cerdas LTE — IAIN Parepare
 * Author URI: https://kampuscerdas.com
 */

/*
 * SLiMS Bridge (dulu "KCL Jembatan"): nama tampilan berganti di 1.2.1, folder
 * `kcl_jembatan` → `slims_bridge` di 1.3.0. Rute `kcl/…`, header `X-KCL-Token`,
 * tabel `kcl_jembatan_*`, dan namespace `KclJembatan` SENGAJA dipertahankan supaya
 * klien yang sudah ada (Kampus Cerdas LTE) dan token yang sudah dibuat tetap berlaku.
 * SLiMS mengenali plugin dari md5(path) — folder baru = plugin baru di daftar
 * Sistem › Plugin; tabelnya tetap dipakai karena migration memakai IF NOT EXISTS.
 * 🔴 Jangan aktifkan folder lama & baru bersamaan: kelas `KclJembatan\*` bentrok.
 *
 * 🔴 BACA-SAJA. Tidak ada satu pun rute yang menulis ke tabel inti SLiMS
 * (member, loan, item, fines, visitor_count). Satu-satunya penulisan plugin
 * ini adalah ke dua tabelnya sendiri: `kcl_jembatan_setting` & `kcl_jembatan_log`.
 *
 * Diuji pada SLiMS v9.8.0 (hook `custom_api_route` di `api/v1/routes.php`).
 * PRD asal: `.ai-docs/PRD_E_PERPUS_SLIMS.md` (repo Kampus Cerdas LTE).
 */

defined('INDEX_AUTH') or die('Direct access not allowed!');

// Salinan lain plugin ini (mis. folder lama `kcl_jembatan`) sudah termuat → jangan deklarasi ulang kelas yang sama (fatal).
if (class_exists('KclJembatan\\Api', false)) {
    return;
}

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
