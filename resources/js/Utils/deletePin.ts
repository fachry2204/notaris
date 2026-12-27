import { reactive } from "vue";
import { router, usePage } from "@inertiajs/vue3";

const DELETE_LABELS = { title: "PIN Hapus Data", hint: "Minta Admin atau Pimpinan memasukkan PIN untuk menyetujui penghapusan.", action: "Hapus" };
export const pinPrompt = reactive({ open: false, error: "", ...DELETE_LABELS, resolve: null as null | ((pin: string | null) => void) });

const ask = (error = "", labels = DELETE_LABELS) => new Promise<string | null>((resolve) => Object.assign(pinPrompt, { open: true, error, resolve, ...labels }));

// Persetujuan perubahan (bukan hapus): minta PIN Pimpinan/Admin, lalu jalankan `run(pin)`; salah PIN diminta ulang.
const APPROVE_LABELS = { title: "PIN Pimpinan", hint: "Perubahan ini perlu persetujuan. Minta Pimpinan atau Admin memasukkan PIN.", action: "Setujui" };
export async function withApprovalPin(run: (pin: string | null, retry: (error: string) => void) => void) {
    if (!(usePage().props as any).auth?.needsDeletePin) return run(null, () => {});
    const attempt = async (error = "") => {
        const pin = await ask(error, APPROVE_LABELS);
        if (pin !== null) run(pin, attempt);
    };
    await attempt();
}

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
