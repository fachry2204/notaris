<script setup lang="ts">
/**
 * Halaman Menu (mobile): semua modul dikelompokkan per bagian dan difilter sesuai role.
 * Daftar ini harus sejalan dengan menu sidebar di AppLayout.vue.
 */
import { computed } from "vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import Icon3D from "@/Components/Icon3D.vue";

const page = usePage<any>();
const role = computed(() => page.props.auth?.user?.role || "");

const ALL = ["ADMINISTRATOR", "PIMPINAN", "STAFFADMIN", "SUPPORT_OFFICER"];
const MANAGER = ["ADMINISTRATOR", "PIMPINAN"];
const STAFF = ["ADMINISTRATOR", "PIMPINAN", "STAFFADMIN"];

const groups = [
    { title: "Utama", items: [
        { label: "Dashboard", href: "/dashboard", icon: "home", roles: ALL },
        { label: "Statistik", href: "/dashboard/stats", icon: "chart", roles: MANAGER },
    ] },
    { title: "Billing", items: [
        { label: "Quotation", href: "/dashboard/quotation", icon: "file", roles: STAFF },
        { label: "Invoice", href: "/dashboard/invoice", icon: "receipt", roles: STAFF },
        { label: "Keuangan", href: "/dashboard/finance", icon: "wallet", roles: MANAGER },
    ] },
    { title: "Operasional", items: [
        { label: "Data Client", href: "/dashboard/clients", icon: "users", roles: STAFF },
        { label: "Data Berkas", href: "/dashboard/jobs/inbound", icon: "folder", roles: STAFF },
        { label: "Daftar Akta", href: "/dashboard/akta", icon: "book", roles: STAFF },
        { label: "Tanda Terima", href: "/dashboard/tanda-terima", icon: "check", roles: STAFF },
        { label: "Berkas Formulir", href: "/dashboard/formulir", icon: "file", roles: ALL },
        { label: "Cek Typo", href: "/dashboard/cek-typo", icon: "check", roles: ALL },
    ] },
    { title: "Pegawai", items: [
        { label: "Payroll", href: "/dashboard/payroll", icon: "coin", roles: MANAGER },
        { label: "Data Pegawai", href: "/dashboard/pegawai/data", icon: "brief", roles: MANAGER },
        { label: "Data Tugas", href: "/dashboard/tasks", icon: "check", roles: ALL },
        { label: "Absensi", href: "/dashboard/pegawai/absensi/absenku", icon: "fp", roles: ALL },
        { label: "Laporan Absensi", href: "/dashboard/pegawai/laporan", icon: "cal", roles: MANAGER },
        { label: "Produktivitas", href: "/dashboard/productivity", icon: "star", roles: MANAGER },
        { label: "KPI Karyawan", href: "/dashboard/productivity", icon: "chart", roles: ["STAFFADMIN", "SUPPORT_OFFICER"] },
    ] },
    { title: "Sistem", items: [
        { label: "Pengaturan", href: "/dashboard/settings", icon: "gear", roles: MANAGER },
        { label: "Pengguna & Akses", href: "/dashboard/system/users", icon: "shield", roles: MANAGER },
    ] },
];

const visibleGroups = computed(() =>
    groups
        .map((g) => ({ ...g, items: g.items.filter((i) => i.roles.includes(role.value)) }))
        .filter((g) => g.items.length),
);
</script>

<template>
<Head title="Menu" />
<AppLayout>
  <main class="mx-auto max-w-3xl space-y-5 p-3 sm:p-5">
    <header class="rounded-[28px] border border-[#EAE3D2] bg-white p-5 shadow-[0_10px_28px_rgba(70,50,15,.07)]">
      <h1 class="font-serif text-2xl font-bold text-stone-900">Menu</h1>
      <p class="mt-1 text-sm text-stone-500">Semua modul aplikasi, sesuai hak akses akun Anda.</p>
    </header>

    <section v-for="group in visibleGroups" :key="group.title" class="rounded-[28px] border border-[#EAE3D2] bg-white p-4 shadow-[0_10px_28px_rgba(70,50,15,.06)]" :aria-labelledby="`menu-${group.title}`">
      <h2 :id="`menu-${group.title}`" class="mb-3 px-1 text-[11px] font-black uppercase tracking-[.14em] text-[#8A6420]">{{ group.title }}</h2>
      <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
        <Link v-for="item in group.items" :key="item.label" :href="item.href" class="flex flex-col items-center gap-1.5 rounded-2xl p-2 text-center text-[11px] font-bold leading-tight text-stone-700 transition active:scale-[.98] hover:bg-[#FBF7EE]">
          <span class="block h-12 w-12"><Icon3D :name="item.icon" /></span>
          <span class="min-h-[2.2em]">{{ item.label }}</span>
        </Link>
      </div>
    </section>
  </main>
</AppLayout>
</template>
