# Trash

Data yang dihapus dari menu client, berkas, lampiran, quotation, invoice,
keuangan, absensi, pegawai/user login, dan draf payroll ditampung di
`trash_items` selama 30 hari. Aturan penolakan penghapusan yang sudah ada
tetap berlaku. Penggantian rincian ketika mengedit dokumen bukan tindakan
menghapus dokumen ke Trash.

Ikon Trash di samping notifikasi dan endpoint daftar/pulihkan/hapus permanen
hanya tersedia untuk ADMINISTRATOR dan PIMPINAN. Setiap tindakan mutasi
menggunakan POST/DELETE dan perlindungan CSRF aplikasi.

Isi data dan rincian relasi disimpan terenkripsi dengan APP_KEY aplikasi.
Lampiran dipertahankan hingga pemulihan atau penghapusan permanen. Pemulihan
memakai ID asli dalam satu transaksi dan tidak menimpa data yang sudah
berubah. Jika induk juga berada di Trash, pulihkan induknya terlebih dahulu.
Konflik nomor unik atau perubahan relasi membatalkan seluruh pemulihan.
Data yang sudah terhapus sebelum fitur ini dipasang tidak bisa dipulihkan.

## Aktivasi saat deployment

Ikuti persetujuan build/deployment/database dalam AGENTS.md. Cadangkan kode
dan database sebelum menerapkan migrasi berikut:

```sh
php artisan migrate --path=database/migrations/2026_11_30_000001_create_trash_items.php --force
```

Pastikan Laravel scheduler dijalankan setiap menit oleh pemilik aplikasi
dengan PHP yang sama dengan runtime aplikasi. Untuk server produksi ini,
gunakan PHP `/opt/plesk/php/8.4/bin/php` dan user pemilik aplikasi. Jangan
menambahkan cron duplikat bila scheduler sudah tersedia.

```cron
* * * * * cd /path/aplikasi && /path/php artisan schedule:run >> /path/log-scheduler.log 2>&1
```

`routes/console.php` menjadwalkan `trash:purge` setiap jam dengan kunci agar
tidak tumpang tindih. Data yang mencapai 30 hari langsung tidak bisa
dipulihkan dan dibersihkan pada eksekusi berikutnya (maksimal sekitar
satu jam jika scheduler sehat). Verifikasi dengan `artisan schedule:list`.

Penghapusan berkas gagal tidak menghilangkan arsip; status penghapusan
permanen ditandai agar pemulihan parsial tidak terjadi. Pembersihan otomatis
akan mencoba ulang; pengguna juga dapat menekan Hapus permanen kembali.
Berkas yang masih direferensikan data aktif atau arsip lain tidak dihapus.
Kegagalan dicatat ke log aplikasi dan command menghasilkan status gagal.

## Validasi lokal

```sh
php artisan test --filter=TrashTest
npx vue-tsc --noEmit
```

Gunakan `notaris_test` dan data sintetis untuk browser QA. Cakupan mencakup
otorisasi, pemulihan rincian/berkas, konflik pemulihan, batas 30 hari,
pembersihan berkas, kegagalan pembersihan dan pemakaian bersama berkas.
