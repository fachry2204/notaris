<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";

const frame = ref<HTMLTableElement | null>(null);
let observer: ResizeObserver | undefined;
let mounted = false;
function measurePrintHeader() {
    const root = frame.value?.closest("main");
    const header = root?.querySelector<HTMLElement>("[data-pdf-header]");
    if (!root || !header || !frame.value) return;
    // Measure at the actual A4 content width (210 mm minus two 15 mm margins).
    // The screen viewport may have a different width from the printed page.
    const sample = header.cloneNode(true) as HTMLElement;
    sample.removeAttribute("data-pdf-header");
    sample.setAttribute("aria-hidden", "true");
    Object.assign(sample.style, {
        position: "absolute", left: "-10000px", top: "0", right: "auto",
        width: "180mm", maxWidth: "none", height: "auto", transform: "none",
        display: "grid", gridTemplateColumns: header.dataset.printColumns || "minmax(0, 1fr) auto auto", margin: "0",
    });
    if (sample.firstElementChild instanceof HTMLElement) sample.firstElementChild.style.gridColumn = "auto";
    root.appendChild(sample);
    const height = Math.ceil(sample.getBoundingClientRect().height);
    sample.remove();
    frame.value.style.setProperty("--document-header-height", `${height}px`);
}
onMounted(() => {
    mounted = true;
    measurePrintHeader();
    const header = frame.value?.closest("main")?.querySelector("[data-pdf-header]");
    if (header) {
        observer = new ResizeObserver(measurePrintHeader);
        observer.observe(header);
    }
    document.fonts.ready.then(() => { if (mounted) measurePrintHeader(); });
    window.addEventListener("beforeprint", measurePrintHeader);
});
onBeforeUnmount(() => {
    mounted = false;
    observer?.disconnect();
    window.removeEventListener("beforeprint", measurePrintHeader);
});
</script>

<template>
    <table ref="frame" class="print-body-frame" role="presentation">
        <thead class="print-frame-head" aria-hidden="true"><tr><td><div class="print-header-spacer"></div></td></tr></thead>
        <tbody><tr class="print-frame-body-row"><td><slot /></td></tr></tbody>
        <tfoot class="print-frame-foot" aria-hidden="true"><tr><td><div class="print-footer-spacer"></div></td></tr></tfoot>
    </table>
</template>

<style scoped>
.print-body-frame { width: 100%; table-layout: fixed; border-collapse: collapse; }
.print-body-frame > tbody > tr > td,
.print-body-frame > thead > tr > td,
.print-body-frame > tfoot > tr > td { padding: 0; border: 0; font-weight: normal; text-align: left; vertical-align: top; }
.print-frame-head, .print-frame-foot { display: none; background: transparent !important; }
@media print {
    .print-frame-head { display: table-header-group; }
    .print-frame-foot { display: table-footer-group; }
    .print-header-spacer { height: calc(var(--document-header-height, 55mm) + 10mm); }
    .print-footer-spacer { height: 20mm; }
    .print-frame-body-row { break-inside: auto !important; }
}
</style>
