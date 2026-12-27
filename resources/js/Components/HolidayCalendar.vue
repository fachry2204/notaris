<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { CalendarDays, ChevronLeft, ChevronRight, RefreshCw, X } from "@lucide/vue";

const page = usePage<any>();
const isManager = computed(() => ["ADMINISTRATOR", "PIMPINAN"].includes(page.props.auth?.user?.role ?? page.props.user?.role));
const open = ref(false);
const today = new Date();
const year = ref(today.getFullYear());
const month = ref(today.getMonth());
const holidays = ref<any[]>([]);
const lastSync = ref<string | null>(null);
const loading = ref(false);
const failed = ref(false);
const add = ref({ date: "", name: "", type: "national" });
const syncError = computed(() => (page.props.errors as any)?.sync);

const load = async () => {
    loading.value = true; failed.value = false;
    try {
        const r = await fetch(`/dashboard/kalender-libur?year=${year.value}`, { headers: { Accept: "application/json" }, credentials: "same-origin" });
        if (!r.ok) throw new Error();
        const d = await r.json();
        holidays.value = d.holidays; lastSync.value = d.last_sync;
    } catch { failed.value = true; } finally { loading.value = false; }
};
watch(open, (v) => v && load());
watch(year, load);

const monthName = computed(() => new Date(year.value, month.value, 1).toLocaleDateString("id-ID", { month: "long", year: "numeric" }));
const byDate = computed(() => Object.fromEntries(holidays.value.map((h) => [String(h.date).slice(0, 10), h])));
const key = (d: number) => `${year.value}-${String(month.value + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
const cells = computed(() => {
    const lead = (new Date(year.value, month.value, 1).getDay() + 6) % 7; // Senin = kolom pertama
    const days = new Date(year.value, month.value + 1, 0).getDate();
    return [...Array(lead).fill(null), ...Array.from({ length: days }, (_, i) => i + 1)];
});
const monthList = computed(() => holidays.value.filter((h) => String(h.date).startsWith(`${year.value}-${String(month.value + 1).padStart(2, "0")}`)));
const move = (step: number) => {
    const d = new Date(year.value, month.value + step, 1);
    year.value = d.getFullYear(); month.value = d.getMonth();
};
const isToday = (d: number) => today.getFullYear() === year.value && today.getMonth() === month.value && today.getDate() === d;
const label = (iso: string) => new Date(iso.slice(0, 10) + "T00:00:00").toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long" });
const act = (fn: () => void) => fn();
const post = (url: string, data: any = {}) => router.post(url, data, { preserveScroll: true, preserveState: true, onSuccess: load });
</script>

<template>
    <button type="button" class="grid h-10 w-10 place-items-center rounded-xl bg-amber-50 text-amber-600 transition hover:bg-amber-100" title="Kalender libur nasional" aria-label="Buka kalender libur nasional dan cuti bersama" @click="open = true">
        <CalendarDays class="h-5 w-5" />
    </button>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-[120] grid place-items-center bg-stone-950/60 p-4" style="grid-template-columns: minmax(0, 1fr)" @click.self="open = false">
            <div role="dialog" aria-modal="true" aria-label="Kalender libur nasional" class="w-full max-w-md overflow-y-auto rounded-3xl bg-white p-5 text-stone-900 shadow-2xl" style="max-height: calc(100dvh - 32px)">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-serif text-xl font-bold">Kalender Libur</h2>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-lg hover:bg-stone-100" aria-label="Tutup" @click="open = false"><X class="h-5 w-5" /></button>
                </div>
                <div class="mt-3 flex items-center justify-between">
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-lg border border-amber-200 hover:bg-amber-50" aria-label="Bulan sebelumnya" @click="move(-1)"><ChevronLeft class="h-4 w-4" /></button>
                    <p class="font-bold capitalize">{{ monthName }}</p>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-lg border border-amber-200 hover:bg-amber-50" aria-label="Bulan berikutnya" @click="move(1)"><ChevronRight class="h-4 w-4" /></button>
                </div>
                <div class="mt-3 grid grid-cols-7 gap-1 text-center text-xs font-bold text-stone-500">
                    <span v-for="d in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="d">{{ d }}</span>
                </div>
                <div class="mt-1 grid grid-cols-7 gap-1 text-center text-sm">
                    <template v-for="(d, i) in cells" :key="i">
                        <span v-if="d === null" />
                        <span v-else class="grid aspect-square place-items-center rounded-lg font-semibold" :class="[byDate[key(d)] ? (byDate[key(d)].type === 'joint' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700') : (i % 7 >= 5 ? 'text-rose-400' : ''), isToday(d) ? 'ring-2 ring-amber-500' : '']" :title="byDate[key(d)]?.name">{{ d }}</span>
                    </template>
                </div>
                <div class="mt-3 flex flex-wrap gap-3 text-xs text-stone-600">
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-rose-200" /> Libur nasional</span>
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-amber-200" /> Cuti bersama</span>
                </div>
                <p v-if="loading" class="mt-3 text-sm text-stone-500">Memuat…</p>
                <p v-else-if="failed" class="mt-3 text-sm font-semibold text-rose-700">Kalender gagal dimuat.</p>
                <ul v-else class="mt-3 space-y-1.5 text-sm">
                    <li v-for="h in monthList" :key="h.id" class="flex items-start justify-between gap-2 rounded-lg bg-stone-50 px-3 py-2">
                        <span><b>{{ label(h.date) }}</b><br />{{ h.name }} <em class="text-xs text-stone-500">({{ h.type === 'joint' ? 'cuti bersama' : 'libur nasional' }})</em></span>
                        <button v-if="isManager" type="button" class="text-xs font-bold text-rose-600" @click="post(`/dashboard/kalender-libur/${h.id}/hapus`)">Hapus</button>
                    </li>
                    <li v-if="!monthList.length" class="text-stone-500">Tidak ada libur di bulan ini.</li>
                </ul>
                <p class="mt-3 text-xs text-stone-500">Hari libur dianggap masuk untuk absensi dan payroll. Diperbarui otomatis seminggu sekali<span v-if="lastSync">, terakhir {{ lastSync }}</span>.</p>
                <div v-if="isManager" class="mt-3 space-y-2 border-t border-amber-100 pt-3">
                    <button type="button" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-50" @click="post('/dashboard/kalender-libur/sinkron')"><RefreshCw class="h-3.5 w-3.5" /> Perbarui sekarang</button>
                    <p v-if="syncError" class="text-xs font-semibold text-rose-700">{{ syncError }}</p>
                    <form class="grid grid-cols-2 gap-2" @submit.prevent="act(() => { post('/dashboard/kalender-libur', add); add = { date: '', name: '', type: 'national' }; })">
                        <input v-model="add.date" type="date" required class="rounded-lg border border-amber-200 px-2 py-1.5 text-sm" aria-label="Tanggal libur" />
                        <select v-model="add.type" class="rounded-lg border border-amber-200 px-2 py-1.5 text-sm" aria-label="Jenis libur"><option value="national">Libur nasional</option><option value="joint">Cuti bersama</option></select>
                        <input v-model="add.name" required maxlength="200" placeholder="Nama libur" class="col-span-2 rounded-lg border border-amber-200 px-2 py-1.5 text-sm" />
                        <button class="col-span-2 rounded-lg bg-amber-500 px-3 py-1.5 text-sm font-bold text-white hover:bg-amber-600">Tambah libur manual</button>
                    </form>
                </div>
            </div>
        </div>
    </Teleport>
</template>
