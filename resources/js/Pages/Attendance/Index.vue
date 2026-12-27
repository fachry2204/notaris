<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { computed, reactive, ref, watch, onBeforeUnmount } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import {
    Clock3,
    Edit3,
    Eye,
    LogOut,
    Search,
    TimerOff,
    Trash2,
    UserCheck,
    UserX,
    Settings,
    Users,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import MobileCollapsible from "@/Components/MobileCollapsible.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";
import StatCard from "@/Components/DesignSystem/StatCard.vue";
import { attendanceDuration } from '@/Utils/attendance';
import AttendanceLocationMap from '@/Components/AttendanceLocationMap.vue';

const p = defineProps<{
    records: any;
    search?: string;
    activeOvertime?: any;
    today: any;
    hasStaff: boolean;
    isManager: boolean;
    attendanceFilter?: string;
    dateRange?: { start_date: string | null; end_date: string | null };
    stats: any;
    personalStats: { present: number; missing: number; leave: number; period: string } | null;
}>();

const q = ref(p.search || "");
let searchTimer: ReturnType<typeof setTimeout> | undefined;
// Rentang tanggal rekap: kosong = semua tanggal (atau hari ini bila filter kartu dipilih).
const range = reactive({ start: p.dateRange?.start_date || "", end: p.dateRange?.end_date || "" });
const hasRange = computed(() => Boolean(p.dateRange?.start_date && p.dateRange?.end_date));
const localDateError = ref("");
const serverDateError = computed(() => { const e = (usePage().props.errors || {}) as Record<string, string>; return e.start_date || e.end_date || ""; });
const dateError = computed(() => localDateError.value || serverDateError.value);
const params = (extra: Record<string, any> = {}) => ({
    search: q.value || undefined,
    filter: p.attendanceFilter || undefined,
    start_date: range.start || undefined,
    end_date: range.end || undefined,
    ...extra,
});
const go = (extra: Record<string, any> = {}) => router.get('/dashboard/pegawai/absensi', params(extra), { preserveState: true, replace: true });
const applyRange = () => {
    localDateError.value = "";
    if ((range.start && !range.end) || (!range.start && range.end)) { localDateError.value = "Isi tanggal mulai dan tanggal akhir."; return; }
    if (range.start && range.end) {
        if (range.start > range.end) { localDateError.value = "Tanggal akhir tidak boleh sebelum tanggal mulai."; return; }
        const [sy, sm] = range.start.split("-").map(Number); const [ey, em] = range.end.split("-").map(Number);
        if ((ey - sy) * 12 + (em - sm) > 23) { localDateError.value = "Rentang tanggal maksimal 24 bulan."; return; }
    }
    go();
};
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
const presets = [
    { label: "Hari ini", get: () => { const t = new Date(); return [t, t]; } },
    { label: "7 hari terakhir", get: () => { const t = new Date(); const s = new Date(); s.setDate(t.getDate() - 6); return [s, t]; } },
    { label: "Bulan ini", get: () => { const t = new Date(); return [new Date(t.getFullYear(), t.getMonth(), 1), t]; } },
    { label: "Bulan lalu", get: () => { const t = new Date(); return [new Date(t.getFullYear(), t.getMonth() - 1, 1), new Date(t.getFullYear(), t.getMonth(), 0)]; } },
];
const applyPreset = (preset: (typeof presets)[number]) => { const [s, e] = preset.get(); range.start = iso(s); range.end = iso(e); applyRange(); };
// Terapkan otomatis begitu kedua tanggal terisi (atau keduanya dikosongkan); satu tanggal saja ditunggu sampai pasangannya dipilih.
const autoApply = () => {
    localDateError.value = "";
    if (range.start && range.end) applyRange();
    else if (!range.start && !range.end && hasRange.value) resetRange();
};
const resetRange = () => { range.start = ""; range.end = ""; localDateError.value = ""; go(); };
watch(q, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => go(), 300);
});
onBeforeUnmount(() => clearTimeout(searchTimer));
const detail = ref<any>(null);
const detailLocations = computed(() => {
    try {
        const notes = typeof detail.value?.notes === "string" ? JSON.parse(detail.value.notes) : detail.value?.notes;
        return [
            { label: "Check-in", data: notes?.checkIn },
            { label: "Check-out", data: notes?.checkOut },
        ].filter((item) => item.data && typeof item.data === "object");
    } catch { return []; }
});
const previewPhoto = ref<string | null>(null);
const editing = ref<any>(null);
const editForm = useForm({ checkIn: "", checkOut: "" });

const beginEdit = (x: any) => {
    editing.value = x;
    editForm.checkIn = x.checkIn
        ? String(x.checkIn).replace(" ", "T").slice(0, 16)
        : "";
    editForm.checkOut = x.checkOut
        ? String(x.checkOut).replace(" ", "T").slice(0, 16)
        : "";
};

const manualCheckout = (x: any) => {
    if (confirm(`Checkout manual ${x.staffName || 'karyawan ini'} pukul 17.00?`))
        router.post(`/dashboard/pegawai/absensi/${x.id}/checkout`, {}, { preserveScroll: true });
};

const saveEdit = () =>
    editForm.put(`/dashboard/pegawai/absensi/${editing.value.id}`, {
        onSuccess: () => (editing.value = null),
    });

const rows = computed(() => p.records.data);

const date = (x: any) =>
    x
        ? new Date(x).toLocaleDateString("id-ID", {
              day: "numeric",
              month: "short",
              year: "numeric",
          })
        : "-";

const time = (x: any) =>
    x
        ? new Date(x).toLocaleTimeString("id-ID", {
              hour: "2-digit",
              minute: "2-digit",
          })
        : "-";

const hours = (a: any, b: any) =>
    a && b
        ? `${Math.floor((+new Date(b) - +new Date(a)) / 3600000)}j ${Math.floor(((+new Date(b) - +new Date(a)) % 3600000) / 60000)}m`
        : "-";

const pendingDelete = ref<any>(null);
const deleting = ref(false);
const remove = () => {
    if (!pendingDelete.value || deleting.value) return;
    router.delete(`/dashboard/pegawai/absensi/${pendingDelete.value.id}`, {
        preserveScroll: true,
        onStart: () => { deleting.value = true; },
        onSuccess: () => { pendingDelete.value = null; },
        onFinish: () => { deleting.value = false; },
    });
};

const cardStatusStyle = (x: any) => {
    if (!x.checkOut) return "bg-sky-50/90 border-sky-200 text-sky-950 shadow-sm";
    if (x.displayStatus?.toLowerCase().includes("terlambat")) return "bg-amber-50/90 border-amber-200 text-amber-950 shadow-sm";
    return "bg-emerald-50/90 border-emerald-200 text-emerald-950 shadow-sm";
};
</script>

<template>
    <Head title="Rekap Absensi" />
    <AppLayout>
        <main class="mx-auto max-w-7xl space-y-6 p-3 sm:p-5">
            <nav aria-label="Tab absensi" class="flex gap-2"><Link href="/dashboard/pegawai/absensi" class="rounded-xl bg-amber-100 px-4 py-3 font-bold text-amber-950">Absensi</Link><Link href="/dashboard/pegawai/absensi/overtime" class="rounded-xl border border-amber-200 bg-white px-4 py-3 font-bold text-amber-950">Lembur</Link></nav>
            <!-- Header section -->
            <PageHeader hide-mobile-icon title="Rekap Absensi" section="Pegawai / Absensi" :description="isManager ? 'Pantau kehadiran dan jam kerja seluruh pegawai.' : 'Pantau riwayat kehadiran dan jam kerja Anda.'"><template #icon><Clock3 class="h-6 w-6" /></template><template #actions><Link v-if="isManager" href="/dashboard/pegawai/absensi/settings" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-amber-800 bg-white px-4 py-2 text-sm font-bold text-amber-950"><Settings class="h-4 w-4" />Pengaturan Absensi</Link></template></PageHeader>

            <section v-if="today?.checkIn" aria-label="Absensi saya hari ini" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-sm font-black text-emerald-900">Absensi saya hari ini tercatat</h2><p class="mt-1 text-xs text-emerald-800">{{ date(today.date) }} · Masuk {{ time(today.checkIn) }} · {{ today.checkOut ? `Pulang ${time(today.checkOut)}` : 'Belum absen pulang' }}</p></div>
                </div>
            </section>

            <section v-if="!isManager" aria-label="Ringkasan absensi pribadi" class="space-y-2">
                <p class="text-xs font-semibold text-slate-500">Ringkasan {{ personalStats?.period || 'bulan ini' }}</p>
                <div class="grid grid-cols-3 gap-2 sm:gap-4">
                    <StatCard v-for="card in ([{ label: 'Absen Masuk', value: personalStats?.present ?? 0, tone: 'success' }, { label: 'Tidak Absen', value: personalStats?.missing ?? 0, tone: 'danger' }, { label: 'Izin / Sakit', value: personalStats?.leave ?? 0, tone: 'warning' }] as const)" :key="card.label" :label="card.label" :value="card.value" :tone="card.tone" :max-size="22" class="!p-3 sm:!p-4" />
                </div>
                <p v-if="personalStats" class="text-xs text-slate-500">Tidak absen adalah perkiraan hari Senin–Jumat sampai kemarin; belum memperhitungkan hari libur dan jadwal khusus.</p>
                <p v-else class="text-xs text-slate-500">Profil absensi belum tersedia.</p>
            </section>
            <!-- Manager Stats cards -->
            <div
                v-if="isManager"
                class="attendance-stats grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-5"
            >
                <StatCard
                    v-for="x in ([
                        { l: 'Total Pegawai', filter: 'staff', v: stats.totalStaff, i: Users, tone: 'neutral', n: 'Pegawai wajib absen' },
                        { l: stats.mode === 'range' ? 'Total Hadir' : 'Hadir Hari Ini', filter: 'present', v: stats.present, i: UserCheck, tone: 'success', n: stats.mode === 'range' ? 'Hari hadir pada periode' : 'Sudah check-in' },
                        { l: 'Tidak Hadir', filter: 'absent', v: stats.absent, i: UserX, tone: 'danger', n: stats.mode === 'range' ? 'Hari kerja tanpa check-in' : 'Belum check-in' },
                        { l: 'Datang Terlambat', filter: 'late', v: stats.late, i: Clock3, tone: 'warning', n: stats.mode === 'range' ? 'Melewati jam masuk pada periode' : 'Melewati jam masuk' },
                        { l: 'Belum Check-out', filter: 'not_checked_out', v: stats.notCheckedOut, i: TimerOff, tone: 'info', n: stats.mode === 'range' ? 'Tanpa catatan pulang' : 'Masih tercatat bekerja' },
                    ] as const)"
                    :key="x.l" :label="x.l" :value="x.v" :note="x.n" :icon="x.i" :tone="x.tone" :max-size="16"
                    :interactive="x.filter !== 'absent'" :selected="x.filter !== 'staff' && x.filter !== 'absent' && attendanceFilter === x.filter"
                    @activate="x.filter === 'staff' ? router.get('/dashboard/pegawai/data') : x.filter === 'absent' ? null : go({ filter: attendanceFilter === x.filter ? undefined : x.filter })"
                />
            </div>

            <!-- Search bar (mobile; di desktop pencarian ada di header Riwayat Kehadiran) -->
            <div v-if="isManager" class="relative md:hidden">
                <Search
                    class="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                    placeholder="Cari nama pegawai..."
                />
            </div>

            <!-- Ringkasan data + rentang tanggal rekap -->
            <section class="flex flex-col gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm min-[1400px]:flex-row min-[1400px]:items-start min-[1400px]:justify-between min-[1400px]:gap-6" aria-label="Rentang tanggal rekap">
                <DataPagination :data="records" summary-only class="!py-0 min-[1400px]:!pt-2" />
                <MobileCollapsible class="min-[1400px]:ml-auto" :summary="hasRange ? `${date(p.dateRange?.start_date)} – ${date(p.dateRange?.end_date)}` : 'Semua tanggal'" open-label="Ubah rentang">
                    <form class="flex flex-wrap items-center gap-2 min-[1400px]:justify-end" @submit.prevent="applyRange">
                        <input v-model="range.start" type="date" aria-label="Tanggal mulai" @change="autoApply" class="block h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20 sm:w-auto" />
                        <input v-model="range.end" type="date" aria-label="Tanggal akhir" @change="autoApply" class="block h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20 sm:w-auto" />
                        <button v-if="hasRange || range.start || range.end" type="button" class="h-10 rounded-xl border border-[#c8ad7f] bg-white px-4 text-sm font-bold text-[#806329]" @click="resetRange">Reset</button>
                    </form>
                    <div class="mt-2 hidden flex-wrap gap-2 md:flex min-[1400px]:justify-end" role="group" aria-label="Pilihan cepat rentang tanggal">
                        <button v-for="preset in presets" :key="preset.label" type="button" class="rounded-full border border-[#EAE3D2] bg-[#FBF7EE] px-3 py-1.5 text-xs font-bold text-[#806329] hover:border-[#c8ad7f]" @click="applyPreset(preset)">{{ preset.label }}</button>
                    </div>
                    <p v-if="dateError" role="alert" class="mt-2 text-sm font-semibold text-rose-700 min-[1400px]:text-right">{{ dateError }}</p>
                </MobileCollapsible>
            </section>

            <!-- MOBILE CARDVIEW -->
            <div class="space-y-3.5 md:hidden">
                <div v-if="!rows.length" class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
                    Data absensi tidak ditemukan.
                </div>
                <div
                    v-for="x in rows"
                    :key="x.id"
                    class="rounded-2xl border p-4 transition-all"
                    :class="cardStatusStyle(x)"
                >
                    <div class="flex items-start justify-between gap-2 border-b border-black/5 pb-3">
                        <div>
                            <h3 class="font-bold text-sm leading-snug">{{ x.staffName || "-" }}</h3>
                            <span class="text-[11px] font-semibold opacity-75">{{ date(x.date) }}</span>
                        </div>
                        <span class="rounded-full bg-white/80 px-2.5 py-0.5 text-[10px] font-black uppercase shadow-sm">
                            {{ x.displayStatus || x.status || 'Hadir' }}
                        </span>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-2 text-xs border-t border-black/5 pt-3">
                        <div>
                            <span class="block text-[10px] uppercase opacity-60">Check In</span>
                            <span class="font-black text-emerald-700">{{ time(x.checkIn) }}</span>
                        </div>
                        <div>
                            <span class="block text-[10px] uppercase opacity-60">Check Out</span>
                            <span class="font-black text-blue-700">{{ time(x.checkOut) }}</span>
                        </div>
                        <div>
                            <span class="block text-[10px] uppercase opacity-60">Durasi</span>
                            <span class="font-bold">{{ hours(x.checkIn, x.checkOut) }}</span>
                        </div>
                    </div>
                    <div class="mt-3 flex items-center justify-end gap-2 border-t border-black/5 pt-3">
                        <button
                            @click="detail = x"
                            class="inline-flex items-center gap-1 rounded-lg bg-white/80 hover:bg-white px-3 py-1 text-xs font-bold shadow-sm border border-black/10"
                        >
                            <Eye class="h-3.5 w-3.5" />
                            <span>Detail</span>
                        </button>
                        <button
                            v-if="isManager && x.checkIn && !x.checkOut"
                            @click="manualCheckout(x)"
                            class="inline-flex items-center gap-1 rounded-lg bg-white/80 hover:bg-white px-3 py-1 text-xs font-bold text-sky-700 shadow-sm border border-black/10"
                        >
                            <LogOut class="h-3.5 w-3.5" />
                            <span>Checkout</span>
                        </button>
                        <button
                            v-if="isManager"
                            @click="beginEdit(x)"
                            class="inline-flex items-center gap-1 rounded-lg bg-white/80 hover:bg-white px-3 py-1 text-xs font-bold text-amber-700 shadow-sm border border-black/10"
                        >
                            <Edit3 class="h-3.5 w-3.5" />
                            <span>Edit</span>
                        </button>
                        <button
                            v-if="isManager"
                            @click="pendingDelete = x"
                            class="grid h-7 w-7 place-items-center rounded-lg bg-rose-100 text-rose-700 shadow-sm"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </div>

            <!-- DESKTOP TABLE VIEW -->
            <section
                class="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <header
                    class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/50 px-4 py-3"
                >
                    <Clock3 class="h-5 w-5 shrink-0" :style="{ color: 'var(--primary)' }" />
                    <h2 class="shrink-0 font-black text-slate-800">Riwayat Kehadiran</h2>
                    <div v-if="isManager" class="relative ml-4 w-full max-w-sm">
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input
                            v-model="q"
                            type="search"
                            aria-label="Cari nama pegawai"
                            class="h-10 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                            placeholder="Cari nama pegawai..."
                        />
                    </div>
                </header>
                <div class="overflow-x-auto">
                    <table class="data-grid w-full min-w-[1150px] border-collapse text-left text-sm [&_th]:whitespace-nowrap [&_th]:border [&_th]:border-slate-200 [&_th]:px-3 [&_th]:py-3 [&_td]:border [&_td]:border-slate-200 [&_td]:px-3 [&_td]:py-3 [&_td]:align-middle">
                        <thead class="bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="min-w-[220px]">Pegawai</th>
                                <th>Tanggal</th>
                                <th>Masuk</th>
                                <th>Pulang</th>
                                <th>Jam Kerja</th>
                                <th>Lembur Diterima</th>
                                <th>Terlambat</th>
                                <th>Status</th>
                                <th>Perangkat &amp; IP</th>
                                <th class="pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!rows.length">
                                <td
                                    colspan="10"
                                    class="py-16 text-center text-slate-500"
                                >
                                    Data absensi tidak ditemukan.
                                </td>
                            </tr>
                            <tr
                                v-for="x in rows"
                                :key="x.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <td class="min-w-[220px] font-bold text-slate-800">
                                    {{ x.staffName || "-" }}
                                </td>
                                <td class="whitespace-nowrap text-xs text-slate-600 font-medium">{{ date(x.date) }}</td>
                                <td>
                                    <span
                                        class="rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700 border border-emerald-200"
                                        >{{ time(x.checkIn) }}</span
                                    >
                                </td>
                                <td>
                                    <span
                                        class="rounded-lg bg-sky-50 px-2.5 py-1 text-xs font-bold text-sky-700 border border-sky-200"
                                        >{{ time(x.checkOut) }}</span
                                    >
                                </td>
                                <td class="font-bold text-slate-700 text-xs">
                                    {{ hours(x.checkIn, x.checkOut) }}
                                </td>
                                <td class="text-xs font-bold text-emerald-800">{{ attendanceDuration(Number(x.overtimeMinutes || 0)) }}</td>
                                <td class="text-xs font-bold" :class="Number(x.lateMinutes || 0) > 0 ? 'text-amber-700' : 'text-slate-400'">{{ Number(x.lateMinutes || 0) > 0 ? `${x.lateMinutes} menit` : '-' }}</td>
                                <td>
                                    <span
                                        class="inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold border"
                                        :class="x.displayStatus === 'Hadir Terlambat' ? 'bg-amber-50 text-amber-900 border-amber-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                                        >{{ x.displayStatus || x.status || 'Hadir' }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap text-[11px] leading-5 text-slate-600">
                                    <div v-if="x.checkInDevice || x.checkInIp"><span class="font-bold text-slate-800">Masuk:</span> {{ x.checkInDevice || '-' }} · <span class="font-mono">{{ x.checkInIp || '-' }}</span></div>
                                    <div v-if="x.checkOutDevice || x.checkOutIp"><span class="font-bold text-slate-800">Pulang:</span> {{ x.checkOutDevice || '-' }} · <span class="font-mono">{{ x.checkOutIp || '-' }}</span></div>
                                    <span v-if="!x.checkInDevice && !x.checkInIp && !x.checkOutDevice && !x.checkOutIp" class="text-slate-400">-</span>
                                </td>
                                <td class="pr-6">
                                    <div class="flex justify-end gap-2">
                                        <button
                                            @click="detail = x"
                                            class="grid h-8 w-8 place-items-center rounded-lg bg-sky-50 text-sky-600 border border-sky-200 hover:bg-sky-100"
                                            title="Detail"
                                        >
                                            <Eye class="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="isManager && x.checkIn && !x.checkOut"
                                            @click="manualCheckout(x)"
                                            class="inline-flex h-8 items-center gap-1 rounded-lg bg-sky-50 px-2 text-xs font-bold text-sky-700 border border-sky-200 hover:bg-sky-100"
                                            title="Checkout manual pukul 17.00"
                                        >
                                            <LogOut class="h-4 w-4" />
                                            <span>Checkout</span>
                                        </button>
                                        <button
                                            v-if="isManager"
                                            @click="beginEdit(x)"
                                            class="grid h-8 w-8 place-items-center rounded-lg bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100"
                                            title="Edit"
                                        >
                                            <Edit3 class="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="isManager"
                                            @click="pendingDelete = x"
                                            class="grid h-8 w-8 place-items-center rounded-lg bg-rose-50 text-rose-600 border border-rose-200 hover:bg-rose-100"
                                            title="Hapus"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Detail Modal -->
            <div
                v-if="detail"
                class="fixed inset-0 z-50 grid place-items-center bg-slate-950/60 p-4 backdrop-blur-xs"
                @click.self="detail = null"
            >
                <section
                    role="dialog" aria-modal="true" aria-label="Detail absensi" class="max-h-[90dvh] w-full max-w-lg overflow-y-auto rounded-3xl bg-white shadow-2xl"
                >
                    <header
                        class="p-6 text-white"
                        :style="{ background: 'linear-gradient(135deg, var(--primary) 0%, color-mix(in srgb, var(--primary) 80%, black) 100%)' }"
                    >
                        <h2 class="text-xl font-black">Detail Absensi</h2>
                        <p class="text-xs text-white/80">
                            Informasi lengkap catatan kehadiran.
                        </p>
                    </header>
                    <div class="space-y-5 p-6">
                        <div>
                            <p class="text-lg font-black text-slate-900">
                                {{ detail.staffName }}
                            </p>
                            <p class="text-xs font-semibold text-slate-500">
                                {{ date(detail.date) }}
                            </p>
                        </div>
                        <div class="grid grid-cols-3 gap-3 rounded-2xl bg-slate-50 p-4 border border-slate-100">
                            <div>
                                <p class="text-[10px] font-black uppercase text-slate-400">Check In</p>
                                <p class="font-bold text-emerald-600 text-sm mt-1">
                                    {{ time(detail.checkIn) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase text-slate-400">Check Out</p>
                                <p class="font-bold text-sky-600 text-sm mt-1">
                                    {{ time(detail.checkOut) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase text-slate-400">Jam Kerja</p>
                                <p class="font-bold text-slate-800 text-sm mt-1">
                                    {{ hours(detail.checkIn, detail.checkOut) }}
                                </p>
                            </div>
                        </div>
                        <p class="rounded-xl bg-emerald-50 p-3 text-sm font-bold text-emerald-900">Lembur diterima: {{ attendanceDuration(Number(detail.overtimeMinutes || 0)) }}</p>
                        <div v-if="detailLocations.length" class="space-y-4">
                            <div v-for="item in detailLocations" :key="item.label" class="space-y-3 rounded-xl border border-slate-200 p-3 text-sm">
                                <p class="font-bold">{{ item.label }} · {{ item.data.workLocationType || 'Lokasi kerja' }}</p>
                                <div><p class="mb-2 text-xs font-bold uppercase text-slate-500">Foto absensi</p><button v-if="item.data.photoPath" type="button" class="overflow-hidden rounded-xl border border-slate-200" :aria-label="`Perbesar foto ${item.label}`" @click="previewPhoto = item.data.photoPath"><img :src="item.data.photoPath" :alt="`Foto ${item.label}`" class="h-36 w-36 object-cover" /></button><p v-else class="text-xs text-slate-500">Foto tidak tersedia pada catatan ini.</p></div>
                                <div><p class="mb-2 text-xs font-bold uppercase text-slate-500">Lokasi absensi</p><AttendanceLocationMap :latitude="item.data.latitude" :longitude="item.data.longitude" :title="`Peta lokasi ${item.label}`"/><p v-if="item.data.locationLabel" class="mt-2 text-xs text-slate-600">{{ item.data.locationLabel }}</p><p v-if="item.data.locationAccuracy != null && Number.isFinite(Number(item.data.locationAccuracy))" class="mt-1 text-xs text-slate-500">Perkiraan akurasi GPS: ±{{ Math.ceil(Number(item.data.locationAccuracy)) }} meter</p></div>
                            </div>
                        </div>
                        <p v-else class="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">Foto dan lokasi tidak tersedia pada catatan ini.</p>
                        <button
                            @click="detail = null"
                            class="h-11 w-full rounded-xl bg-slate-100 font-bold text-slate-700 hover:bg-slate-200 transition-colors"
                        >
                            Tutup
                        </button>
                    </div>
                </section>
            </div>

            <div v-if="previewPhoto" role="dialog" aria-modal="true" aria-label="Foto absensi" class="fixed inset-0 z-[110] flex items-center justify-center bg-black/80 p-4" @click.self="previewPhoto = null"><div class="max-h-[90dvh] max-w-3xl overflow-auto rounded-2xl bg-white p-3"><button type="button" class="mb-2 block ml-auto rounded-lg px-3 py-2 text-sm font-bold" @click="previewPhoto = null">Tutup</button><img :src="previewPhoto" alt="Foto absensi" class="max-h-[75dvh] max-w-full object-contain" /></div></div>

            <div v-if="pendingDelete && isManager" role="dialog" aria-modal="true" aria-labelledby="delete-attendance-title" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/60 p-4" @click.self="!deleting && (pendingDelete = null)">
                <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl">
                    <div class="flex items-center gap-3 text-rose-700"><Trash2 class="h-6 w-6" /><h2 id="delete-attendance-title" class="text-lg font-black">Hapus data absensi?</h2></div>
                    <p class="mt-3 text-sm text-slate-600">Data absensi <strong>{{ pendingDelete.staffName || 'pegawai' }}</strong> pada <strong>{{ date(pendingDelete.date) }}</strong> akan dipindahkan ke Trash selama 30 hari. Admin atau pimpinan dapat memulihkannya.</p>
                    <div class="mt-6 flex justify-end gap-3"><button type="button" :disabled="deleting" @click="pendingDelete = null" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#E2D8C6] bg-white px-5 text-sm font-bold text-stone-700">Batal</button><button type="button" :disabled="deleting" @click="remove" class="rounded-xl bg-rose-700 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">{{ deleting ? 'Menghapus...' : 'Ya, hapus' }}</button></div>
                </div>
            </div>

            <!-- Edit Modal -->
            <div
                v-if="editing"
                class="fixed inset-0 z-50 grid place-items-center bg-slate-950/60 p-4 backdrop-blur-xs"
                @click.self="editing = null"
            >
                <form
                    @submit.prevent="saveEdit"
                    class="w-full max-w-md space-y-5 rounded-3xl bg-white p-6 shadow-2xl"
                >
                    <div>
                        <h2 class="text-xl font-black text-slate-900">Edit Data Absensi</h2>
                        <p class="text-xs font-semibold text-slate-500">
                            {{ editing.staffName }}
                        </p>
                    </div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-600">
                        Check In
                        <input
                            v-model="editForm.checkIn"
                            type="datetime-local"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                        />
                    </label>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-600">
                        Check Out
                        <input
                            v-model="editForm.checkOut"
                            type="datetime-local"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                        />
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="editing = null"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
                        >
                            Batal
                        </button>
                        <button
                            class="save-action rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-white shadow-md hover:bg-amber-600"
                        >
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        <DataPagination :data="records" navigation-only />
        </main>
    </AppLayout>
</template>

<style scoped>
.attendance-stats :deep(.ds-stat) { padding: 0.75rem 0.9rem; }
.attendance-stats :deep(.ds-stat p.mt-1) { margin-top: 0.125rem; }
@media (min-width: 768px) { .attendance-stats :deep(.ds-stat) { padding: 0.75rem 1rem; } }
</style>
