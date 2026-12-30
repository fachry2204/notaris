<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Eye, Mail, Plus, Search, Shield, Trash2, User, XCircle, ChevronRight } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";
import StatCard from "@/Components/DesignSystem/StatCard.vue";
import { liveSearch } from '@/Utils/liveSearch';

const p = defineProps<{ staff: any; search: string; stats: any; status?: string }>();
const q = ref(p.search);
const filter = ref<'all' | 'active' | 'inactive'>(p.status === 'active' || p.status === 'inactive' ? p.status : 'all');

const list = computed(() => p.staff.data);
// Penghapusan yang ditolak server (mis. pegawai punya riwayat kerja) harus terlihat, bukan diam saja.
const pageErrors = computed(() => Object.values((usePage().props.errors || {}) as Record<string, string>)[0] || '');

const find = () =>
    router.get(
        '/dashboard/pegawai/data',
        { search: q.value, status: filter.value === 'all' ? '' : filter.value },
        { preserveState: true, replace: true }
    );

liveSearch(q, find);

const remove = (id: string) =>
    confirm('Hapus pegawai ini ke Trash selama 30 hari?') &&
    router.delete(`/dashboard/pegawai/data/${id}`);

const dateText = (x: any) => (x ? new Date(String(x).slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');
const roleName = (x: string) =>
    ({ ADMINISTRATOR: 'Administrator', PIMPINAN: 'Pimpinan', STAFFADMIN: 'Staff Admin', SUPPORT_OFFICER: 'Support Officer' }[x] || x);
</script>

<template>
    <Head title="Data Pegawai" />
    <AppLayout>
        <main class="mx-auto max-w-7xl space-y-6 p-3 sm:p-5">
            <div
                v-if="pageErrors"
                role="alert"
                class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800"
            >{{ pageErrors }}</div>
            <!-- Header section -->
            <PageHeader hide-mobile-icon title="Data Pegawai" section="Pegawai / Data Pegawai" description="Kelola informasi dan hak akses seluruh staff kantor."><template #icon><User class="h-6 w-6" /></template><template #actions><Link href="/dashboard/pegawai/new" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[var(--primary)] px-5 text-sm font-bold text-white shadow-md hover:opacity-90"><Plus class="h-4 w-4" /> Tambah Pegawai</Link></template></PageHeader>

            <!-- Stats filters -->
            <div class="grid grid-cols-3 gap-3">
                <StatCard
                    v-for="x in ([
                        { id: 'all', l: 'Total Pegawai', v: stats.total, i: User, tone: 'gold', n: 'Seluruh pegawai' },
                        { id: 'active', l: 'Pegawai Aktif', v: stats.active, i: CheckCircle2, tone: 'success', n: 'Akun aktif' },
                        { id: 'inactive', l: 'Pegawai Non-Aktif', v: stats.inactive, i: XCircle, tone: 'danger', n: 'Akun dinonaktifkan' },
                    ] as const)"
                    :key="x.id" :label="x.l" :value="x.v" :note="x.n" :icon="x.i" :tone="x.tone"
                    interactive :selected="filter === x.id" @activate="filter = x.id as any; find()"
                />
            </div>

            <!-- Search input -->
            <form @submit.prevent="find" class="relative">
                <Search class="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    v-model="q"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20"
                    placeholder="Cari nama, username, atau email pegawai..."
                />
            </form>

            <DataPagination :data="staff" summary-only />
            <!-- Empty state -->
            <div v-if="!list.length" class="rounded-2xl border border-slate-200 bg-white p-12 text-center text-slate-400">
                <User class="mx-auto h-12 w-12 opacity-30" />
                <h3 class="mt-3 text-base font-bold text-slate-700">Pegawai tidak ditemukan</h3>
                <p class="mt-1 text-xs text-slate-500">Coba ubah kata kunci pencarian atau filter status.</p>
            </div>

            <!-- Staff Table View -->
            <div v-else class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto mobile-cards">
                    <table class="data-grid w-full text-left text-sm">
                        <thead class="bg-slate-50/80 border-b border-slate-200">
                            <tr class="text-[11px] font-black uppercase tracking-wider text-slate-500">
                                <th class="px-5 py-3.5">Pegawai</th>
                                <th class="px-5 py-3.5">Email</th>
                                <th class="px-5 py-3.5">Jabatan / Role</th>
                                <th class="px-3 py-3.5">Tgl Masuk</th>
                                <th class="px-3 py-3.5">Tgl Keluar</th>
                                <th class="px-5 py-3.5 text-center">Status</th>
                                <th class="px-5 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="x in list" :key="x.id" class="transition-colors hover:bg-slate-50/70" :class="x.isActive ? '' : 'bg-slate-50/40'">
                                <td data-label="Pegawai" class="px-5 py-3.5">
                                    <div class="flex items-center gap-3">
                                        <div class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-[var(--primary)]/10 font-black text-sm text-[var(--primary)]">
                                            <img v-if="x.photoPath" :src="x.photoPath" class="h-full w-full object-cover" />
                                            <span v-else>{{ x.fullName?.charAt(0) }}</span>
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-sm">{{ x.fullName }}</p>
                                            <p class="text-xs font-semibold text-slate-400">@{{ x.username }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Email" class="max-w-[190px] break-all px-4 py-3.5 text-slate-600 font-medium text-xs">
                                    <div class="flex items-center gap-1.5">
                                        <Mail class="h-3.5 w-3.5 text-slate-400" />
                                        <span>{{ x.email || '-' }}</span>
                                    </div>
                                </td>
                                <td data-label="Jabatan / Role" class="px-5 py-3.5">
                                    <div class="inline-flex items-center gap-1.5">
                                        <Shield class="h-3.5 w-3.5 text-[var(--primary)]" />
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider bg-[var(--primary)]/10 text-[var(--primary)]">
                                            {{ roleName(x.role) }}
                                        </span>
                                    </div>
                                </td>
                                <td data-label="Tgl Masuk" class="whitespace-nowrap px-3 py-3.5 text-xs font-medium text-slate-600">{{ dateText(x.join_date) }}</td>
                                <td data-label="Tgl Keluar" class="whitespace-nowrap px-3 py-3.5 text-xs font-medium text-slate-600">{{ dateText(x.leave_date) }}</td>
                                <td data-label="Status" class="px-5 py-3.5 text-center">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold"
                                        :class="x.isActive ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full" :class="x.isActive ? 'bg-emerald-500' : 'bg-rose-500'" />
                                        {{ x.isActive ? 'Aktif' : 'Non-Aktif' }}
                                    </span>
                                </td>
                                <td data-label="Aksi" class="px-5 py-3.5 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <Link
                                            :href="`/dashboard/pegawai/${x.id}`"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:bg-slate-100"
                                        >
                                            <Eye class="h-3.5 w-3.5 text-slate-500" />
                                            <span>Detail</span>
                                        </Link>
                                        <button
                                            @click="remove(x.id)"
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                            title="Hapus Pegawai"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <DataPagination :data="staff" navigation-only />
        </main>
    </AppLayout>
</template>
