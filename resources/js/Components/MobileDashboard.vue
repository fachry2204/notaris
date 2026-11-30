<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import MobileHeader from '@/Components/MobileHeader.vue';
import Icon3D from '@/Components/Icon3D.vue';
import { CalendarDays, CheckCircle2, ChevronRight, ClipboardList, Clock3, FileBarChart, FileText, Fingerprint, FolderOpen, MapPin } from '@lucide/vue';

const props = defineProps<{
    user: any;
    photo: string | null;
    attendanceEnabled: boolean;
    todayAttendance: any;
    attendanceState?: 'checkin' | 'checkout' | 'overtime-start' | 'overtime-finish' | 'done';
    staffWork: { assigned: number; active: number; completed: number; overdue: number; upcoming: Array<{ id: string; jobType: string; title: string; trackingCode: string; status: string; deadline: string | null }> } | null;
}>();

const date = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date());

// Setiap tahap: label status, teks tombol, dan tujuan halaman absen.
const STAGES = {
    checkin: { label: 'Belum absen', button: 'Absen Masuk', url: '/dashboard/pegawai/absensi/absenku', index: 0 },
    checkout: { label: 'Sudah masuk', button: 'Absen Pulang', url: '/dashboard/pegawai/absensi/absenku?action=checkout', index: 1 },
    'overtime-start': { label: 'Sudah pulang', button: 'Absen Lembur', url: '/dashboard/pegawai/absensi/absenku?action=overtime-start', index: 2 },
    'overtime-finish': { label: 'Lembur berjalan', button: 'Pulang Lembur', url: '/dashboard/pegawai/absensi/absenku?action=overtime-finish', index: 3 },
    done: { label: 'Selesai', button: 'Absensi selesai', url: '/dashboard/pegawai/absensi', index: 4 },
} as const;

const stage = computed(() => STAGES[props.attendanceState ?? 'checkin']);
const steps = ['Masuk', 'Pulang', 'Lembur', 'Pulang Lembur'];
const checkInTime = computed(() => {
    const value = props.todayAttendance?.checkIn;
    return value ? new Date(String(value).replace(' ', 'T')).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : null;
});
</script>

<template>
<main class="-m-4 pb-28 font-sans md:hidden">
  <!-- Header: warna sama dengan header kantor -->
  <div class="bg-[#064636]">
    <MobileHeader />
  </div>

  <!-- Kartu profil: gambar Notaris dengan lapisan krem agar teks tetap jelas -->
  <div class="relative mx-4 mt-4 overflow-hidden rounded-[28px] shadow-[0_14px_34px_rgba(40,30,10,.14)]">
    <div class="absolute inset-0 bg-cover bg-center" style="background-image: url('/images/dashboard/law-scale-books.jpg')" aria-hidden="true"></div>
    <div class="absolute inset-0" style="background: linear-gradient(90deg, rgba(255,253,248,.98) 0%, rgba(255,253,248,.92) 45%, rgba(255,253,248,.55) 100%)" aria-hidden="true"></div>
    <div class="relative flex items-center gap-4 p-5">
      <Link href="/dashboard/profile" aria-label="Buka profil saya" class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-2xl border-2 border-white bg-[#064636] text-lg font-black text-[#F5D77A] shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#064636]">
        <img v-if="photo" :src="photo" alt="Foto profil" class="h-full w-full object-cover" />
        <template v-else>{{ (user?.fullName || 'U').slice(0, 2).toUpperCase() }}</template>
      </Link>
      <div class="min-w-0">
        <p class="text-sm font-semibold text-stone-600">Selamat datang,</p>
        <h1 class="mt-0.5 break-words font-serif text-2xl font-bold leading-tight text-stone-900">{{ user?.fullName }}</h1>
        <p class="mt-1 text-xs font-semibold text-[#8A6420]">{{ date }}</p>
      </div>
    </div>
  </div>

  <div class="px-4 pb-4">
    <!-- Kartu absensi: status dan tombol mengikuti tahap hari ini -->
    <section v-if="attendanceEnabled" class="relative z-10 mt-4 rounded-[28px] bg-[#064636] p-5 text-white shadow-[0_14px_30px_rgba(6,70,54,.25)]">
      <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
          <span class="grid h-10 w-10 place-items-center rounded-2xl bg-white/15"><Clock3 class="h-5 w-5 text-amber-200" /></span>
          <div>
            <h2 class="text-base font-extrabold">Absensi Hari Ini</h2>
            <p class="flex items-center gap-1 text-xs text-emerald-100"><MapPin class="h-3 w-3" /> {{ checkInTime ? `Masuk ${checkInTime}` : 'Lokasi saat absensi' }}</p>
          </div>
        </div>
        <span class="shrink-0 rounded-full bg-white px-3 py-1 text-xs font-extrabold text-emerald-800">{{ stage.label }}</span>
      </div>

      <div class="mt-4 grid grid-cols-4 gap-1.5">
        <span
          v-for="(step, i) in steps"
          :key="step"
          class="rounded-lg px-0.5 py-1.5 text-center text-[9.5px] font-extrabold leading-tight whitespace-normal break-words"
          :class="i < stage.index ? 'bg-white/30 text-white' : i === stage.index ? 'bg-amber-300 text-emerald-950' : 'bg-white/10 text-emerald-100/80'"
        >{{ step }}</span>
      </div>

      <Link
        :href="stage.url"
        :aria-disabled="attendanceState === 'done'"
        :tabindex="attendanceState === 'done' ? -1 : undefined"
        class="mt-4 flex h-14 items-center justify-center gap-2.5 rounded-2xl bg-gradient-to-b from-[#ffdc7b] to-[#e7a62f] px-4 text-base font-extrabold text-[#241b0c] shadow-lg shadow-amber-900/30 transition active:scale-[.99]"
        :class="attendanceState === 'done' ? 'pointer-events-none opacity-60' : ''"
      >
        <CheckCircle2 v-if="attendanceState === 'done'" class="h-5 w-5" />
        <Fingerprint v-else class="h-5 w-5" />
        {{ stage.button }}
      </Link>
    </section>

    <!-- Ringkasan -->
    <div :class="'mt-4'" class="relative z-10 grid grid-cols-3 gap-2.5">
      <Link href="/dashboard/jobs/inbound" class="rounded-2xl border border-amber-100 bg-gradient-to-b from-[#FFF8EA] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="folder" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Berkas Saya</p>
        <p class="text-2xl font-black text-stone-900">{{ staffWork?.assigned ?? 0 }}</p>
      </Link>
      <Link v-if="user?.role !== 'SUPPORT_OFFICER'" href="/dashboard/akta" class="rounded-2xl border border-emerald-100 bg-gradient-to-b from-[#EEF8F2] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="book" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Data Akta</p>
        <p class="text-xs font-semibold text-emerald-800">Lihat daftar</p>
      </Link>
      <Link v-if="attendanceEnabled" href="/dashboard/pegawai/absensi" class="rounded-2xl border border-sky-100 bg-gradient-to-b from-[#EEF6FC] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="cal" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Kehadiran</p>
        <p class="text-xs font-semibold text-sky-800">Lihat rekap</p>
      </Link>
    </div>

    <!-- Layanan billing dan klien: tidak tersedia untuk Support Officer -->
    <div v-if="user?.role !== 'SUPPORT_OFFICER'" class="mt-4 grid grid-cols-3 gap-2.5">
      <Link href="/dashboard/quotation" class="rounded-2xl border border-rose-100 bg-gradient-to-b from-[#FFF3F4] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="file" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Quotation</p>
      </Link>
      <Link href="/dashboard/invoice" class="rounded-2xl border border-orange-100 bg-gradient-to-b from-[#FFF6EE] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="receipt" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Invoice</p>
      </Link>
      <Link href="/dashboard/clients" class="rounded-2xl border border-sky-100 bg-gradient-to-b from-[#EEF8FD] to-white p-3.5 shadow-sm">
        <span class="block h-11 w-11"><Icon3D name="users" /></span>
        <p class="mt-2 text-[11px] font-bold text-stone-600">Data Client</p>
      </Link>
    </div>

    <Link v-if="user?.source === 'user' && user?.id" :href="`/dashboard/productivity/${encodeURIComponent(user.id)}`" class="mt-4 flex items-center justify-between rounded-2xl border border-amber-200 bg-white p-4 text-stone-900 shadow-sm">
      <span class="flex items-center gap-3 text-sm font-bold"><span class="block h-9 w-9"><Icon3D name="chart" /></span> KPI Karyawan</span>
      <ChevronRight class="h-4 w-4 text-stone-400" />
    </Link>

    <section class="mt-4 rounded-3xl bg-white p-4 shadow-sm">
      <div class="flex items-center justify-between">
        <h2 class="flex items-center gap-2 text-base font-extrabold"><ClipboardList class="h-5 w-5 text-amber-600" />Pekerjaan Saya</h2>
        <Link href="/dashboard/tasks" class="text-xs font-bold text-emerald-700">Lihat semua ›</Link>
      </div>
      <p v-if="!staffWork?.upcoming?.length" class="py-5 text-xs text-stone-500">Tidak ada pekerjaan aktif.</p>
      <div v-else class="mt-2 divide-y divide-stone-100">
        <Link v-for="job in staffWork.upcoming.slice(0, 3)" :key="job.id" :href="user?.role === 'SUPPORT_OFFICER' ? '/dashboard/tasks' : `/dashboard/jobs/${job.jobType}/${job.id}`" class="flex items-center gap-3 py-3">
          <span class="block h-9 w-9 shrink-0"><Icon3D name="file" /></span>
          <span class="min-w-0 flex-1">
            <strong class="block truncate text-xs">{{ job.title }}</strong>
            <span class="text-[11px] text-stone-500">{{ job.trackingCode }}</span>
          </span>
          <span class="rounded-full bg-sky-50 px-2 py-1 text-[10px] font-bold text-sky-700">{{ job.status }}</span>
          <ChevronRight class="h-4 w-4 text-stone-400" />
        </Link>
      </div>
    </section>
  </div>
</main>
</template>
