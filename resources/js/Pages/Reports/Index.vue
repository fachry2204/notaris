<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import StatCard from "@/Components/DesignSystem/StatCard.vue";
import { reactive } from 'vue';
import { Download, Filter, FileText, TrendingUp, TrendingDown, Users } from '@lucide/vue';

const p = defineProps<{
    from: string;
    to: string;
    status: Record<string, number>;
    clients: number;
    income: number;
    expenses: number;
}>();

const f = reactive({ from: p.from, to: p.to });

const money = (x: any) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(x || 0));

const statusTone = (s: string) => {
    switch (s) {
        case "SELESAI":
            return "success" as const;
        case "PROSES":
        case "VERIFIKASI":
            return "info" as const;
        case "REVISI":
            return "neutral" as const;
        case "CANCELLED":
            return "danger" as const;
        default:
            return "warning" as const;
    }
};
</script>

<template>
    <Head title="Laporan" />
    <AppLayout>
        <main class="mx-auto max-w-7xl space-y-6 p-3 sm:p-5">
            <!-- Header section -->
            <PageHeader hide-mobile-icon title="Laporan & Analisis" section="Manajemen Sistem / Laporan" description="Ringkasan performa operasional dan keuangan kantor."><template #icon><FileText class="h-6 w-6" /></template><template #actions>
                <form @submit.prevent="router.get('/dashboard/reports', f)" class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="f.from"
                        type="date"
                        class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 shadow-sm focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                    />
                    <span class="text-xs font-bold text-slate-400">s/d</span>
                    <input
                        v-model="f.to"
                        type="date"
                        class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 shadow-sm focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                    />
                    <button
                        type="submit"
                        class="inline-flex h-11 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50 transition-all"
                    >
                        <Filter class="h-3.5 w-3.5" />
                        <span>Filter</span>
                    </button>
                    <a
                        :href="`/dashboard/reports/export?from=${f.from}&to=${f.to}`"
                        class="inline-flex h-11 items-center gap-1.5 rounded-xl px-4 text-xs font-bold text-white shadow-md transition-all hover:opacity-90 active:scale-95"
                        :style="{ backgroundColor: 'var(--primary)' }"
                    >
                        <Download class="h-3.5 w-3.5" />
                        <span>Ekspor CSV</span>
                    </a>
                </form>
            </template></PageHeader>

            <!-- Stats Overview Cards -->
            <div class="stat-grid-2 grid gap-3 sm:grid-cols-3">
                <StatCard label="Client Baru" note="Terdaftar pada periode" :value="clients" :icon="Users" tone="gold" />
                <StatCard label="Total Pemasukan" note="Uang masuk pada periode" :value="money(income)" :icon="TrendingUp" tone="success" />
                <StatCard label="Total Pengeluaran" note="Uang keluar pada periode" :value="money(expenses)" :icon="TrendingDown" tone="danger" />
            </div>

            <!-- Berkas Status Breakdown -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2">
                    <FileText class="h-5 w-5" :style="{ color: 'var(--primary)' }" />
                    <h2 class="text-base sm:text-lg font-black text-slate-900">Breakdown Status Berkas</h2>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <StatCard v-for="(n, s) in status" :key="s" :label="String(s)" :value="n" :tone="statusTone(String(s))" :max-size="22" />
                </div>
            </section>
        </main>
    </AppLayout>
</template>
