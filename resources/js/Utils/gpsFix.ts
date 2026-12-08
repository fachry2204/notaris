/**
 * Ambil koordinat GPS yang presisi untuk absensi.
 *
 * Satu pembacaan GPS sering meleset puluhan meter. Di sini kita mengumpulkan
 * beberapa sampel dengan akurasi tinggi, lalu merata-ratakan sampel terbaik.
 * Jika akurasi hasil akhir masih di atas batas, fix ditolak agar absensi tidak
 * dicatat dengan lokasi yang tidak dapat dipercaya.
 */

export type GpsFix = {
    coords: { latitude: number; longitude: number; accuracy: number };
};

export type GpsOptions = {
    samples?: number;      // jumlah sampel yang dikumpulkan
    maxAccuracy?: number;  // akurasi maksimum (meter) untuk menerima fix
    acceptAccuracy?: number; // pembacaan dengan akurasi lebih buruk dari ini dibuang (default 100 m)
    timeoutMs?: number;    // batas waktu seluruh proses
    highAccuracy?: boolean; // false = mode lokasi jaringan (lebih cepat di PC tanpa GPS)
    maximumAge?: number;    // boleh memakai lokasi tersimpan browser selama ms ini
    onProgress?: (received: number, accuracy: number) => void;
};

export const GPS_MAX_ACCURACY_M = 20;

export function acquireAccurateFix(options: GpsOptions = {}): Promise<GpsFix> {
    const samples = options.samples ?? 5;
    const maxAccuracy = options.maxAccuracy ?? GPS_MAX_ACCURACY_M;
    const timeoutMs = options.timeoutMs ?? 20000;
    const acceptAccuracy = options.acceptAccuracy ?? 100;

    return new Promise((resolve, reject) => {
        if (!navigator.geolocation || !window.isSecureContext) {
            return reject({ code: 0, message: "GPS tidak tersedia. Pastikan aplikasi dibuka melalui HTTPS dan izin lokasi aktif." });
        }

        const collected: Array<{ latitude: number; longitude: number; accuracy: number }> = [];
        let done = false;

        const finish = () => {
            if (done) return;
            done = true;
            navigator.geolocation.clearWatch(watchId);
            clearTimeout(timer);

            const best = [...collected].sort((a, b) => a.accuracy - b.accuracy).slice(0, Math.min(3, collected.length));
            if (!best.length) {
                return reject({ code: 3, message: "Sinyal GPS belum akurat. Pindah ke area terbuka lalu coba lagi." });
            }
            const avg = best.reduce(
                (acc, p) => ({
                    latitude: acc.latitude + p.latitude / best.length,
                    longitude: acc.longitude + p.longitude / best.length,
                    accuracy: acc.accuracy + p.accuracy / best.length,
                }),
                { latitude: 0, longitude: 0, accuracy: 0 },
            );
            if (avg.accuracy > maxAccuracy) {
                return reject({ code: 3, message: `Akurasi GPS ${avg.accuracy.toFixed(0)} m belum memenuhi syarat (maksimal ${maxAccuracy} m). Pindah ke area terbuka lalu coba lagi.` });
            }
            resolve({ coords: avg });
        };

        const watchId = navigator.geolocation.watchPosition(
            (position) => {
                const accuracy = position.coords.accuracy;
                if (!Number.isFinite(accuracy) || accuracy > acceptAccuracy) return;
                collected.push({ latitude: position.coords.latitude, longitude: position.coords.longitude, accuracy });
                options.onProgress?.(collected.length, accuracy);
                if (collected.length >= samples) finish();
            },
            (error) => {
                if (done) return;
                done = true;
                navigator.geolocation.clearWatch(watchId);
                clearTimeout(timer);
                reject(error);
            },
            { enableHighAccuracy: options.highAccuracy ?? true, maximumAge: options.maximumAge ?? 0, timeout: timeoutMs },
        );

        const timer = setTimeout(finish, timeoutMs);
    });
}
