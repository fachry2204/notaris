/**
 * Kelas card view (mobile) untuk satu record data. Semua kartu memakai dasar
 * putih krem dengan border emas tipis; status hanya ditandai garis aksen kiri
 * dan badge, agar daftar tidak berubah menjadi deretan latar pastel.
 */
export type RecordTone = 'neutral' | 'warning' | 'info' | 'success' | 'danger' | 'revision';

const accent: Record<RecordTone, string> = {
    neutral: 'border-l-stone-300',
    warning: 'border-l-amber-400',
    info: 'border-l-sky-400',
    success: 'border-l-emerald-500',
    danger: 'border-l-rose-400',
    revision: 'border-l-violet-400',
};

export const recordCardClass = (tone: RecordTone): string =>
    `bg-white border-[#EAE3D2] border-l-4 ${accent[tone]} text-stone-900 shadow-[0_2px_10px_rgba(40,30,10,0.04)]`;
