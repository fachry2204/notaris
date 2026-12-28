<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { CalendarDays, ChevronLeft, ChevronRight, RefreshCw, X } from "@lucide/vue";

const page = usePage<any>();
const isManager = computed(() => ["ADMINISTRATOR", "PIMPINAN"].includes(page.props.auth?.user?.role ?? page.props.user?.role));
const open = ref(false);
const today = new Date();
const year = ref(today.getFullYear());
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

const byDate = computed(() => Object.fromEntries(holidays.value.map((h) => [String(h.date).slice(0, 10), h])));
const key = (m: number, d: number) => `${year.value}-${String(m + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
// 12 bulan sekaligus; Senin = kolom pertama.
const months = computed(() => Array.from({ length: 12 }, (_, m) => {
    const lead = (new Date(year.value, m, 1).getDay() + 6) % 7;
    const days = new Date(year.value, m + 1, 0).getDate();
    return { m, name: new Date(year.value, m, 1).toLocaleDateString("id-ID", { month: "long" }), cells: [...Array(lead).fill(null), ...Array.from({ length: days }, (_, k) => k + 1)] };
}));
const isToday = (m: number, d: number) => today.getFullYear() === year.value && today.getMonth() === m && today.getDate() === d;
const label = (iso: string) => new Date(iso.slice(0, 10) + "T00:00:00").toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long" });
const act = (fn: () => void) => fn();
// Ubah libur manual: formulir muncul di baris yang sama.
const editing = ref<any>(null);
const beginEdit = (h: any) => (editing.value = { id: h.id, date: String(h.date).slice(0, 10), name: h.name, type: h.type });
const saveEdit = () => router.post(`/dashboard/kalender-libur/${editing.value.id}/ubah`, editing.value, { preserveScroll: true, preserveState: true, onSuccess: () => { editing.value = null; load(); } });
const editError = computed(() => (page.props.errors as any)?.date || (page.props.errors as any)?.name);
// Klik tanggal (admin/pimpinan): pilih Masuk atau Libur, wajib beri alasan.
const picked = ref<{ date: string; status: "" | "work" | "off"; reason: string } | null>(null);
const pick = (date: string) => { if (isManager.value) picked.value = { date, status: "", reason: "" }; };
const typeLabel = (t: string) => ({ joint: "Cuti bersama", work: "Masuk kerja", office: "Libur kantor" } as Record<string, string>)[t] ?? "Libur nasional";
const typeColor = (t: string) => ({ joint: "bg-amber-100 text-amber-800", work: "bg-emerald-100 text-emerald-800", office: "bg-violet-100 text-violet-700" } as Record<string, string>)[t] ?? "bg-rose-100 text-rose-700";
const pickedRow = computed(() => (picked.value ? byDate.value[picked.value.date] : undefined));
const saveDay = () => picked.value && router.post("/dashboard/kalender-libur/atur", picked.value, { preserveScroll: true, preserveState: true, onSuccess: () => { picked.value = null; load(); } });
const dayError = computed(() => (page.props.errors as any)?.reason || (page.props.errors as any)?.date);
const post = (url: string, data: any = {}) => router.post(url, data, { preserveScroll: true, preserveState: true, onSuccess: load });
</script>

<template>
    <button type="button" class="grid h-10 w-10 place-items-center rounded-xl bg-amber-50 text-amber-600 transition hover:bg-amber-100" title="Kalender libur nasional" aria-label="Buka kalender libur nasional dan cuti bersama" @click="open = true">
        <CalendarDays class="h-5 w-5" />
    </button>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-[120] grid place-items-center bg-stone-950/60 p-4" style="grid-template-columns: minmax(0, 1fr)" @click.self="open = false">
            <div role="dialog" aria-modal="true" aria-label="Kalender libur nasional" class="w-full max-w-4xl overflow-y-auto rounded-3xl bg-white p-5 text-stone-900 shadow-2xl" style="max-height: calc(100dvh - 32px)">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-serif text-xl font-bold">Kalender Libur</h2>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-lg hover:bg-stone-100" aria-label="Tutup" @click="open = false"><X class="h-5 w-5" /></button>
                </div>
                <div class="mt-3 flex items-center justify-between">
                    <button type="button" class="inline-flex h-9 items-center gap-1 rounded-lg border border-amber-200 px-3 text-sm font-bold hover:bg-amber-50" aria-label="Tahun sebelumnya" @click="year--"><ChevronLeft class="h-4 w-4" />{{ year - 1 }}</button>
                    <p class="font-serif text-xl font-bold">{{ year }}</p>
                    <button type="button" class="inline-flex h-9 items-center gap-1 rounded-lg border border-amber-200 px-3 text-sm font-bold hover:bg-amber-50" aria-label="Tahun berikutnya" @click="year++">{{ year + 1 }}<ChevronRight class="h-4 w-4" /></button>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <section v-for="mo in months" :key="mo.m" class="rounded-xl border border-amber-100 p-2" :aria-label="`${mo.name} ${year}`">
                        <h3 class="mb-1 text-center text-sm font-bold capitalize">{{ mo.name }}</h3>
                        <div class="grid grid-cols-7 gap-0.5 text-center text-[10px] font-bold text-stone-400"><span v-for="(d, i) in ['S', 'S', 'R', 'K', 'J', 'S', 'M']" :key="`h${i}`">{{ d }}</span></div>
                        <div class="mt-0.5 grid grid-cols-7 gap-0.5 text-center text-[11px]">
                            <template v-for="(d, i) in mo.cells" :key="i">
                                <span v-if="d === null" />
                                <span v-else class="group relative grid aspect-square place-items-center rounded font-semibold" :class="[byDate[key(mo.m, d)] ? typeColor(byDate[key(mo.m, d)].type) : (i % 7 >= 5 ? 'text-rose-400' : ''), isToday(mo.m, d) ? 'ring-2 ring-amber-500' : '', isManager ? 'cursor-pointer hover:ring-2 hover:ring-amber-300' : byDate[key(mo.m, d)] ? 'cursor-help' : '', picked?.date === key(mo.m, d) ? 'ring-2 ring-stone-900' : '']" :tabindex="isManager || byDate[key(mo.m, d)] ? 0 : undefined" :role="isManager ? 'button' : undefined" :aria-label="isManager ? `Atur tanggal ${d} ${mo.name}` : undefined" @click="pick(key(mo.m, d))" @keydown.enter="pick(key(mo.m, d))">
                                    {{ d }}
                                    <span v-if="byDate[key(mo.m, d)]" role="tooltip" class="pointer-events-none absolute top-full z-10 mt-1 hidden w-max max-w-[170px] rounded-lg bg-stone-900 px-2.5 py-1.5 text-left text-xs font-semibold leading-snug text-white shadow-lg group-hover:block group-focus:block" :class="i % 7 < 2 ? 'left-0' : i % 7 > 4 ? 'right-0' : 'left-1/2 -translate-x-1/2'">
                                        {{ byDate[key(mo.m, d)].name }}<br /><span class="font-normal text-amber-200">{{ typeLabel(byDate[key(mo.m, d)].type) }}</span>
                                    </span>
                                </span>
                            </template>
                        </div>
                    </section>
                </div>
                <div class="mt-3 flex flex-wrap gap-3 text-xs text-stone-600">
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-rose-200" /> Libur nasional</span>
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-amber-200" /> Cuti bersama</span>
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-violet-200" /> Libur kantor</span>
                    <span class="flex items-center gap-1"><i class="h-3 w-3 rounded bg-emerald-200" /> Masuk (walau tanggal merah)</span>
                </div>
                <form v-if="picked" class="mt-3 rounded-xl border border-amber-300 bg-amber-50/60 p-3" aria-label="Atur tanggal" @submit.prevent="saveDay">
                    <p class="text-sm font-bold">{{ label(picked.date) }}<span v-if="pickedRow" class="font-normal text-stone-600"> · sekarang: {{ pickedRow.name }} ({{ typeLabel(pickedRow.type) }})</span></p>
                    <p v-if="pickedRow?.reason" class="text-xs text-stone-500">Alasan sebelumnya: {{ pickedRow.reason }}</p>
                    <div class="mt-2 flex gap-2">
                        <button type="button" class="rounded-lg border px-4 py-1.5 text-sm font-bold" :class="picked.status === 'work' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-emerald-300 text-emerald-800'" :disabled="pickedRow?.type === 'work'" @click="picked.status = 'work'">Masuk</button>
                        <button type="button" class="rounded-lg border px-4 py-1.5 text-sm font-bold" :class="picked.status === 'off' ? 'border-rose-600 bg-rose-600 text-white' : 'border-rose-300 text-rose-700'" :disabled="!!pickedRow && pickedRow.type !== 'work'" @click="picked.status = 'off'">Libur</button>
                    </div>
                    <textarea v-model="picked.reason" required maxlength="500" rows="2" aria-label="Alasan" placeholder="Alasan (wajib)" class="mt-2 w-full rounded-lg border border-amber-200 px-2 py-1.5 text-sm" />
                    <p v-if="dayError" class="text-xs font-semibold text-rose-700">{{ dayError }}</p>
                    <div class="mt-2 flex justify-end gap-2"><button type="button" class="rounded-lg border px-3 py-1 text-xs font-bold" @click="picked = null">Batal</button><button class="rounded-lg bg-amber-500 px-3 py-1 text-xs font-bold text-white disabled:opacity-50" :disabled="!picked.status">Simpan</button></div>
                </form>
                <p v-else-if="isManager" class="mt-2 text-xs text-stone-500">Klik tanggal untuk menetapkan Masuk atau Libur.</p>
                <p v-if="loading" class="mt-3 text-sm text-stone-500">Memuat…</p>
                <p v-else-if="failed" class="mt-3 text-sm font-semibold text-rose-700">Kalender gagal dimuat.</p>
                <ul v-else class="mt-3 grid gap-1.5 text-sm sm:grid-cols-2">
                    <li v-for="h in holidays" :key="h.id" class="rounded-lg bg-stone-50 px-3 py-2">
                        <form v-if="editing && editing.id === h.id" class="grid grid-cols-2 gap-2" @submit.prevent="saveEdit">
                            <input v-model="editing.date" type="date" required class="rounded-lg border border-amber-200 px-2 py-1.5 text-sm" aria-label="Tanggal libur" />
                            <select v-model="editing.type" class="rounded-lg border border-amber-200 px-2 py-1.5 text-sm" aria-label="Jenis libur"><option value="national">Libur nasional</option><option value="joint">Cuti bersama</option></select>
                            <input v-model="editing.name" required maxlength="200" class="col-span-2 rounded-lg border border-amber-200 px-2 py-1.5 text-sm" aria-label="Nama libur" />
                            <p v-if="editError" class="col-span-2 text-xs font-semibold text-rose-700">{{ editError }}</p>
                            <div class="col-span-2 flex justify-end gap-2"><button type="button" class="rounded-lg border px-3 py-1 text-xs font-bold" @click="editing = null">Batal</button><button class="rounded-lg bg-amber-500 px-3 py-1 text-xs font-bold text-white">Simpan</button></div>
                        </form>
                        <div v-else class="flex items-start justify-between gap-2">
                            <span><b>{{ label(h.date) }}</b><br />{{ h.name }} <em class="text-xs text-stone-500">({{ typeLabel(h.type).toLowerCase() }}<template v-if="h.source === 'manual'">, manual</template>)</em><template v-if="h.reason"><br /><span class="text-xs text-stone-500">Alasan: {{ h.reason }}</span></template></span>
                            <span v-if="isManager && h.source === 'manual'" class="flex shrink-0 gap-3">
                                <button v-if="h.type !== 'work' && h.type !== 'office'" type="button" class="text-xs font-bold text-amber-700" @click="beginEdit(h)">Ubah</button>
                                <button type="button" class="text-xs font-bold text-rose-600" @click="post(`/dashboard/kalender-libur/${h.id}/hapus`)">Hapus</button>
                            </span>
                        </div>
                    </li>
                    <li v-if="!holidays.length" class="text-stone-500 sm:col-span-2">Belum ada data libur untuk {{ year }}. Admin dapat menekan "Perbarui sekarang" atau menambah manual.</li>
                </ul>
                <p class="mt-3 text-xs text-stone-500">Libur nasional, cuti bersama, dan libur kantor dianggap masuk untuk absensi dan payroll: tidak ada potongan tidak masuk. Tanggal yang ditetapkan Masuk tetap hari kerja (ada potongan bila tidak hadir). Sabtu dan Minggu bukan hari kerja kecuali ditetapkan Masuk. Data diperbarui otomatis<span v-if="lastSync">, terakhir {{ lastSync }}</span>.</p>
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
