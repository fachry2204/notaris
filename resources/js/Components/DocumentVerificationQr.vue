<script setup lang="ts">
import { ref, watch } from "vue";
import QRCode from "qrcode";

const props = withDefaults(defineProps<{ verificationUrl: string; compact?: boolean }>(), { compact: false });
const qr = ref("");
watch(() => props.verificationUrl, async (url) => {
    qr.value = "";
    const generated = url ? await QRCode.toDataURL(url, { margin: 2, width: 240, errorCorrectionLevel: "M" }) : "";
    if (props.verificationUrl === url) qr.value = generated;
}, { immediate: true });
</script>

<template>
    <figure class="verification-qr" :class="{ 'verification-qr-compact': compact }">
        <img v-if="qr" :src="qr" :width="compact ? 72 : 96" :height="compact ? 72 : 96" alt="QR verifikasi dokumen" />
    </figure>
</template>

<style scoped>
.verification-qr { display: flex; flex-shrink: 0; flex-direction: column; align-items: center; gap: 4px; margin: 0; text-align: center; }
.verification-qr img { display: block; width: 96px; height: 96px; }
.verification-qr-compact { width: 80px; font-size: 9px; line-height: 1.35; color: var(--muted-foreground); }
.verification-qr-compact img { width: 72px; height: 72px; }
</style>
