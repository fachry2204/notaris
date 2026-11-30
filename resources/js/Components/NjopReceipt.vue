<script setup lang="ts">
import { computed } from "vue";
import { readTaxEstimate, updateNjopReceipt } from "@/Utils/taxEstimate";

const props = defineProps<{ modelValue: string }>();
const emit = defineEmits<{ "update:modelValue": [value: string] }>();
const values = computed(() => readTaxEstimate(props.modelValue));
const number = (value: number) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(value);
function change(field: "totalNjop" | "receiptAmount", event: Event) {
    const raw = (event.target as HTMLInputElement).value.replace(/\D/g, "");
    const amount = Math.min(999999999999999, Number(raw) || 0);
    emit("update:modelValue", updateNjopReceipt(props.modelValue, { ...values.value, [field]: amount }));
}
</script>

<template>
    <fieldset class="njop-receipt">
        <legend class="px-1 text-base font-bold">NJOP dan Nilai Transaksi</legend>
        <p class="mb-4 text-sm text-stone-600">Nominal otomatis masuk ke Catatan Tambahan.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="min-w-0 text-sm font-semibold">
                <span class="mb-2 block">Total NJOP (Rp)</span>
                <input :value="number(values.totalNjop)" inputmode="numeric" aria-label="Total NJOP" @input="change('totalNjop', $event)" />
            </label>
            <label class="min-w-0 text-sm font-semibold">
                <span class="mb-2 block">Nilai Transaksi (Rp)</span>
                <input :value="number(values.receiptAmount)" inputmode="numeric" aria-label="Nilai Transaksi" @input="change('receiptAmount', $event)" />
            </label>
        </div>
    </fieldset>
</template>

<style scoped>
.njop-receipt { min-width: 0; border: 1px solid var(--border); border-radius: 16px; padding: 16px; background: var(--card); }
input { width: 100%; min-width: 0; height: 44px; border: 1px solid var(--border); border-radius: 10px; padding: 8px 10px; background: var(--card); font-variant-numeric: tabular-nums; }
input:focus-visible { outline: 2px solid #806329; outline-offset: 2px; }
</style>
