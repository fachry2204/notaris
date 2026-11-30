<script setup lang="ts">
import { computed } from "vue";
import { Head, useForm, usePage } from "@inertiajs/vue3";
import { LockKeyhole } from "@lucide/vue";

const props = withDefaults(
    defineProps<{ adminMode?: boolean; loginAction?: string }>(),
    { adminMode: false, loginAction: "/login" },
);
const page = usePage<any>();
const branding = computed(() => page.props.branding || {});
const content = computed(() => branding.value.frontend || {});
const officeName = computed(() => branding.value.officeName?.trim() || 'Kantor Notaris');
const form = useForm({ username: "", password: "" });
const submit = () => form.post(props.loginAction);
</script>

<template>
    <Head :title="adminMode ? 'Login Administrator' : 'Masuk'" />
    <main class="grid min-h-screen grid-rows-[auto_1fr] bg-[#F7F4EB] lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:grid-rows-1">
        <!-- Panel merek: charcoal + emas, hanya sebagai aksen (bukan seluruh latar) -->
        <section class="relative overflow-hidden bg-[#12110e] px-6 py-6 text-[#f5ecdc] lg:flex lg:flex-col lg:justify-between lg:px-12 lg:py-12">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_80%_10%,rgba(201,154,61,.22),transparent_45%)]" />
            <div class="relative flex items-center gap-3">
                <img v-if="branding.logoUrl" :src="branding.logoUrl" :alt="branding.appName" class="h-12 w-12 shrink-0 rounded-xl object-contain" />
                <span v-else class="grid h-12 w-12 shrink-0 place-items-center rounded-xl border border-[#745b2c] bg-[#211b11] text-[#d7aa4d]">
                    <LockKeyhole class="h-6 w-6" />
                </span>
                <div class="min-w-0">
                    <p class="font-serif text-lg font-bold tracking-wide text-[#E5B842]">{{ content.loginEyebrow || branding.appName || 'Notaris Digital' }}</p>
                    <p class="break-words text-xs font-medium leading-relaxed text-[#D8C9AA]">{{ officeName }}</p>
                </div>
            </div>
            <div class="relative mt-10 hidden max-w-md lg:block">
                <p class="font-serif text-4xl font-bold leading-tight text-[#fff8e9]">Administrasi kantor notaris yang tertib dan terpercaya.</p>
                <p class="mt-4 text-sm leading-relaxed text-[#AFA695]">Berkas, akta, penagihan, dan absensi pegawai dikelola dalam satu sistem.</p>
            </div>
            <p class="relative mt-10 hidden text-xs text-[#8A8170] lg:block">© {{ new Date().getFullYear() }} {{ officeName }}</p>
        </section>

        <section class="grid place-items-center px-5 py-10 sm:px-8">
            <form @submit.prevent="submit" class="w-full max-w-md rounded-3xl border border-[#E8DCC0] bg-white p-7 shadow-[0_14px_38px_rgba(50,38,15,0.08)] sm:p-9">
                <p v-if="adminMode" class="mb-3 inline-flex rounded-full border border-[#E7D7AE] bg-[#FBF6EA] px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#8A6420]">Backend Administrator</p>
                <h1 class="font-serif text-3xl font-bold text-stone-900">
                    {{ adminMode ? "Login Administrator" : (content.loginTitle || "Selamat datang") }}
                </h1>
                <p class="mt-2 text-sm text-stone-500">
                    {{ adminMode ? "Masuk untuk mengatur sistem dan seluruh halaman depan." : (content.loginSubtitle || "Masuk menggunakan akun Anda.") }}
                </p>
                <label for="login-username" class="mt-8 block text-sm font-bold text-stone-800">Username</label>
                <input id="login-username" v-model="form.username" name="username" autocomplete="username" autofocus :aria-invalid="!!form.errors.username" aria-describedby="login-error" class="mt-2 h-12 w-full rounded-xl border-[#DED3BD]" />
                <p id="login-error" role="alert" class="mt-1.5 min-h-[1rem] text-xs font-semibold text-rose-700">{{ form.errors.username }}</p>
                <label for="login-password" class="mt-4 block text-sm font-bold text-stone-800">Password</label>
                <input id="login-password" v-model="form.password" name="password" type="password" autocomplete="current-password" class="mt-2 h-12 w-full rounded-xl border-[#DED3BD]" />
                <button :disabled="form.processing" class="mt-8 h-12 w-full rounded-xl bg-[#c99a3d] px-4 font-black text-[#17120a] shadow-md shadow-amber-900/10 transition hover:bg-[#dfb458] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#c99a3d] focus-visible:ring-offset-2 disabled:opacity-50">
                    {{ form.processing ? "Memproses…" : "Masuk" }}
                </button>
                <a href="/cekberkas" class="mt-5 block text-center text-xs font-semibold text-[#8A6420] hover:underline">Client? Cek status berkas tanpa login →</a>
            </form>
        </section>
    </main>
</template>
