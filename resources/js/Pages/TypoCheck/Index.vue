<script setup lang="ts">
import { ref } from "vue";
import { Head } from "@inertiajs/vue3";
import { Loader2, SpellCheck } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";

type Issue = { word: string; suggestion: string; context: string; reason: string; page: number | null };

const file = ref<File | null>(null);
const state = ref<"idle" | "loading" | "done" | "error">("idle");
const issues = ref<Issue[]>([]);
const message = ref("");

async function run() {
    if (!file.value) return;
    state.value = "loading";
    const body = new FormData();
    body.append("file", file.value);
    try {
        const { data } = await window.axios.post("/dashboard/cek-typo", body);
        issues.value = data.issues;
        state.value = "done";
    } catch (error: any) {
        const res = error?.response?.data;
        message.value = res?.errors?.file?.[0] || res?.message || "Pemeriksaan gagal. Coba lagi beberapa saat.";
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
    <Head title="Cek Typo" />
    <AppLayout>
        <main class="mx-auto max-w-3xl space-y-6 p-3 sm:p-5">
            <PageHeader title="Cek Typo" section="Operasional / Cek Typo" description="Periksa salah ketik dokumen sebelum dikirim ke client.">
                <template #icon><SpellCheck class="h-6 w-6" /></template>
            </PageHeader>

            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <b>Isi dokumen akan dikirim ke Gemini (Google)</b> untuk diperiksa. Pastikan dokumen boleh dikirim ke layanan luar. Berkas tidak disimpan di server, tetapi setiap pemeriksaan dicatat di log aktivitas.
                </p>
                <label class="mt-4 block text-sm font-bold">Berkas PDF atau Word (.docx), maksimal 15 MB
                    <input type="file" accept=".pdf,.docx" class="mt-2 block w-full rounded-xl border border-slate-200 bg-white p-2 text-sm" @change="file = ($event.target as HTMLInputElement).files?.[0] ?? null; state = 'idle'" />
                </label>
                <button type="button" :disabled="!file || state === 'loading'" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[var(--primary)] px-5 py-2.5 text-sm font-black text-white hover:opacity-90 disabled:opacity-50" @click="run">
                    <Loader2 v-if="state === 'loading'" class="h-4 w-4 animate-spin" /> Kirim dan periksa
                </button>
                <p v-if="state === 'loading'" class="mt-3 text-sm text-slate-600">Memeriksa dokumen, bisa sampai satu menit…</p>
            </section>

            <section v-if="state === 'error'" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-bold text-red-700">{{ message }}</section>

            <section v-if="state === 'done'" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <p v-if="!issues.length" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800">Tidak ditemukan salah ketik.</p>
                <template v-else>
                    <p class="text-sm font-bold">{{ issues.length }} kemungkinan salah ketik</p>
                    <ul class="mt-3 space-y-3">
                        <li v-for="(issue, index) in issues" :key="index" class="rounded-xl border border-slate-200 p-3 text-sm">
                            <span v-if="issue.page" class="mr-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-600">Hal. {{ issue.page }}</span>
                            <span>{{ parts(issue)[0] }}<u class="font-black text-red-600 decoration-red-500 decoration-wavy underline-offset-4">{{ parts(issue)[1] }}</u>{{ parts(issue)[2] }}</span>
                            <p class="mt-1 text-slate-600">Saran: <b class="text-emerald-700">{{ issue.suggestion }}</b><span v-if="issue.reason"> · {{ issue.reason }}</span></p>
                        </li>
                    </ul>
                </template>
                <p class="mt-4 text-xs text-slate-500">Hasil AI adalah alat bantu dan bisa keliru atau melewatkan kesalahan. Tetap periksa dokumen secara manual sebelum dikirim.</p>
            </section>
        </main>
    </AppLayout>
</template>
