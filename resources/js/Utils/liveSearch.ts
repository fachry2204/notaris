import { watch, type WatchSource } from 'vue';

/** Jalankan pencarian otomatis sesaat setelah pengguna berhenti mengetik, tanpa menekan Enter. */
export function liveSearch(source: WatchSource<string>, run: () => void, delay = 350) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    watch(source, () => {
        clearTimeout(timer);
        timer = setTimeout(run, delay);
    });
}
