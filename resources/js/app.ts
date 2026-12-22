import "../css/app.css";
import "./bootstrap";

import { createInertiaApp, router } from "@inertiajs/vue3";
import { vPhone } from "./Utils/phone";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { createApp, DefineComponent, h } from "vue";
import PwaInstall from "@/Components/PwaInstall.vue";
import DeletePinDialog from "@/Components/DeletePinDialog.vue";
import { installDeletePin } from "@/Utils/deletePin";
import { ZiggyVue } from "../../vendor/tightenco/ziggy";

// Setelah deploy, file JavaScript lama bisa sudah dihapus dari server. Browser yang masih terbuka
// lalu gagal memuat halaman berikutnya (layar kosong). Muat ulang sekali agar memakai bundle terbaru.
window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault();
    try {
        const last = Number(sessionStorage.getItem('chunk-reload-at') || 0);
        if (Date.now() - last < 10_000) return;
        sessionStorage.setItem('chunk-reload-at', String(Date.now()));
    } catch {
        // Penyimpanan sesi tidak tersedia: tetap muat ulang, tetapi hanya sekali per pemuatan.
    }
    window.location.reload();
});

let appName = "Notaris Digital";

const syncInstallBranding = (pwa: any) => {
    if (!pwa) return;
    for (const name of ['apple-mobile-web-app-title', 'application-name']) {
        document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.setAttribute('content', pwa.name);
    }
    document.querySelector<HTMLLinkElement>('link[rel="apple-touch-icon"]')?.setAttribute('href', pwa.appleIconUrl);
    document.querySelector<HTMLLinkElement>('link[rel="manifest"]')?.setAttribute('href', `${pwa.manifestUrl}?v=${encodeURIComponent(pwa.version)}`);
};
router.on('navigate', event => {
    const props = event.detail.page.props as any;
    syncInstallBranding(props.pwa);
    if (props.csrfToken) document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.setAttribute('content', props.csrfToken);
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>("./Pages/**/*.vue"),
        ),
    setup({ el, App, props, plugin }) {
        appName =
            (
                (props.initialPage.props as any).branding?.appName as string
            )?.trim() || appName;
        createApp({ render: () => [h(App, props), h(PwaInstall), h(DeletePinDialog)] })
            .use(plugin)
            .use(ZiggyVue)
            .directive("phone", vPhone)
            .mount(el);
        syncInstallBranding((props.initialPage.props as any).pwa);
    },
    progress: {
        color: "#C99A3D",
    },
});

// Aplikasi (PWA) yang dibuka lagi dari latar belakang atau tombol Kembali menampilkan data lama:
// ambil ulang data halaman tanpa memuat ulang seluruh aplikasi.
installDeletePin();

let hiddenAt = 0;
document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "hidden") hiddenAt = Date.now();
    else if (hiddenAt && Date.now() - hiddenAt > 30_000) router.reload();
});
window.addEventListener("popstate", () => setTimeout(() => router.reload(), 0));

// Cache only the generic offline page; authenticated pages and data stay online.
if ("serviceWorker" in navigator && window.isSecureContext) {
    window.addEventListener("load", () => {
        const workerUrl = document.querySelector<HTMLMetaElement>('meta[name="pwa-worker-url"]')?.content;
        if (workerUrl) navigator.serviceWorker.register(workerUrl).catch(() => {});
    });
}

// iOS Safari may ignore viewport zoom limits; prevent its pinch gesture where supported.
document.addEventListener("gesturestart", (event) => event.preventDefault(), { passive: false });
