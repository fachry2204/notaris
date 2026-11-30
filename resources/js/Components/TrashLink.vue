<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
defineProps<{ light?: boolean }>();
const page = usePage();
const allowed = computed(() => (page.props.auth as any)?.canManageTrash === true);
</script>

<template>
    <Link v-if="allowed" href="/dashboard/trash" aria-label="Trash" title="Trash" class="grid h-11 w-11 shrink-0 place-items-center rounded-xl transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]" :class="light ? 'text-white hover:bg-white/15' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'">
        <Trash2 aria-hidden="true" class="h-5 w-5" />
    </Link>
</template>
