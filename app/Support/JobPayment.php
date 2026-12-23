<?php

namespace App\Support;

class JobPayment
{
    /** SQL kolom `payStatus` (LUNAS / DP / BELUM) dari invoice yang terhubung ke berkas $alias.$table, dihitung langsung. */
    public static function sql(string $table, string $alias = 'j'): string
    {
        $fk = $table === 'badan_hukum' ? 'badanHukumId' : ($table === 'non_badan_hukum' ? 'nonBadanHukumId' : 'ppatId');

        return "COALESCE((SELECT CASE pi.status WHEN 'Lunas' THEN 'LUNAS' WHEN 'DP Bayar' THEN 'DP' ELSE 'BELUM' END FROM invoice pi
            WHERE pi.{$fk} = {$alias}.id OR pi.id = {$alias}.sourceInvoiceId ORDER BY (pi.status = 'Lunas') DESC LIMIT 1), 'BELUM') as payStatus";
    }
}
