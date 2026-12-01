<script setup lang="ts">
import { computed, reactive } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { Languages, LoaderCircle, Sparkles } from "@lucide/vue";

/**
 * Terjemahan English untuk isian bebas dokumen (judul, deskripsi item, catatan, syarat). Cetak English menerjemahkannya
 * otomatis lewat Gemini; bila gagal atau belum aktif, terjemahan dapat diisi manual di sini. Teks yang belum
 * diterjemahkan ditandai merah dan tampil dalam bahasa Indonesia pada dokumen English.
 */
type Row = { source: string; translation: string | null; origin: string | null };
const props = defineProps<{ type: "quotation" | "invoice"; documentId: string; rows: Row[]; aiEnabled: boolean }>();

const drafts = reactive<Record<string, string>>({});
const busy = reactive<Record<string, boolean>>({});
const auto = reactive({ running: false });
const page = usePage();
const error = computed(() => ((page.props.errors || {}) as Record<string, string>).translation || "");
const missing = computed(() => props.rows.filter((row) => !row.translation).length);
const value = (row: Row) => drafts[row.source] ?? row.translation ?? "";
const changed = (row: Row) => (drafts[row.source] ?? row.translation ?? "").trim() !== (row.translation ?? "").trim();

const save = (row: Row) => {
    busy[row.source] = true;
    router.post("/dashboard/terjemahan", { source: row.source, translation: value(row) }, {
        preserveScroll: true,
        onSuccess: () => { delete drafts[row.source]; },
        onFinish: () => { busy[row.source] = false; },
    });
};
const translateAuto = () => {
    auto.running = true;
    router.post("/dashboard/terjemahan/otomatis", { type: props.type, id: props.documentId }, { preserveScroll: true, onFinish: () => { auto.running = false; } });
};
</script>

<template>
    <section v-if="rows.length" class="rounded-2xl border border-slate-200 bg-white p-5" aria-labelledby="doc-translation-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 id="doc-translation-title" class="flex items-center gap-2 font-black"><Languages class="h-4 w-4 text-[#A9802F]" aria-hidden="true" />Terjemahan English</h2>
                <p class="mt-1 text-xs text-slate-500">Dipakai saat dokumen dicetak atau diunduh dalam English.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="missing ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'">{{ missing ? `${missing} belum diterjemahkan` : "Semua sudah diterjemahkan" }}</span>
                <button v-if="missing && aiEnabled" type="button" :disabled="auto.running" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#c8ad7f] bg-white px-3 text-xs font-bold text-[#806329] disabled:opacity-60" @click="translateAuto">
                    <LoaderCircle v-if="auto.running" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" /><Sparkles v-else class="h-3.5 w-3.5" aria-hidden="true" />{{ auto.running ? "Menerjemahkan..." : "Terjemahkan otomatis" }}
                </button>
            </div>
        </div>
        <p v-if="error" role="alert" class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">{{ error }} Isi terjemahan secara manual di bawah.</p>
        <p v-else-if="missing && !aiEnabled" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Terjemahan otomatis belum aktif (Pengaturan → API Gemini). Isi terjemahan secara manual di bawah.</p>
        <details class="group mt-4" :open="missing > 0">
        <summary class="cursor-pointer text-sm font-bold text-[#806329] marker:text-[#c8ad7f]">{{ rows.length }} teks pada dokumen ini</summary>
        <ul class="mt-3 space-y-4">
            <li v-for="row in rows" :key="row.source" class="rounded-xl border p-3" :class="row.translation ? 'border-slate-200' : 'border-rose-200 bg-rose-50/40'">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-black uppercase tracking-wider text-slate-500">Teks Indonesia</p>
                    <span class="text-[11px] font-bold" :class="row.translation ? 'text-emerald-700' : 'text-rose-700'">{{ row.translation ? (row.origin === 'manual' ? 'Manual' : 'Otomatis') : 'Belum diterjemahkan' }}</span>
                </div>
                <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ row.source }}</p>
                <label class="mt-3 block text-[11px] font-black uppercase tracking-wider text-slate-500">Terjemahan English
                    <textarea :value="value(row)" rows="3" class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal normal-case tracking-normal text-slate-800 focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20" @input="drafts[row.source] = ($event.target as HTMLTextAreaElement).value"></textarea>
                </label>
                <div class="mt-2 flex justify-end">
                    <button type="button" :disabled="busy[row.source] || !changed(row)" class="h-9 rounded-lg bg-[#C99A3D] px-4 text-xs font-bold text-white hover:brightness-105 disabled:opacity-50" @click="save(row)">{{ busy[row.source] ? "Menyimpan..." : "Simpan terjemahan" }}</button>
                </div>
            </li>
        </ul>
        </details>
    </section>
</template>
