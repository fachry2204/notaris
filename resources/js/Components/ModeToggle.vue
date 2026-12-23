<script setup lang="ts">
/** Pilihan dua tombol kecil "%" atau "Rp" untuk kolom pajak dan diskon. */
defineProps<{ modelValue: 'percent' | 'amount'; label: string }>();
defineEmits<{ "update:modelValue": [value: 'percent' | 'amount'] }>();
</script>
<template>
    <span class="inline-flex overflow-hidden rounded-lg border border-slate-300 text-xs font-bold" role="group" :aria-label="label">
        <button type="button" :class="modelValue === 'percent' ? 'bg-amber-500 text-white' : 'bg-white text-slate-600'" class="px-2.5 py-1" @click="$emit('update:modelValue', 'percent')">%</button>
        <button type="button" :class="modelValue === 'amount' ? 'bg-amber-500 text-white' : 'bg-white text-slate-600'" class="px-2.5 py-1" @click="$emit('update:modelValue', 'amount')">Rp</button>
    </span>
</template>
