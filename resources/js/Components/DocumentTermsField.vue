<script setup lang="ts">
import { ref } from "vue";

const props = defineProps<{ id: string; modelValue: string; defaultText?: string; presets?: { label: string; text: string }[] }>();
const emit = defineEmits<{ "update:modelValue": [value: string] }>();
const input = ref<HTMLTextAreaElement | null>(null);
function replace(value: string) {
    emit("update:modelValue", value);
    input.value?.focus();
}
</script>

<template>
    <div class="document-terms-field">
        <div class="terms-toolbar">
            <label :for="id">Syarat dan Ketentuan</label>
            <div class="terms-actions">
                <button type="button" @click="replace('')">Clear</button>
                <template v-if="props.presets?.length">
                    <button v-for="preset in props.presets" :key="preset.label" type="button" @click="replace(preset.text)">{{ preset.label }}</button>
                </template>
                <button v-else type="button" @click="replace(defaultText ?? '')">Isi Kata</button>
            </div>
        </div>
        <textarea :id="id" ref="input" :value="modelValue" rows="4" placeholder="Isi syarat dan ketentuan, atau pilih salah satu tombol di atas" @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"></textarea>
    </div>
</template>

<style scoped>
.terms-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.terms-toolbar label { color: var(--muted-foreground, #68645c); font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
.terms-actions { display: flex; gap: 8px; }
.terms-actions button { min-height: 44px; padding: 8px 12px; border: 1px solid var(--border, #c8ad7f); border-radius: 10px; background: var(--card, #fffcf6); color: var(--foreground, #292c2d); font-size: 12px; font-weight: 700; cursor: pointer; }
.terms-actions button:hover { background: var(--muted, #f6f1e7); }
textarea { display: block; width: 100%; height: 140px; min-height: 140px; border: 1px solid var(--border, #c8ad7f); border-radius: 12px; background: var(--card, #fffcf6); padding: 12px 16px; color: var(--foreground, #292c2d); font-size: 14px; font-weight: 700; line-height: 1.75; resize: vertical; }
.terms-actions button:focus-visible, textarea:focus-visible { outline: 2px solid var(--primary, #806329); outline-offset: 2px; }
</style>
