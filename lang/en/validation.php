<?php

// Hanya pesan unggahan yang diganti ke bahasa Indonesia; pesan lain tetap bawaan Laravel.
return [
    'image' => ':Attribute harus berupa file gambar (JPG, PNG atau WEBP). File yang dipilih bukan gambar atau formatnya tidak didukung, misalnya HEIC dari iPhone. Ubah ke JPG lalu unggah ulang.',
    'mimes' => ':Attribute harus berformat :values. File yang dipilih formatnya berbeda.',
    'mimetypes' => ':Attribute harus berformat :values. File yang dipilih formatnya berbeda.',
    'uploaded' => ':Attribute gagal diunggah. Ukuran file mungkin melebihi batas server atau koneksi terputus. Coba lagi.',
    'max' => [
        'file' => ':Attribute terlalu besar. Ukuran maksimal :max KB.',
    ],
    'attributes' => [
        'photo' => 'foto',
        'photos' => 'foto',
        'photos.*' => 'foto',
        'ktp' => 'file KTP',
    ],
];
