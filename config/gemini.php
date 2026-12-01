<?php

return [
    // Alamat dasar API. Bisa diganti lewat GEMINI_BASE_URL untuk pengujian dengan server tiruan; bawaannya alamat Google.
    'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),

    // Model yang bisa dipilih di Pengaturan → AI Gemini. Tambahkan ID baru di sini bila Google merilis model lain.
    'default_model' => 'gemini-2.5-flash',

    'models' => [
        'gemini-2.5-flash' => 'Gemini 2.5 Flash — cepat dan seimbang (disarankan)',
        'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite — paling hemat',
        'gemini-2.5-pro' => 'Gemini 2.5 Pro — analisis paling mendalam',
    ],
];
