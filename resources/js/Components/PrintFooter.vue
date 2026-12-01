<script setup lang="ts">
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import DocumentVerificationQr from "@/Components/DocumentVerificationQr.vue";

const props = withDefaults(defineProps<{
    verificationUrl: string;
    showVerification?: boolean;
    officeName?: string;
    appName?: string;
    printedLabel?: string;
}>(), { showVerification: true, printedLabel: "Dicetak Melalui" });
const page = usePage();
const branding = computed(() => (page.props.branding || {}) as { appName?: string; officeName?: string });
const officeName = computed(() => props.officeName?.trim() || branding.value.officeName?.trim() || "Kantor Notaris");
const appName = computed(() => props.appName?.trim() || branding.value.appName?.trim() || "Notaris Digital");
</script>

<template>
    <footer class="mt-10 flex items-end justify-between gap-4 border-t border-slate-300 pt-3 text-xs text-slate-500">
        <span class="min-w-0 break-words text-left">{{ printedLabel }} : {{ appName }} | {{ officeName }}</span>
        <DocumentVerificationQr v-if="showVerification && verificationUrl" :verification-url="verificationUrl" />
    </footer>
</template>
