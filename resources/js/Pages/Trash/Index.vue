<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ArchiveRestore, Search, Trash2 } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import { liveSearch } from '@/Utils/liveSearch';

type TrashItem = { id: string; category: string; label: string; deleted_by_name: string; deleted_at: string; expires_at: string; purging_at: string | null };
const props = defineProps<{ items: { data: TrashItem[]; total: number; links: {url: string | null; label: string; active: boolean}[] }; search: string; serverNow: string }>();
const query = ref(props.search);
const busy = ref<string | null>(null);
const page = usePage();
const errors = computed(() => Object.values(page.props.errors || {}));
const find = () => router.get('/dashboard/trash', { search: query.value }, { preserveState: true, replace: true });
liveSearch(query, find);
const date = (value: string) => new Date(value.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const remaining = (item: TrashItem) => Math.max(0, Math.ceil((new Date(item.expires_at.replace(' ', 'T')).getTime() - new Date(props.serverNow).getTime()) / 86400000));
function restore(item: TrashItem) {
    busy.value = item.id;
    router.post(`/dashboard/trash/${item.id}/restore`, {}, { preserveScroll: true, onFinish: () => busy.value = null });
}
function remove(item: TrashItem) {
    if (!confirm(`Hapus permanen “${item.label}”? Data beserta lampirannya tidak dapat dipulihkan lagi.`)) return;
    busy.value = item.id;
    router.delete(`/dashboard/trash/${item.id}`, { preserveScroll: true, onFinish: () => busy.value = null });
}
</script>

<template>
    <Head title="Trash" />
    <AppLayout>
        <main class="trash-page mx-auto w-full max-w-7xl space-y-5 p-3 sm:p-5">
            <PageHeader title="Trash" description="Pulihkan data yang terhapus ke modul asalnya." section="Trash">
                <template #icon><Trash2 class="h-6 w-6" /></template>
            </PageHeader>
            <div class="trash-notice" role="note">
                Data disimpan selama <strong>30 hari sejak dihapus</strong>. Setelah itu, data dan lampirannya dihapus permanen secara otomatis.
            </div>
            <p v-for="(error, index) in errors" :key="index" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ error }}</p>
            <form class="flex flex-wrap items-center gap-3" role="search" @submit.prevent="find">
                <div class="relative min-w-0 flex-1">
                    <Search aria-hidden="true" class="absolute left-3 top-3.5 h-4 w-4 text-stone-500" />
                    <input v-model="query" type="search" aria-label="Cari di Trash" placeholder="Cari nama data atau jenis data…" class="trash-search" />
                </div>
                <button class="trash-action" type="submit">Cari</button>
                <span class="text-sm text-stone-500">{{ items.total }} data</span>
            </form>
            <DataPagination :data="items" summary-only />
            <section class="trash-list" aria-label="Data di Trash">
                <div v-if="!items.data.length" class="px-5 py-8 text-center md:py-16">
                    <Trash2 aria-hidden="true" class="mx-auto mb-2 h-7 w-7 text-stone-400 md:mb-4 md:h-9 md:w-9" />
                    <h2 class="font-serif text-lg font-bold md:text-xl">{{ search ? 'Data tidak ditemukan' : 'Trash masih kosong' }}</h2>
                    <p class="mt-1 text-sm text-stone-500 md:mt-2">{{ search ? 'Coba gunakan kata pencarian lain.' : 'Data yang dihapus akan ditampung di sini selama 30 hari.' }}</p>
                </div>
                <article v-for="item in items.data" :key="item.id" class="trash-row">
                    <div class="min-w-0 flex-1">
                        <span class="text-xs font-semibold uppercase tracking-wide text-[var(--primary)]">{{ item.category }}</span>
                        <h2 class="mt-1 break-words text-base font-semibold">{{ item.label }}</h2>
                        <p class="mt-2 break-words text-sm text-stone-500">Dihapus {{ date(item.deleted_at) }} oleh {{ item.deleted_by_name }}</p>
                        <p class="mt-1 text-sm text-stone-600">{{ item.purging_at ? 'Penghapusan permanen diproses · Dapat dicoba kembali' : remaining(item) ? `${remaining(item)} hari tersisa · Hapus otomatis ${date(item.expires_at)}` : 'Masa penyimpanan berakhir · Menunggu pembersihan otomatis' }}</p>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <button type="button" class="trash-action" :disabled="!!busy || !!item.purging_at || remaining(item) === 0" :aria-label="`Pulihkan ${item.label}`" @click="restore(item)"><ArchiveRestore class="h-4 w-4" />Pulihkan</button>
                        <button type="button" class="trash-action trash-delete" :disabled="!!busy" :aria-label="`Hapus permanen ${item.label}`" @click="remove(item)"><Trash2 class="h-4 w-4" />Hapus permanen</button>
                    </div>
                </article>
            </section>

        <DataPagination :data="items" navigation-only />
        </main>
    </AppLayout>
</template>

<style scoped>
.trash-page { color: var(--foreground); }
.trash-notice { border: 1px solid var(--border); border-radius: 14px; padding: 16px 18px; background: var(--secondary); font-size: 14px; line-height: 1.6; }
.trash-search { min-height: 44px; width: 100%; border: 1px solid var(--border); border-radius: 12px; background: var(--card); padding: 10px 12px 10px 36px; font-size: 14px; }
.trash-list { overflow: hidden; border: 1px solid var(--border); border-radius: 18px; background: var(--card); box-shadow: 0 4px 18px rgb(60 45 15 / 3%); }
.trash-row { display: flex; align-items: center; gap: 24px; padding: 22px; }
.trash-row + .trash-row { border-top: 1px solid var(--border); }
.trash-action { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; gap: 8px; border: 1px solid var(--border); border-radius: 10px; padding: 10px 14px; background: var(--card); font-size: 14px; }
.trash-action:hover { background: var(--secondary); }
.trash-action:disabled { cursor: not-allowed; opacity: .5; }
.trash-delete { color: #9f3030; }
.trash-search:focus-visible, .trash-action:focus-visible { outline: 2px solid var(--primary); outline-offset: 3px; }
@media (max-width: 767px) { .trash-row { align-items: stretch; flex-direction: column; gap: 16px; padding: 18px; } }
</style>
