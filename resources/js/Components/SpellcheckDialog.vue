<script setup lang="ts">
import { ref, watch } from "vue";
import { Loader2, SpellCheck, X } from "@lucide/vue";

type Issue = { word: string; suggestion: string; context: string; reason: string; page: number | null };

const props = defineProps<{ attachment: { id: string; fileName: string } | null }>();
const emit = defineEmits<{ close: [] }>();

const state = ref<"ask" | "loading" | "done" | "error">("ask");
const issues = ref<Issue[]>([]);
const message = ref("");

// Kembali ke tahap konfirmasi setiap kali lampiran lain dibuka.
watch(() => props.attachment?.id, () => { state.value = "ask"; issues.value = []; message.value = ""; });

async function run() {
    if (!props.attachment) return;
    state.value = "loading";
    try {
        const { data } = await window.axios.post(`/dashboard/attachments/${props.attachment.id}/spellcheck`);
        issues.value = data.issues;
        state.value = "done";
    } catch (error: any) {
        const body = error?.response?.data;
        message.value = body?.errors?.file?.[0] || body?.message || "Pemeriksaan gagal. Coba lagi beberapa saat.";
        state.value = "error";
    }
}

// Pecah kutipan di sekitar kata yang salah supaya kata itu bisa digarisbawahi.
function parts(issue: Issue) {
    const at = issue.context.indexOf(issue.word);
    return at < 0 ? [issue.context, "", ""] : [issue.context.slice(0, at), issue.word, issue.context.slice(at + issue.word.length)];
}
</script>

<template>
    <Teleport to="body">
        <div v-if="attachment" role="dialog" aria-modal="true" aria-labelledby="spell-title" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4" @keydown.esc="emit('close')">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-3xl border border-slate-200 bg-white p-6 text-[#1d1a15] shadow-xl">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 id="spell-title" class="flex items-center gap-2 font-black"><SpellCheck class="h-5 w-5 text-blue-600" /> Periksa salah ketik</h2>
                        <p class="mt-1 break-all text-sm text-slate-500">{{ attachment.fileName }}</p>
                    </div>
                    <button type="button" aria-label="Tutup" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" @click="emit('close')"><X class="h-5 w-5" /></button>
                </div>

                <div v-if="state === 'ask'" class="mt-5">
                    <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <b>Isi dokumen ini akan dikirim ke Gemini (Google)</b> untuk diperiksa. Pastikan dokumen boleh dikirim ke layanan luar. Setiap pemeriksaan dicatat di log aktivitas.
                    </p>
                    <button type="button" class="mt-4 rounded-xl bg-[var(--primary)] px-5 py-2.5 text-sm font-black text-white hover:opacity-90" @click="run">Kirim dan periksa</button>
                </div>

                <p v-else-if="state === 'loading'" class="mt-6 flex items-center gap-2 text-sm text-slate-600"><Loader2 class="h-4 w-4 animate-spin" /> Memeriksa dokumen, bisa sampai satu menit…</p>

                <div v-else-if="state === 'error'" class="mt-5">
                    <p class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-bold text-red-700">{{ message }}</p>
                    <button type="button" class="mt-3 rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold" @click="state = 'ask'">Kembali</button>
                </div>

                <div v-else class="mt-5">
                    <p v-if="!issues.length" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800">Tidak ditemukan salah ketik.</p>
                    <template v-else>
                        <p class="text-sm font-bold">{{ issues.length }} kemungkinan salah ketik</p>
                        <ul class="mt-3 space-y-3">
                            <li v-for="(issue, index) in issues" :key="index" class="rounded-xl border border-slate-200 p-3 text-sm">
                                <span v-if="issue.page" class="mr-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-600">Hal. {{ issue.page }}</span>
                                <span>{{ parts(issue)[0] }}<u class="decoration-red-500 decoration-wavy underline-offset-4 font-black text-red-600">{{ parts(issue)[1] }}</u>{{ parts(issue)[2] }}</span>
                                <p class="mt-1 text-slate-600">Saran: <b class="text-emerald-700">{{ issue.suggestion }}</b><span v-if="issue.reason"> · {{ issue.reason }}</span></p>
                            </li>
                        </ul>
                    </template>
                    <p class="mt-4 text-xs text-slate-500">Hasil AI adalah alat bantu dan bisa keliru atau melewatkan kesalahan. Tetap periksa dokumen secara manual sebelum ditandatangani.</p>
                </div>
            </div>
        </div>
    </Teleport>
</template>
