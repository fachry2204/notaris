<script setup lang="ts">
import { ref, useId } from 'vue';
import { router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
defineProps<{ url: string; name: string; label?: string }>();
const dialog = ref<HTMLDialogElement | null>(null);
const busy = ref(false);
const error = ref('');
const titleId = useId();
function open() { error.value = ''; dialog.value?.showModal(); }
function close(event?: Event) { if (busy.value) { event?.preventDefault(); return; } dialog.value?.close(); }
function remove(url: string) {
    if (busy.value) return;
    busy.value = true;
    router.delete(url, { preserveScroll: true, onSuccess: () => dialog.value?.close(), onError: errors => error.value = Object.values(errors).join(' '), onFinish: () => busy.value = false });
}
</script>

<template>
    <button type="button" :aria-label="label || 'Hapus berkas'" :title="label || 'Hapus berkas'" class="delete-trash-trigger" @click="open"><Trash2 aria-hidden="true" class="h-4 w-4" /><span>Hapus</span></button>
    <Teleport to="body">
        <dialog ref="dialog" :aria-labelledby="titleId" class="delete-trash-dialog" @cancel="close" @click="event => event.target === dialog && close()">
            <h2 :id="titleId" class="font-serif text-xl font-bold">Pindahkan ke Trash?</h2>
            <p class="mt-3 break-words text-sm font-semibold">{{ name }}</p>
            <p class="mt-3 text-sm leading-6 text-stone-600">Data ini akan disimpan di Trash selama 30 hari. Admin atau pimpinan dapat memulihkannya ke tempat semula sebelum dihapus permanen.</p>
            <p v-if="error" role="alert" class="mt-3 text-sm text-rose-800">{{ error }}</p>
            <div class="mt-6 flex flex-wrap justify-end gap-3"><button autofocus type="button" class="delete-trash-action" :disabled="busy" @click="close()">Batal</button><button type="button" class="delete-trash-action delete-trash-confirm" :disabled="busy" @click="remove(url)">{{ busy ? 'Memindahkan…' : 'Pindahkan ke Trash' }}</button></div>
        </dialog>
    </Teleport>
</template>

<style scoped>
.delete-trash-trigger { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; gap: 8px; border: 1px solid #ebc8c2; border-radius: 12px; padding: 10px 16px; color: #a0352c; background: #fff5f2; font-size: 14px; font-weight: 600; }
.delete-trash-trigger:hover { background: #ffece7; }
.delete-trash-dialog { position: fixed; inset: 0; margin: auto; width: min(460px, calc(100% - 32px)); max-height: calc(100dvh - 48px); overflow-y: auto; border: 1px solid var(--border); border-radius: 22px; padding: 24px; color: var(--foreground); background: var(--card); box-shadow: 0 24px 80px rgb(25 20 10 / 20%); }
.delete-trash-dialog::backdrop { background: rgb(20 20 18 / 55%); }
.delete-trash-action { min-height: 44px; border: 1px solid var(--border); border-radius: 10px; padding: 10px 16px; background: var(--card); font-size: 14px; font-weight: 600; }
.delete-trash-confirm { border-color: #963a32; background: #963a32; color: white; }
button:disabled { cursor: not-allowed; opacity: .5; }
button:focus-visible { outline: 2px solid var(--primary); outline-offset: 3px; }
</style>
