<script setup lang="ts">
import { nextTick, ref, watch } from "vue";
import { KeyRound } from "@lucide/vue";
import { pinPrompt } from "@/Utils/deletePin";

const dialog = ref<HTMLDialogElement | null>(null);
const field = ref<HTMLInputElement | null>(null);
const pin = ref("");
const finish = (value: string | null) => {
    const resolve = pinPrompt.resolve;
    Object.assign(pinPrompt, { open: false, resolve: null });
    pin.value = "";
    dialog.value?.close();
    resolve?.(value);
};
watch(() => pinPrompt.open, async (open) => {
    if (!open) return;
    dialog.value?.showModal();
    await nextTick();
    field.value?.focus();
});
</script>

<template>
    <dialog ref="dialog" class="w-[min(92vw,380px)] rounded-2xl border border-amber-200 bg-white p-0 shadow-2xl backdrop:bg-black/40" @cancel.prevent="finish(null)">
        <form class="space-y-4 p-6" @submit.prevent="pin.length === 6 && finish(pin)">
            <div class="flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-amber-100 text-amber-700"><KeyRound class="h-5 w-5" /></span>
                <div>
                    <h2 class="font-serif text-lg font-bold text-stone-900">PIN Hapus Data</h2>
                    <p class="text-xs text-stone-600">Minta Admin atau Pimpinan memasukkan PIN untuk menyetujui penghapusan.</p>
                </div>
            </div>
            <input ref="field" v-model="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" aria-label="PIN hapus 6 angka" placeholder="••••••"
                class="h-12 w-full rounded-xl border border-stone-300 px-4 text-center text-xl tracking-[0.5em] outline-none focus:ring-2 focus:ring-amber-500" @input="pin = pin.replace(/\D/g, '')" />
            <p v-if="pinPrompt.error" role="alert" class="text-sm font-semibold text-red-700">{{ pinPrompt.error }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="h-10 rounded-xl border border-stone-300 px-4 text-sm font-bold" @click="finish(null)">Batal</button>
                <button type="submit" :disabled="pin.length !== 6" class="h-10 rounded-xl bg-rose-600 px-4 text-sm font-bold text-white disabled:opacity-50">Hapus</button>
            </div>
        </form>
    </dialog>
</template>
