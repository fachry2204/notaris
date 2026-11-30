<script setup lang="ts">
import { nextTick, ref, useId } from 'vue';
import { router } from '@inertiajs/vue3';
import { AlertTriangle, LoaderCircle, Trash2 } from '@lucide/vue';
import axios from 'axios';

const props = defineProps<{ clientId: string; clientName: string }>();
const dialog = ref<HTMLDialogElement | null>(null);
const action = ref<HTMLButtonElement | null>(null);
const titleId = useId();
const checking = ref(false);
const deleting = ref(false);
const allowed = ref(false);
const message = ref('');
const counts = ref<Record<string, number>>({});

async function open() {
    allowed.value = false;
    counts.value = {};
    message.value = '';
    checking.value = true;
    dialog.value?.showModal();
    try {
        const { data } = await axios.get(`/dashboard/clients/${props.clientId}/deletion-check`, { headers: { Accept: 'application/json' } });
        if (typeof data.canDelete !== 'boolean') throw new Error('Invalid response');
        allowed.value = data.canDelete;
        counts.value = data.counts || {};
        message.value = data.message;
    } catch {
        message.value = 'Keterkaitan data belum dapat diperiksa. Tutup modal dan coba kembali.';
    } finally {
        checking.value = false;
        await nextTick();
        action.value?.focus();
    }
}
function close(event?: Event) {
    if (deleting.value) { event?.preventDefault(); return; }
    dialog.value?.close();
}
function remove() {
    if (!allowed.value || checking.value || deleting.value) return;
    deleting.value = true;
    router.delete(`/dashboard/clients/${props.clientId}`, {
        preserveScroll: true,
        onSuccess: () => dialog.value?.close(),
        onError: errors => {
            allowed.value = false;
            message.value = errors.client || 'Client belum dapat dihapus. Silakan coba kembali.';
        },
        onFinish: () => deleting.value = false,
    });
}
</script>

<template>
    <button type="button" :aria-label="`Hapus client ${clientName}`" title="Hapus client" class="client-delete-button" @click="open"><Trash2 aria-hidden="true" class="h-4 w-4" /></button>
    <Teleport to="body">
        <dialog ref="dialog" :aria-labelledby="titleId" class="client-delete-dialog" @cancel="close" @click="event => event.target === dialog && close()">
            <div class="flex items-start gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-amber-100/70 text-amber-800"><AlertTriangle aria-hidden="true" class="h-6 w-6" /></span>
                <div class="min-w-0">
                    <h2 :id="titleId" class="font-serif text-xl font-bold">{{ checking ? 'Memeriksa data client' : allowed ? 'Hapus client?' : 'Client tidak dapat dihapus' }}</h2>
                    <p class="mt-1 break-words text-sm font-semibold text-stone-600">{{ clientName }}</p>
                </div>
            </div>
            <p v-if="checking" role="status" class="mt-5 flex items-center gap-2 text-sm text-stone-600"><LoaderCircle aria-hidden="true" class="h-4 w-4 animate-spin motion-reduce:animate-none" />Memeriksa berkas, quotation, dan invoice…</p>
            <template v-else>
                <p role="status" class="mt-5 text-sm leading-6 text-stone-700">{{ allowed ? 'Client akan dipindahkan ke Trash selama 30 hari dan dapat dipulihkan oleh admin atau pimpinan.' : message }}</p>
                <ul v-if="!allowed && Object.values(counts).some(Boolean)" class="client-linked-data mt-4">
                    <template v-for="(count, label) in counts" :key="label"><li v-if="count" class="flex items-center justify-between gap-4"><span class="capitalize">{{ label }}</span><strong>{{ count }}</strong></li></template>
                </ul>
            </template>
            <div class="mt-6 flex flex-wrap justify-end gap-3">
                <button ref="action" type="button" class="client-modal-action" :disabled="deleting" @click="close()">{{ allowed ? 'Batal' : 'Tutup' }}</button>
                <button v-if="allowed && !checking" type="button" class="client-modal-action client-modal-confirm" :disabled="deleting" @click="remove">{{ deleting ? 'Memindahkan…' : 'Pindahkan ke Trash' }}</button>
            </div>
        </dialog>
    </Teleport>
</template>

<style scoped>
.client-delete-button { display: grid; place-items: center; width: 44px; height: 44px; flex-shrink: 0; border-radius: 10px; color: #a63838; background: rgb(166 56 56 / 6%); }
.client-delete-button:hover { background: rgb(166 56 56 / 12%); }
.client-delete-dialog { position: fixed; inset: 0; margin: auto; width: min(480px, calc(100% - 32px)); max-height: calc(100dvh - 48px); overflow-y: auto; border: 1px solid var(--border); border-radius: 22px; padding: 24px; color: var(--foreground); background: var(--card); box-shadow: 0 24px 80px rgb(25 20 10 / 20%); }
.client-delete-dialog::backdrop { background: rgb(20 20 18 / 55%); }
.client-linked-data { border: 1px solid var(--border); border-radius: 12px; background: var(--secondary); padding: 4px 14px; font-size: 14px; }
.client-linked-data li { padding: 10px 0; }
.client-linked-data li + li { border-top: 1px solid var(--border); }
.client-modal-action { min-height: 44px; border: 1px solid var(--border); border-radius: 10px; background: var(--card); padding: 10px 16px; font-size: 14px; font-weight: 600; }
.client-modal-confirm { background: #963a32; border-color: #963a32; color: white; }
button:disabled { opacity: .5; cursor: not-allowed; }
button:focus-visible { outline: 2px solid var(--primary); outline-offset: 3px; }
@media (max-width: 480px) { .client-delete-dialog { padding: 20px; } }
</style>
