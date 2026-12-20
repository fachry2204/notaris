import { reactive } from "vue";
import { router, usePage } from "@inertiajs/vue3";

export const pinPrompt = reactive({ open: false, error: "", resolve: null as null | ((pin: string | null) => void) });

const ask = (error = "") => new Promise<string | null>((resolve) => Object.assign(pinPrompt, { open: true, error, resolve }));

// Hapus oleh pegawai biasa butuh PIN dari Admin/Pimpinan: minta PIN lalu kirim ulang permintaan yang sama.
export function installDeletePin() {
    const visit = router.visit.bind(router);
    const withPin = (href: any, options: any, error = "") => {
        ask(error).then((pin) => {
            if (pin === null) { options.onCancel?.(); options.onFinish?.({}); return; }
            visit(href, {
                ...options,
                headers: { ...options.headers, "X-Delete-Pin": pin },
                onError: (errors: Record<string, string>) => errors.delete_pin ? withPin(href, options, errors.delete_pin) : options.onError?.(errors),
            });
        });
    };
    router.visit = ((href: any, options: any = {}) => {
        const needsPin = (usePage().props as any).auth?.needsDeletePin;
        if (String(options.method ?? "get").toLowerCase() !== "delete" || !needsPin) return visit(href, options);
        withPin(href, options);
    }) as typeof router.visit;
}
