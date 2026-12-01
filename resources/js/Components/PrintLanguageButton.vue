<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";
import { ChevronDown, Printer } from "@lucide/vue";
import { DOC_LANGUAGES, saveTemporaryTranslations, withDocLang, type DocLang, type DocTranslations } from "@/Utils/documentLanguage";
import EnglishTranslationPrompt from "@/Components/EnglishTranslationPrompt.vue";

/**
 * Tombol Cetak yang menawarkan pilihan bahasa dokumen sebelum halaman cetak dibuka di tab baru.
 * Kelas tombol diteruskan dari halaman agar tampilannya mengikuti tombol di sekitarnya.
 */
const props = defineProps<{ printUrl: string; buttonClass?: string; iconClass?: string; texts?: string[] }>();
const prompting = ref(false);
const root = ref<HTMLElement | null>(null);
const open = ref(false);

const descriptions: Record<DocLang, string> = { id: "Cetak dalam Bahasa Indonesia", en: "Print in English" };

const openPrint = (lang: DocLang, translations: DocTranslations = {}) => {
    window.open(withDocLang(props.printUrl, lang, saveTemporaryTranslations(translations)), "_blank", "noopener");
};
const choose = (lang: DocLang) => {
    open.value = false;
    // English dengan isian bebas berbahasa Indonesia: tanyakan dulu apakah ingin mengisi terjemahannya.
    if (lang === "en" && props.texts?.length) { prompting.value = true; return; }
    openPrint(lang);
};
const proceed = (translations: DocTranslations) => { prompting.value = false; openPrint("en", translations); };
const onDocumentClick = (event: MouseEvent) => {
    if (open.value && root.value && !root.value.contains(event.target as Node)) open.value = false;
};
const onKeydown = (event: KeyboardEvent) => { if (event.key === "Escape") open.value = false; };
onMounted(() => { document.addEventListener("click", onDocumentClick); document.addEventListener("keydown", onKeydown); });
onBeforeUnmount(() => { document.removeEventListener("click", onDocumentClick); document.removeEventListener("keydown", onKeydown); });
</script>

<template>
    <div ref="root" class="relative inline-block">
        <button type="button" :class="buttonClass" aria-haspopup="menu" :aria-expanded="open" @click="open = !open">
            <Printer :class="iconClass || 'h-4 w-4'" aria-hidden="true" />Cetak<ChevronDown class="h-3.5 w-3.5 text-stone-500" aria-hidden="true" />
        </button>
        <div v-if="open" role="menu" aria-label="Pilih bahasa cetak" class="absolute left-0 top-full z-40 mt-1 w-60 rounded-xl border border-[#EAE3D2] bg-white p-1.5 shadow-lg">
            <p class="px-3 pb-1 pt-1.5 text-[10px] font-black uppercase tracking-wider text-stone-500">Bahasa dokumen</p>
            <button v-for="language in DOC_LANGUAGES" :key="language.value" type="button" role="menuitem" class="flex w-full flex-col rounded-lg px-3 py-2 text-left hover:bg-[#FBF7EE] focus:bg-[#FBF7EE] focus:outline-none" @click="choose(language.value)">
                <span class="text-sm font-bold text-stone-900">{{ language.label }}</span>
                <span class="text-xs text-stone-500">{{ descriptions[language.value] }}</span>
            </button>
        </div>
        <EnglishTranslationPrompt :open="prompting" :texts="texts || []" action="cetak" @proceed="proceed" @cancel="prompting = false" />
    </div>
</template>
