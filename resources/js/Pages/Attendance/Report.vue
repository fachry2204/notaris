<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CalendarRange, ClockAlert, FileSpreadsheet, UserCheck, UserX, Users } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import StatCard from '@/Components/DesignSystem/StatCard.vue';

const props = defineProps<{ rows: any[]; month: string }>();

const month = ref(props.month);
const activeFilter = ref<'all' | 'present' | 'late' | 'absent'>('all');

const totalPresent = computed(() => props.rows.reduce((a, x) => a + Number(x.presentDays), 0));
const totalLate = computed(() => props.rows.reduce((a, x) => a + Number(x.lateDays), 0));
const totalAbsent = computed(() => props.rows.filter((x) => Number(x.presentDays) === 0).length);

const visibleRows = computed(() => {
    if (activeFilter.value === 'all') return props.rows;
    if (activeFilter.value === 'absent') return props.rows.filter((x) => Number(x.presentDays) === 0);
    return props.rows.filter((x) => Number(activeFilter.value === 'present' ? x.presentDays : x.lateDays) > 0);
});

const load = () => router.get('/dashboard/pegawai/laporan', { month: month.value }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Laporan Pegawai" />
    <AppLayout>
        <main class="mx-auto max-w-7xl space-y-6 p-4">
            <PageHeader hide-mobile-icon title="Laporan Pegawai" section="Pegawai / Laporan Absensi" description="Ringkasan kehadiran dan kedisiplinan pegawai per bulan.">
                <template #icon><FileSpreadsheet class="h-6 w-6" /></template>
                <template #actions>
                    <label class="flex items-center gap-2">
                        <span class="sr-only">Pilih bulan laporan</span>
                        <CalendarRange class="h-5 w-5 text-[#A9802F]" />
                        <input v-model="month" @change="load" type="month" class="h-10 rounded-xl border border-[#EAE3D2] bg-white px-4 font-bold" />
                    </label>
                </template>
            </PageHeader>

            <section class="stat-grid-2 grid gap-3 md:grid-cols-4">
                <StatCard label="Jumlah Pegawai" note="Pegawai aktif pada laporan" :value="rows.length" :icon="Users" tone="neutral" interactive :selected="activeFilter === 'all'" @activate="activeFilter = 'all'" />
                <StatCard label="Total Hari Hadir" note="Akumulasi hari hadir" :value="totalPresent" :icon="UserCheck" tone="success" interactive :selected="activeFilter === 'present'" @activate="activeFilter = activeFilter === 'present' ? 'all' : 'present'" />
                <StatCard label="Total Keterlambatan" note="Akumulasi hari terlambat" :value="totalLate" :icon="ClockAlert" tone="warning" interactive :selected="activeFilter === 'late'" @activate="activeFilter = activeFilter === 'late' ? 'all' : 'late'" />
                <StatCard label="Tidak Hadir" note="Belum pernah check-in bulan ini" :value="totalAbsent" :icon="UserX" tone="danger" interactive :selected="activeFilter === 'absent'" @activate="activeFilter = activeFilter === 'absent' ? 'all' : 'absent'" />
            </section>

            <section class="overflow-hidden rounded-2xl border border-[#EAE3D2] bg-white shadow-sm">
                <header class="flex items-center gap-2 border-b border-[#EAE3D2] p-5">
                    <FileSpreadsheet class="h-5 w-5 text-[#A9802F]" />
                    <h2 class="font-serif text-lg font-bold">Rekap Bulanan</h2>
                </header>
                <div class="overflow-x-auto mobile-cards">
                    <table class="data-grid w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-[#EAE3D2] text-[10px] uppercase tracking-widest text-stone-500">
                                <th class="p-4 pl-6">Pegawai</th>
                                <th>Peran</th>
                                <th class="text-center">Hari Hadir</th>
                                <th class="text-center">Terlambat</th>
                                <th class="text-center">Belum Check-out</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!visibleRows.length">
                                <td colspan="5" class="p-8 text-center text-stone-500">Tidak ada data untuk filter ini.</td>
                            </tr>
                            <tr v-for="x in visibleRows" :key="x.id ?? x.fullName" class="border-b border-[#EAE3D2] last:border-0">
                                <td data-label="Pegawai" class="p-4 pl-6 font-black">{{ x.fullName }}</td>
                                <td data-label="Peran">
                                    <span class="rounded-full bg-stone-100 px-3 py-1 text-[10px] font-bold">{{ x.role }}</span>
                                </td>
                                <td data-label="Hari Hadir" class="text-center">
                                    <span class="inline-flex items-center gap-1 font-black text-emerald-700"><UserCheck class="h-4 w-4" />{{ x.presentDays }}</span>
                                </td>
                                <td data-label="Terlambat" class="text-center">
                                    <span class="inline-flex items-center gap-1 font-black text-amber-700"><ClockAlert class="h-4 w-4" />{{ x.lateDays }}</span>
                                </td>
                                <td data-label="Belum Check-out" class="text-center font-black text-rose-700">{{ x.incompleteDays }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </AppLayout>
</template>
