<script setup lang="ts">
import DataPagination from "@/Components/DataPagination.vue";
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Calendar, MapPin, MessageSquare, Search, User, UserPlus, Users, ChevronRight } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClientDeleteButton from '@/Components/ClientDeleteButton.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import StatCard from "@/Components/DesignSystem/StatCard.vue";
import { normalizePhone } from '@/Utils/phone';
import { liveSearch } from '@/Utils/liveSearch';

const props = defineProps<{ clients: any; search: string; stats: {total:number;individual:number;corporate:number}; type?: string }>();
const query = ref(props.search || '');
const filter = ref<'all'|'individual'|'corporate'>(props.type === 'individual' || props.type === 'corporate' ? props.type : 'all');
const visible = computed(() => props.clients.data);
const find = () => router.get('/dashboard/clients', { search: query.value, type: filter.value === 'all' ? '' : filter.value }, { preserveState: true, replace: true });
liveSearch(query, find);
const clientId = (x:any) => `CL-${String(x.indexNo || 0).padStart(4, '0')}`;
// Tampilan seragam +62...; data lama berformat 08... atau +62 812-... ikut dirapikan. Tautan WhatsApp memakai angka aslinya.
const phoneLabel = (phone?: string | null) => (phone ? normalizePhone(phone) || phone : '-');
const birthday = (x:any) => x.birthday ? new Date(x.birthday).toLocaleDateString('id-ID',{day:'numeric',month:'long'}) : '';
const cards = computed(() => [
  {id:'all',label:'Total Client',value:props.stats.total,icon:Users, tone:'gold' as const, note:'Seluruh client terdaftar'},
  {id:'individual',label:'Perorangan',value:props.stats.individual,icon:User, tone:'neutral' as const, note:'Client individu'},
  {id:'corporate',label:'Badan Hukum',value:props.stats.corporate,icon:Building2, tone:'info' as const, note:'Perusahaan & lembaga'},
]);
</script>

<template>
  <Head title="Data Client" />
  <AppLayout>
    <main class="mx-auto max-w-7xl space-y-6 p-3 sm:p-5">
      <!-- Header section -->
      <PageHeader hide-mobile-icon title="Data Client" section="Operasional / Client" description="Kelola informasi lengkap client dan riwayat kerjasamanya."><template #icon><Users class="h-6 w-6" /></template><template #actions><Link href="/dashboard/clients/new" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[var(--primary)] px-5 text-sm font-bold text-white shadow-md transition hover:opacity-90"><UserPlus class="h-4 w-4" /> Tambah Client</Link></template></PageHeader>

      <!-- Stats section -->
      <div class="grid grid-cols-3 gap-3">
        <StatCard v-for="card in cards" :key="card.id" :label="card.label" :value="card.value" :note="card.note" :icon="card.icon" :tone="card.tone" interactive :selected="filter===card.id" @activate="filter=card.id as any; find()" />
      </div>

      <!-- Search control -->
      <div class="flex items-center justify-between gap-4">
        <form @submit.prevent="find" class="relative flex-1">
          <Search class="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"/>
          <input v-model="query" class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm font-medium focus:border-[var(--primary)] focus:ring-2 focus:ring-[var(--primary)]/20" placeholder="Cari nama, nomor HP, atau alamat client..." />
        </form>
      </div>

      <DataPagination :data="clients" summary-only />
            <!-- MOBILE CARDVIEW -->
      <div class="space-y-3.5 md:hidden">
        <div v-if="!visible.length" class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
          Tidak ada data client.
        </div>
        <div
          v-for="client in visible"
          :key="client.id"
          class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2">
                <span class="font-bold text-sm text-slate-900">{{client.name}}</span>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-black uppercase tracking-wider bg-[var(--primary)]/10" :style="{ color: 'var(--primary)' }">{{clientId(client)}}</span>
              </div>
              <p v-if="client.birthday" class="mt-1 flex items-center gap-1 text-xs text-slate-500">
                <Calendar class="h-3 w-3" />
                <span>{{birthday(client)}}</span>
              </p>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider"
              :class="client.type==='corporate'?'bg-sky-100 text-sky-800 border border-sky-300':'bg-purple-100 text-purple-800 border border-purple-300'"
            >
              {{client.type==='corporate'?'Badan Hukum':'Individu'}}
            </span>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2 text-xs border-t border-slate-100 pt-3 text-slate-600">
            <div class="flex items-center gap-2">
              <code class="whitespace-nowrap rounded bg-slate-100 px-2 py-0.5 font-mono text-xs">{{phoneLabel(client.phone)}}</code>
              <a v-if="client.phone" :href="`https://wa.me/${normalizePhone(client.phone).replace(/\D/g,'')}`" target="_blank" class="grid h-7 w-7 place-items-center rounded-full bg-emerald-50 text-emerald-600 hover:bg-emerald-500 hover:text-white transition-colors">
                <MessageSquare class="h-3.5 w-3.5"/>
              </a>
            </div>
            <div class="flex items-center gap-2">
              <Link :href="`/dashboard/clients/${client.id}`" class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-bold transition-all hover:bg-slate-50" :style="{ borderColor: 'color-mix(in srgb, var(--primary) 30%, transparent)', color: 'var(--primary)' }">
                <span>Detail</span>
                <ChevronRight class="h-3 w-3" />
              </Link>
              <ClientDeleteButton :client-id="client.id" :client-name="client.name" />
            </div>
          </div>
        </div>
      </div>

      <!-- DESKTOP TABLE VIEW -->
      <div class="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
          <table class="data-grid w-full table-fixed text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50/80 text-xs font-bold uppercase tracking-wider text-slate-500">
              <tr>
                <th class="w-[27%] p-4 pl-6">Client</th>
                <th class="w-[125px] px-3">Jenis Client</th>
                <th class="w-[185px] px-3">Nomor Handphone</th>
                <th class="px-3">Alamat</th>
                <th class="w-[150px] pr-6 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="!visible.length">
                <td colspan="5" class="py-16 text-center text-slate-500">Tidak ada data client.</td>
              </tr>
              <tr v-for="client in visible" :key="client.id" class="hover:bg-slate-50/80 transition-colors">
                <td class="p-4 pl-6 align-middle">
                  <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="font-bold text-slate-800">{{client.name}}</span>
                    <span class="shrink-0 whitespace-nowrap rounded bg-[var(--primary)]/10 px-1.5 py-0.5 text-[10px] font-black uppercase tracking-wider" :style="{ color: 'var(--primary)' }">{{clientId(client)}}</span>
                  </div>
                  <div v-if="client.birthday" class="mt-1 flex items-center gap-1 text-xs text-slate-500">
                    <Calendar class="h-3 w-3"/>
                    <span>{{birthday(client)}}</span>
                  </div>
                </td>
                <td class="px-3 align-middle">
                  <span class="whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wider" :class="client.type==='corporate'?'bg-sky-100 text-sky-800 border border-sky-200':'bg-purple-100 text-purple-800 border border-purple-200'">
                    {{client.type==='corporate'?'Badan Hukum':'Individu'}}
                  </span>
                </td>
                <td class="px-3 align-middle">
                  <div class="flex items-center gap-2">
                    <code class="whitespace-nowrap rounded bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">{{phoneLabel(client.phone)}}</code>
                    <a v-if="client.phone" :href="`https://wa.me/${normalizePhone(client.phone).replace(/\D/g,'')}`" target="_blank" class="grid h-7 w-7 place-items-center rounded-full bg-emerald-50 text-emerald-600 hover:bg-emerald-500 hover:text-white transition-colors">
                      <MessageSquare class="h-3.5 w-3.5"/>
                    </a>
                  </div>
                </td>
                <td class="px-3 align-middle">
                  <div class="flex items-center gap-1.5 text-xs text-slate-600">
                    <MapPin class="h-3.5 w-3.5 shrink-0 text-slate-400"/>
                    <span class="line-clamp-2 break-words" :title="client.address||''">{{client.address||'-'}}</span>
                  </div>
                </td>
                <td class="pr-6 text-right align-middle">
                  <div class="flex justify-end items-center gap-2">
                    <Link :href="`/dashboard/clients/${client.id}`" class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-bold transition-all hover:bg-slate-50" :style="{ borderColor: 'color-mix(in srgb, var(--primary) 30%, transparent)', color: 'var(--primary)' }">
                      <span>Detail</span>
                      <ChevronRight class="h-3 w-3" />
                    </Link>
                    <ClientDeleteButton :client-id="client.id" :client-name="client.name" />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    <DataPagination :data="clients" navigation-only />
        </main>
  </AppLayout>
</template>
