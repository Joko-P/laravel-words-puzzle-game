<?php

/*
|--------------------------------------------------------------------------
| Toko Item
|--------------------------------------------------------------------------
|
| Item yang bisa dibeli pemain selama game, dengan poin (skor) sebagai uangnya.
| Semua harga, nama dan deskripsi diatur di sini. Kalau memakai
| `php artisan config:cache`, jalankan lagi setelah mengubah file ini.
|
| Tiap item:
| - name, description: teks di kartu toko (bahasa Indonesia, teks biasa tanpa HTML).
| - group: salah satu key di 'groups' (judul kelompok kartu di toko).
| - icon: path gambar di dalam public/ (boleh diganti dengan gambar sendiri).
| - price: angka tetap, atau ['percent' => n, 'min' => m] = n% dari skor pembeli
|   (dibulatkan ke atas), minimal m.
| - use: 'any' (kapan saja, termasuk saat giliran sendiri) atau 'own_turn' (hanya saat giliran sendiri).
| - target: 'self' (diri sendiri) atau 'other' (pilih pemain lain).
|
| Cara kerja tiap item ada di kode (App\Services\ItemEffects), jadi key item
| jangan diganti. Item yang dihapus dari daftar ini tidak muncul di toko.
|
*/

return [

    // Pilihan "Maks Item" di lobby (jumlah item yang boleh dipegang sekaligus)
    'max_items_options' => [1, 2, 3, 4, 5],
    'max_items_default' => 3,

    // Urutan kelompok di toko
    'groups' => [
        'turn' => 'Giliran',
        'bonus' => 'Perlindungan & Bonus',
        'attack' => 'Serangan',
        'help' => 'Bantuan',
    ],

    'items' => [

        'safety_net' => [
            'name' => 'Safety Net',
            'group' => 'bonus',
            'icon' => 'images/item-icons/safety-net.svg',
            'price' => 40,
            'use' => 'any',
            'target' => 'self',
            'description' => 'Tebakan salah di giliranmu tidak mengurangi poin. Berlaku di giliran ini (kalau sedang giliranmu) atau giliranmu berikutnya, lalu hangus, benar atau salah.',
        ],

        'double_point' => [
            'name' => 'Double Point',
            'group' => 'bonus',
            'icon' => 'images/item-icons/double-point.svg',
            'price' => 75,
            'use' => 'any',
            'target' => 'self',
            'description' => 'Poin tebakan benar di giliranmu jadi 2×. Kalau salah, pengurangannya tetap normal. Hangus setelah giliran itu.',
        ],

        'double_point_kw' => [
            'name' => 'Double Point KW',
            'group' => 'bonus',
            'icon' => 'images/item-icons/double-point-kw.svg',
            'price' => 35,
            'use' => 'any',
            'target' => 'self',
            'description' => 'Poin tebakan jadi 2×! Harga miring, kualitas tidak dijamin. *S&K berlaku.',
        ],

        'half_point' => [
            'name' => 'Half Point',
            'group' => 'attack',
            'icon' => 'images/item-icons/half-point.svg',
            'price' => 50,
            'use' => 'any',
            'target' => 'other',
            'description' => 'Pilih pemain lain: poin tebakan benarnya di giliran berikutnya jadi setengah. Pengurangan kalau salah tetap normal.',
        ],

    ],

];
