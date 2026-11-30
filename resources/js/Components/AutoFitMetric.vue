<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = withDefaults(defineProps<{ value: string | number; maxSize?: number }>(), { maxSize: 22 });
const container = ref<HTMLElement | null>(null);
const text = ref<HTMLElement | null>(null);
let observer: ResizeObserver | undefined;
let frame = 0;
let mounted = false;
let previousWidth = -1;

function fit() {
    if (!container.value || !text.value || container.value.clientWidth === 0) return;
    // Measure the full value at its preferred size before fitting the available width.
    text.value.style.fontSize = `${props.maxSize}px`;
    const available = container.value.clientWidth;
    const natural = text.value.getBoundingClientRect().width;
    const size = natural > available ? Math.floor(props.maxSize * available / natural * 10) / 10 : props.maxSize;
    text.value.style.fontSize = `${size}px`;
}
function scheduleFit() {
    if (!mounted) return;
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(fit);
}
watch(() => [props.value, props.maxSize], scheduleFit, { flush: 'post' });
onMounted(() => {
    mounted = true;
    fit();
    observer = new ResizeObserver(entries => {
        const width = entries[0]?.contentRect.width ?? 0;
        if (width !== previousWidth) { previousWidth = width; scheduleFit(); }
    });
    if (container.value) observer.observe(container.value);
    document.fonts.ready.then(scheduleFit);
    document.fonts.addEventListener('loadingdone', scheduleFit);
});
onBeforeUnmount(() => {
    mounted = false;
    observer?.disconnect();
    cancelAnimationFrame(frame);
    document.fonts.removeEventListener('loadingdone', scheduleFit);
});
</script>

<template>
    <p ref="container" class="min-w-0 font-black leading-[1.1] tracking-tight tabular-nums" :title="String(value)">
        <span ref="text" class="inline-block whitespace-nowrap align-top" :style="{ fontSize: `${maxSize}px` }">{{ value }}</span>
    </p>
</template>
