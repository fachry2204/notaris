<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CalendarDays, ExternalLink } from '@lucide/vue';
import { attendanceDuration, attendanceTime } from '@/Utils/attendance';

// Halaman Detail KPI bersifat baca saja. Pengajuan dan persetujuan lembur dikelola di halaman Lembur.
const props = defineProps<{ employeeId: string; periodLabel: string; attendance: any[]; overtimeRequests: any[]; startTime: string }>();
const page = usePage<any>();
const canManageOvertime = computed(() => ['ADMINISTRATOR', 'PIMPINAN'].includes(page.props.auth?.user?.role));

const date = (value: string) => new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const labels: Record<string, string> = { ACTIVE: 'Sedang lembur', PENDING: 'Menunggu pemeriksaan', APPROVED: 'Lembur diterima', REJECTED: 'Lembur ditolak' };
</script>

<template>
<section class="kpi-card xl:col-span-2" aria-labelledby="kpi-attendance-title">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div class="section-title"><CalendarDays class="h-5 w-5" /><h2 id="kpi-attendance-title" class="kpi-title">Riwayat Absensi</h2></div>
    <a v-if="canManageOvertime" href="/dashboard/pegawai/absensi/overtime" class="kpi-button-secondary inline-flex items-center gap-2 text-sm"><ExternalLink class="h-4 w-4" />Kelola pengajuan lembur</a>
  </div>
  <p class="kpi-muted mt-2 text-sm">{{ periodLabel }} · Jam masuk kantor {{ startTime }}. Total lembur hanya menghitung hasil yang diterima pimpinan.</p>

  <div class="mt-4 overflow-x-auto">
    <table class="kpi-table attendance-table">
      <thead><tr><th>Tanggal</th><th>Absen Masuk</th><th>Absen Pulang</th><th>Jam Kerja</th><th>Lembur</th><th>Menit Terlambat</th></tr></thead>
      <tbody>
        <tr v-for="(row, i) in attendance" :key="i">
          <td class="whitespace-nowrap font-semibold">{{ date(row.date) }}</td>
          <td>{{ attendanceTime(row.checkIn) }}</td>
          <td>{{ attendanceTime(row.checkOut) }}</td>
          <td>{{ row.invalidInterval ? 'Waktu tidak valid' : attendanceDuration(row.workMinutes) }}</td>
          <td><span class="kpi-chip" :class="row.overtimeMinutes ? 'overtime-approved' : ''">{{ attendanceDuration(row.overtimeMinutes) }}</span></td>
          <td><span :class="row.lateMinutes ? 'kpi-chip kpi-chip-alert' : ''">{{ row.lateMinutes == null ? '-' : `${row.lateMinutes} menit` }}</span></td>
        </tr>
        <tr v-if="!attendance.length"><td colspan="6" class="kpi-muted">Belum ada catatan absensi pada periode ini.</td></tr>
      </tbody>
    </table>
  </div>
  <p class="kpi-note mt-3">Jam kerja adalah selisih absen masuk–pulang, termasuk waktu istirahat dan lembur. Catatan tanpa absen pulang belum dihitung. Menit terlambat adalah selisih dari jam masuk kantor, sebelum toleransi potongan payroll.</p>

  <div class="mt-6">
    <h3 class="font-bold">Pengajuan Lembur</h3>
    <div v-if="overtimeRequests.length" class="mt-3 overflow-x-auto">
      <table class="kpi-table attendance-table">
        <thead><tr><th>Tanggal / Waktu</th><th>Durasi</th><th>Keperluan</th><th>Status / Catatan</th></tr></thead>
        <tbody>
          <tr v-for="item in overtimeRequests" :key="item.id">
            <td class="whitespace-nowrap">{{ date(item.date) }}<br /><span class="kpi-muted">{{ attendanceTime(item.start_at) }}–{{ attendanceTime(item.end_at) }}</span></td>
            <td>{{ attendanceDuration(item.minutes) }}</td>
            <td class="request-reason">{{ item.reason }}</td>
            <td>
              <span class="kpi-chip" :class="item.status === 'APPROVED' ? 'overtime-approved' : item.status === 'REJECTED' ? 'kpi-chip-alert' : ''">{{ labels[item.status] }}</span>
              <p v-if="item.review_notes" class="mt-2 text-xs">{{ item.review_notes }}</p>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-else class="kpi-muted mt-2 text-sm">Belum ada pengajuan lembur pada periode ini.</p>
  </div>
</section>
</template>
