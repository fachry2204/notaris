<script setup lang="ts">
/**
 * Beranda mobile untuk Admin & Pimpinan: fokus pada persetujuan, keterlambatan, dan kehadiran.
 * Desktop tetap memakai dashboard lengkap.
 */
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import Icon3D from "@/Components/Icon3D.vue";

const props = defineProps<{
    user: any;
    stats: Record<string, number>;
    alerts: { overdueJobs: number };
    deadlines: Array<{ id: string; jobType: string; title: string; trackingCode: string; clientName?: string | null; deadline?: string | null }>;
    overdueJobs: Array<{ id: string; jobType: string; title: string; trackingCode: string; clientName?: string | null; deadline?: string | null }>;
    attendanceToday: { present: number; late: number; notCheckedOut: number; totalStaff: number };
    attendanceNotifications: { missing: string[] } | null;
    pendingOvertimeCount: number;
}>();

const today = new Date().toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
const greeting = (() => {
    const h = Number(new Date().toLocaleTimeString("en-GB", { timeZone: "Asia/Jakarta", hour: "2-digit", hour12: false }));
    return h < 11 ? "Selamat pagi" : h < 15 ? "Selamat siang" : h < 18 ? "Selamat sore" : "Selamat malam";
})();
const initials = computed(() => String(props.user?.fullName || "A").trim().split(/\s+/).slice(0, 2).map((w: string) => w[0]).join("").toUpperCase());
const jobUrl = (job: { jobType: string; id: string }) => `/dashboard/jobs/${job.jobType}/${job.id}`;
const attendanceRate = computed(() => {
    const total = props.attendanceToday?.totalStaff ?? 0;
    return total ? Math.round(((props.attendanceToday?.present ?? 0) / total) * 100) : 0;
});
const actions = computed(() => [
    ...props.overdueJobs.slice(0, 3).map((j) => ({ job: j, late: true })),
    ...props.deadlines.slice(0, 2).map((j) => ({ job: j, late: false })),
].slice(0, 4));
const dayDiff = (value?: string | null) => {
    if (!value) return "";
    const t = new Date(`${String(value).slice(0, 10)}T00:00:00`);
    const n = new Date(); n.setHours(0, 0, 0, 0);
    const d = Math.round((t.getTime() - n.getTime()) / 86_400_000);
    return d < 0 ? `${Math.abs(d)} hari terlambat` : d === 0 ? "Hari ini" : d === 1 ? "Besok" : `${d} hari lagi`;
};
</script>

<template>
<div class="md:hidden">
  <!-- Profil: gambar Notaris dengan lapisan krem -->
  <div class="relative mt-1 overflow-hidden rounded-[28px] shadow-[0_14px_34px_rgba(40,30,10,.14)]">
    <div class="absolute inset-0 bg-cover bg-center" style="background-image: url('/images/dashboard/law-scale-books.jpg')" aria-hidden="true"></div>
    <div class="absolute inset-0" style="background: linear-gradient(90deg, rgba(255,253,248,.98) 0%, rgba(255,253,248,.92) 45%, rgba(255,253,248,.55) 100%)" aria-hidden="true"></div>
    <div class="relative flex items-center gap-4 p-5">
      <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl border-2 border-white bg-[#064636] text-base font-black text-[#F5D77A] shadow-md">{{ initials }}</span>
      <div class="min-w-0">
        <p class="text-sm font-semibold text-stone-600">{{ greeting }},</p>
        <h1 class="break-words font-serif text-xl font-bold leading-tight text-stone-900">{{ user?.fullName }}</h1>
        <span class="mt-1.5 inline-flex rounded-full bg-[#F5D77A]/40 px-2.5 py-0.5 text-[11px] font-extrabold text-[#6b4a00]">{{ user?.role === 'PIMPINAN' ? 'Pimpinan' : 'Kepala Notaris' }}</span>
        <p class="mt-1 text-xs font-semibold text-[#8A6420]">{{ today }}</p>
      </div>
    </div>
  </div>

  <!-- Ringkasan -->
  <div class="mt-4 grid grid-cols-3 gap-2">
    <Link href="/dashboard/jobs?status=AKTIF" class="rounded-2xl border border-[#EAE3D2] bg-white p-3 shadow-sm">
      <p class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Berkas aktif</p>
      <p class="mt-1 text-xl font-black text-stone-900">{{ (stats.pending ?? 0) + (stats.processing ?? 0) }}</p>
    </Link>
    <Link href="/dashboard/jobs?status=TERLAMBAT" class="rounded-2xl border border-rose-100 bg-rose-50/60 p-3 shadow-sm">
      <p class="text-[10px] font-bold uppercase tracking-wide text-rose-700">Terlambat</p>
      <p class="mt-1 text-xl font-black text-rose-700">{{ alerts?.overdueJobs ?? 0 }}</p>
    </Link>
    <Link href="/dashboard/pegawai/absensi" class="rounded-2xl border border-[#EAE3D2] bg-white p-3 shadow-sm">
      <p class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Hadir hari ini</p>
      <p class="mt-1 text-xl font-black text-sky-800">{{ attendanceToday?.present ?? 0 }}/{{ attendanceToday?.totalStaff ?? 0 }}</p>
    </Link>
  </div>

  <!-- Perlu persetujuan -->
  <section class="mt-4 rounded-[24px] border border-[#EAE3D2] bg-white p-4 shadow-[0_10px_26px_rgba(70,50,15,.06)]">
    <div class="flex items-center justify-between">
      <h2 class="font-serif text-base font-bold text-stone-900">Perlu persetujuan</h2>
    </div>
    <div class="mt-2 divide-y divide-stone-100">
      <Link href="/dashboard/pegawai/absensi/overtime" class="flex items-center gap-3 py-3">
        <span class="block h-9 w-9 shrink-0"><Icon3D name="clock" /></span>
        <span class="min-w-0 flex-1"><b class="block text-sm">Pengajuan lembur</b><span class="text-xs text-stone-500">Menunggu pemeriksaan</span></span>
        <span class="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-extrabold text-violet-700">{{ pendingOvertimeCount }}</span>
      </Link>
      <Link href="/dashboard/pegawai/absensi" class="flex items-center gap-3 py-3">
        <span class="block h-9 w-9 shrink-0"><Icon3D name="fp" /></span>
        <span class="min-w-0 flex-1"><b class="block text-sm">Belum absen</b><span class="text-xs text-stone-500">Pegawai yang belum check-in</span></span>
        <span class="rounded-full bg-rose-50 px-2.5 py-1 text-xs font-extrabold text-rose-700">{{ attendanceNotifications?.missing.length ?? 0 }}</span>
      </Link>
    </div>
  </section>

  <!-- Perlu tindakan -->
  <section class="mt-4 rounded-[24px] border border-[#EAE3D2] bg-white p-4 shadow-[0_10px_26px_rgba(70,50,15,.06)]">
    <div class="flex items-center justify-between">
      <h2 class="font-serif text-base font-bold text-stone-900">Perlu tindakan</h2>
      <Link href="/dashboard/jobs?status=AKTIF" class="text-xs font-bold text-[#8A6420]">Berkas ›</Link>
    </div>
    <p v-if="!actions.length" class="py-4 text-sm text-stone-500">Tidak ada berkas mendesak.</p>
    <div v-else class="mt-2 divide-y divide-stone-100">
      <Link v-for="(item, i) in actions" :key="i" :href="jobUrl(item.job)" class="flex items-center gap-3 py-3">
        <span class="h-9 w-1 shrink-0 rounded-full" :class="item.late ? 'bg-rose-500' : 'bg-amber-400'" aria-hidden="true"></span>
        <span class="min-w-0 flex-1">
          <b class="block truncate text-sm">{{ item.job.title }}</b>
          <span class="block truncate text-xs text-stone-500">{{ item.job.trackingCode }} · {{ item.job.clientName || 'Tanpa client' }}</span>
        </span>
        <span class="shrink-0 text-right text-xs font-extrabold" :class="item.late ? 'text-rose-700' : 'text-amber-700'">{{ dayDiff(item.job.deadline) }}</span>
      </Link>
    </div>
  </section>

  <!-- Kehadiran -->
  <section class="mt-4 rounded-[24px] border border-[#EAE3D2] bg-white p-4 shadow-[0_10px_26px_rgba(70,50,15,.06)]">
    <div class="flex items-center gap-4">
      <span class="grid h-16 w-16 shrink-0 place-items-center rounded-full text-sm font-black text-stone-900" :style="{ background: `conic-gradient(#064636 ${attendanceRate}%, #EFE8D8 0)` }">
        <span class="grid h-12 w-12 place-items-center rounded-full bg-white">{{ attendanceRate }}%</span>
      </span>
      <div class="min-w-0 text-sm text-stone-600">
        <b class="text-stone-900">{{ attendanceToday?.present ?? 0 }} dari {{ attendanceToday?.totalStaff ?? 0 }} pegawai</b> sudah check-in
        <p class="text-xs">{{ attendanceToday?.late ?? 0 }} terlambat · {{ attendanceToday?.notCheckedOut ?? 0 }} belum check-out</p>
        <p v-if="attendanceNotifications?.missing.length" class="mt-1 truncate text-xs font-bold text-rose-700">Belum absen: {{ attendanceNotifications.missing.slice(0, 3).join(', ') }}</p>
      </div>
    </div>
  </section>
</div>
</template>
