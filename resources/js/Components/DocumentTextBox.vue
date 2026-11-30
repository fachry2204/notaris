<script setup lang="ts">
import { computed } from "vue";

const props = defineProps<{ title: string; value?: string | null; compact?: boolean }>();
// Render plain text only; preserve line breaks and distinguish written bullet points.
const blocks = computed(() => {
    const result: { kind: "list" | "text" | "tax" | "gap"; lines: string[] }[] = [];
    for (const line of (props.value ?? "").replace(/\r\n?/g, "\n").split("\n")) {
        const bullet = line.match(/^\s*[-•]\s+(.+)$/);
        const kind = bullet ? "list" : /^(Total NJOP|Nilai Transaksi|Kwitansi|PPh|BPHTB|Total Pajak)\s*:/.test(line) ? "tax" : line.trim() ? "text" : "gap";
        const previous = result[result.length - 1];
        if (previous?.kind === kind && (kind === "list" || kind === "tax")) previous.lines.push(bullet ? bullet[1] : line);
        else result.push({ kind, lines: [bullet ? bullet[1] : line] });
    }
    return result;
});
const taxLabel = (line: string) => line.slice(0, line.indexOf(":")).replace(/^Kwitansi$/, "Nilai Transaksi");
const taxValue = (line: string) => line.slice(line.indexOf(":") + 1).trim();
</script>

<template>
    <section class="document-text-box" :class="{ 'document-text-box-compact': compact }" :aria-label="title">
        <h3 class="document-box-title">{{ title }}</h3>
        <div class="document-box-content">
            <template v-for="(block, index) in blocks" :key="index">
                <ul v-if="block.kind === 'list'" class="document-box-list">
                    <li v-for="(line, lineIndex) in block.lines" :key="lineIndex">{{ line }}</li>
                </ul>
                <dl v-else-if="block.kind === 'tax'" class="document-tax-lines">
                    <div v-for="(line, lineIndex) in block.lines" :key="lineIndex" class="document-tax-row" :class="{ 'document-tax-total': /^Total Pajak\s*:/.test(line) }">
                        <dt>{{ taxLabel(line) }}</dt>
                        <dd><span aria-hidden="true">:</span> {{ taxValue(line) }}</dd>
                    </div>
                </dl>
                <div v-else-if="block.kind === 'gap'" class="document-box-gap" aria-hidden="true"></div>
                <p v-else class="document-box-paragraph" :class="{ 'document-tax-reference': /^\s*\(?Perda DKI Jkt 1\/2024\b/i.test(block.lines[0]) }">{{ block.lines[0] }}</p>
            </template>
        </div>
    </section>
</template>

<style scoped>
.document-text-box { min-width: 0; border: 1px solid var(--border); border-radius: 10px; padding: 16px 18px; background: var(--card); color: var(--foreground); break-inside: avoid; }
.document-box-title { margin: 0 0 10px; padding-bottom: 8px; border-bottom: 1px solid var(--border); font-family: Georgia, "Times New Roman", serif; font-size: 15px; line-height: 1.35; font-weight: 700; break-after: avoid; }
.document-box-content { font-size: 13px; line-height: 1.6; overflow-wrap: anywhere; }
.document-box-list { margin: 0; padding-left: 18px; list-style: none; }
.document-box-list li { position: relative; padding-left: 3px; margin-top: 5px; white-space: pre-wrap; break-inside: avoid; }
.document-box-list li::before { content: "•"; position: absolute; left: -12px; }
.document-box-list li:first-child { margin-top: 0; }
.document-box-paragraph { margin: 0; white-space: pre-wrap; }
.document-tax-reference { font-size: 11px; line-height: 1.5; }
.document-box-paragraph + .document-box-paragraph { margin-top: 3px; }
.document-box-gap { height: 0.8em; }
.document-tax-lines { margin: 6px 0; }
.document-tax-row { display: grid; grid-template-columns: 90px minmax(0, 1fr); gap: 8px; padding: 3px 0; font-variant-numeric: tabular-nums; break-inside: avoid; }
.document-tax-row dt, .document-tax-row dd { margin: 0; }
.document-tax-total { margin-top: 5px; padding-top: 7px; border-top: 1px solid var(--border); font-weight: 700; }
@media (max-width: 480px) { .document-text-box { padding: 14px; } .document-tax-row { grid-template-columns: 76px minmax(0, 1fr); gap: 4px; } }
.document-text-box-compact { padding: 12px 14px; }
.document-text-box-compact .document-box-title { font-size: 13px; margin-bottom: 7px; padding-bottom: 6px; }
.document-text-box-compact .document-box-content { font-size: 11px; line-height: 1.45; }
.document-text-box-compact .document-box-list li { margin-top: 4px; }
.document-text-box-compact .document-box-list li:first-child { margin-top: 0; }
</style>
