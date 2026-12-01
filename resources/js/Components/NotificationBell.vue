<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Bell, BellRing, CheckCheck } from "@lucide/vue";

type NotificationItem = { id: string; type: string; title: string; body: string | null; url: string | null; readAt: string | null; createdAt: string };

const props = withDefaults(defineProps<{ variant?: "default" | "dark" }>(), { variant: "default" });
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panelStyle = ref<Record<string, string>>({});
const items = ref<NotificationItem[]>([]);
const unread = ref(0);
const publicKey = ref<string | null>(null);
const pushPermission = ref<NotificationPermission | "unsupported">("default");
const pushBusy = ref(false);
const pushError = ref("");
let timer: number | undefined;

const pushSupported = typeof window !== "undefined" && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window && window.isSecureContext;
const needsPushPermission = computed(() => pushSupported && pushPermission.value !== "granted");

const timeLabel = (value: string) => {
    const date = new Date(value.replace(" ", "T"));
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeStyle: "short" }).format(date);
};

const load = async () => {
    try {
        const { data } = await window.axios.get("/dashboard/notifications");
        items.value = data.items ?? [];
        unread.value = data.unread ?? 0;
        publicKey.value = data.publicKey ?? null;
        if (pushSupported && pushPermission.value === "granted" && publicKey.value) void subscribeDevice();
    } catch {
        // Notifikasi bersifat tambahan: kegagalan memuat tidak boleh mengganggu halaman.
    }
};

const urlBase64ToUint8Array = (base64: string) => {
    const padding = "=".repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, "+").replace(/_/g, "/"));
    return Uint8Array.from([...raw].map((char) => char.charCodeAt(0)));
};

const subscribeDevice = async () => {
    if (!pushSupported || !publicKey.value) return;
    const registration = await navigator.serviceWorker.ready;
    const subscription = (await registration.pushManager.getSubscription())
        ?? (await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey.value) }));
    const json = subscription.toJSON();
    await window.axios.post("/dashboard/notifications/push-subscription", { endpoint: json.endpoint, keys: json.keys });
};

const enablePush = async () => {
    if (!pushSupported) return;
    pushBusy.value = true;
    pushError.value = "";
    try {
        pushPermission.value = await Notification.requestPermission();
        if (pushPermission.value !== "granted") {
            pushError.value = "Izin notifikasi belum diberikan di browser ini.";
            return;
        }
        if (!publicKey.value) await load();
        await subscribeDevice();
    } catch {
        pushError.value = "Notifikasi perangkat belum dapat diaktifkan. Coba lagi nanti.";
    } finally {
        pushBusy.value = false;
    }
};

const markAllRead = async () => {
    await window.axios.post("/dashboard/notifications/read-all");
    await load();
};

const openItem = async (item: NotificationItem) => {
    if (!item.readAt) await window.axios.post(`/dashboard/notifications/${item.id}/read`);
    if (item.url) window.location.href = item.url;
    else await load();
};

// Panel diposisikan dari tombolnya agar selalu muat di layar (termasuk di mobile), tidak terpotong di tepi.
const placePanel = () => {
    const button = trigger.value;
    if (!button) return;
    const rect = button.getBoundingClientRect();
    const gutter = 16;
    const width = Math.min(352, window.innerWidth - gutter * 2);
    const left = Math.max(gutter, Math.min(rect.right - width, window.innerWidth - width - gutter));
    panelStyle.value = { top: `${Math.round(rect.bottom + 8)}px`, left: `${Math.round(left)}px`, width: `${Math.round(width)}px` };
};

const toggle = async () => {
    open.value = !open.value;
    if (open.value) {
        placePanel();
        await load();
    }
};

const onDocumentClick = (event: MouseEvent) => {
    if (open.value && root.value && !root.value.contains(event.target as Node)) open.value = false;
};

onMounted(() => {
    if (pushSupported) pushPermission.value = Notification.permission;
    void load();
    timer = window.setInterval(load, 60000);
    document.addEventListener("click", onDocumentClick);
    window.addEventListener("resize", placePanel);
});
onBeforeUnmount(() => {
    if (timer) window.clearInterval(timer);
    document.removeEventListener("click", onDocumentClick);
    window.removeEventListener("resize", placePanel);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            ref="trigger"
            type="button"
            :class="props.variant === 'dark' ? 'relative grid h-11 w-11 place-items-center rounded-xl text-white transition hover:bg-white/15' : 'relative grid h-9 w-9 place-items-center rounded-lg text-stone-600 transition hover:bg-stone-100 hover:text-stone-900'"
            title="Notifikasi"
            aria-label="Notifikasi"
            :aria-expanded="open"
            @click="toggle"
        >
            <Bell class="h-4 w-4" />
            <span v-if="unread > 0" class="absolute -right-0.5 -top-0.5 grid min-h-4 min-w-4 place-items-center rounded-full bg-[#EAB308] px-1 text-[10px] font-black leading-none text-stone-900 ring-2 ring-white">{{ unread > 9 ? "9+" : unread }}</span>
        </button>

        <div v-if="open" class="fixed z-50 overflow-hidden rounded-2xl border border-[#EAE3D2] bg-white shadow-xl" :style="panelStyle">
            <div class="flex items-center justify-between gap-2 border-b border-[#EAE3D2] px-4 py-3">
                <p class="font-serif text-sm font-black text-stone-900">Notifikasi</p>
                <button v-if="unread > 0" type="button" class="inline-flex items-center gap-1 text-xs font-bold text-[#8A6420] hover:underline" @click="markAllRead">
                    <CheckCheck class="h-3.5 w-3.5" /> Tandai semua dibaca
                </button>
            </div>

            <div v-if="needsPushPermission || pushError" class="border-b border-[#EAE3D2] bg-[#FBF7EE] px-4 py-3">
                <p class="text-xs text-stone-700">Aktifkan notifikasi browser agar pembuatan, perubahan, dan absensi langsung muncul di perangkat ini.</p>
                <button type="button" :disabled="pushBusy" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-[#C99A3D] px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50" @click="enablePush">
                    <BellRing class="h-3.5 w-3.5" /> {{ pushBusy ? "Mengaktifkan…" : "Aktifkan notifikasi perangkat" }}
                </button>
                <p v-if="pushError" class="mt-2 text-xs text-rose-700">{{ pushError }}</p>
            </div>

            <ul class="max-h-96 divide-y divide-[#EAE3D2] overflow-y-auto">
                <li v-if="!items.length" class="px-4 py-8 text-center text-sm text-stone-500">Tidak ada notifikasi baru.</li>
                <li v-for="item in items" :key="item.id">
                    <button type="button" class="block w-full px-4 py-3 text-left transition hover:bg-stone-50" @click="openItem(item)">
                        <div class="flex items-start gap-2">
                            <span v-if="!item.readAt" class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#EAB308]" aria-label="Belum dibaca" />
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-stone-900" :class="item.readAt ? '' : 'pl-0'">{{ item.title }}</p>
                                <p v-if="item.body" class="mt-0.5 line-clamp-3 text-xs text-stone-600">{{ item.body }}</p>
                                <p class="mt-1 text-[11px] text-stone-400">{{ timeLabel(item.createdAt) }}</p>
                            </div>
                        </div>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
