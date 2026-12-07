<script setup lang="ts">
/**
 * Dropdown dengan pencarian. Dipakai untuk daftar panjang (client, pegawai, invoice, PIC)
 * agar pengguna bisa mengetik sebagian nama atau nomor, bukan menggulir satu per satu.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ChevronDown, Search } from '@lucide/vue';

export type SmartOption = { value: string | number | null; label: string; hint?: string };

const props = withDefaults(defineProps<{
    modelValue: string | number | null | undefined;
    options: SmartOption[];
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    id?: string;
    emptyLabel?: string;
    /** Beri ruang di kiri untuk ikon yang diletakkan di atas kolom (mis. ikon orang). */
    leadingIcon?: boolean;
}>(), { placeholder: 'Pilih…', emptyLabel: 'Tidak ada hasil', leadingIcon: false });

const emit = defineEmits<{ 'update:modelValue': [value: string | number | null]; change: [value: string | number | null] }>();

const open = ref(false);
const query = ref('');
const activeIndex = ref(0);
const root = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

const selected = computed(() => props.options.find((option) => String(option.value ?? '') === String(props.modelValue ?? '')) ?? null);

const normalize = (text: string) => text.toLocaleLowerCase('id-ID').normalize('NFD').replace(/[̀-ͯ]/g, '');
const filtered = computed(() => {
    const terms = normalize(query.value).split(/\s+/).filter(Boolean);
    if (!terms.length) return props.options;
    return props.options.filter((option) => {
        const haystack = normalize(`${option.label} ${option.hint ?? ''}`);
        return terms.every((term) => haystack.includes(term));
    });
});

watch(query, () => { activeIndex.value = 0; });

const choose = (option: SmartOption) => {
    emit('update:modelValue', option.value);
    emit('change', option.value);
    open.value = false;
    query.value = '';
};

const toggle = async () => {
    if (props.disabled) return;
    open.value = !open.value;
    if (open.value) {
        await nextTick();
        searchInput.value?.focus();
    }
};

const onKeydown = (event: KeyboardEvent) => {
    if (!open.value) {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            void toggle();
        }
        return;
    }
    if (event.key === 'Escape') { open.value = false; query.value = ''; }
    else if (event.key === 'ArrowDown') { event.preventDefault(); activeIndex.value = Math.min(filtered.value.length - 1, activeIndex.value + 1); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); activeIndex.value = Math.max(0, activeIndex.value - 1); }
    else if (event.key === 'Enter') {
        event.preventDefault();
        const option = filtered.value[activeIndex.value];
        if (option) choose(option);
    }
};

const onDocumentClick = (event: MouseEvent) => {
    if (open.value && root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
        query.value = '';
    }
};
onMounted(() => document.addEventListener('mousedown', onDocumentClick));
onBeforeUnmount(() => document.removeEventListener('mousedown', onDocumentClick));
</script>

<template>
<div ref="root" class="relative">
  <button
    :id="id"
    type="button"
    role="combobox"
    :aria-expanded="open"
    aria-haspopup="listbox"
    :aria-required="required"
    :disabled="disabled"
    class="field flex min-h-11 w-full items-center justify-between gap-2 text-left disabled:opacity-60"
    :class="leadingIcon ? 'pl-11' : ''"
    @click="toggle"
    @keydown="onKeydown"
  >
    <span class="min-w-0 truncate" :class="selected ? '' : 'text-slate-400'">{{ selected ? selected.label : placeholder }}</span>
    <ChevronDown class="h-4 w-4 shrink-0 text-slate-500 transition" :class="open ? 'rotate-180' : ''" aria-hidden="true" />
  </button>

  <div v-if="open" class="absolute left-0 right-0 z-50 mt-1 overflow-hidden rounded-xl border border-[#D9CBAF] bg-white shadow-xl">
    <label class="relative block border-b border-slate-100 p-2">
      <span class="sr-only">Cari pilihan</span>
      <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
      <input
        ref="searchInput"
        v-model="query"
        type="search"
        autocomplete="off"
        placeholder="Ketik untuk mencari…"
        class="h-10 w-full rounded-lg border-slate-200 pl-9 text-sm"
        @keydown="onKeydown"
      />
    </label>
    <ul role="listbox" class="max-h-64 overflow-y-auto py-1">
      <li
        v-for="(option, index) in filtered"
        :key="`${option.value}-${index}`"
        role="option"
        :aria-selected="String(option.value ?? '') === String(modelValue ?? '')"
        class="cursor-pointer px-3 py-2 text-sm"
        :class="[index === activeIndex ? 'bg-amber-50' : '', String(option.value ?? '') === String(modelValue ?? '') ? 'font-black text-amber-900' : 'text-slate-800']"
        @mouseenter="activeIndex = index"
        @mousedown.prevent="choose(option)"
      >
        <span class="block truncate">{{ option.label }}</span>
        <span v-if="option.hint" class="block truncate text-xs text-slate-500">{{ option.hint }}</span>
      </li>
      <li v-if="!filtered.length" class="px-3 py-3 text-sm text-slate-500">{{ emptyLabel }}</li>
    </ul>
  </div>
</div>
</template>
