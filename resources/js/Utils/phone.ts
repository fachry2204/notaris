import type { Directive } from "vue";

/** Hanya angka; awalan 0 atau 62 diganti +62. Tanda lain (strip, spasi, huruf) dibuang. */
export function normalizePhone(value: unknown): string {
    const digits = String(value ?? "").replace(/\D/g, "");
    if (digits.startsWith("0")) return `+62${digits.slice(1)}`;
    if (digits.startsWith("62")) return `+${digits}`;
    return digits;
}

/** v-phone: merapikan isian saat diketik, ditempel, maupun saat form dimuat. */
export const vPhone: Directive<HTMLInputElement> = {
    mounted(el) {
        el.setAttribute("inputmode", "tel");
        el.setAttribute("autocomplete", "tel");
        const clean = () => {
            const next = normalizePhone(el.value);
            if (next === el.value) return;
            el.value = next;
            el.dispatchEvent(new Event("input", { bubbles: true }));
        };
        el.addEventListener("input", clean);
        clean();
    },
};
