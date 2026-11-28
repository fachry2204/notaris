<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ value?: string | null }>();
const lines = computed(() => (props.value ?? '').replace(/\r\n?/g, '\n').split('\n'));
</script>

<template>
    <p class="multiline-text"><template v-for="(line, index) in lines" :key="index"><br v-if="index > 0" />{{ line }}</template></p>
</template>

<style scoped>
.multiline-text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
</style>
