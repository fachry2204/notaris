<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { computed, ref, watch, onBeforeUnmount } from "vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import {
    Clock3,
    Edit3,
    Eye,
    Search,
    TimerOff,
    Trash2,
    UserCheck,
    Settings,
    Users,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";
import OvertimeAction from '@/Components/OvertimeAction.vue';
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
    stats: any;
    personalStats: { present: number; missing: number; leave: number; period: string } | null;
}>();

const q = ref(p.search || "");
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(q, value => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => router.get('/dashboard/pegawai/absensi', { search: value, filter: p.attendanceFilter || '' }, { preserveState: true, replace: true }), 300);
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
            <OvertimeAction v-if="hasStaff" :active="activeOvertime"/>
            <!-- Header section -->
            <PageHeader hide-mobile-icon title="Rekap Absensi" section="Pegawai / Absensi" :description="isManager ? 'Pantau kehadiran dan jam kerja seluruh pegawai.' : 'Pantau riwayat kehadiran dan jam kerja Anda.'"><template #icon><Clock3 class="h-6 w-6" /></template><template #actions><Link v-if="isManager" href="/dashboard/pegawai/absensi/settings" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-amber-800 bg-white px-4 py-2 text-sm font-bold text-amber-950"><Settings class="h-4 w-4" />Pengaturan Absensi</Link><button v-if="hasStaff && today?.checkOut" type="button" disabled class="inline-flex h-11 cursor-not-allowed items-center justify-center gap-2 rounded-xl bg-slate-200 px-5 text-sm font-bold text-slate-500" aria-label="Absensi hari ini sudah selesai"><UserCheck class="h-4 w-4" /> Absensi Selesai</button><Link v-else-if="hasStaff" :href="today?.checkIn ? '/dashboard/pegawai/absensi/absenku?action=checkout' : '/dashboard/pegawai/absensi/absenku'" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[var(--primary)] px-5 text-sm font-bold text-white shadow-md hover:opacity-90"><UserCheck class="h-4 w-4" />{{ today?.checkIn ? 'Absen Pulang' : 'Absen Masuk' }}</Link></template></PageHeader>

            <section v-if="today?.checkIn" aria-label="Absensi saya hari ini" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-sm font-black text-emerald-900">Absensi saya hari ini tercatat</h2><p class="mt-1 text-xs text-emerald-800">{{ date(today.date) }} · Masuk {{ time(today.checkIn) }} · {{ today.checkOut ? `Pulang ${time(today.checkOut)}` : 'Belum absen pulang' }}</p></div>
                    <Link v-if="!today.checkOut" href="/dashboard/pegawai/absensi/absenku?action=checkout" class="inline-flex h-10 items-center justify-center rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white">Absen Pulang</Link>
                </div>
            </section>

            <section v-if="!isManager" aria-label="Ringkasan absensi pribadi" class="space-y-2">
                <p class="text-xs font-semibold text-slate-500">Ringkasan {{ personalStats?.period || 'bulan ini' }}</p>
                <div class="grid grid-cols-3 gap-2 sm:gap-4">
                    <div v-for="card in [{ label: 'Absen Masuk', value: personalStats?.present, color: 'text-emerald-800 bg-emerald-50 border-emerald-200' }, { label: 'Tidak Absen', value: personalStats?.missing, color: 'text-rose-800 bg-rose-50 border-rose-200' }, { label: 'Izin / Sakit', value: personalStats?.leave, color: 'text-amber-800 bg-amber-50 border-amber-200' }]" :key="card.label" class="min-w-0 rounded-2xl border p-3 sm:p-4" :class="card.color"><p class="break-words text-[10px] font-bold uppercase sm:text-xs">{{ card.label }}</p><p class="mt-1 text-xl font-black sm:text-2xl">{{ card.value ?? '—' }}</p><p class="text-[10px]">hari</p></div>
                </div>
                <p v-if="personalStats" class="text-xs text-slate-500">Tidak absen adalah perkiraan hari Senin–Jumat sampai kemarin; belum memperhitungkan hari libur dan jadwal khusus.</p>
                <p v-else class="text-xs text-slate-500">Profil absensi belum tersedia.</p>
            </section>
            <!-- Manager Stats cards -->
            <div
                v-if="isManager"
                class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4"
            >
                <button type="button"
                    v-for="x in [
                        {
                            l: 'Total Pegawai', filter: 'staff',
                            v: stats.totalStaff,
                            i: Users,
                        },
                        {
                            l: 'Hadir Hari Ini', filter: 'present',
                            v: stats.present,
                            i: UserCheck,
                        },
                        {
                            l: 'Datang Terlambat', filter: 'late',
                            v: stats.late,
                            i: Clock3,
                        },
                        {
                            l: 'Belum Check-out', filter: 'not_checked_out',
                            v: stats.notCheckedOut,
                            i: TimerOff,
                        },
                    ]"
                    :key="x.l" :aria-pressed="x.filter !== 'staff' && attendanceFilter === x.filter" @click="x.filter === 'staff' ? router.get('/dashboard/pegawai/data') : router.get('/dashboard/pegawai/absensi', { filter: attendanceFilter === x.filter ? '' : x.filter })"
                    class="text-left relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        {{ x.l }}
                    </p>
                    <p class="mt-1 text-2xl font-black text-slate-800">{{ x.v }}</p>
                    <component
                        :is="x.i"
                        class="absolute -bottom-2 -right-2 h-12 w-12 text-slate-400/15"
                    />
                </button>
            </div>

            <!-- Search bar -->
            <div v-if="isManager" class="relative">
                <Search
                    class="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                    placeholder="Cari nama pegawai..."
                />
            </div>

            <DataPagination :data="records" summary-only />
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
                    <p class="mt-3 text-xs font-bold text-emerald-900">Lembur diterima: {{ attendanceDuration(Number(x.overtimeMinutes || 0)) }}</p>
                    <div class="mt-3 flex items-center justify-end gap-2 border-t border-black/5 pt-3">
                        <button
                            @click="detail = x"
                            class="inline-flex items-center gap-1 rounded-lg bg-white/80 hover:bg-white px-3 py-1 text-xs font-bold shadow-sm border border-black/10"
                        >
                            <Eye class="h-3.5 w-3.5" />
                            <span>Detail</span>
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
                    class="flex items-center gap-2 border-b border-slate-200 bg-slate-50/50 p-4"
                >
                    <Clock3 class="h-5 w-5" :style="{ color: 'var(--primary)' }" />
                    <h2 class="font-black text-slate-800">Riwayat Kehadiran</h2>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="p-4 pl-6">Pegawai</th>
                                <th>Tanggal</th>
                                <th>Masuk</th>
                                <th>Pulang</th>
                                <th>Jam Kerja</th>
                                <th>Lembur Diterima</th>
                                <th>Status</th>
                                <th class="pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="!rows.length">
                                <td
                                    colspan="8"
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
                                <td class="p-4 pl-6 font-bold text-slate-800">
                                    {{ x.staffName || "-" }}
                                </td>
                                <td class="text-xs text-slate-600 font-medium">{{ date(x.date) }}</td>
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
                                <td>
                                    <span
                                        class="inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold border"
                                        :class="x.displayStatus === 'Hadir Terlambat' ? 'bg-amber-50 text-amber-900 border-amber-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                                        >{{ x.displayStatus || x.status || 'Hadir' }}</span
                                    >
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
                    <div class="mt-6 flex justify-end gap-3"><button type="button" :disabled="deleting" @click="pendingDelete = null" class="rounded-xl border px-4 py-2 text-sm font-bold">Batal</button><button type="button" :disabled="deleting" @click="remove" class="rounded-xl bg-rose-700 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">{{ deleting ? 'Menghapus...' : 'Ya, hapus' }}</button></div>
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
