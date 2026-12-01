<script setup lang="ts">
import { nextTick, reactive, ref, useId, watch } from "vue";
import { Languages, X } from "@lucide/vue";
import type { DocTranslations } from "@/Utils/documentLanguage";

/**
 * Saat dokumen akan dicetak atau diunduh dalam English dan masih ada isian bebas (judul, deskripsi, catatan, syarat)
 * yang berbahasa Indonesia: tanya dulu apakah ingin mengisi terjemahannya. "Ya" membuka formulir bagian yang belum
 * diterjemahkan, "Tidak" melanjutkan dengan teks asli. Terjemahan hanya dipakai untuk proses ini dan tidak disimpan.
 */
const props = defineProps<{ open: boolean; texts: string[]; action: "cetak" | "unduh" }>();
const emit = defineEmits<{ proceed: [translations: DocTranslations]; cancel: [] }>();

const uid = useId();
const confirmDialog = ref<HTMLDialogElement>();
const formDialog = ref<HTMLDialogElement>();
const yesButton = ref<HTMLButtonElement>();
const drafts = reactive<Record<string, string>>({});
const step = ref<"confirm" | "form">("confirm");

watch(() => props.open, async (open) => {
    if (!open) { confirmDialog.value?.close(); formDialog.value?.close(); return; }
    step.value = "confirm";
    for (const key of Object.keys(drafts)) delete drafts[key];
    await nextTick();
    if (!confirmDialog.value?.open) confirmDialog.value?.showModal();
    yesButton.value?.focus();
}, { immediate: true });

const startForm = async () => {
    confirmDialog.value?.close();
    step.value = "form";
    await nextTick();
    formDialog.value?.showModal();
};
const proceed = (withTranslations: boolean) => {
    const result: DocTranslations = {};
    if (withTranslations) for (const text of props.texts) if ((drafts[text] || "").trim()) result[text] = drafts[text].trim();
    emit("proceed", result);
};
const filled = () => props.texts.filter((text) => (drafts[text] || "").trim()).length;
</script>

<template>
    <dialog ref="confirmDialog" :aria-labelledby="`${uid}-prompt-title`" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/50" @cancel.prevent="emit('cancel')">
        <div class="p-5">
            <div class="flex items-start gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#FBF1D9] text-[#806329]"><Languages class="h-5 w-5" aria-hidden="true" /></span>
                <div>
                    <h2 :id="`${uid}-prompt-title`" class="text-lg font-black">Masih ada yang belum diterjemahkan</h2>
                    <p class="mt-2 text-sm leading-6 text-stone-600">Ada {{ texts.length }} isian dokumen (judul, deskripsi item, catatan, atau syarat) yang masih berbahasa Indonesia. Label tetap seperti judul kolom dan total sudah otomatis berbahasa English. Isi terjemahan sekarang?</p>
                </div>
            </div>
        </div>
        <footer class="flex flex-wrap justify-end gap-3 border-t border-[#e9decd] p-4">
            <button type="button" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold" @click="emit('cancel')">Batal</button>
            <button type="button" class="min-h-11 rounded-xl border border-[#c8ad7f] bg-white px-4 text-sm font-bold text-[#806329]" @click="proceed(false)">Tidak, {{ action }} apa adanya</button>
            <button ref="yesButton" type="button" class="min-h-11 rounded-xl bg-[#C99A3D] px-5 text-sm font-bold text-white hover:brightness-105" @click="startForm">Ya, isi terjemahan</button>
        </footer>
    </dialog>

    <dialog ref="formDialog" :aria-labelledby="`${uid}-form-title`" class="m-auto max-h-[88dvh] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/50" @cancel.prevent="emit('cancel')">
        <form v-if="step === 'form'" @submit.prevent="proceed(true)">
            <header class="sticky top-0 z-10 flex items-start justify-between gap-3 border-b border-[#e9decd] bg-[#fffcf6] p-5">
                <div>
                    <h2 :id="`${uid}-form-title`" class="text-lg font-black">Terjemahan English</h2>
                    <p class="mt-1 text-sm text-stone-600">Isi bagian yang ingin diterjemahkan. Yang dikosongkan tetap tampil berbahasa Indonesia. Terjemahan hanya dipakai untuk {{ action }} ini dan tidak disimpan.</p>
                </div>
                <button type="button" aria-label="Batal" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border bg-white" @click="emit('cancel')"><X class="h-5 w-5" aria-hidden="true" /></button>
            </header>
            <ul class="space-y-4 p-5">
                <li v-for="(text, index) in texts" :key="text" class="rounded-xl border border-[#e9decd] bg-white p-3">
                    <p class="text-[11px] font-black uppercase tracking-wider text-stone-500">Teks Indonesia {{ index + 1 }}</p>
                    <p class="mt-1 whitespace-pre-line text-sm text-stone-700">{{ text }}</p>
                    <label class="mt-3 block text-[11px] font-black uppercase tracking-wider text-stone-500">Terjemahan English
                        <textarea v-model="drafts[text]" :rows="Math.min(8, Math.max(2, text.split('\n').length + 1))" class="mt-1 block w-full rounded-xl border border-[#d9c9aa] bg-white px-3 py-2 text-sm font-normal normal-case tracking-normal text-stone-800 focus:border-[#806329] focus:outline-none focus:ring-2 focus:ring-[#c8ad7f]/40"></textarea>
                    </label>
                </li>
            </ul>
            <footer class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t border-[#e9decd] bg-[#fffcf6] p-4">
                <span class="text-xs text-stone-500">{{ filled() }} dari {{ texts.length }} terisi</span>
                <div class="flex flex-wrap gap-3">
                    <button type="button" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold" @click="emit('cancel')">Batal</button>
                    <button type="submit" class="min-h-11 rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white hover:bg-emerald-800">Lanjutkan {{ action }}</button>
                </div>
            </footer>
        </form>
    </dialog>
</template>
