import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { execSync } from 'node:child_process';

// Versi di footer "ver 1.0.N": N = jumlah commit, otomatis naik setiap deploy. Tooltip: commit + waktu build.
const git = (cmd) => { try { return execSync(cmd, { stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim(); } catch { return ''; } };
const commitCount = git('git rev-list --count HEAD');
const commit = git('git rev-parse --short HEAD');
const built = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date());
const appVersion = commitCount ? `1.0.${commitCount}` : '1.0';
const appBuild = [commit, built].filter(Boolean).join(' · ');

export default defineConfig({
    define: { __APP_VERSION__: JSON.stringify(appVersion), __APP_BUILD__: JSON.stringify(appBuild) },
    plugins: [
        laravel({
            input: 'resources/js/app.ts',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});
