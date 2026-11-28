<script setup lang="ts">
import { computed, reactive } from "vue";
import { readTaxEstimate, taxEstimateTotals, updateTaxEstimate } from "@/Utils/taxEstimate";

const props = defineProps<{ modelValue: string }>();
const emit = defineEmits<{ "update:modelValue": [value: string] }>();
const values = reactive(readTaxEstimate(props.modelValue));
const rows = [
    { label: "PPh", base: "pphBase", rate: "pphRate" },
    { label: "BPHTB", base: "bphtbBase", rate: "bphtbRate" },
] as const;
const totals = computed(() => taxEstimateTotals(values));
const number = (value: number) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 }).format(value);
function change(key: keyof typeof values, event: Event, percentage = false) {
    const raw = (event.target as HTMLInputElement).value;
    const value = Number(percentage ? raw : raw.replace(/\D/g, ""));
    values[key] = Math.min(percentage ? 100 : 999999999999999, Math.max(0, Number.isFinite(value) ? value : 0));
    emit("update:modelValue", updateTaxEstimate(props.modelValue, values));
}
</script>

<template>
    <fieldset class="tax-estimate">
        <legend class="px-1 text-base font-bold">Estimasi Pajak-pajak</legend>
        <p class="mb-4 text-sm text-stone-600">Masukkan nominal dasar dan persentase. Hasil otomatis masuk ke Catatan Tambahan.</p>
        <div v-for="row in rows" :key="row.label" class="tax-row">
            <label class="min-w-0 text-sm font-semibold">
                <span class="mb-2 block">Nominal {{ row.label }} (Rp)</span>
                <input :value="number(values[row.base])" inputmode="numeric" :aria-label="`Nominal ${row.label}`" class="tax-input" @input="change(row.base, $event)" />
            </label>
            <span class="pb-3 text-stone-500" aria-hidden="true">×</span>
            <label class="min-w-0 text-sm font-semibold">
                <span class="mb-2 block">Tarif (%)</span>
                <input :value="values[row.rate]" type="number" min="0" max="100" step="0.01" :aria-label="`Persentase ${row.label}`" class="tax-input" @input="change(row.rate, $event, true)" />
            </label>
            <output class="tax-result" :aria-label="`Hasil ${row.label}`">Rp {{ number(row.label === 'PPh' ? totals.pph : totals.bphtb) }}</output>
        </div>
        <div class="mt-4 flex flex-wrap justify-between gap-2 border-t border-stone-200 pt-4 font-bold" aria-live="polite">
            <span>Total Pajak</span><output aria-label="Total estimasi pajak">Rp {{ number(totals.total) }}</output>
        </div>
    </fieldset>
</template>

<style scoped>
.tax-estimate { min-width: 0; border: 1px solid #e6d8bf; border-radius: 16px; padding: 16px; background: #fffcf6; }
.tax-row { display: grid; grid-template-columns: minmax(0, 1fr) auto 90px; align-items: end; gap: 8px; margin-top: 12px; }
.tax-input { width: 100%; min-width: 0; height: 44px; border: 1px solid #d9cbae; border-radius: 10px; padding: 8px 10px; background: white; font-variant-numeric: tabular-nums; }
.tax-input:focus { outline: 2px solid #806329; outline-offset: 2px; }
.tax-result { grid-column: 1 / -1; text-align: right; font-size: 14px; color: #68645c; overflow-wrap: anywhere; }
@media (min-width: 1280px) { .tax-row { grid-template-columns: minmax(0, 1fr) auto 90px minmax(100px, auto); } .tax-result { grid-column: auto; padding-bottom: 12px; } }
</style>
