<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { CheckCircle2, Clock3 } from "@lucide/vue";

/** Kartu absen untuk dashboard karyawan di desktop. Tahap dan tujuannya sama dengan MobileDashboard. */
const props = defineProps<{
    attendanceState?: "checkin" | "checkout" | "overtime-start" | "overtime-finish" | "done";
    todayAttendance: any;
}>();

// Tiap tombol punya warna sendiri: masuk hijau, pulang biru, lembur kuning, selesai lembur ungu.
const STAGES = {
    checkin: { label: "Belum absen", button: "Absen Masuk", url: "/dashboard/pegawai/absensi/absenku", color: "bg-emerald-700 hover:bg-emerald-800" },
    checkout: { label: "Sudah masuk", button: "Absen Pulang", url: "/dashboard/pegawai/absensi/absenku?action=checkout", color: "bg-sky-600 hover:bg-sky-700" },
    "overtime-start": { label: "Sudah pulang", button: "Absen Lembur", url: "/dashboard/pegawai/absensi/absenku?action=overtime-start", color: "bg-amber-500 hover:bg-amber-600" },
    "overtime-finish": { label: "Lembur berjalan", button: "Selesai Lembur", url: "/dashboard/pegawai/absensi/absenku?action=overtime-finish", color: "bg-violet-600 hover:bg-violet-700" },
    done: { label: "Selesai", button: "Absensi selesai", url: "/dashboard/pegawai/absensi", color: "" },
} as const;

const stage = computed(() => STAGES[props.attendanceState ?? "checkin"]);
const checkInTime = computed(() => {
    const value = props.todayAttendance?.checkIn;
    return value ? new Date(String(value).replace(" ", "T")).toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit" }) : null;
});
</script>

<template>
    <section class="hidden items-center justify-between gap-6 rounded-2xl border border-[#c8ad7f] bg-white p-5 shadow-sm md:flex" aria-label="Absensi hari ini">
        <div class="flex min-w-0 items-center gap-4">
            <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-[#FBF1D9] text-[#806329]"><Clock3 class="h-6 w-6" aria-hidden="true" /></span>
            <div class="min-w-0">
                <p class="text-xs font-black uppercase tracking-wider text-stone-500">Absensi hari ini</p>
                <p class="mt-1 text-lg font-black text-stone-900">{{ stage.label }}</p>
                <p v-if="checkInTime" class="text-sm text-stone-600">Masuk pukul {{ checkInTime }}</p>
            </div>
        </div>
        <Link
            v-if="attendanceState !== 'done'"
            :href="stage.url"
            class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl px-5 text-sm font-bold text-white transition"
            :class="stage.color"
        >{{ stage.button }}</Link>
        <span v-else class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-emerald-50 px-5 text-sm font-bold text-emerald-800"><CheckCircle2 class="h-4 w-4" aria-hidden="true" />{{ stage.button }}</span>
    </section>
</template>
