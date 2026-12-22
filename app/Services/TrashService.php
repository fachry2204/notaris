<?php

namespace App\Services;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TrashService
{
    private const SOURCES = [
        'client' => ['Client', '/dashboard/clients'],
        'quotation' => ['Quotation', '/dashboard/quotation'],
        'invoice' => ['Invoice', '/dashboard/invoice'],
        'badan_hukum' => ['Berkas Badan Hukum', '/dashboard/jobs'],
        'non_badan_hukum' => ['Berkas Non Badan Hukum', '/dashboard/jobs'],
        'ppat' => ['Berkas PPAT', '/dashboard/jobs'],
        'attachment' => ['Lampiran', '/dashboard/jobs'],
        'financerecord' => ['Uang Masuk', '/dashboard/finance'],
        'expense' => ['Uang Keluar', '/dashboard/finance'],
        'attendance' => ['Absensi', '/dashboard/pegawai/absensi'],
        'user' => ['Pegawai / User Login', '/dashboard/pegawai/data'],
        'admin' => ['User Login Admin', '/dashboard/system/users'],
        'payroll_periods' => ['Draf Payroll', '/dashboard/payroll'],
        'notarial_registers' => ['Registrasi Surat Notaris', '/dashboard/jobs'],
        'form_files' => ['Berkas Formulir', '/dashboard/formulir'],
        'manual_receipts' => ['Tanda Terima', '/dashboard/tanda-terima'],
    ];

    // These owned records must travel together, including relations without foreign keys.
    private const CHILDREN = [
        // Invoice ikut dalam paket quotation agar dihapus dan dipulihkan sekaligus.
        'quotation' => [['quotation_item', 'quotationId'], ['quotation_publications', 'quotationId'], ['invoice', 'quotationId']],
        'invoice' => [['invoice_item', 'invoiceId'], ['financerecord', 'invoiceId']],
        'financerecord' => [['payment_proofs', 'payment_id'], ['expense', 'paymentId']],
        'user' => [['staff', 'userId'], ['payroll_profiles', 'user_id']],
        'staff' => [['attendance', 'staffId']],
        'payroll_periods' => [['payroll_items', 'payroll_period_id']],
        'signed_deeds' => [['signed_deed_photos', 'deed_id']],
        'jobprogress' => [['job_progress_photos', 'progress_id']],
        'job_employee_task' => [['task_status_history', 'taskId']],
        'manual_receipts' => [['manual_receipt_items', 'manual_receipt_id']],
    ];

    private const FILE_COLUMNS = [
        'attachment' => ['public_root' => ['filePath']],
        'staff' => ['public_root' => ['photoPath', 'ktpPath']],
        'admin' => ['public_root' => ['photoPath']],
        'payment_proofs' => ['local' => ['path']],
        'uploaded_job_receipts' => ['local' => ['file_path']],
        'job_progress_photos' => ['local' => ['file_path']],
        'signed_deed_photos' => ['local' => ['file_path']],
        'form_files' => ['local' => ['file_path']],
        'manual_receipt_items' => ['local' => ['file_path']],
    ];

    public function move(string $table, string|int $id, ?Closure $afterDelete = null): string
    {
        abort_unless(isset(self::SOURCES[$table]), 404);

        return DB::transaction(function () use ($table, $id, $afterDelete) {
            $root = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($root, 404);
            $rows = [];
            $this->collect($table, (array) $root, $rows);
            $outside = $this->outsideReferences($rows);
            foreach (array_reverse($rows) as $entry) {
                DB::table($entry['table'])->where('id', $entry['row']['id'])->delete();
            }
            if ($afterDelete) $afterDelete($root, $rows);

            $patches = [];
            foreach ($outside as $entry) {
                $after = (array) DB::table($entry['table'])->where('id', $entry['row']['id'])->first();
                $before = [];
                $changed = [];
                foreach ($after as $column => $value) {
                    if ($value !== $entry['row'][$column]) {
                        $before[$column] = $entry['row'][$column];
                        $changed[$column] = $value;
                    }
                }
                if ($before) $patches[] = ['table' => $entry['table'], 'id' => $entry['row']['id'], 'before' => $before, 'after' => $changed];
            }
            $trashId = (string) Str::uuid();
            [$category, $url] = self::SOURCES[$table];
            if ($table === 'notarial_registers') {
                $kinds = ['legalisasi' => 'Legalisasi', 'waarmerking' => 'Waarmerking', 'keterangan_hak_waris' => 'Keterangan Mengenai Hak Waris', 'pekerjaan_lainnya' => 'Pekerjaan Lainnya'];
                $category = $kinds[$root->kind] ?? $category;
                if (isset($kinds[$root->kind])) $url = '/dashboard/jobs/registers/'.$root->kind;
            }
            $label = $root->receipt_number ?? $root->quotationNumber ?? $root->invoiceNumber ?? $root->trackingCode ?? $root->tracking_code ?? $root->letter_number ?? $root->title ?? $root->fullName ?? $root->name ?? $root->fileName ?? $root->description ?? $root->period ?? (string) $id;
            DB::table('trash_items')->insert([
                'id' => $trashId, 'source_table' => $table, 'source_id' => (string) $id,
                'category' => $category, 'label' => Str::limit((string) $label, 250, ''), 'return_url' => $url,
                'deleted_by' => session('auth_user.id'), 'deleted_by_name' => session('auth_user.fullName', 'Pengguna'),
                // Account credentials and document contents must never be sent to the browser.
                'payload' => Crypt::encryptString(json_encode(['rows' => array_values($rows), 'patches' => $patches, 'files' => $this->files($rows)], JSON_THROW_ON_ERROR)),
                'deleted_at' => now(), 'expires_at' => now()->addDays(30),
            ]);

            return $trashId;
        }, 3);
    }

    private function collect(string $table, array $row, array &$rows): void
    {
        $key = $table.':'.$row['id'];
        if (isset($rows[$key])) return;
        $rows[$key] = ['table' => $table, 'row' => $row];
        $children = self::CHILDREN[$table] ?? [];
        if (in_array($table, ['badan_hukum', 'non_badan_hukum', 'ppat'], true)) {
            $fk = ['badan_hukum' => 'badanHukumId', 'non_badan_hukum' => 'nonBadanHukumId', 'ppat' => 'ppatId'][$table];
            foreach (['founder', 'attachment', 'jobprogress', 'job_employee_task'] as $child) $children[] = [$child, $fk];
            foreach (['uploaded_job_receipts', 'signed_deeds'] as $child) {
                foreach (DB::table($child)->where('job_type', $table)->where('job_id', $row['id'])->lockForUpdate()->get() as $record) $this->collect($child, (array) $record, $rows);
            }
        }
        foreach ($children as [$child, $fk]) {
            foreach (DB::table($child)->where($fk, $row['id'])->lockForUpdate()->get() as $record) $this->collect($child, (array) $record, $rows);
        }
        $historyType = ['quotation' => 'quotation', 'invoice' => 'invoice', 'jobprogress' => 'job_progress'][$table] ?? null;
        if ($historyType) {
            foreach (DB::table('document_edit_history')->where('document_type', $historyType)->where('document_id', $row['id'])->lockForUpdate()->get() as $record) $this->collect('document_edit_history', (array) $record, $rows);
        }
    }

    private function outsideReferences(array $rows): array
    {
        $outside = [];
        $references = DB::select("SELECT TABLE_NAME AS child_table, COLUMN_NAME AS child_column, REFERENCED_TABLE_NAME AS parent_table FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL");
        foreach ($rows as $entry) {
            foreach ($references as $reference) {
                if ($reference->parent_table !== $entry['table']) continue;
                foreach (DB::table($reference->child_table)->where($reference->child_column, $entry['row']['id'])->lockForUpdate()->get() as $record) {
                    $key = $reference->child_table.':'.$record->id;
                    if (!isset($rows[$key])) $outside[$key] = ['table' => $reference->child_table, 'row' => (array) $record];
                }
            }
            if ($entry['table'] === 'invoice') {
                $invoice = $entry['row'];
                if (($invoice['quotationId'] ?? null) && !isset($rows['quotation:'.$invoice['quotationId']])) $this->outsideRow('quotation', $invoice['quotationId'], $outside);
                foreach (['badan_hukum' => 'badanHukumId', 'non_badan_hukum' => 'nonBadanHukumId', 'ppat' => 'ppatId'] as $jobTable => $fk) {
                    foreach (DB::table($jobTable)->where('sourceInvoiceId', $invoice['id'])->orWhere('id', $invoice[$fk] ?? '')->lockForUpdate()->get() as $record) $outside[$jobTable.':'.$record->id] = ['table' => $jobTable, 'row' => (array) $record];
                }
            }
        }

        return $outside;
    }

    private function outsideRow(string $table, string|int $id, array &$outside): void
    {
        $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();
        if ($row) $outside[$table.':'.$id] = ['table' => $table, 'row' => (array) $row];
    }

    public function restore(string $id): string
    {
        try {
            return DB::transaction(function () use ($id) {
                $item = DB::table('trash_items')->where('id', $id)->lockForUpdate()->first();
                abort_unless($item, 404);
                if ($item->purging_at) throw ValidationException::withMessages(['trash' => 'Penghapusan permanen sudah dimulai. Data ini tidak dapat dipulihkan.']);
                if (now()->greaterThanOrEqualTo($item->expires_at)) throw ValidationException::withMessages(['trash' => 'Masa penyimpanan 30 hari sudah berakhir. Data tidak dapat dipulihkan.']);
                $payload = json_decode(Crypt::decryptString($item->payload), true, flags: JSON_THROW_ON_ERROR);
                foreach ($payload['rows'] as $entry) {
                    $this->requireParents($entry['table'], $entry['row']);
                    DB::table($entry['table'])->insert($entry['row']);
                }
                foreach ($payload['patches'] as $patch) {
                    $current = DB::table($patch['table'])->where('id', $patch['id'])->lockForUpdate()->first();
                    // Never overwrite links or statuses edited after the deletion.
                    if (!$current) throw ValidationException::withMessages(['trash' => 'Data induk belum tersedia. Pulihkan data induknya terlebih dahulu.']);
                    foreach ($patch['after'] as $column => $value) {
                        if ($current->{$column} !== $value) throw ValidationException::withMessages(['trash' => 'Data terkait sudah berubah. Pemulihan dibatalkan agar perubahan terbaru tidak tertimpa.']);
                    }
                    DB::table($patch['table'])->where('id', $patch['id'])->update($patch['before']);
                }
                DB::table('trash_items')->where('id', $id)->delete();
                // Data lama: invoice yang dulu masuk Trash terpisah dari quotation-nya ikut dipulihkan.
                if ($item->source_table === 'quotation') {
                    foreach (DB::table('trash_items')->where('source_table', 'invoice')->whereNull('purging_at')->get() as $linked) {
                        $rows = json_decode(Crypt::decryptString($linked->payload), true)['rows'] ?? [];
                        if (($rows[0]['row']['quotationId'] ?? null) !== $item->source_id) continue;
                        try { $this->restore($linked->id); } catch (ValidationException) { /* tetap di Trash, bisa dipulihkan manual */ }
                    }
                }

                return $item->return_url;
            }, 3);
        } catch (QueryException $exception) {
            if (!in_array((string) $exception->getCode(), ['23000', '23505', '23503'], true)) throw $exception;
            throw ValidationException::withMessages(['trash' => 'Data belum dapat dipulihkan. Pulihkan data induk terlebih dahulu atau periksa nomor/data unik yang sudah digunakan.']);
        }
    }

    public function purge(string $id, bool $expiredOnly = false): bool
    {
        // Commit the irreversible intent first: a filesystem failure must not allow a partial restore.
        $ready = DB::transaction(function () use ($id, $expiredOnly) {
            $item = DB::table('trash_items')->where('id', $id)->lockForUpdate()->first();
            if (!$item || ($expiredOnly && !$item->purging_at && now()->lessThan($item->expires_at))) return false;
            DB::table('trash_items')->where('id', $id)->update(['purging_at' => $item->purging_at ?: now()]);
            return true;
        });
        if (!$ready) return false;
        return DB::transaction(function () use ($id, $expiredOnly) {
            $item = DB::table('trash_items')->where('id', $id)->lockForUpdate()->first();
            if (!$item) return false;
            $payload = json_decode(Crypt::decryptString($item->payload), true, flags: JSON_THROW_ON_ERROR);
            foreach ($payload['files'] as $file) {
                if ($this->fileStillUsed($file, $id)) continue;
                $disk = Storage::disk($file['disk']);
                if ($disk->exists($file['path']) && !$disk->delete($file['path'])) throw new \RuntimeException('Berkas Trash belum dapat dihapus. Silakan coba kembali.');
            }
            DB::table('trash_items')->where('id', $id)->delete();

            return true;
        });
    }

    private function requireParents(string $table, array $row): void
    {
        $jobs = ['badanHukumId' => 'badan_hukum', 'nonBadanHukumId' => 'non_badan_hukum', 'ppatId' => 'ppat'];
        $parents = match ($table) {
            'badan_hukum', 'non_badan_hukum', 'ppat' => ['clientId' => 'client', 'sourceInvoiceId' => 'invoice'],
            'quotation' => ['clientId' => 'client'],
            'invoice' => ['quotationId' => 'quotation', ...$jobs],
            'attachment', 'founder', 'jobprogress', 'job_employee_task' => $jobs,
            'financerecord' => ['invoiceId' => 'invoice', ...$jobs],
            'staff' => ['userId' => 'user'],
            'attendance' => ['staffId' => 'staff'],
            default => [],
        };
        foreach ($parents as $column => $parent) {
            if (($row[$column] ?? null) && !DB::table($parent)->where('id', $row[$column])->exists()) throw ValidationException::withMessages(['trash' => 'Data induk belum tersedia. Pulihkan data induknya terlebih dahulu.']);
        }
    }

    private function files(array $rows): array
    {
        $files = [];
        foreach ($rows as $entry) {
            foreach (self::FILE_COLUMNS[$entry['table']] ?? [] as $disk => $columns) {
                foreach ($columns as $column) $this->addFile($files, $disk, $entry['row'][$column] ?? null);
            }
            if ($entry['table'] === 'attendance') {
                $details = json_decode($entry['row']['notes'] ?? '{}', true) ?: [];
                foreach (['checkIn', 'checkOut'] as $event) $this->addFile($files, 'public_root', $details[$event]['photoPath'] ?? null);
            }
        }
        return array_values($files);
    }

    private function addFile(array &$files, string $disk, ?string $path): void
    {
        $path = ltrim((string) $path, '/');
        if (!$path || str_contains($path, '..') || str_contains($path, '://') || ($disk === 'public_root' && !str_starts_with($path, 'uploads/'))) return;
        $files[$disk.':'.$path] = compact('disk', 'path');
    }

    private function fileStillUsed(array $file, string $excluding): bool
    {
        foreach (self::FILE_COLUMNS as $table => $disks) {
            foreach ($disks[$file['disk']] ?? [] as $column) {
                if (DB::table($table)->whereIn($column, [$file['path'], '/'.$file['path']])->exists()) return true;
            }
        }
        if ($file['disk'] === 'public_root' && DB::table('attendance')->where('notes', 'like', '%'.basename($file['path']).'%')->exists()) return true;
        foreach (DB::table('trash_items')->where('id', '<>', $excluding)->select('payload')->cursor() as $other) {
            $payload = json_decode(Crypt::decryptString($other->payload), true, flags: JSON_THROW_ON_ERROR);
            if (in_array($file, $payload['files'], true)) return true;
        }
        return false;
    }
}
