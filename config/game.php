<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hint Penalty
    |--------------------------------------------------------------------------
    |
    | Skor yang dikurangi dari pemain yang sedang mendapat giliran setiap kali
    | 1 hint dibuka. Bisa diubah lewat GAME_HINT_PENALTY di .env.
    |
    */

    'hint_penalty' => (int) env('GAME_HINT_PENALTY', 5),

    /*
    |--------------------------------------------------------------------------
    | Hint Unlock
    |--------------------------------------------------------------------------
    |
    | Hint baru bisa dibuka setelah giliran ke-N dalam satu ronde selesai,
    | supaya pemain pertama tidak langsung membuka semua hint lalu menebak.
    | Bisa diubah lewat GAME_HINT_UNLOCKS_AFTER_TURN di .env.
    |
    */

    'hint_unlocks_after_turn' => (int) env('GAME_HINT_UNLOCKS_AFTER_TURN', 5),

    /*
    |--------------------------------------------------------------------------
    | Turn Timeout Penalty
    |--------------------------------------------------------------------------
    |
    | Kalau batas waktu per giliran diatur di lobby (lebih dari 0 detik) dan
    | waktunya habis, pemain yang sedang giliran dikurangi skor sebanyak ini
    | lalu giliran pindah ke pemain berikutnya. Sengaja lebih besar dari salah
    | tebak huruf (-25), supaya diam saja tidak lebih untung daripada menebak.
    | Bisa diubah lewat GAME_TURN_TIMEOUT_PENALTY di .env.
    |
    */

    'turn_timeout_penalty' => (int) env('GAME_TURN_TIMEOUT_PENALTY', 35),

    /*
    |--------------------------------------------------------------------------
    | Pembersihan Room
    |--------------------------------------------------------------------------
    |
    | Room disimpan sebagai file di storage/app/private/rooms/. Room yang tidak
    | berubah selama room_idle_hours jam dianggap ditinggalkan dan dihapus.
    | Pengecekannya ikut berjalan saat halaman dibuka (tanpa cron), paling
    | sering sekali tiap room_cleanup_every_minutes menit.
    | Bisa diubah lewat GAME_ROOM_IDLE_HOURS dan GAME_ROOM_CLEANUP_EVERY_MINUTES di .env.
    |
    */

    'room_idle_hours' => (float) env('GAME_ROOM_IDLE_HOURS', 24),

    'room_cleanup_every_minutes' => (int) env('GAME_ROOM_CLEANUP_EVERY_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Interval Polling
    |--------------------------------------------------------------------------
    |
    | Seberapa sering (milidetik) layar pemain menanyakan perubahan ke server,
    | misal daftar pemain di lobby. Jangan terlalu kecil: `php artisan serve`
    | di Windows hanya melayani satu request dalam satu waktu, jadi makin banyak
    | pemain, makin banyak request yang antre. Minimal 250.
    | Bisa diubah lewat GAME_POLL_INTERVAL_MS di .env.
    |
    */

    'poll_interval_ms' => (int) env('GAME_POLL_INTERVAL_MS', 1000),

    /*
    |--------------------------------------------------------------------------
    | Pemain Offline
    |--------------------------------------------------------------------------
    |
    | Setiap kali layar pemain memuat data (polling), server mencatat waktunya.
    | Pemain yang tidak terdengar kabarnya selama N detik dianggap offline
    | (misal tab ditutup, HP terkunci, atau koneksi putus):
    | - kalau sedang gilirannya, gilirannya dilewati (tanpa pengurangan skor);
    | - kalau dia host, host pindah ke pemain lain yang masih online.
    | Begitu layarnya memuat data lagi, dia kembali online.
    | Minimal 10, dan selalu lebih lama dari polling tab yang tidak terlihat
    | (5x GAME_POLL_INTERVAL_MS), supaya pemain yang pindah tab tidak dianggap offline.
    | Bisa diubah lewat GAME_PLAYER_OFFLINE_AFTER_SECONDS di .env.
    |
    */

    'player_offline_after_seconds' => (int) env('GAME_PLAYER_OFFLINE_AFTER_SECONDS', 30),

    /*
    |--------------------------------------------------------------------------
    | Sembunyikan Pack yang Belum Diverifikasi
    |--------------------------------------------------------------------------
    |
    | Pack buatan pemain (menu "Unggah Pack Kata!") selalu berstatus belum
    | diverifikasi setiap kali disimpan, sampai admin memverifikasinya.
    | - false (bawaan): semua pack bisa dipilih host di lobby, dengan label
    |   "Belum Diverifikasi". Cocok untuk main bareng teman.
    | - true: pack yang belum diverifikasi hanya bisa dipilih oleh pembuatnya
    |   sendiri. Cocok kalau server dipakai banyak orang yang tidak saling kenal.
    | Pack tanpa "verified": true (termasuk pack yang ditulis manual) juga
    | dianggap belum diverifikasi.
    | Bisa diubah lewat GAME_HIDE_UNVERIFIED_PACKS di .env.
    |
    */

    'hide_unverified_packs' => (bool) env('GAME_HIDE_UNVERIFIED_PACKS', false),

];
