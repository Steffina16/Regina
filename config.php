<?php
/**
 * ============================================================
 *  OUR MEMORIES — SITE SETTINGS
 *  This is the only file you normally need to edit.
 *  Keep it private: it holds your database password.
 * ============================================================
 */
return [

    // --- Database (InfinityFree → MySQL Databases) -------------------------
// --- Database (Localhost / XAMPP) -------------------------
'db' => [
    'host' => 'localhost',
    'name' => 'our_memories',
    'user' => 'root',
    'pass' => '',
],

    // --- General -------------------------------------------------------------
    'site_name'      => 'Our Memories',
    'timezone'       => 'Asia/Manila',
    'together_since' => '2023-01-01',      // used for the "Time together" counter
    'allow_signup'   => true,              // set to false to stop new accounts
    'admins'         => ['steff'],         // usernames allowed to use tools/convert.php
    'debug'          => false,             // true = show PHP errors (only while fixing things)

    // --- Images --------------------------------------------------------------
    'image_max_size'  => 2048,   // longest side (px) of saved photos
    'thumb_size'      => 480,    // longest side (px) of grid thumbnails
    'webp_quality'    => 82,     // 0–100

    // --- Photo albums ----------------------------------------------------------
    // key => settings. "legacy" lists old album names saved in favorites.
    'albums' => [
        'solo' => [
            'title'  => 'Solo Glamour',
            'label'  => 'Solo Pictures',
            'emoji'  => '✨',
            'dir'    => 'albums/picture',
            'prefix' => 'picture-ni-chin-',
            'cover'  => 'albums/placeholder/ganda.jpg',
            'legacy' => ['solo'],
        ],
        'couple' => [
            'title'  => 'Us Together',
            'label'  => 'Us Together',
            'emoji'  => '💞',
            'dir'    => 'albums/ourpicture',
            'prefix' => 'Ourpicture-',
            'cover'  => 'albums/placeholder/Ourpicture-004.jpg',
            'legacy' => ['ourpicture', 'couple'],
        ],
        'food' => [
            'title'  => 'Dine & Cherish',
            'label'  => 'Shared Bites',
            'emoji'  => '🍽️',
            'dir'    => 'albums/foods',
            'prefix' => 'food-',
            'cover'  => 'albums/placeholder/foodie.jpg',
            'legacy' => ['food'],
        ],
        'cute' => [
            'title'  => 'Her Joker Side',
            'label'  => 'Her Joker Side',
            'emoji'  => '🤪',
            'dir'    => 'albums/Funnypic',
            'prefix' => 'Chin-',
            'cover'  => 'albums/placeholder/picture ni chin-004.jpg',
            'legacy' => ['funnypic', 'cute'],
        ],
    ],

    // Folder for the "Videos" tab (mp4 / webm). Created automatically.
    'videos_dir' => 'albums/videos',
];
