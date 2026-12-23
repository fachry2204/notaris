<?php

namespace App\Http\Middleware;

use App\Support\Phone;
use Closure;
use Illuminate\Http\Request;

/** Nomor HP dari form selalu disimpan dalam format +62..., apa pun yang dikirim browser. */
class NormalizePhoneInput
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodSafe()) {
            $input = $request->input(); // input() tanpa berkas: all() memasukkan file unggahan ke input
            array_walk_recursive($input, function (&$value, $key) {
                if (in_array($key, ['phone', 'clientPhone'], true) && is_string($value) && $value !== '') {
                    $value = Phone::normalize($value);
                }
            });
            $request->merge($input);
        }

        return $next($request);
    }
}
