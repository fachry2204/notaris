<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import AutoFitMetric from '@/Components/AutoFitMetric.vue';

/**
 * Kartu ringkasan bersama untuk seluruh halaman (sesuai prototipe desktop):
 * kartu putih krem, border emas tipis, label kecil kapital, angka tebal.
 * Warna status hanya dipakai pada angka dan catatan, bukan latar kartu.
 */
type Tone = 'neutral' | 'gold' | 'info' | 'success' | 'warning' | 'danger';

const props = withDefaults(defineProps<{
  label: string;
  value: string | number;
  note?: string;
  icon?: Component;
  tone?: Tone;
  href?: string;
  interactive?: boolean;
  selected?: boolean;
  maxSize?: number;
}>(), { tone: 'neutral', maxSize: 22 });
defineEmits<{ activate: [] }>();

const toneClass: Record<Tone, { value: string; note: string; icon: string }> = {
  neutral: { value: 'text-stone-900', note: 'text-stone-500', icon: 'bg-[#F6EFDF] text-[#A9802F]' },
  gold: { value: 'text-[#8A6420]', note: 'text-[#A9802F]', icon: 'bg-[#F6EFDF] text-[#A9802F]' },
  info: { value: 'text-sky-800', note: 'text-sky-700', icon: 'bg-sky-50 text-sky-700' },
  success: { value: 'text-emerald-700', note: 'text-emerald-700', icon: 'bg-emerald-50 text-emerald-700' },
  warning: { value: 'text-amber-700', note: 'text-amber-700', icon: 'bg-amber-50 text-amber-700' },
  danger: { value: 'text-rose-700', note: 'text-rose-700', icon: 'bg-rose-50 text-rose-700' },
};
const tones = computed(() => toneClass[props.tone]);
const tag = computed(() => (props.href ? Link : props.interactive ? 'button' : 'article'));
</script>

<template>
<component
  :is="tag"
  :href="href"
  :type="interactive && !href ? 'button' : undefined"
  :aria-pressed="interactive && !href ? !!selected : undefined"
  @click="interactive && !href && $emit('activate')"
  :class="[selected ? 'ds-stat-selected' : '', (href || interactive) ? 'ds-stat-action' : '']"
  class="ds-stat group flex min-w-0 flex-col rounded-2xl border border-[#EAE3D2] bg-white p-3 text-left shadow-[0_2px_10px_rgba(40,30,10,0.03)] md:p-4"
>
  <div class="flex min-w-0 items-start justify-between gap-3">
    <p class="min-w-0 text-[10px] font-bold uppercase leading-snug tracking-wider text-stone-500 md:text-[11px]">{{ label }}</p>
    <span v-if="icon" class="grid h-6 w-6 shrink-0 place-items-center rounded-lg md:h-7 md:w-7" :class="tones.icon" aria-hidden="true">
      <component :is="icon" class="h-3 w-3 md:h-3.5 md:w-3.5" />
    </span>
  </div>
  <AutoFitMetric :value="value" :max-size="maxSize" class="mt-1 font-black tracking-tight" :class="tones.value" />
  <p v-if="note" class="mt-1 hidden text-[11px] leading-snug md:block" :class="tones.note">{{ note }}</p>
  <slot />
</component>
</template>

<style scoped>
.ds-stat { transition: border-color .2s, transform .2s, box-shadow .2s; }
.ds-stat-action:hover { border-color: #D4AF37; box-shadow: 0 6px 18px rgba(40, 30, 10, .07); transform: translateY(-1px); }
.ds-stat-action:focus-visible { outline: 2px solid #c99a3d; outline-offset: 2px; }
.ds-stat-selected { border-color: #C99A3D !important; box-shadow: 0 0 0 1px #C99A3D, 0 6px 18px rgba(201, 154, 61, .14); }
</style>
