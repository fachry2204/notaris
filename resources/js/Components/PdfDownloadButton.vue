<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { Download, LoaderCircle, X } from '@lucide/vue';
import { downloadPrintPdf } from '@/Utils/downloadPrintPdf';
import { DOC_LANGUAGES, saveTemporaryTranslations, withDocLang, type DocLang, type DocTranslations } from '@/Utils/documentLanguage';
import EnglishTranslationPrompt from '@/Components/EnglishTranslationPrompt.vue';

const props = defineProps<{ printUrl: string; defaultFilename: string; texts?: string[] }>();
const dialog = ref<HTMLDialogElement>();
const input = ref<HTMLInputElement>();
const filename = ref('');
const busy = ref(false);
const lang = ref<DocLang>('id');
const error = ref('');
const prompting = ref(false);
const translations = ref<DocTranslations>({});
// Memilih English langsung menanyakan terjemahan isian dokumen yang masih berbahasa Indonesia.
watch(lang, (value) => {
    translations.value = {};
    if (value === 'en' && props.texts?.length) prompting.value = true;
});
const proceedTranslation = (result: DocTranslations) => { translations.value = result; prompting.value = false; };
const cancelTranslation = () => { prompting.value = false; lang.value = 'id'; };
async function open() {
    filename.value = props.defaultFilename;
    lang.value = 'id'; // selalu mulai dari Indonesia agar tidak salah bahasa tanpa disadari
    translations.value = {};
    error.value = '';
    dialog.value?.showModal();
    await nextTick();
    input.value?.focus();
    input.value?.select();
}
async function download() {
    if (busy.value) return;
    const base = filename.value.trim().replace(/(?:\.pdf)+$/i, '').replace(/[. ]+$/g, '');
    if (!base) { error.value = 'Masukkan nama file PDF terlebih dahulu.'; input.value?.focus(); return; }
    if (/[<>:"/\\|?*\u0000-\u001f\u007f]/.test(base) || /^(con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i.test(base)) {
        error.value = 'Gunakan nama file yang valid tanpa karakter < > : " / \\ | ? * atau nama sistem seperti CON.';
        input.value?.focus();
        return;
    }
    if (base.length > 180) { error.value = 'Nama file maksimal 180 karakter sebelum .pdf.'; return; }
    filename.value = base + '.pdf';
    error.value = '';
    busy.value = true;
    try {
        await downloadPrintPdf(withDocLang(props.printUrl, lang.value, saveTemporaryTranslations(translations.value)), filename.value);
        dialog.value?.close();
    } catch {
        error.value = 'PDF belum dapat dibuat. Coba lagi atau gunakan Cetak dan pilih Simpan sebagai PDF.';
    } finally { busy.value = false; }
}
</script>

<template>
    <button type="button" :disabled="busy" @click="open" class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-stone-200 bg-white px-4 text-sm font-bold disabled:opacity-50"><Download class="h-4 w-4" />{{ busy ? 'Menyiapkan PDF...' : 'Download PDF' }}</button>
    <dialog ref="dialog" aria-labelledby="pdf-download-title" class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/50" @cancel="event => { if (busy) event.preventDefault(); }" @click="event => { if (event.target === dialog && !busy) dialog?.close(); }">
        <form @submit.prevent="download">
            <header class="flex items-start justify-between gap-3 border-b border-[#e9decd] p-5"><div><h2 id="pdf-download-title" class="text-xl font-black">Simpan File PDF</h2><p class="mt-2 text-sm text-stone-600">Sesuaikan nama file sebelum mengunduh dokumen.</p></div><button type="button" aria-label="Tutup pengaturan nama PDF" :disabled="busy" @click="dialog?.close()" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border bg-white disabled:opacity-50"><X class="h-5 w-5" /></button></header>
            <div class="space-y-3 p-5"><label for="pdf-download-name" class="block text-sm font-bold">Nama File PDF</label><input id="pdf-download-name" ref="input" v-model="filename" :disabled="busy" type="text" maxlength="184" autocomplete="off" spellcheck="false" aria-describedby="pdf-download-help pdf-download-error" :aria-invalid="!!error" class="h-12 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm focus:border-[#806329] focus:outline-none focus:ring-2 focus:ring-[#c8ad7f]/40 disabled:opacity-60" /><p id="pdf-download-help" class="text-xs leading-5 text-stone-600">Nama awal mengikuti nama file saat ini. Ekstensi .pdf ditambahkan otomatis jika belum ada.</p><label for="pdf-download-language" class="block pt-2 text-sm font-bold">Bahasa Dokumen</label><select id="pdf-download-language" v-model="lang" :disabled="busy" aria-describedby="pdf-download-language-help" class="h-12 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm focus:border-[#806329] focus:outline-none focus:ring-2 focus:ring-[#c8ad7f]/40 disabled:opacity-60"><option v-for="language in DOC_LANGUAGES" :key="language.value" :value="language.value">{{ language.label }}</option></select><p id="pdf-download-language-help" class="text-xs leading-5 text-stone-600">Label tetap (judul kolom, total) diterjemahkan otomatis. Untuk judul, deskripsi item, catatan, dan syarat, Anda akan ditanya apakah ingin mengisi terjemahannya; isiannya hanya dipakai untuk unduhan ini.</p><p v-if="error" id="pdf-download-error" role="alert" class="text-sm font-semibold text-rose-800">{{ error }}</p><p v-if="busy" role="status" class="flex items-center gap-2 text-sm text-[#806329]"><LoaderCircle class="h-4 w-4 animate-spin" />Sedang menyiapkan dokumen…</p></div>
            <footer class="flex flex-wrap justify-end gap-3 border-t border-[#e9decd] p-5"><button type="button" :disabled="busy" @click="dialog?.close()" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold disabled:opacity-50">Batal</button><button type="submit" :disabled="busy" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-50"><Download class="h-4 w-4" />{{ busy ? 'Menyiapkan PDF...' : 'Unduh PDF' }}</button></footer>
        </form>
    </dialog>
    <EnglishTranslationPrompt :open="prompting" :texts="texts || []" action="unduh" @proceed="proceedTranslation" @cancel="cancelTranslation" />
</template>
