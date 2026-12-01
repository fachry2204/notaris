<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { ArrowLeft, Info } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";

defineProps<{ employee: { id: string; name: string; role: string } }>();

const roleLabel: Record<string, string> = { ADMINISTRATOR: "Administrator", PIMPINAN: "Pimpinan" };
</script>

<template>
    <Head title="KPI tidak berlaku" />
    <AppLayout>
        <main class="mx-auto max-w-2xl space-y-5 p-3 sm:p-5">
            <Link href="/dashboard/productivity" class="inline-flex min-h-11 items-center gap-2 text-sm font-bold text-[#8A6420]">
                <ArrowLeft class="h-4 w-4" /> Kembali ke Produktivitas
            </Link>
            <section class="rounded-3xl border border-[#EAE3D2] bg-white p-6 shadow-sm">
                <span class="grid h-12 w-12 place-items-center rounded-2xl bg-[#F6EFDF] text-[#A9802F]"><Info class="h-6 w-6" /></span>
                <h1 class="mt-4 font-serif text-2xl font-bold text-stone-900">KPI tidak berlaku untuk {{ employee.name }}</h1>
                <p class="mt-2 text-stone-600">
                    Akun dengan peran {{ roleLabel[employee.role] ?? employee.role }} tidak dinilai KPI. Penilaian KPI hanya dihitung untuk staf (Staff Admin dan Support Officer).
                </p>
                <div class="mt-5 rounded-2xl border border-[#EFE2C2] bg-[#FBF6EA] p-4 text-sm text-stone-700">
                    <p class="font-bold">Mengapa tidak ada data?</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>Tidak ada skor KPI, rincian berkas, atau penugasan yang dihitung untuk peran ini.</li>
                        <li>Jika akun ini tidak ikut absensi, data kehadiran pribadinya juga tidak ditampilkan.</li>
                        <li>Untuk melihat rekap kehadiran seluruh pegawai, buka menu Absensi.</li>
                    </ul>
                </div>
            </section>
        </main>
    </AppLayout>
</template>
