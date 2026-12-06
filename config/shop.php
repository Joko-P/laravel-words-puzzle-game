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

        'reverse' => [
            'name' => 'Reverse',
            'group' => 'turn',
            'icon' => 'images/item-icons/reverse.svg',
            'price' => 30,
            'use' => 'own_turn',
            'target' => 'self',
            'description' => 'Arah giliran dibalik. Giliranmu tetap jalan, setelah itu giliran berpindah ke arah sebaliknya. Hanya saat giliranmu, minimal 3 pemain.',
        ],

        'block' => [
            'name' => 'Block',
            'group' => 'turn',
            'icon' => 'images/item-icons/block.svg',
            'price' => 40,
            'use' => 'own_turn',
            'target' => 'self',
            'description' => 'Giliran pemain berikutnya dilewati. Hanya saat giliranmu.',
        ],

        'shuffle' => [
            'name' => 'Shuffle',
            'group' => 'turn',
            'icon' => 'images/item-icons/shuffle.svg',
            'price' => 30,
            'use' => 'own_turn',
            'target' => 'self',
            'description' => 'Urutan semua pemain diacak ulang (arah giliran kembali normal). Giliranmu tetap jalan. Hanya saat giliranmu, minimal 3 pemain.',
        ],

        'targeted_block' => [
            'name' => 'Targeted Block',
            'group' => 'attack',
            'icon' => 'images/item-icons/targeted-block.svg',
            'price' => ['percent' => 25, 'min' => 75],
            'use' => 'any',
            'target' => 'other',
            'description' => 'Pilih pemain lain: giliran berikutnya dilewati. Bisa dipakai kapan saja. Harga 25% dari poinmu (minimal 75).',
        ],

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

        'steal' => [
            'name' => 'Steal',
            'group' => 'attack',
            'icon' => 'images/item-icons/steal.svg',
            'price' => ['percent' => 20, 'min' => 50],
            'use' => 'own_turn',
            'target' => 'other',
            'description' => 'Pilih pemain lain dan putar roda keberuntungan: poin yang didapat dicuri darinya. Ada 3 bagian 0 poin! Giliranmu langsung selesai. Harga 20% dari poinmu (minimal 50).',
        ],

        'reveal' => [
            'name' => 'Reveal',
            'group' => 'help',
            'icon' => 'images/item-icons/reveal.svg',
            'price' => 50,
            'use' => 'own_turn',
            'target' => 'self',
            'description' => 'Buka beberapa huruf acak di kalimat (20% dari jumlah hurufnya, maksimal 4), tanpa poin. Giliranmu tetap jalan. Maksimal 1 per giliran.',
        ],

    ],

    // Reveal: jumlah huruf yang dibuka = percent% dari jumlah huruf/angka di kalimat (dibulatkan ke atas), maksimal max.
    // Tidak bisa dipakai kalau huruf yang masih tersembunyi tidak lebih banyak dari jumlah itu.
    'reveal_settings' => [
        'percent' => 20,
        'max' => 4,
    ],

    /*
     * Roda Steal, urut searah jarum jam mulai dari atas. Tiap bagian:
     * - label: teks di roda;
     * - points (poin tetap) atau percent (persen dari skor target, dibulatkan ke atas);
     * - weight: peluang terpilih, sekaligus besar bagiannya di roda (weight 2 = dua kali lebih mungkin dari weight 1).
     * Poin yang dicuri tidak lebih dari skor target (skor target tidak bisa minus).
     */
    'steal_wheel' => [
        ['label' => '0', 'points' => 0, 'weight' => 1],
        ['label' => '50', 'points' => 50, 'weight' => 3],
        ['label' => '10%', 'percent' => 10, 'weight' => 2],
        ['label' => '75', 'points' => 75, 'weight' => 3],
        ['label' => '0', 'points' => 0, 'weight' => 1],
        ['label' => '100', 'points' => 100, 'weight' => 2],
        ['label' => '25%', 'percent' => 25, 'weight' => 2],
        ['label' => '0', 'points' => 0, 'weight' => 1],
        ['label' => '200', 'points' => 200, 'weight' => 1],
        ['label' => '50%', 'percent' => 50, 'weight' => 1],
    ],

];
