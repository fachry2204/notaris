<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import StatCard from '@/Components/DesignSystem/StatCard.vue';
import AttendanceRangeFilter from '@/Components/AttendanceRangeFilter.vue';
import { attendanceDuration } from '@/Utils/attendance';
import { UserRound } from '@lucide/vue';

type Row = { date: string; checkIn?: string; checkOut?: string | null; location?: string; workSeconds?: number; lateMinutes?: number; status?: string };
const p = defineProps<{
    employee: { id: string; name: string; joinDate: string | null; leaveDate: string | null };
    summary: { present: number; late: number; absent: number; leave: number; notCheckedOut: number; workSeconds: number; lateMinutes: number; total: number };
    present: Row[]; late: Row[]; absent: Row[]; leave: Row[];
    overtime: { date: string; checkIn: string; checkOut: string | null; minutes: number; status: string; location: string }[]; overtimeMinutes: number;
    dateRange: { start_date: string; end_date: string };
}>();
const base = `/dashboard/pegawai/absensi/pegawai/${encodeURIComponent(p.employee.id)}`;
const apply = (start: string, end: string) => router.get(base, { start_date: start, end_date: end });
const date = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const short = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const otStatus: Record<string, string> = { ACTIVE: 'Sedang lembur', PENDING: 'Menunggu pemeriksaan', APPROVED: 'Diterima', REJECTED: 'Ditolak' };
const hours = (s: number) => attendanceDuration(Math.floor(s / 60));
</script>

<template>
    <Head :title="`Absensi ${employee.name}`" />
    <AppLayout>
        <main class="mx-auto max-w-6xl space-y-5 p-4 sm:p-6">
            <PageHeader hide-mobile-icon :title="employee.name" section="Pegawai / Absensi Perpegawai" :description="`Rekap ${short(dateRange.start_date)} – ${short(dateRange.end_date)}`">
                <template #icon><UserRound class="h-6 w-6" /></template>
                <template #actions><Link :href="`/dashboard/pegawai/absensi/pegawai?start_date=${dateRange.start_date}&end_date=${dateRange.end_date}`" class="rounded-xl border border-[#c8ad7f] bg-white px-4 py-2 text-sm font-bold text-[#806329]">← Kembali</Link></template>
            </PageHeader>
            <AttendanceRangeFilter :key="dateRange.start_date + dateRange.end_date" :start="dateRange.start_date" :end="dateRange.end_date" @apply="apply" />

            <section class="grid grid-cols-2 gap-3 lg:grid-cols-5" aria-label="Ringkasan">
                <StatCard label="Masuk" :value="summary.present" :note="`Total jam ${hours(summary.workSeconds)}`" tone="success" />
                <StatCard label="Terlambat" :value="summary.late" :note="`${summary.lateMinutes} menit`" tone="warning" />
                <StatCard label="Tidak Masuk" :value="summary.absent" tone="danger" />
                <StatCard label="Izin" :value="summary.leave" tone="info" />
                <StatCard label="Belum Check Out" :value="summary.notCheckedOut" tone="gold" />
            </section>

            <template v-for="t in [
                { title: 'Daftar Hadir', rows: present, count: summary.present, empty: 'Belum ada kehadiran pada rentang ini.', kind: 'present' },
                { title: 'Daftar Terlambat', rows: late, count: summary.late, empty: 'Tidak ada keterlambatan.', kind: 'late' },
                { title: 'Daftar Tidak Masuk', rows: absent, count: summary.absent, empty: 'Tidak ada hari tanpa kehadiran.', kind: 'absent' },
            ]" :key="t.kind">
                <section class="overflow-hidden rounded-2xl border border-[#EAE3D2] bg-white shadow-sm">
                    <header class="flex items-center justify-between gap-3 border-b border-[#EAE3D2] bg-[#F6EFDF] px-4 py-3">
                        <h2 class="font-serif text-lg font-bold text-stone-900">{{ t.title }}</h2>
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-black text-[#806329]">Total {{ t.count }} hari</span>
                    </header>
                    <p v-if="!t.rows.length" class="p-6 text-center text-sm text-stone-500">{{ t.empty }}</p>
                    <div v-else class="mobile-cards overflow-x-auto max-md:px-3 max-md:py-2"><table class="data-grid w-full text-sm">
                        <thead class="border-b border-[#EAE3D2] text-left text-xs font-bold uppercase tracking-wider text-stone-500">
                            <tr v-if="t.kind === 'absent'"><th class="px-4 py-2.5">Tanggal</th><th class="px-4 py-2.5">Keterangan</th></tr>
                            <tr v-else><th class="px-4 py-2.5">Tanggal</th><th class="px-3 py-2.5">Masuk</th><th class="px-3 py-2.5">Pulang</th><th class="px-3 py-2.5">Lokasi</th><th v-if="t.kind === 'late'" class="px-3 py-2.5">Terlambat</th><th v-else class="px-3 py-2.5">Durasi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-[#EAE3D2]">
                            <tr v-for="r in t.rows" :key="r.date">
                                <td data-label="Tanggal" class="px-4 py-2.5 font-semibold text-stone-900">{{ date(r.date) }}</td>
                                <template v-if="t.kind === 'absent'"><td data-label="Keterangan" class="px-4 py-2.5 text-rose-700">Tidak ada absen masuk</td></template>
                                <template v-else>
                                    <td data-label="Masuk" class="px-3 py-2.5">{{ r.checkIn }}</td>
                                    <td data-label="Pulang" class="px-3 py-2.5" :class="r.checkOut ? '' : 'font-semibold text-amber-700'">{{ r.checkOut || 'Belum check out' }}</td>
                                    <td data-label="Lokasi" class="px-3 py-2.5 break-words">{{ r.location }}</td>
                                    <td v-if="t.kind === 'late'" data-label="Terlambat" class="px-3 py-2.5 font-bold text-amber-700">{{ r.lateMinutes }} menit</td>
                                    <td v-else data-label="Durasi" class="px-3 py-2.5">{{ r.checkOut ? hours(r.workSeconds || 0) : '-' }}</td>
                                </template>
                            </tr>
                        </tbody>
                    </table></div>
                </section>
            </template>

            <section class="overflow-hidden rounded-2xl border border-[#EAE3D2] bg-white shadow-sm">
                <header class="flex items-center justify-between gap-3 border-b border-[#EAE3D2] bg-[#F6EFDF] px-4 py-3">
                    <h2 class="font-serif text-lg font-bold text-stone-900">Daftar Lembur</h2>
                    <span class="rounded-full bg-white px-3 py-1 text-xs font-black text-[#806329]">Diterima {{ attendanceDuration(overtimeMinutes) }}</span>
                </header>
                <p v-if="!overtime.length" class="p-6 text-center text-sm text-stone-500">Tidak ada lembur pada rentang ini.</p>
                <div v-else class="mobile-cards overflow-x-auto max-md:px-3 max-md:py-2"><table class="data-grid w-full text-sm">
                    <thead class="border-b border-[#EAE3D2] text-left text-xs font-bold uppercase tracking-wider text-stone-500"><tr><th class="px-4 py-2.5">Tanggal</th><th class="px-3 py-2.5">Mulai</th><th class="px-3 py-2.5">Selesai</th><th class="px-3 py-2.5">Lokasi</th><th class="px-3 py-2.5">Durasi</th><th class="px-3 py-2.5">Status</th></tr></thead>
                    <tbody class="divide-y divide-[#EAE3D2]">
                        <tr v-for="(o, i) in overtime" :key="i">
                            <td data-label="Tanggal" class="px-4 py-2.5 font-semibold text-stone-900">{{ date(o.date) }}</td>
                            <td data-label="Mulai" class="px-3 py-2.5">{{ o.checkIn }}</td>
                            <td data-label="Selesai" class="px-3 py-2.5" :class="o.checkOut ? '' : 'font-semibold text-amber-700'">{{ o.checkOut || 'Belum selesai' }}</td>
                            <td data-label="Lokasi" class="px-3 py-2.5 break-words">{{ o.location }}</td>
                            <td data-label="Durasi" class="px-3 py-2.5">{{ o.checkOut ? attendanceDuration(o.minutes) : '-' }}</td>
                            <td data-label="Status" class="px-3 py-2.5 font-bold">{{ otStatus[o.status] || o.status }}</td>
                        </tr>
                    </tbody>
                </table></div>
            </section>
        </main>
    </AppLayout>
</template>
