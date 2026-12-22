<script setup lang="ts">
/**
 * Statistik = ANALITIK PERIODE: tren, komposisi, kinerja kategori, prioritas
 * dan waktu penyelesaian. Daftar tindak lanjut harian (deadline, keterlambatan,
 * aktivitas) ada di Dashboard sehingga kedua halaman tidak saling menduplikasi.
 */
import { computed, ref } from "vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import { BarChart3, Clock3, FileBarChart, Files, PieChart, Receipt, Sparkles, Target, TrendingDown, TrendingUp, UserCheck, UserX, Wallet } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import MobileCollapsible from "@/Components/MobileCollapsible.vue";
import JobDateFilter from "@/Components/JobDateFilter.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";
import StatCard from "@/Components/DesignSystem/StatCard.vue";

const props = defineProps<{
    filters: { start_date: string | null; end_date: string | null };
    stats: any;
    summary: { active: number; completionRate: number; overdue: number; dueSoon: number; thisMonth: number; monthlyGrowth: number; averageCompletionDays: number; clients: number };
    months: Array<{ key: string; name: string; year: string; total: number; completed: number }>;
    categories: Array<{ key: string; label: string; total: number; completed: number; active: number }>;
    priorities: Array<{ key: string; total: number }>;
    statusDistribution: Array<{ key: string; label: string; total: number; color: string }>;
    insights: {
        keuangan: { pemasukan: number; pengeluaran: number; saldoNetto: number; piutangJumlah: number; piutangTagihan: number; piutangJatuhTempo: number };
        kehadiranBulanIni: { pegawaiWajibAbsen: number; hadirBulanIni: number; terlambatBulanIni: number; persentaseTerlambat: number; belumCheckOutBulanIni: number };
    };
    aiConfigured: boolean;
    aiAssessment: null | {
        generatedAt: string;
        model: string;
        payload: unknown;
        result: { ringkasan: string; kekuatan: string[]; risiko: string[]; rekomendasi: string[] };
    };
}>();

const page = usePage<any>();
const assessing = ref(false);
const requestAssessment = () => {
    assessing.value = true;
    router.post(`/dashboard/stats/ai-assessment${window.location.search}`, {}, {
        preserveScroll: true,
        onFinish: () => { assessing.value = false; },
    });
};
const rupiah = (value: number) => new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(Number(value) || 0);
const assessedAt = computed(() => props.aiAssessment ? new Date(props.aiAssessment.generatedAt).toLocaleString("id-ID", { dateStyle: "medium", timeStyle: "short" }) : "");

// Palet tervalidasi (validator dataviz: lolos CVD & kontras terhadap putih).
const SERIES = { incoming: "#B8862B", completed: "#1F7FA3" };
const STATUS_COLORS: Record<string, string> = { PENDING: "#E0A526", PROCESSING: "#2F7FD8", SELESAI: "#12A07A", CANCELLED: "#A79E8F" };

const reportUrl = computed(() => {
    const params = new URLSearchParams();
    if (props.filters.start_date && props.filters.end_date) {
        params.set("from", props.filters.start_date);
        params.set("to", props.filters.end_date);
    }
    return `/dashboard/reports${params.size ? `?${params}` : ""}`;
});
const periodLabel = computed(() => {
    const fmt = (value: string) => new Date(`${value}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" });
    return props.filters.start_date && props.filters.end_date ? `${fmt(props.filters.start_date)} – ${fmt(props.filters.end_date)}` : "Seluruh periode";
});

// Tren bulanan: skala bulat agar label sumbu tidak ganda.
const trendStep = computed(() => Math.max(1, Math.ceil(Math.max(0, ...props.months.flatMap((m) => [Number(m.total), Number(m.completed)])) / 4)));
const trendMax = computed(() => trendStep.value * 4);
const hovered = ref<string | null>(null);
const showTable = ref(false);
const totals = computed(() => props.months.reduce((acc, m) => ({ total: acc.total + Number(m.total), completed: acc.completed + Number(m.completed) }), { total: 0, completed: 0 }));

// Komposisi status (bar bertumpuk horizontal + legenda bernilai).
const distribution = computed(() => {
    const total = props.statusDistribution.reduce((sum, item) => sum + Number(item.total), 0);
    return props.statusDistribution.map((item) => ({
        ...item,
        color: STATUS_COLORS[item.key] ?? item.color,
        pct: total ? Math.round((Number(item.total) / total) * 100) : 0,
        share: total ? (Number(item.total) / total) * 100 : 0,
    }));
});
const distributionTotal = computed(() => distribution.value.reduce((sum, item) => sum + Number(item.total), 0));

const categoryRate = (category: { total: number; completed: number }) => (category.total ? Math.round((Number(category.completed) / Number(category.total)) * 100) : 0);
const priorityLabel: Record<string, string> = { LOW: "Rendah", MEDIUM: "Sedang", HIGH: "Tinggi", URGENT: "Mendesak" };
const maxPriority = computed(() => Math.max(1, ...props.priorities.map((item) => Number(item.total))));
</script>

<template>
    <Head title="Statistik & Analitik" />
    <AppLayout>
        <main class="mx-auto max-w-7xl space-y-5 p-3 sm:p-5">
            <PageHeader title="Statistik & Analitik" section="Analitik / Statistik" description="Analisis kinerja pekerjaan kantor berdasarkan periode yang dipilih.">
                <template #icon><BarChart3 class="h-6 w-6" /></template>
                <template #actions>
                    <Link :href="reportUrl" class="inline-flex h-11 items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-[var(--primary)] px-5 text-sm font-bold text-white shadow-md transition hover:opacity-90"><FileBarChart class="h-4 w-4" /> Buka Laporan</Link>
                </template>
            </PageHeader>

            <section aria-label="Filter periode" class="flex flex-col gap-4 rounded-2xl border border-[#EAE3D2] bg-white p-4 shadow-xs sm:p-5 xl:flex-row xl:items-end xl:justify-between">
                <div class="shrink-0">
                    <h2 class="text-sm font-bold text-stone-900">Periode analisis</h2>
                    <p class="mt-1 hidden text-xs text-stone-500 md:block">{{ periodLabel }}</p>
                </div>
                <MobileCollapsible :summary="periodLabel"><JobDateFilter :filters="filters" /></MobileCollapsible>
            </section>

            <!-- Indikator kinerja periode -->
            <section aria-label="Indikator kinerja" class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <StatCard label="Berkas pada Periode" :value="stats.total" :note="`${summary.thisMonth} masuk bulan ini`" :icon="Files" tone="gold" />
                <StatCard label="Tingkat Penyelesaian" :value="`${summary.completionRate}%`" :note="`${stats.SELESAI} dari ${stats.total} berkas selesai`" :icon="Target" tone="success" />
                <StatCard label="Rata-rata Penyelesaian" :value="`${summary.averageCompletionDays} hari`" note="Dari berkas masuk sampai selesai" :icon="Clock3" tone="info" />
                <StatCard label="Pertumbuhan Bulanan" :value="`${summary.monthlyGrowth > 0 ? '+' : ''}${summary.monthlyGrowth}%`" note="Berkas masuk vs bulan lalu" :icon="summary.monthlyGrowth >= 0 ? TrendingUp : TrendingDown" :tone="summary.monthlyGrowth >= 0 ? 'success' : 'danger'" />
            </section>

            <!-- Penilaian AI Gemini -->
            <section aria-labelledby="ai-stats-title" class="rounded-2xl border border-[#E7C873] bg-gradient-to-b from-[#FFFBEF] to-white p-5 shadow-xs">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-2 text-xs font-extrabold text-[#8A6420]"><Sparkles class="h-4 w-4" />Penilaian AI Gemini</p>
                        <h2 id="ai-stats-title" class="mt-1 font-serif text-xl font-bold text-stone-900">Ringkasan dan rekomendasi</h2>
                        <p v-if="aiAssessment" class="mt-1 text-xs text-stone-500">Dinilai {{ assessedAt }} · model {{ aiAssessment.model }}</p>
                        <p v-else class="mt-1 text-xs text-stone-500">Belum ada penilaian untuk periode ini.</p>
                    </div>
                    <button
                        v-if="aiConfigured"
                        type="button"
                        :disabled="assessing"
                        class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-gradient-to-b from-[#FFDC7B] to-[#E7A62F] px-5 text-sm font-black text-[#241b0c] shadow-md transition disabled:opacity-50"
                        @click="requestAssessment"
                    >
                        <Sparkles class="h-4 w-4" />{{ assessing ? 'Menilai…' : aiAssessment ? 'Perbarui penilaian' : 'Minta penilaian' }}
                    </button>
                    <p v-else class="max-w-xs text-xs leading-relaxed text-stone-600">Aktifkan AI Gemini dan isi API key di Pengaturan → API Gemini.</p>
                </div>
                <p v-if="page.props.errors?.ai" role="alert" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">{{ page.props.errors.ai }}</p>

                <div v-if="aiAssessment" class="mt-4 grid gap-4 lg:grid-cols-2">
                    <p class="text-sm leading-relaxed text-stone-800 lg:col-span-2">{{ aiAssessment.result.ringkasan }}</p>
                    <div>
                        <h3 class="text-xs font-black uppercase tracking-wider text-emerald-700">Kekuatan</h3>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-stone-800"><li v-for="item in aiAssessment.result.kekuatan" :key="item">{{ item }}</li></ul>
                    </div>
                    <div>
                        <h3 class="text-xs font-black uppercase tracking-wider text-amber-700">Risiko</h3>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-stone-800"><li v-for="item in aiAssessment.result.risiko" :key="item">{{ item }}</li></ul>
                    </div>
                    <div class="lg:col-span-2">
                        <h3 class="text-xs font-black uppercase tracking-wider text-[#8A6420]">Rekomendasi</h3>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-stone-800"><li v-for="item in aiAssessment.result.rekomendasi" :key="item">{{ item }}</li></ol>
                    </div>
                </div>

                <details v-if="aiAssessment" class="mt-4 text-xs text-stone-600">
                    <summary class="cursor-pointer font-bold">Data yang dikirim ke Gemini</summary>
                    <pre class="mt-2 max-h-72 overflow-auto rounded-xl bg-stone-50 p-3 text-[11px] leading-relaxed">{{ JSON.stringify(aiAssessment.payload, null, 2) }}</pre>
                </details>
                <p class="mt-4 text-[11px] leading-relaxed text-stone-500">Penilaian AI adalah bantuan analisis dan keputusan tetap ada pada pimpinan. Hanya angka agregat yang dikirim, tanpa nama client, nomor berkas, atau nama pegawai.</p>
            </section>

            <!-- Keuangan periode -->
            <section aria-label="Keuangan" class="space-y-3">
                <h2 class="text-sm font-bold text-stone-900">Keuangan</h2>
                <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <StatCard label="Pemasukan" :value="rupiah(insights.keuangan.pemasukan)" note="Pada periode" :icon="TrendingUp" tone="success" />
                    <StatCard label="Pengeluaran" :value="rupiah(insights.keuangan.pengeluaran)" note="Pada periode" :icon="TrendingDown" tone="danger" />
                    <StatCard label="Saldo Netto" :value="rupiah(insights.keuangan.saldoNetto)" note="Pemasukan dikurangi pengeluaran" :icon="Wallet" tone="gold" />
                    <StatCard label="Piutang" :value="rupiah(insights.keuangan.piutangJumlah)" :note="`${insights.keuangan.piutangTagihan} tagihan · ${insights.keuangan.piutangJatuhTempo} jatuh tempo`" :icon="Receipt" tone="warning" />
                </div>
            </section>

            <!-- Kehadiran bulan ini -->
            <section aria-label="Kehadiran bulan ini" class="space-y-3">
                <h2 class="text-sm font-bold text-stone-900">Kehadiran bulan ini</h2>
                <div class="grid grid-cols-3 gap-3">
                    <StatCard label="Hadir" :value="insights.kehadiranBulanIni.hadirBulanIni" :note="`dari ${insights.kehadiranBulanIni.pegawaiWajibAbsen} pegawai wajib absen`" :icon="UserCheck" tone="info" />
                    <StatCard label="Terlambat" :value="insights.kehadiranBulanIni.terlambatBulanIni" :note="`${insights.kehadiranBulanIni.persentaseTerlambat}% dari yang hadir`" :icon="Clock3" tone="warning" />
                    <StatCard label="Belum Check-out" :value="insights.kehadiranBulanIni.belumCheckOutBulanIni" note="Masih tercatat bekerja" :icon="UserX" tone="danger" />
                </div>
            </section>

            <!-- Tren bulanan -->
            <section class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs">
                <header class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">Tren Berkas Masuk & Selesai</h2>
                        <p class="text-xs text-stone-500">Total periode: {{ totals.total }} masuk · {{ totals.completed }} selesai. Bulan selesai mengikuti pembaruan terakhir berkas.</p>
                    </div>
                    <div class="flex items-center gap-4 text-xs font-semibold text-stone-600">
                        <span class="flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-sm" :style="{ background: SERIES.incoming }" />Masuk</span>
                        <span class="flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-sm" :style="{ background: SERIES.completed }" />Selesai</span>
                        <button type="button" class="rounded-lg border border-[#EAE3D2] px-2.5 py-1 text-[11px] font-bold text-stone-700 hover:bg-[#FBF7EE]" :aria-pressed="showTable" @click="showTable = !showTable">{{ showTable ? "Lihat grafik" : "Lihat tabel" }}</button>
                    </div>
                </header>

                <div v-if="!showTable" class="mt-6">
                    <div class="relative flex h-64">
                        <div class="flex w-8 shrink-0 flex-col justify-between pb-6 text-right text-[10px] text-stone-400" aria-hidden="true">
                            <span v-for="step in [4, 3, 2, 1, 0]" :key="step" class="-translate-y-1/2 pr-2 leading-none">{{ trendStep * step }}</span>
                        </div>
                        <div class="relative min-w-0 flex-1">
                            <div class="pointer-events-none absolute inset-x-0 top-0 bottom-6 flex flex-col justify-between" aria-hidden="true">
                                <div v-for="step in 5" :key="step" class="border-t" :class="step === 5 ? 'border-stone-300' : 'border-stone-100'" />
                            </div>
                            <div class="absolute inset-x-0 top-0 bottom-6 flex items-end gap-2 overflow-x-auto sm:gap-4">
                                <div v-for="month in months" :key="month.key" class="group relative flex h-full min-w-[2.25rem] flex-1 items-end justify-center gap-[2px]" @mouseenter="hovered = month.key" @mouseleave="hovered = null" @focusin="hovered = month.key" @focusout="hovered = null" tabindex="0" :aria-label="`${month.name} ${month.year}: ${month.total} masuk, ${month.completed} selesai`">
                                    <div class="w-[38%] max-w-[18px] rounded-t-[4px] transition-opacity" :style="{ height: `${(Number(month.total) / trendMax) * 100}%`, background: SERIES.incoming, opacity: hovered && hovered !== month.key ? 0.45 : 1 }" />
                                    <div class="w-[38%] max-w-[18px] rounded-t-[4px] transition-opacity" :style="{ height: `${(Number(month.completed) / trendMax) * 100}%`, background: SERIES.completed, opacity: hovered && hovered !== month.key ? 0.45 : 1 }" />
                                    <div v-if="hovered === month.key" role="tooltip" class="absolute bottom-full z-10 mb-2 w-max rounded-xl border border-[#EAE3D2] bg-white px-3 py-2 text-[11px] shadow-lg">
                                        <p class="font-bold text-stone-900">{{ month.name }} {{ month.year }}</p>
                                        <p class="mt-1 flex items-center gap-1.5 text-stone-600"><i class="h-2 w-2 rounded-sm" :style="{ background: SERIES.incoming }" />Masuk <b class="ml-auto pl-3 text-stone-900">{{ month.total }}</b></p>
                                        <p class="flex items-center gap-1.5 text-stone-600"><i class="h-2 w-2 rounded-sm" :style="{ background: SERIES.completed }" />Selesai <b class="ml-auto pl-3 text-stone-900">{{ month.completed }}</b></p>
                                    </div>
                                </div>
                            </div>
                            <div class="absolute inset-x-0 bottom-0 flex h-6 items-end gap-2 sm:gap-4">
                                <span v-for="month in months" :key="month.key" class="min-w-[2.25rem] flex-1 text-center text-[10px] font-semibold text-stone-500">{{ month.name }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="mt-4 overflow-x-auto mobile-cards">
                    <table class="data-grid w-full  text-left text-sm">
                        <thead><tr class="text-[11px] uppercase tracking-wider text-stone-500"><th class="px-3 py-2">Bulan</th><th class="px-3 py-2 text-right">Masuk</th><th class="px-3 py-2 text-right">Selesai</th><th class="px-3 py-2 text-right">Selisih</th></tr></thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="month in months" :key="month.key">
                                <td data-label="Bulan" class="px-3 py-2 font-semibold text-stone-800">{{ month.name }} {{ month.year }}</td>
                                <td data-label="Masuk" class="px-3 py-2 text-right tabular-nums">{{ month.total }}</td>
                                <td data-label="Selesai" class="px-3 py-2 text-right tabular-nums">{{ month.completed }}</td>
                                <td data-label="Selisih" class="px-3 py-2 text-right font-bold tabular-nums" :class="month.total - month.completed > 0 ? 'text-amber-700' : 'text-emerald-700'">{{ month.total - month.completed > 0 ? "+" : "" }}{{ month.total - month.completed }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="grid gap-5 xl:grid-cols-2">
                <!-- Komposisi status -->
                <article class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs">
                    <header class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-stone-900">Komposisi Status</h2>
                            <p class="text-xs text-stone-500">{{ distributionTotal }} berkas pada periode.</p>
                        </div>
                        <PieChart class="h-5 w-5 text-[#A9802F]" />
                    </header>
                    <div class="mt-5 flex h-4 overflow-hidden rounded-full bg-[#F1EBDD]" role="img" :aria-label="distribution.map((item) => `${item.label} ${item.total}`).join(', ')">
                        <div v-for="item in distribution.filter((d) => d.share > 0)" :key="item.key" class="h-full border-r-2 border-white last:border-r-0" :style="{ width: `${item.share}%`, background: item.color }" :title="`${item.label}: ${item.total} (${item.pct}%)`" />
                    </div>
                    <dl class="mt-5 grid grid-cols-2 gap-2">
                        <div v-for="item in distribution" :key="item.key" class="rounded-xl border border-[#EFE7D6] bg-[#FDFBF6] p-3">
                            <dt class="flex items-center gap-2 text-xs font-semibold text-stone-600"><i class="h-2.5 w-2.5 rounded-full" :style="{ background: item.color }" />{{ item.label }}</dt>
                            <dd class="mt-1 text-lg font-black text-stone-900">{{ item.total }} <span class="text-xs font-semibold text-stone-400">({{ item.pct }}%)</span></dd>
                        </div>
                    </dl>
                </article>

                <!-- Distribusi prioritas -->
                <article class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs">
                    <header class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-stone-900">Distribusi Prioritas</h2>
                            <p class="text-xs text-stone-500">Jumlah berkas per tingkat prioritas.</p>
                        </div>
                        <Target class="h-5 w-5 text-[#A9802F]" />
                    </header>
                    <div class="mt-5 space-y-4">
                        <div v-for="item in priorities" :key="item.key" class="grid grid-cols-[5.5rem_1fr_2.5rem] items-center gap-3">
                            <p class="text-xs font-semibold text-stone-700">{{ priorityLabel[item.key] || item.key }}</p>
                            <div class="h-3 overflow-hidden rounded-full bg-[#F1EBDD]">
                                <div class="h-full rounded-full bg-[#B8862B]" :style="{ width: `${Math.max(item.total ? 4 : 0, (Number(item.total) / maxPriority) * 100)}%` }" />
                            </div>
                            <p class="text-right text-sm font-black tabular-nums text-stone-900">{{ item.total }}</p>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Kinerja per kategori -->
            <section class="rounded-2xl border border-[#EAE3D2] bg-white p-5 shadow-xs">
                <header>
                    <h2 class="text-base font-bold text-stone-900">Kinerja per Kategori Layanan</h2>
                    <p class="text-xs text-stone-500">Perbandingan volume dan tingkat penyelesaian setiap jenis layanan.</p>
                </header>
                <div class="mt-4 overflow-x-auto mobile-cards">
                    <table class="data-grid w-full  text-left text-sm">
                        <thead><tr class="text-[11px] uppercase tracking-wider text-stone-500"><th class="px-3 py-2">Kategori</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2 text-right">Aktif</th><th class="px-3 py-2 text-right">Selesai</th><th class="w-2/5 px-3 py-2">Tingkat penyelesaian</th></tr></thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="category in categories" :key="category.key">
                                <td data-label="Kategori" class="px-3 py-3 font-semibold text-stone-800">{{ category.label }}</td>
                                <td data-label="Total" class="px-3 py-3 text-right tabular-nums">{{ category.total }}</td>
                                <td data-label="Aktif" class="px-3 py-3 text-right tabular-nums text-amber-700">{{ category.active }}</td>
                                <td data-label="Selesai" class="px-3 py-3 text-right tabular-nums text-emerald-700">{{ category.completed }}</td>
                                <td data-label="Tingkat penyelesaian" class="px-3 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-[#F1EBDD]"><div class="h-full rounded-full bg-[#12A07A]" :style="{ width: `${categoryRate(category)}%` }" /></div>
                                        <span class="w-10 text-right text-xs font-black tabular-nums text-stone-900">{{ categoryRate(category) }}%</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </AppLayout>
</template>
