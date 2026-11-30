<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';

type Pagination = { data?: unknown[]; total?: number; per_page?: number; current_page?: number; last_page?: number; from?: number | null; to?: number | null; prev_page_url?: string | null; next_page_url?: string | null; links?: {url: string | null; label: string; active: boolean}[] };
const props = withDefaults(defineProps<{ data: Pagination; summaryOnly?: boolean; navigationOnly?: boolean; ajax?: boolean; loading?: boolean }>(), { summaryOnly: false, navigationOnly: false, ajax: false, loading: false });
const emit = defineEmits<{ navigate: [page: number] }>();
const page = usePage();
const current = computed(() => Number(props.data.current_page || 1));
const last = computed(() => Math.max(1, Number(props.data.last_page || 1)));
const total = computed(() => Number(props.data.total || 0));
const start = computed(() => props.data.data?.length ? Number(props.data.from || 0) : 0);
const end = computed(() => props.data.data?.length ? Number(props.data.to || 0) : 0);
const numbers = computed(() => {
    const visible = new Set([1, last.value, current.value - 1, current.value, current.value + 1]);
    if (current.value < 3) [2, 3].forEach(n => visible.add(n));
    if (current.value > last.value - 2) [last.value - 2, last.value - 1].forEach(n => visible.add(n));
    const sorted = [...visible].filter(n => n >= 1 && n <= last.value).sort((a, b) => a - b);
    const result: (number | '…')[] = [];
    sorted.forEach((n, i) => { if (i && n - sorted[i - 1] > 1) result.push('…'); result.push(n); });
    return result;
});
function url(number: number): string {
    const supplied = props.data.links?.find(link => link.label === String(number))?.url;
    if (supplied) return supplied;
    const target = new URL(page.url, 'http://localhost');
    target.searchParams.set('page', String(number));
    return target.pathname + target.search + target.hash;
}
const format = (value: number) => new Intl.NumberFormat('id-ID').format(value);
function navigate(event: Event, number: number) { if (props.ajax) { event.preventDefault(); emit('navigate', number); } }
</script>

<template>
    <div class="data-pagination" :class="{ 'pagination-navigation': navigationOnly }">
        <p v-if="!navigationOnly" class="pagination-summary" role="status">Menampilkan <strong>{{ format(start) }}–{{ format(end) }}</strong> dari <strong>{{ format(total) }}</strong> data<span class="pagination-limit"> · 20 data per halaman</span></p>
        <nav v-if="!summaryOnly" aria-label="Navigasi halaman data" class="pagination-controls">
            <component :is="ajax ? 'button' : Link" v-if="current > 1" :href="ajax ? undefined : data.prev_page_url || url(current - 1)" :disabled="ajax && loading" class="page-button" aria-label="Halaman sebelumnya" @click="navigate($event, current - 1)"><ChevronLeft aria-hidden="true" class="h-4 w-4" /><span class="page-direction">Sebelumnya</span></component>
            <span v-else class="page-button page-disabled" aria-disabled="true" aria-label="Halaman sebelumnya"><ChevronLeft aria-hidden="true" class="h-4 w-4" /><span class="page-direction">Sebelumnya</span></span>
            <template v-for="(number, index) in numbers" :key="index">
                <span v-if="number === '…'" class="page-gap" aria-hidden="true">…</span>
                <span v-else-if="number === current" class="page-button page-active" aria-current="page" :aria-label="`Halaman ${number}`">{{ number }}</span>
                <component :is="ajax ? 'button' : Link" v-else :href="ajax ? undefined : url(number)" :disabled="ajax && loading" class="page-button" :aria-label="`Halaman ${number}`" @click="navigate($event, number)">{{ number }}</component>
            </template>
            <component :is="ajax ? 'button' : Link" v-if="current < last" :href="ajax ? undefined : data.next_page_url || url(current + 1)" :disabled="ajax && loading" class="page-button" aria-label="Halaman berikutnya" @click="navigate($event, current + 1)"><span class="page-direction">Berikutnya</span><ChevronRight aria-hidden="true" class="h-4 w-4" /></component>
            <span v-else class="page-button page-disabled" aria-disabled="true" aria-label="Halaman berikutnya"><span class="page-direction">Berikutnya</span><ChevronRight aria-hidden="true" class="h-4 w-4" /></span>
        </nav>
    </div>
</template>

<style scoped>
.data-pagination { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 0; color: var(--foreground); }
.pagination-summary { font-size: 14px; line-height: 1.6; color: #70675c; }
.pagination-summary strong { color: var(--foreground); font-weight: 600; }
.pagination-limit { white-space: nowrap; }
.pagination-navigation { justify-content: center; }
.pagination-controls { display: flex; max-width: 100%; flex-wrap: wrap; justify-content: center; align-items: center; gap: 8px; }
.page-button { display: inline-flex; min-width: 44px; min-height: 44px; align-items: center; justify-content: center; gap: 6px; padding: 8px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--card); font-size: 14px; font-weight: 600; }
a.page-button:hover { background: var(--secondary); border-color: var(--primary); }
.page-active { background: var(--primary); border-color: var(--primary); color: #2b210f; }
.page-disabled { opacity: .45; }
.page-gap { min-width: 12px; text-align: center; }
.page-button:focus-visible { outline: 2px solid var(--primary); outline-offset: 3px; }
@media (max-width: 480px) { .page-direction { display: none; } .page-button { padding: 8px; } .pagination-controls { gap: 6px; } .pagination-limit { display: block; } }
</style>
