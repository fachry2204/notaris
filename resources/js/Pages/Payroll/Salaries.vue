<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { liveSearch } from '@/Utils/liveSearch';
const props = defineProps<{ rows: any; search: string }>();
const search = ref(props.search);
const money = (v: any) => v === null ? 'Belum diatur' : new Intl.NumberFormat('id-ID', {style:'currency',currency:'IDR',maximumFractionDigits:0}).format(Number(v));
const filter = () => router.get('/dashboard/payroll/salaries', {search:search.value}, {preserveState:true,replace:true});
liveSearch(search, filter);
</script>
<template><Head title="Data Gaji Karyawan" /><AppLayout><main class="salary mx-auto max-w-[1600px] space-y-5 p-3 sm:p-5"><div class="flex flex-wrap items-end justify-between gap-4"><div><Link href="/dashboard/payroll" class="back">← Kembali ke Payroll</Link><h1 class="mt-2 text-2xl font-black">Data Gaji Karyawan</h1><p class="muted mt-1 text-sm">Kelola gaji, tunjangan, potongan BPJS, dan riwayat perubahan setiap pegawai.</p></div></div><section class="panel"><form class="flex gap-2" @submit.prevent="filter"><input v-model="search" placeholder="Cari nama pegawai" aria-label="Cari nama pegawai" /><button class="button"><Search class="h-4 w-4"/> Cari</button></form><DataPagination :data="rows" summary-only />
            <div class="mt-4 overflow-x-auto mobile-cards"><table class="data-grid"><thead><tr><th>Pegawai</th><th>Status</th><th>Gaji Pokok</th><th>Tunjangan Tetap</th><th>BPJS Kesehatan</th><th>BPJS TK</th><th>Aksi</th></tr></thead><tbody><tr v-for="row in rows.data" :key="row.id"><td data-label="Pegawai" class="font-bold">{{ row.fullName }} <span v-if="Number(row.is_intern)" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-800">Magang</span></td><td data-label="Status">{{ row.isActive ? 'Aktif' : 'Tidak aktif' }}</td><td data-label="Gaji Pokok"><template v-if="Number(row.is_intern)"><span class="muted">Uang makan {{ money(row.meal_allowance) }}/hari</span></template><template v-else>{{ money(row.base_salary) }}</template></td><td data-label="Tunjangan Tetap">{{ money(row.allowance) }}</td><td data-label="BPJS Kesehatan">{{ money(row.bpjs_health) }}</td><td data-label="BPJS TK">{{ money(row.bpjs_employment) }}</td><td data-label="Aksi"><Link :href="`/dashboard/payroll/salaries/${row.id}`" class="button">Detail</Link></td></tr><tr v-if="!rows.data.length"><td colspan="7" class="muted text-center">Tidak ada pegawai ditemukan.</td></tr></tbody></table></div><DataPagination :data="rows" navigation-only /></section></main></AppLayout></template>
<style scoped>
.salary{color:#261a11}.panel{background:#fff;border:1px solid #e8dfcf;border-radius:16px;padding:20px}.muted{color:#70685e}.back{font-size:.85rem;font-weight:700;color:#815c00}.button{display:inline-flex;align-items:center;gap:6px;border:1px solid #c49b24;border-radius:10px;padding:8px 12px;font-weight:700;color:#785600;background:#fff;font-size:.85rem}input{border:1px solid #d8cdbd;border-radius:10px;background:white;color:#261a11;padding:10px}table{width:100%;border-collapse:collapse;text-align:left;white-space:nowrap;font-size:.85rem}th,td{padding:12px;border-bottom:1px solid #eee5d6}th{background:#f7f1e7}
</style>
