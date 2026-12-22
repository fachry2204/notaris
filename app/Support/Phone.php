<?php

namespace App\Support;

class Phone
{
    /** Aturan yang sama dengan resources/js/Utils/phone.ts: angka saja, awalan 0 atau 62 menjadi +62. */
    public static function normalize(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (str_starts_with($digits, '0')) return '+62'.substr($digits, 1);
        if (str_starts_with($digits, '62')) return '+'.$digits;

        return $digits;
    }
}
