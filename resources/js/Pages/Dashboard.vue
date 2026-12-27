<script setup lang="ts">
/**
 * Dashboard = pusat kerja HARIAN: apa yang perlu ditindaklanjuti hari ini
 * (deadline, keterlambatan, kehadiran, penagihan). Analitik periode (tren,
 * komposisi, kinerja kategori) sengaja hanya ada di halaman Statistik.
 */
import { computed, ref, onMounted, onUnmounted, watch } from "vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import {
    AlertTriangle,
    ArrowRight,
    BarChart3,
    CalendarClock,
    CalendarDays,
    Check,
    CheckCircle2,
    Coins,
    Eye,
    FolderOpen,
    Hourglass,
    Receipt,
    UserCheck,
    Users,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import MobileDashboard from "@/Components/MobileDashboard.vue";
import DesktopAttendanceCard from "@/Components/DesktopAttendanceCard.vue";
import MobileAdminHome from "@/Components/MobileAdminHome.vue";
import HolidayCalendar from "@/Components/HolidayCalendar.vue";
import StatCard from "@/Components/DesignSystem/StatCard.vue";

type DashboardJob = {
    id: string;
    trackingCode: string;
    title: string;
    status: string;
    deadline?: string | null;
    createdAt?: string | null;
    clientName?: string | null;
    category: string;
    jobType: string;
};

const props = defineProps<{
    filters: { start_date: string | null; end_date: string | null };
    stats: Record<string, number>;
    categoryCounts: Record<string, number>;
    deadlines: DashboardJob[];
    dueSoonCount?: number;
    overdueJobs: DashboardJob[];
    recentJobs: DashboardJob[];
    alerts: { overdueJobs: number; incompleteFees?: number };
    clientCount: number;
    staffCount: number;
    months: Array<{ key: string; label: string; incoming: number; completed: number }>;
    attendanceNotifications: { missing: string[]; wfh: string[]; wfc: string[]; dinas: string[] } | null;
    pendingOvertimeCount?: number;
    attendanceToday: { present: number; late: number; notCheckedOut: number; totalStaff: number };
    canViewFinance: boolean;
    invoiceSummary: { outstandingCount: number; outstandingAmount: number; overdueCount: number; paidThisMonth: number } | null;
    recentPayments: Array<{ id: string; amount: number; date: string; description?: string | null; invoiceId?: string | null; invoiceNumber?: string | null }>;
    staffLanding: boolean;
    staffPhoto: string | null;
    attendanceEnabled: boolean;
    todayAttendance: any | null;
    attendanceState?: 'checkin' | 'checkout' | 'overtime-start' | 'overtime-finish' | 'done';
    user: any;
    staffWork: any | null;
}>();

const dashboardPage = usePage<any>();
const welcomePhoto = computed(() => dashboardPage.props.auth?.photoUrl || props.staffPhoto || "");
const welcomePhotoFailed = ref(false);
watch(welcomePhoto, () => { welcomePhotoFailed.value = false; });
const welcomeInitials = computed(() => String(props.user?.fullName || props.user?.username || "P").trim().split(/\s+/).slice(0, 2).map((word) => word[0]).join("").toUpperCase());
const isManager = computed(() => ["ADMINISTRATOR", "PIMPINAN"].includes(props.user?.role));

// Jam WIB
const currentTime = ref("");
const currentDateLabel = ref("");
const greeting = ref("Selamat datang");
const updateClock = () => {
    const now = new Date();
    currentTime.value = `${now.toLocaleTimeString("id-ID", { timeZone: "Asia/Jakarta", hour: "2-digit", minute: "2-digit" })} WIB`;
    currentDateLabel.value = now.toLocaleDateString("id-ID", { timeZone: "Asia/Jakarta", weekday: "long", day: "numeric", month: "long", year: "numeric" });
    const hour = Number(now.toLocaleTimeString("en-GB", { timeZone: "Asia/Jakarta", hour: "2-digit", hour12: false }));
    greeting.value = hour < 11 ? "Selamat pagi" : hour < 15 ? "Selamat siang" : hour < 18 ? "Selamat sore" : "Selamat malam";
};
let timer: ReturnType<typeof setInterval> | null = null;
onMounted(() => { updateClock(); timer = setInterval(updateClock, 30000); });
onUnmounted(() => { if (timer) clearInterval(timer); });

const money = (value: number | string | null | undefined) =>
    new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value ?? 0));
const fmtDate = (value: string | null | undefined) =>
    value ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" }) : "-";
const daysFromToday = (value?: string | null) => {
    if (!value) return 0;
    const target = new Date(`${String(value).slice(0, 10)}T00:00:00`);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return Math.round((target.getTime() - today.getTime()) / 86_400_000);
};
const jobUrl = (job: DashboardJob) => `/dashboard/jobs/${job.jobType}/${job.id}`;

// Kartu fokus hari ini
const activeJobs = computed(() => (props.stats?.pending ?? 0) + (props.stats?.processing ?? 0));
const dueSoon = computed(() => props.dueSoonCount ?? props.deadlines?.length ?? 0);
const overdue = computed(() => props.alerts?.overdueJobs ?? 0);
const presentLabel = computed(() => `${props.attendanceToday?.present ?? 0}/${props.attendanceToday?.totalStaff ?? 0}`);

// Daftar tindakan: terlambat dulu, lalu deadline terdekat.
const actionItems = computed(() => [
    ...(props.overdueJobs ?? []).map((job) => ({ job, kind: "late" as const, days: daysFromToday(job.deadline) })),
    ...(props.deadlines ?? []).map((job) => ({ job, kind: "soon" as const, days: daysFromToday(job.deadline) })),
].slice(0, 7));
const actionLabel = (item: { kind: "late" | "soon"; days: number }) =>
    item.kind === "late" ? `${Math.abs(item.days)} hari terlambat` : item.days === 0 ? "Hari ini" : item.days === 1 ? "Besok" : `${item.days} hari lagi`;

// Kehadiran
const attendanceRate = computed(() => {
    const total = props.attendanceToday?.totalStaff ?? 0;
    return total ? Math.round(((props.attendanceToday?.present ?? 0) / total) * 100) : 0;
});
const attendanceGroups = computed(() => {
    const n = props.attendanceNotifications;
    if (!n) return [];
    return [
        { label: "Belum absen", names: n.missing, tone: "text-rose-700 bg-rose-50 border-rose-100" },
        { label: "WFH", names: n.wfh, tone: "text-sky-800 bg-sky-50 border-sky-100" },
        { label: "WFC", names: n.wfc, tone: "text-sky-800 bg-sky-50 border-sky-100" },
        { label: "Dinas luar", names: n.dinas, tone: "text-[#8A6420] bg-[#FBF6EA] border-[#EFE2C2]" },
    ].filter((group) => group.names?.length);
});

// Berkas terbaru
const tableTab = ref("Semua");
const statusMeta: Record<string, { label: string; group: string; badge: string }> = {
    PENDING: { label: "Pending", group: "Pending", badge: "bg-amber-50 text-amber-800 border-amber-200" },
    PROSES: { label: "Dalam Proses", group: "Proses", badge: "bg-sky-50 text-sky-800 border-sky-200" },
    REVISI: { label: "Revisi", group: "Proses", badge: "bg-violet-50 text-violet-800 border-violet-200" },
    REVISI_PROSES: { label: "Revisi Proses", group: "Proses", badge: "bg-violet-50 text-violet-800 border-violet-200" },
    VERIFIKASI: { label: "Verifikasi", group: "Proses", badge: "bg-sky-50 text-sky-800 border-sky-200" },
    SELESAI: { label: "Selesai", group: "Selesai", badge: "bg-emerald-50 text-emerald-800 border-emerald-200" },
    CANCELLED: { label: "Batal", group: "Batal", badge: "bg-stone-100 text-stone-600 border-stone-200" },
};
const meta = (status: string) => statusMeta[status] ?? { label: status, group: "Lainnya", badge: "bg-stone-100 text-stone-700 border-stone-200" };
const filteredJobs = computed(() => (props.recentJobs ?? []).filter((job) => tableTab.value === "Semua" || meta(job.status).group === tableTab.value));
</script>

<template>
    <Head title="Dashboard Operasional" />
    <AppLayout :hide-mobile-header="staffLanding">
        <DesktopAttendanceCard
            v-if="staffLanding && attendanceEnabled"
            class="mb-6"
            :attendance-state="attendanceState"
            :today-attendance="todayAttendance"
        />
        <div v-if="staffLanding || isManager" class="mb-2 flex justify-end md:hidden"><HolidayCalendar /></div>
        <MobileDashboard
            v-if="staffLanding"
            :user="user"
            :photo="staffPhoto"
            :attendance-enabled="attendanceEnabled"
            :today-attendance="todayAttendance"
            :attendance-state="attendanceState"
            :staff-work="staffWork"
        />

        <MobileAdminHome
            v-if="isManager"
            :user="user"
            :stats="stats"
            :alerts="alerts"
            :deadlines="deadlines"
            :overdue-jobs="overdueJobs"
            :attendance-today="attendanceToday"
            :attendance-notifications="attendanceNotifications"
            :pending-overtime-count="pendingOvertimeCount ?? 0"
        />

        <div class="mx-auto max-w-[1600px] space-y-4" :class="{ 'hidden md:block': staffLanding || isManager }">
            <!-- 1. Sapaan & tanggal -->
            <section class="relative overflow-hidden rounded-2xl border border-[#E8DFC9] bg-gradient-to-r from-[#FFFDF9] via-[#FAF4E6] to-[#F1E4C3] p-5 shadow-xs sm:p-6">
                <div class="pointer-events-none absolute inset-y-0 right-0 hidden w-1/2 items-center justify-end overflow-hidden lg:flex">
                    <img
                        src="/images/dashboard/law-scale-books.jpg"
                        alt=""
                        class="h-full w-full object-cover object-left opacity-90 mix-blend-multiply"
                        style="mask-image: linear-gradient(to right, transparent 0%, black 45%); -webkit-mask-image: linear-gradient(to right, transparent 0%, black 45%);"
                    />
                </div>
                <div class="relative z-10 flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                    <div class="flex min-w-0 items-center gap-4 sm:gap-5">
                        <Link href="/dashboard/profile" aria-label="Buka profil saya" class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-2xl border-2 border-white bg-amber-100 text-xl font-black text-amber-900 shadow-sm ring-1 ring-amber-200 sm:h-20 sm:w-20 sm:text-2xl">
                            <img v-if="welcomePhoto && !welcomePhotoFailed" :src="welcomePhoto" :alt="`Foto profil ${user?.fullName || user?.username || 'pengguna'}`" class="h-full w-full object-cover" @error="welcomePhotoFailed = true" />
                            <span v-else>{{ welcomeInitials }}</span>
                        </Link>
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-stone-600 sm:text-sm">{{ greeting }},</p>
                            <h1 class="mt-0.5 flex items-center gap-2 text-xl font-black tracking-tight text-stone-900 sm:text-2xl lg:text-3xl">
                                <span class="min-w-0 break-words">{{ user?.fullName || user?.username || "Pengguna" }}</span>
                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#F5C344] to-[#C99A3D] text-white shadow-xs" title="Terverifikasi"><Check class="h-3.5 w-3.5 stroke-[3]" /></span>
                            </h1>
                            <p class="mt-1 text-xs font-medium text-stone-600 sm:text-sm">Pusat kerja harian kantor — prioritas dan tindak lanjut hari ini.</p>
                        </div>
                    </div>
                    <div class="flex w-fit shrink-0 items-center gap-3.5 rounded-2xl border border-amber-200/90 bg-white/95 px-5 py-3 shadow-xs backdrop-blur-md">
                        <HolidayCalendar />
                        <div>
                            <p class="text-xs font-semibold text-stone-600">{{ currentDateLabel }}</p>
                            <p class="text-lg font-black leading-tight tracking-tight text-stone-900">{{ currentTime }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Fokus hari ini -->
            <section aria-label="Fokus hari ini" class="grid grid-cols-2 gap-3" :class="canViewFinance ? 'lg:grid-cols-5' : 'lg:grid-cols-4'">
                <StatCard label="Berkas Aktif" :value="activeJobs" :note="`${stats?.pending ?? 0} menunggu · ${stats?.processing ?? 0} diproses`" :icon="Hourglass" tone="gold" href="/dashboard/jobs?status=AKTIF" />
                <StatCard label="Deadline 7 Hari" :value="dueSoon" :note="dueSoon ? 'Siapkan penyelesaian' : 'Tidak ada deadline dekat'" :icon="CalendarClock" tone="warning" href="/dashboard/jobs?status=AKTIF" />
                <StatCard label="Terlambat" :value="overdue" :note="overdue ? 'Perlu segera ditangani' : 'Semua sesuai jadwal'" :icon="AlertTriangle" :tone="overdue ? 'danger' : 'success'" href="/dashboard/jobs?status=TERLAMBAT" />
                <StatCard label="Hadir Hari Ini" :value="presentLabel" :note="`${attendanceToday?.late ?? 0} terlambat datang`" :icon="UserCheck" tone="info" href="/dashboard/pegawai/absensi" />
                <StatCard v-if="canViewFinance" class="col-span-2 lg:col-span-1" label="Piutang Invoice" :value="money(invoiceSummary?.outstandingAmount)" :note="`${invoiceSummary?.outstandingCount ?? 0} invoice belum lunas`" :icon="Coins" tone="neutral" :max-size="22" href="/dashboard/invoice" />
            </section>

            <!-- 3. Perlu tindakan + kehadiran -->
            <section class="grid gap-4 lg:grid-cols-12">
                <article class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs lg:col-span-7">
                    <header class="flex items-center justify-between gap-3 border-b border-stone-100 pb-3">
                        <div>
                            <h2 class="flex items-center gap-2 text-sm font-bold text-stone-900"><AlertTriangle class="h-4 w-4 text-amber-600" /> Perlu Tindakan</h2>
                            <p class="mt-0.5 text-[11px] text-stone-500">Berkas terlambat dan deadline 7 hari ke depan.</p>
                        </div>
                        <Link href="/dashboard/jobs?status=AKTIF" class="shrink-0 text-[11px] font-semibold text-amber-700 hover:text-amber-800">Semua berkas aktif →</Link>
                    </header>
                    <ul v-if="actionItems.length" class="divide-y divide-stone-100">
                        <li v-for="item in actionItems" :key="`${item.kind}-${item.job.jobType}-${item.job.id}`">
                            <Link :href="jobUrl(item.job)" class="flex items-center gap-3 py-3 transition hover:bg-[#FBF7EE] sm:px-2">
                                <span class="h-9 w-1 shrink-0 rounded-full" :class="item.kind === 'late' ? 'bg-rose-500' : 'bg-amber-400'" aria-hidden="true" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-bold text-stone-800">{{ item.job.title }}</span>
                                    <span class="block truncate text-xs text-stone-500">{{ item.job.trackingCode }} · {{ item.job.clientName || "Tanpa client" }}</span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span class="block text-xs font-black" :class="item.kind === 'late' ? 'text-rose-700' : 'text-amber-700'">{{ actionLabel(item) }}</span>
                                    <span class="block text-[11px] text-stone-400">{{ fmtDate(item.job.deadline) }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <div v-else class="grid place-items-center py-10 text-center">
                        <CheckCircle2 class="h-9 w-9 text-emerald-500" />
                        <p class="mt-2 text-sm font-bold text-stone-700">Tidak ada berkas mendesak</p>
                        <p class="text-xs text-stone-500">Tidak ada keterlambatan atau deadline dalam 7 hari.</p>
                    </div>
                </article>

                <article class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs lg:col-span-5">
                    <header class="flex items-center justify-between gap-3 border-b border-stone-100 pb-3">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-stone-900"><Users class="h-4 w-4 text-amber-600" /> Kehadiran Hari Ini</h2>
                        <Link href="/dashboard/pegawai/absensi" class="text-[11px] font-semibold text-amber-700 hover:text-amber-800">Rekap absensi →</Link>
                    </header>
                    <div class="mt-4 flex items-end justify-between gap-3">
                        <p class="text-3xl font-black text-stone-900">{{ attendanceRate }}<span class="text-base text-stone-400">%</span></p>
                        <p class="text-right text-xs text-stone-500">{{ attendanceToday?.present ?? 0 }} dari {{ attendanceToday?.totalStaff ?? 0 }} pegawai<br />sudah check-in</p>
                    </div>
                    <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-[#F1EBDD]" role="progressbar" :aria-valuenow="attendanceRate" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase kehadiran">
                        <div class="h-full rounded-full bg-[#B8862B]" :style="{ width: `${attendanceRate}%` }" />
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
                        <div class="rounded-xl border border-[#EFE7D6] bg-[#FDFBF6] p-3"><dt class="text-stone-500">Datang terlambat</dt><dd class="mt-0.5 text-lg font-black text-amber-700">{{ attendanceToday?.late ?? 0 }}</dd></div>
                        <div class="rounded-xl border border-[#EFE7D6] bg-[#FDFBF6] p-3"><dt class="text-stone-500">Belum check-out</dt><dd class="mt-0.5 text-lg font-black text-stone-900">{{ attendanceToday?.notCheckedOut ?? 0 }}</dd></div>
                    </dl>
                    <div v-if="attendanceGroups.length" class="mt-4 space-y-2">
                        <div v-for="group in attendanceGroups" :key="group.label" class="rounded-xl border px-3 py-2 text-xs" :class="group.tone">
                            <span class="font-bold">{{ group.label }} ({{ group.names.length }}):</span>
                            {{ group.names.slice(0, 4).join(", ") }}<span v-if="group.names.length > 4"> +{{ group.names.length - 4 }} lainnya</span>
                        </div>
                    </div>
                    <p v-else-if="attendanceNotifications" class="mt-4 text-xs text-stone-500">Semua pegawai wajib absen sudah tercatat hari ini.</p>
                </article>
            </section>

            <!-- 4. Berkas terbaru + penagihan -->
            <section class="grid gap-4 lg:grid-cols-12">
                <article class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs" :class="canViewFinance ? 'lg:col-span-7' : 'lg:col-span-12'">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 pb-3">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-stone-900"><FolderOpen class="h-4 w-4 text-amber-600" /> Berkas Terbaru</h2>
                        <div class="flex items-center gap-2">
                            <div class="flex items-center gap-1 rounded-xl bg-stone-100/70 p-1" role="tablist" aria-label="Filter status berkas terbaru">
                                <button v-for="tab in ['Semua', 'Pending', 'Proses', 'Selesai']" :key="tab" type="button" role="tab" :aria-selected="tableTab === tab" class="rounded-lg px-2.5 py-1 text-[11px] font-semibold transition" :class="tableTab === tab ? 'bg-[#F5BA31] text-stone-950 shadow-xs' : 'text-stone-600 hover:text-stone-900'" @click="tableTab = tab">{{ tab }}</button>
                            </div>
                            <Link href="/dashboard/jobs" class="ml-1 text-[11px] font-semibold text-amber-700 hover:text-amber-800">Lihat semua →</Link>
                        </div>
                    </header>
                    <ul class="divide-y divide-stone-100">
                        <li v-for="job in filteredJobs" :key="`${job.jobType}-${job.id}`">
                            <Link :href="jobUrl(job)" class="flex items-center gap-3 py-3 transition hover:bg-[#FBF7EE] sm:px-2">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-bold text-stone-800">{{ job.title }}</span>
                                    <span class="block truncate text-xs text-stone-500"><span class="font-semibold text-amber-700">{{ job.trackingCode }}</span> · {{ job.clientName || "Tanpa client" }} · {{ fmtDate(job.createdAt) }}</span>
                                </span>
                                <span class="shrink-0 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold" :class="meta(job.status).badge">{{ meta(job.status).label }}</span>
                                <Eye class="hidden h-4 w-4 shrink-0 text-stone-400 sm:block" aria-hidden="true" />
                            </Link>
                        </li>
                        <li v-if="!filteredJobs.length" class="py-8 text-center text-xs text-stone-500">Tidak ada berkas untuk ditampilkan.</li>
                    </ul>
                </article>

                <article v-if="canViewFinance" class="self-start rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs lg:col-span-5">
                    <header class="flex items-center justify-between gap-3 border-b border-stone-100 pb-3">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-stone-900"><Receipt class="h-4 w-4 text-amber-600" /> Penagihan</h2>
                        <Link href="/dashboard/invoice" class="text-[11px] font-semibold text-amber-700 hover:text-amber-800">Buka invoice →</Link>
                    </header>
                    <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
                        <div class="rounded-xl border border-[#EFE7D6] bg-[#FDFBF6] p-3"><dt class="text-stone-500">Jatuh tempo lewat</dt><dd class="mt-0.5 text-lg font-black" :class="invoiceSummary?.overdueCount ? 'text-rose-700' : 'text-stone-900'">{{ invoiceSummary?.overdueCount ?? 0 }} invoice</dd></div>
                        <div class="rounded-xl border border-[#EFE7D6] bg-[#FDFBF6] p-3"><dt class="text-stone-500">Diterima bulan ini</dt><dd class="mt-0.5 truncate text-lg font-black text-emerald-700" :title="money(invoiceSummary?.paidThisMonth)">{{ money(invoiceSummary?.paidThisMonth) }}</dd></div>
                    </dl>
                    <h3 class="mt-5 text-[11px] font-bold uppercase tracking-wider text-stone-500">Pembayaran terakhir</h3>
                    <ul class="mt-1 divide-y divide-stone-100">
                        <li v-for="payment in recentPayments" :key="payment.id" class="flex items-center justify-between gap-3 py-2.5">
                            <span class="min-w-0">
                                <Link v-if="payment.invoiceId" :href="`/dashboard/invoice/${payment.invoiceId}`" class="block truncate text-xs font-bold text-stone-800 hover:text-amber-700">{{ payment.invoiceNumber || "Invoice" }}</Link>
                                <span v-else class="block truncate text-xs font-bold text-stone-800">{{ payment.description || "Pemasukan" }}</span>
                                <span class="text-[11px] text-stone-500">{{ fmtDate(payment.date) }}</span>
                            </span>
                            <span class="shrink-0 text-xs font-black text-emerald-700">{{ money(payment.amount) }}</span>
                        </li>
                        <li v-if="!recentPayments?.length" class="py-6 text-center text-xs text-stone-500">Belum ada pembayaran tercatat.</li>
                    </ul>
                </article>
            </section>

            <!-- 5. Arahkan ke analitik -->
            <Link v-if="isManager" href="/dashboard/stats" class="flex items-center justify-between gap-4 rounded-2xl border border-[#E7D7AE] bg-[#FBF6EA] px-5 py-4 text-[#5E4515] transition hover:border-[#C99A3D]">
                <span class="flex items-center gap-3">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-white text-[#A9802F]"><BarChart3 class="h-5 w-5" /></span>
                    <span>
                        <span class="block text-sm font-bold">Analitik kinerja kantor</span>
                        <span class="block text-xs text-[#8A6420]">Tren bulanan, komposisi status, kinerja kategori dan waktu penyelesaian ada di halaman Statistik.</span>
                    </span>
                </span>
                <ArrowRight class="h-5 w-5 shrink-0" />
            </Link>
        </div>
    </AppLayout>
</template>
