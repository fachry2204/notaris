<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import AttendanceRangeFilter from '@/Components/AttendanceRangeFilter.vue';
import { Users } from '@lucide/vue';

const p = defineProps<{ employees: { id: string; name: string; present: number; absent: number; leave: number; notCheckedOut: number; total: number }[]; dateRange: { start_date: string; end_date: string }; search: string }>();
const q = ref(p.search || '');
const base = '/dashboard/pegawai/absensi/pegawai';
const query = (extra: Record<string, any> = {}) => ({ start_date: p.dateRange.start_date, end_date: p.dateRange.end_date, search: q.value || undefined, ...extra });
const apply = (start: string, end: string) => router.get(base, query({ start_date: start, end_date: end }), { preserveState: true });
let timer: ReturnType<typeof setTimeout>;
const onSearch = () => { clearTimeout(timer); timer = setTimeout(() => router.get(base, query(), { preserveState: true, replace: true }), 350); };
const detail = (id: string) => `${base}/${encodeURIComponent(id)}?start_date=${p.dateRange.start_date}&end_date=${p.dateRange.end_date}`;
const date = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
</script>

<template>
    <Head title="Absensi Perpegawai" />
    <AppLayout>
        <main class="mx-auto max-w-6xl space-y-5 p-4 sm:p-6">
            <nav aria-label="Tab absensi" class="flex flex-wrap gap-2">
                <Link href="/dashboard/pegawai/absensi" class="rounded-xl border border-amber-200 bg-white px-4 py-3 font-bold text-amber-950">Absensi</Link>
                <Link :href="base" class="rounded-xl bg-amber-100 px-4 py-3 font-bold text-amber-950">Absensi Perpegawai</Link>
                <Link href="/dashboard/pegawai/absensi/overtime" class="rounded-xl border border-amber-200 bg-white px-4 py-3 font-bold text-amber-950">Lembur</Link>
            </nav>
            <PageHeader hide-mobile-icon title="Absensi Perpegawai" section="Pegawai / Absensi" description="Total absensi setiap pegawai sesuai rentang tanggal yang dipilih."><template #icon><Users class="h-6 w-6" /></template></PageHeader>
            <AttendanceRangeFilter :key="dateRange.start_date + dateRange.end_date" :start="dateRange.start_date" :end="dateRange.end_date" @apply="apply" />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm font-medium text-stone-600">{{ date(dateRange.start_date) }} – {{ date(dateRange.end_date) }} · {{ employees.length }} pegawai</p>
                <input v-model="q" type="search" placeholder="Cari nama pegawai…" aria-label="Cari nama pegawai" class="h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm sm:w-72" @input="onSearch" />
            </div>

            <p v-if="!employees.length" class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Tidak ada pegawai pada rentang ini.</p>
            <div v-else class="mobile-cards overflow-x-auto rounded-2xl border border-[#EAE3D2] bg-white shadow-sm max-md:border-0 max-md:bg-transparent max-md:shadow-none">
                <table class="w-full data-grid text-sm">
                    <thead class="border-b border-[#EAE3D2] bg-[#F6EFDF] text-left text-xs font-bold uppercase tracking-wider text-stone-600">
                        <tr><th class="px-4 py-3">Pegawai</th><th class="px-3 py-3 text-center">Masuk</th><th class="px-3 py-3 text-center">Tidak Masuk</th><th class="px-3 py-3 text-center">Izin</th><th class="px-3 py-3 text-center">Belum Check Out</th><th class="px-4 py-3 text-center">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-[#EAE3D2]">
                        <tr v-for="e in employees" :key="e.id">
                            <td data-label="Pegawai" class="px-4 py-3 font-bold text-stone-900">{{ e.name }}</td>
                            <td data-label="Masuk" class="px-3 py-3 text-center font-bold text-emerald-700">{{ e.present }}</td>
                            <td data-label="Tidak Masuk" class="px-3 py-3 text-center font-bold" :class="e.absent ? 'text-rose-700' : 'text-stone-400'">{{ e.absent }}</td>
                            <td data-label="Izin" class="px-3 py-3 text-center font-bold text-sky-700">{{ e.leave }}</td>
                            <td data-label="Belum Check Out" class="px-3 py-3 text-center font-bold" :class="e.notCheckedOut ? 'text-amber-700' : 'text-stone-400'">{{ e.notCheckedOut }}</td>
                            <td data-label="Aksi" class="px-4 py-3 text-center"><Link :href="detail(e.id)" class="inline-flex min-h-9 items-center rounded-lg border border-[#c8ad7f] bg-[#FBF7EE] px-3 text-xs font-bold text-[#806329] hover:bg-[#F6EFDF]">Detail</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </main>
    </AppLayout>
</template>
