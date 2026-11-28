<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Download, Eye, FileText, X } from '@lucide/vue';

const props = defineProps<{ file?: File | null; attachment?: { filePath: string; fileName?: string; fileType?: string } }>();
const dialog = ref<HTMLDialogElement>();
const source = ref('');
const pdfThumbnail = ref('');
const imageFailed = ref(false);
const previewOpen = ref(false);
const name = computed(() => props.file?.name || props.attachment?.fileName || 'Lampiran');
const mime = computed(() => props.file?.type || props.attachment?.fileType || '');
const kind = computed(() => mime.value.startsWith('image/') || /\.(png|jpe?g|webp|gif|svg|bmp|avif)$/i.test(name.value) ? 'image' : mime.value === 'application/pdf' || /\.pdf$/i.test(name.value) ? 'pdf' : 'other');
let objectUrl = '';

watch(() => [props.file, props.attachment?.filePath], async (_, __, onCleanup) => {
    dialog.value?.close();
    previewOpen.value = false;
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = props.file ? URL.createObjectURL(props.file) : '';
    source.value = objectUrl || props.attachment?.filePath || '';
    pdfThumbnail.value = '';
    imageFailed.value = false;
    if (!source.value || kind.value !== 'pdf') return;
    let cancelled = false;
    let task: any;
    onCleanup(() => { cancelled = true; if (task) void task.destroy().catch(() => {}); });
    try {
        const pdfjs = await import('pdfjs-dist');
        const workerUrl = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default;
        if (cancelled) return;
        pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;
        task = pdfjs.getDocument({ url: source.value, isEvalSupported: false });
        const document = await task.promise;
        const page = await document.getPage(1);
        const original = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: 200 / original.width });
        const canvas = window.document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        const context = canvas.getContext('2d');
        if (!context || cancelled) return;
        await page.render({ canvasContext: context, viewport }).promise;
        if (!cancelled) pdfThumbnail.value = canvas.toDataURL('image/png');
    } catch {
        // Keep the PDF icon usable when a protected or unsupported PDF cannot be rendered.
    } finally { if (task) void task.destroy().catch(() => {}); }
}, { immediate: true });

async function open() {
    previewOpen.value = true;
    await nextTick();
    dialog.value?.showModal();
}
onBeforeUnmount(() => { dialog.value?.close(); if (objectUrl) URL.revokeObjectURL(objectUrl); });
</script>

<template>
    <div v-if="source" class="mt-3">
        <button type="button" :aria-label="`Preview ${name}`" @click="open" class="group relative flex h-24 w-28 items-center justify-center overflow-hidden rounded-xl border border-[#d9c9aa] bg-white shadow-sm transition hover:border-[#806329] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#806329]">
            <img v-if="kind === 'image' && !imageFailed" :src="source" :alt="`Thumbnail ${name}`" class="h-full w-full object-cover" loading="lazy" @error="imageFailed=true" />
            <img v-else-if="kind === 'pdf' && pdfThumbnail" :src="pdfThumbnail" :alt="`Halaman pertama ${name}`" class="h-full w-full object-contain" />
            <span v-else class="flex flex-col items-center gap-1 text-[#806329]"><FileText class="h-8 w-8"/><span class="text-xs font-bold">{{kind === 'pdf' ? 'PDF' : 'Dokumen'}}</span></span>
            <span class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-1 bg-black/65 py-1 text-[10px] font-bold text-white"><Eye class="h-3 w-3"/>Preview</span>
        </button>
    </div>
    <dialog ref="dialog" :aria-label="`Preview ${name}`" class="m-auto max-h-[88dvh] w-[calc(100%-2rem)] max-w-4xl overflow-y-auto rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/60" @click="event => { if (event.target === dialog) dialog?.close(); }" @close="previewOpen=false">
        <header class="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-[#e9decd] bg-[#fffcf6] p-4"><div class="min-w-0"><h2 class="text-lg font-black">Preview Lampiran</h2><p class="mt-1 break-all text-sm text-stone-600">{{name}}</p></div><button type="button" aria-label="Tutup preview lampiran" autofocus @click="dialog?.close()" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border bg-white"><X class="h-5 w-5"/></button></header>
        <div v-if="previewOpen" class="bg-stone-100 p-3 sm:p-5">
            <img v-if="kind === 'image' && !imageFailed" :src="source" :alt="name" class="mx-auto max-h-[62dvh] max-w-full rounded-lg object-contain" @error="imageFailed=true"/>
            <iframe v-else-if="kind === 'pdf'" :src="source" :title="name" class="h-[60dvh] w-full rounded-lg border-0 bg-white"/>
            <div v-else class="flex min-h-48 flex-col items-center justify-center gap-3 rounded-xl bg-white p-5 text-center"><FileText class="h-10 w-10 text-[#806329]"/><p class="text-sm text-stone-600">Preview file ini tidak tersedia. Unduh file untuk membukanya.</p></div>
        </div>
        <footer class="flex flex-wrap justify-end gap-3 border-t border-[#e9decd] p-4"><a :href="source" :download="name" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-4 text-sm font-bold text-white"><Download class="h-4 w-4"/>Unduh File</a><button type="button" @click="dialog?.close()" class="min-h-11 rounded-xl border bg-white px-4 text-sm font-bold">Tutup</button></footer>
    </dialog>
</template>
