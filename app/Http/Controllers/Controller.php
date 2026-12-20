<?php

namespace App\Http\Controllers;

abstract class Controller
{
    // Dijalankan setelah semua middleware (login, hak akses), tepat sebelum aksi controller.
    public function callAction($method, $parameters)
    {
        if (request()->isMethod('DELETE')) app(\App\Services\DeletePin::class)->authorize(request());

        return $this->{$method}(...array_values($parameters));
    }
}
