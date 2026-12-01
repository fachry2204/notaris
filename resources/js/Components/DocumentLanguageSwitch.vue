<script setup lang="ts">
import { ChevronDown, Languages } from "@lucide/vue";
import { DOC_LANGUAGES, type DocLang } from "@/Utils/documentLanguage";

defineProps<{ modelValue: DocLang; label?: string }>();
const emit = defineEmits<{ "update:modelValue": [value: DocLang] }>();
</script>

<template>
    <label class="print:hidden fixed bottom-[5.25rem] right-6 inline-flex h-10 items-center gap-2 rounded-xl border border-[#c8ad7f] bg-white px-3 text-sm font-bold text-stone-700 shadow-md">
        <Languages class="h-4 w-4 text-[#806329]" aria-hidden="true" />
        <span class="sr-only">{{ label || "Bahasa dokumen" }}</span>
        <select :value="modelValue" :aria-label="label || 'Bahasa dokumen'" class="cursor-pointer appearance-none border-0 bg-transparent bg-none py-0 pl-0 pr-5 text-sm font-bold shadow-none ring-0 focus:outline-none focus:ring-0" @change="emit('update:modelValue', ($event.target as HTMLSelectElement).value as DocLang)">
            <option v-for="language in DOC_LANGUAGES" :key="language.value" :value="language.value">{{ language.label }}</option>
        </select>
        <ChevronDown class="pointer-events-none -ml-6 h-4 w-4 text-stone-500" aria-hidden="true" />
    </label>
</template>
