<script setup lang="ts">
import { nextTick, ref, watch } from "vue";

/**
 * Kolom nominal rupiah: tampil dengan pemisah ribuan (1.500.000) selagi diketik,
 * sedangkan nilai yang disimpan tetap angka biasa. Atribut lain (class, placeholder,
 * required, disabled, aria-label) diteruskan ke elemen input.
 */
const props = withDefaults(defineProps<{
    modelValue: number | string | null | undefined;
    /** Nilai bila kolom dikosongkan: null (belum diisi) atau 0. */
    emptyAs?: "null" | "zero";
    max?: number;
}>(), { emptyAs: "null", max: undefined });
const emit = defineEmits<{ "update:modelValue": [value: number | null] }>();

const input = ref<HTMLInputElement | null>(null);
const formatter = new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 });
const toDigits = (text: string) => text.replace(/,\d{1,2}$/, "").replace(/\D/g, "");
const format = (value: unknown) => {
    if (value === null || value === undefined || value === "") return "";
    const number = Number(value);
    return Number.isFinite(number) ? formatter.format(Math.trunc(number)) : "";
};

const display = ref(format(props.modelValue));

// Sinkronkan bila nilai berubah dari luar (misalnya reset form), tanpa mengganggu ketikan sendiri.
watch(() => props.modelValue, (value) => {
    const incoming = value === null || value === undefined || value === "" ? null : Math.trunc(Number(value));
    // Kolom kosong setara dengan 0 pada mode "zero": jangan paksa tampil "0" selagi pengguna sedang mengetik ulang.
    const current = display.value === "" ? (props.emptyAs === "zero" ? 0 : null) : Number(toDigits(display.value));
    if (current !== incoming && !(incoming === null && display.value === "")) display.value = format(value);
});

const onInput = async (event: Event) => {
    const element = event.target as HTMLInputElement;
    const caret = element.selectionStart ?? element.value.length;
    const digitsBeforeCaret = toDigits(element.value.slice(0, caret)).length;
    let digits = toDigits(element.value).replace(/^0+(?=\d)/, "");
    if (props.max !== undefined && digits !== "" && Number(digits) > props.max) digits = String(Math.trunc(props.max));

    display.value = digits === "" ? "" : formatter.format(Number(digits));
    element.value = display.value;
    emit("update:modelValue", digits === "" ? (props.emptyAs === "zero" ? 0 : null) : Number(digits));

    // Kembalikan kursor ke posisi digit yang sama setelah titik pemisah ditambahkan.
    await nextTick();
    let seen = 0;
    let position = display.value.length;
    if (digitsBeforeCaret === 0) position = 0;
    else {
        for (let i = 0; i < display.value.length; i++) {
            if (/\d/.test(display.value[i])) seen++;
            if (seen === digitsBeforeCaret) { position = i + 1; break; }
        }
    }
    input.value?.setSelectionRange(position, position);
};

const onBlur = () => {
    // Saat selesai mengetik, kolom kosong yang harus bernilai 0 ditampilkan sebagai 0.
    if (display.value === "" && props.emptyAs === "zero") display.value = "0";
};
const onFocus = (event: FocusEvent) => (event.target as HTMLInputElement).select();
</script>

<template>
    <input ref="input" :value="display" type="text" inputmode="numeric" autocomplete="off" @input="onInput" @blur="onBlur" @focus="onFocus" />
</template>
