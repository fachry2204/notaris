<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import {
    ArrowLeft,
    Camera,
    CameraOff,
    CheckCircle2,
    Clock,
    Fingerprint,
    MapPin,
    Navigation,
    RefreshCcw,
    SwitchCamera,
    TriangleAlert,
    UserCheck,
    X,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import AttendanceLocationMap from '@/Components/AttendanceLocationMap.vue';
import { distanceMeters } from '@/Utils/geofence';
import { acquireAccurateFix, GPS_MAX_ACCURACY_M } from '@/Utils/gpsFix';
const gpsProgress = ref('');
const gpsSamples = ref(0);
const gpsAccuracy = ref<number | null>(null);

const props = defineProps<{ today: any; hasStaff: boolean; attendanceDisabled?: boolean; checkoutRequested: boolean; attendanceSettings: any; activeOvertime?: any; overtimeAction?: string | null }>();
const attendancePage = usePage<any>();
const isOvertime = computed(() => Boolean(props.overtimeAction));
const actionTitle = computed(() => props.overtimeAction === 'overtime-finish' ? 'Selesai Lembur' : 'Mulai Lembur');
const checkInComplete = computed(() => Boolean(!isOvertime.value && props.today?.checkIn && !props.today?.checkOut && !props.checkoutRequested));

const f = useForm({
    attendanceAction: props.overtimeAction || (props.checkoutRequested ? "checkout" : "checkin"),
    reason: '',
    workLocationType: "Office",
    locationLabel: "",
    locationSource: "gps" as "gps" | "manual",
    latitude: null as number | null,
    longitude: null as number | null,
    locationAccuracy: null as number | null,
    photo: null as File | null,
});

const videoElement = ref<HTMLVideoElement | null>(null);
const canvasElement = ref<HTMLCanvasElement | null>(null);
const cameraStream = ref<MediaStream | null>(null);
const cameraActive = ref(false);
const cameraLoading = ref(false);
const cameraError = ref("");
const photoPreview = ref("");
const cameraFacing = ref<"user" | "environment">("user");
const currentTime = ref(new Date());
const locating = ref(false);
const findingAddress = ref(false);
const locationError = ref("");
const manualAddress = ref(false);
const photoNotice = ref("");
const permissionDialog = ref(false);
const permissionBusy = ref(false);
const gpsPermission = ref<'unknown' | 'prompt' | 'granted' | 'denied'>('unknown');
const cameraPermission = ref<'unknown' | 'prompt' | 'granted' | 'denied'>('unknown');
const permissionMessage = ref('');
const refreshPermissions = async () => {
    if (!navigator.permissions?.query) return;
    await Promise.allSettled([
        navigator.permissions.query({ name: 'geolocation' }).then((result) => { gpsPermission.value = result.state; result.onchange = () => { gpsPermission.value = result.state; }; }),
        navigator.permissions.query({ name: 'camera' as PermissionName }).then((result) => { cameraPermission.value = result.state; result.onchange = () => { cameraPermission.value = result.state; }; }),
    ]);
};
const requestPermissions = async () => {
    permissionMessage.value = '';
    if (!window.isSecureContext || !navigator.geolocation || !navigator.mediaDevices?.getUserMedia) {
        permissionMessage.value = 'Kamera atau lokasi tidak tersedia. Buka aplikasi melalui HTTPS dan aktifkan kamera serta layanan lokasi perangkat.';
        return;
    }
    permissionBusy.value = true;
    const locationRequest = new Promise<boolean>((resolve) => navigator.geolocation.getCurrentPosition(
        () => { gpsPermission.value = 'granted'; resolve(true); },
        (error) => { if (error.code === error.PERMISSION_DENIED) gpsPermission.value = 'denied'; resolve(false); },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    ));
    const cameraRequest = navigator.mediaDevices.getUserMedia({ video: true, audio: false })
        .then((stream) => { stream.getTracks().forEach((track) => track.stop()); cameraPermission.value = 'granted'; return true; })
        .catch((error: unknown) => { if (error instanceof DOMException && (error.name === 'NotAllowedError' || error.name === 'SecurityError')) cameraPermission.value = 'denied'; return false; });
    const [locationOk, cameraOk] = await Promise.all([locationRequest, cameraRequest]);
    permissionBusy.value = false;
    if (locationOk && cameraOk) { permissionDialog.value = false; locate(); }
    else permissionMessage.value = 'Izin belum lengkap. Jika permintaan tidak muncul atau sebelumnya ditolak, ubah izin di pengaturan situs atau perangkat, lalu tekan Coba Lagi.';
};
// PC/laptop tidak punya GPS: browser hanya memberi satu lokasi kasar (Wi-Fi/IP), jadi jangan menunggu 5 sampel presisi.
const isDesktop = !/Mobi|Android|iPhone|iPad|iPod|Tablet|Silk|Windows Phone/i.test(navigator.userAgent);
const DESKTOP_MAX_ACCURACY_M = 300;
const gpsSampleTarget = isDesktop ? 1 : 5;
const officeMaxAccuracy = isDesktop ? DESKTOP_MAX_ACCURACY_M : GPS_MAX_ACCURACY_M;
const locationResolved = computed(() => f.latitude !== null && f.longitude !== null && Boolean(f.locationLabel.trim()));
const officeDistance = computed(() => f.latitude!==null && f.longitude!==null && props.attendanceSettings.office_latitude!==null && props.attendanceSettings.office_longitude!==null
    ? distanceMeters(Number(props.attendanceSettings.office_latitude),Number(props.attendanceSettings.office_longitude),f.latitude,f.longitude) : null);
const officeWarning = computed(() => {
    if(f.workLocationType!=='Office')return '';
    if(props.attendanceSettings.office_latitude===null || props.attendanceSettings.office_longitude===null)return 'Lokasi kantor belum diatur. Hubungi pimpinan atau admin.';
    const slack = isDesktop ? Math.min(f.locationAccuracy ?? 0, DESKTOP_MAX_ACCURACY_M) : 0;
    return officeDistance.value!==null && officeDistance.value-slack>props.attendanceSettings.office_radius_meters ? 'Anda tidak berada di sekitar kantor.' : '';
});
watch(()=>[f.workLocationType,f.latitude,f.longitude],()=>f.clearErrors('workLocationType'));
// Syarat akurasi hanya berlaku untuk Office. Kalau jenisnya diganti ke WFH/Dinas Luar setelah gagal karena akurasi,
// pesan lama dihapus dan lokasi dicari ulang dengan aturan yang sesuai.
watch(()=>f.workLocationType,(value)=>{
    if(value==='Office'||!locationError.value)return;
    locationError.value='';
    if(!locationResolved.value)locate();
});
watch(() => [f.latitude, f.longitude, f.locationLabel, f.workLocationType], () => {
    if (!f.photo) return;
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = "";
    f.photo = null;
    photoNotice.value = "Lokasi berubah. Silakan ambil ulang foto agar sesuai dengan lokasi terbaru.";
});
const currentDateTime = computed(() => {
    const pad = (value: number) => String(value).padStart(2, "0");
    const date = currentTime.value;
    return `${pad(date.getDate())}-${pad(date.getMonth() + 1)}-${date.getFullYear()} · ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
});
let clockTimer: ReturnType<typeof setInterval> | null = null;

const workModes = [
    { label: 'Office', value: 'Office' },
    { label: 'WFH', value: 'WFH' },
    { label: 'WFC', value: 'WFC' },
    { label: 'Dinas Luar', value: 'Dinas Luar' },
];
const pageTitle = computed(() => props.attendanceDisabled && !props.hasStaff ? 'Absensi' : isOvertime.value ? actionTitle.value : props.today?.checkOut ? 'Absensi Selesai' : props.checkoutRequested ? 'Absen Pulang' : 'Absen Masuk');
const todayLabel = computed(() => new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(currentTime.value));
const wibTime = computed(() => new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false }).format(currentTime.value).replace('.', ':'));
const gpsState = computed(() => {
    if (locating.value) return { label: 'Mencari…', tone: 'text-amber-700' };
    if (locationResolved.value) return f.locationAccuracy !== null && f.locationAccuracy <= officeMaxAccuracy
        ? { label: 'Akurat', tone: 'text-emerald-700' }
        : { label: 'Kurang akurat', tone: 'text-amber-700' };
    if (locationError.value) return { label: 'Gagal', tone: 'text-rose-700' };
    return { label: 'Belum dicari', tone: 'text-stone-500' };
});
const gpsBarWidth = computed(() => locationResolved.value ? '100%' : `${Math.max(8, Math.round((gpsSamples.value / gpsSampleTarget) * 100))}%`);
const accuracyLabel = computed(() => {
    const value = f.locationAccuracy ?? gpsAccuracy.value;
    return value === null || value === undefined ? '—' : `±${Math.round(value)} m`;
});
// Setelah jam pulang lebih dari 1 jam, pegawai diminta memilih: lembur atau absen pulang.
const overtimeChoiceDone = ref(false);
const jakartaMinutes = computed(() => {
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(currentTime.value);
    const hour = Number(parts.find((x) => x.type === 'hour')?.value ?? 0);
    const minute = Number(parts.find((x) => x.type === 'minute')?.value ?? 0);
    return hour * 60 + minute;
});
const endMinutes = computed(() => {
    const value = props.attendanceSettings?.end_time;
    if (!value) return null;
    const [hour, minute] = String(value).split(':').map(Number);
    return Number.isFinite(hour) ? hour * 60 + (minute || 0) : null;
});
const needsOvertimeChoice = computed(() =>
    Boolean(props.checkoutRequested && !isOvertime.value && !overtimeChoiceDone.value && endMinutes.value !== null && jakartaMinutes.value > endMinutes.value + 60)
);
const chooseOvertime = () => router.get('/dashboard/pegawai/absensi/absenku', { action: 'overtime-start' }, { preserveState: false });
const chooseCheckout = () => { overtimeChoiceDone.value = true; };
const distanceLabel = computed(() => officeDistance.value === null ? '—' : `${Math.round(officeDistance.value)} m`);

const locate = () => {
    locationError.value = "";
    locating.value = true;
    manualAddress.value = false;
    f.locationSource = "gps";
    f.locationLabel = "";
    f.latitude = null;
    f.longitude = null;
    f.locationAccuracy = null;
    gpsSamples.value = 0;
    gpsAccuracy.value = null;

    if (!navigator.geolocation || !window.isSecureContext) {
        locationError.value = "GPS tidak tersedia. Pastikan aplikasi dibuka melalui HTTPS dan izin lokasi aktif.";
        locating.value = false;
        return;
    }

    // Kantor butuh GPS presisi. WFH dan Dinas Luar tetap mencatat lokasi walau akurasinya kasar (misal Wi-Fi di laptop),
    // jadi batasnya dilonggarkan dan akurasinya tetap ditampilkan.
    const precise = f.workLocationType === 'Office';
    acquireAccurateFix({
        acceptAccuracy: 5000,
        samples: gpsSampleTarget,
        // PC: lokasi jaringan + lokasi tersimpan 2 menit, jauh lebih cepat dan hasilnya sama (Wi-Fi/IP).
        ...(isDesktop ? { highAccuracy: false, maximumAge: 120000 } : {}),
        ...(precise ? (isDesktop ? { maxAccuracy: DESKTOP_MAX_ACCURACY_M, timeoutMs: 10000 } : {}) : { maxAccuracy: 5000, timeoutMs: 10000 }),
        onProgress: (n, acc) => { gpsSamples.value = n; gpsAccuracy.value = acc; gpsProgress.value = `Sampel ${n}/${gpsSampleTarget} · akurasi ±${acc.toFixed(0)} m`; },
    }).then(async (position) => {
        gpsPermission.value = 'granted';
        f.latitude = position.coords.latitude;
        f.longitude = position.coords.longitude;
        f.locationAccuracy = Number.isFinite(position.coords.accuracy) ? position.coords.accuracy : null;
        // Seperti Google Maps: lokasi langsung tampil, nama alamat menyusul tanpa menahan tampilan.
        locating.value = false;
        findingAddress.value = true;

        try {
            const params = new URLSearchParams({
                latitude: String(position.coords.latitude),
                longitude: String(position.coords.longitude),
            });
            const response = await fetch(`/dashboard/pegawai/absensi/location?${params.toString()}`, {
                headers: { Accept: "application/json" },
                credentials: "same-origin",
            });
            const result = await response.json();
            if (!response.ok || !result.address) {
                throw new Error(result.message || "Alamat saat ini tidak dapat ditemukan.");
            }
            f.locationLabel = result.address;
            f.locationSource = "gps";
            f.clearErrors("locationLabel", "latitude", "longitude");
        } catch (error) {
            manualAddress.value = true;
            f.locationSource = "manual";
            locationError.value = "GPS berhasil didapat, tetapi alamat otomatis belum tersedia. Isi alamat secara manual atau coba deteksi lagi.";
        } finally {
            findingAddress.value = false;
            locating.value = false;
        }
    }).catch((error) => {
        if (error.code === 1) { gpsPermission.value = 'denied'; permissionDialog.value = true; }
        locationError.value = error.code === 1
            ? "Izin lokasi ditolak. Izinkan akses lokasi pada browser, lalu coba kembali."
            : error.code === 3 && error.message && !(error instanceof GeolocationPositionError)
              ? error.message
              : error.code === 2
                ? "Lokasi GPS tidak dapat diperoleh. Aktifkan GPS dan coba kembali."
                : error.message && !(error instanceof GeolocationPositionError)
                  ? error.message
                  : "Pencarian GPS terlalu lama. Aktifkan lokasi akurat, pindah ke area terbuka, lalu coba lagi.";
        gpsProgress.value = "";
        locating.value = false;
    });
};

const stopCamera = () => {
    cameraStream.value?.getTracks().forEach((track) => track.stop());
    cameraStream.value = null;
    cameraActive.value = false;
    if (videoElement.value) videoElement.value.srcObject = null;
    document.body.style.overflow = "";
};

const startCamera = async () => {
    cameraError.value = "";
    cameraLoading.value = true;
    stopCamera();

    if (!navigator.mediaDevices?.getUserMedia) {
        cameraError.value = "Kamera tidak tersedia. Gunakan browser terbaru dan pastikan aplikasi dibuka melalui HTTPS.";
        cameraLoading.value = false;
        return;
    }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: cameraFacing.value },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });
        cameraStream.value = stream;
        cameraPermission.value = 'granted';
        cameraActive.value = true;
        document.body.style.overflow = "hidden";
        await nextTick();
        if (videoElement.value) {
            videoElement.value.srcObject = stream;
            await videoElement.value.play();
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'NotAllowedError') { cameraPermission.value = 'denied'; permissionDialog.value = true; }
        cameraError.value = error instanceof DOMException && error.name === "NotAllowedError"
            ? "Izin kamera ditolak. Izinkan akses kamera pada browser, lalu coba kembali."
            : "Kamera tidak dapat dibuka. Pastikan kamera tidak sedang digunakan aplikasi lain.";
        stopCamera();
    } finally {
        cameraLoading.value = false;
    }
};

const switchCamera = async () => {
    cameraFacing.value = cameraFacing.value === "user" ? "environment" : "user";
    await startCamera();
};

const wrapCanvasText = (context: CanvasRenderingContext2D, text: string, maximumWidth: number) => {
    const words = text.split(/\s+/);
    const lines: string[] = [];
    let line = "";
    words.forEach((word) => {
        const candidate = line ? `${line} ${word}` : word;
        if (context.measureText(candidate).width > maximumWidth && line) {
            lines.push(line);
            line = word;
        } else {
            line = candidate;
        }
    });
    if (line) lines.push(line);
    return lines.slice(0, 3);
};

const capturePhoto = () => {
    const video = videoElement.value;
    const canvas = canvasElement.value;
    if (!video || !canvas || !video.videoWidth || !video.videoHeight) {
        cameraError.value = "Kamera belum siap. Tunggu sebentar lalu ambil foto kembali.";
        return;
    }

    const capturedLocation = JSON.stringify([f.latitude, f.longitude, f.locationLabel, f.workLocationType]);
    const maximumWidth = 1280;
    const scale = Math.min(1, maximumWidth / video.videoWidth);
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    const context = canvas.getContext("2d");
    if (!context) {
        cameraError.value = "Foto tidak dapat diproses di browser ini. Coba browser lain.";
        return;
    }

    context.save();
    if (cameraFacing.value === "user") {
        context.translate(canvas.width, 0);
        context.scale(-1, 1);
    }
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    context.restore();

    const padding = Math.max(18, Math.round(canvas.width * 0.025));
    const addressFontSize = Math.max(17, Math.round(canvas.width * 0.022));
    const dateFontSize = Math.max(20, Math.round(canvas.width * 0.027));
    context.font = `600 ${addressFontSize}px sans-serif`;
    const addressLines = wrapCanvasText(context, f.locationLabel || "Lokasi belum tersedia saat foto diambil", canvas.width - (padding * 2));
    const lineHeight = Math.round(addressFontSize * 1.35);
    const overlayHeight = padding * 2 + dateFontSize + 12 + (addressLines.length * lineHeight) + lineHeight;
    context.fillStyle = "rgba(2, 6, 23, 0.72)";
    context.fillRect(0, canvas.height - overlayHeight, canvas.width, overlayHeight);
    context.fillStyle = "#ffffff";
    context.font = `700 ${dateFontSize}px sans-serif`;
    context.fillText(currentDateTime.value.replace(" · ", " - "), padding, canvas.height - overlayHeight + padding + dateFontSize);
    context.font = `600 ${addressFontSize}px sans-serif`;
    addressLines.forEach((line, index) => {
        context.fillText(line, padding, canvas.height - overlayHeight + padding + dateFontSize + 12 + ((index + 1) * lineHeight));
    });
    context.fillStyle = "#d7aa4d";
    context.font = `700 ${addressFontSize}px sans-serif`;
    context.fillText(`Lokasi Kerja: ${f.workLocationType}`, padding, canvas.height - padding);
    canvas.toBlob((blob) => {
        if (capturedLocation !== JSON.stringify([f.latitude, f.longitude, f.locationLabel, f.workLocationType])) {
            cameraError.value = "Lokasi berubah. Silakan ambil foto kembali.";
            return;
        }
        if (!blob) {
            cameraError.value = "Foto gagal diambil. Silakan coba kembali.";
            return;
        }
        if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
        const filename = `selfie-${new Date().toISOString().replace(/[:.]/g, "-")}.jpg`;
        f.photo = new File([blob], filename, { type: "image/jpeg" });
        photoPreview.value = URL.createObjectURL(blob);
        photoNotice.value = "";
        f.clearErrors("photo");
        stopCamera();
    }, "image/jpeg", 0.88);
};

const retakePhoto = async () => {
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = "";
    f.photo = null;
    await startCamera();
};

const submit = () => {
    f.attendanceAction = props.overtimeAction || (props.checkoutRequested ? 'checkout' : 'checkin');
    if(officeWarning.value){f.setError('workLocationType',officeWarning.value);return;}
    if (!locationResolved.value) {
        f.setError("locationLabel", "Lokasi GPS dan alamat saat ini wajib terdeteksi.");
        return;
    }
    if (!f.photo) {
        f.setError("photo", "Foto selfie wajib diambil langsung dari kamera.");
        return;
    }
    f.post("/dashboard/pegawai/absensi", {
        forceFormData: true,
        onFinish: stopCamera,
    });
};

watch(() => [props.overtimeAction, props.checkoutRequested], () => {
    stopCamera();
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = '';
    f.photo = null;
    f.reason = '';
    f.clearErrors();
    f.attendanceAction = props.overtimeAction || (props.checkoutRequested ? 'checkout' : 'checkin');
});

onBeforeUnmount(() => {
    stopCamera();
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    if (clockTimer) clearInterval(clockTimer);
});

onMounted(async () => {
    clockTimer = setInterval(() => {
        currentTime.value = new Date();
    }, 1000);
    if (props.hasStaff && (isOvertime.value || !props.today?.checkOut) && !checkInComplete.value) {
        await refreshPermissions();
        // iOS and some browsers cannot report camera permission. An unknown
        // state is not a denial: let the browser request access when needed.
        if (gpsPermission.value === 'denied' || cameraPermission.value === 'denied') permissionDialog.value = true;
        else locate();
    }
});
</script>

<template>
    <Head title="Absenku" />
    <AppLayout>
        <Teleport to="body">
            <div v-if="permissionDialog" role="dialog" aria-modal="true" aria-labelledby="attendance-permission-title" class="fixed inset-0 z-[250] flex items-center justify-center bg-black/70 p-4">
                <div class="max-h-[90vh] w-full max-w-lg overflow-auto rounded-3xl bg-white p-6 shadow-2xl">
                    <h2 id="attendance-permission-title" class="text-xl font-black text-slate-900">Izinkan Kamera dan Lokasi</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">Absensi memerlukan lokasi GPS dan foto selfie. Tekan tombol di bawah, lalu pilih <strong>Izinkan</strong> pada permintaan yang muncul.</p>
                    <div class="mt-5 space-y-2 text-sm">
                        <div class="flex items-center justify-between rounded-xl bg-slate-50 p-3"><span class="flex items-center gap-2 font-bold"><MapPin class="h-5 w-5 text-teal-700" /> Lokasi GPS</span><span class="text-xs font-bold" :class="gpsPermission === 'granted' ? 'text-emerald-700' : 'text-amber-700'">{{ gpsPermission === 'granted' ? 'Diizinkan' : gpsPermission === 'denied' ? 'Ditolak' : 'Belum dikonfirmasi' }}</span></div>
                        <div class="flex items-center justify-between rounded-xl bg-slate-50 p-3"><span class="flex items-center gap-2 font-bold"><Camera class="h-5 w-5 text-teal-700" /> Kamera</span><span class="text-xs font-bold" :class="cameraPermission === 'granted' ? 'text-emerald-700' : 'text-amber-700'">{{ cameraPermission === 'granted' ? 'Diizinkan' : cameraPermission === 'denied' ? 'Ditolak' : 'Belum dikonfirmasi' }}</span></div>
                    </div>
                    <p v-if="permissionMessage" role="alert" class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">{{ permissionMessage }}</p>
                    <div v-if="gpsPermission === 'denied' || cameraPermission === 'denied'" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-950">
                        <p class="font-bold">Jika sebelumnya menekan Tolak:</p>
                        <p class="mt-1">Android: buka ikon pengaturan di sebelah alamat situs → Izin → aktifkan Kamera dan Lokasi. Jika menggunakan aplikasi terpasang, periksa juga Pengaturan perangkat → Aplikasi → izin aplikasi.</p>
                        <p class="mt-2">iPhone: buka Pengaturan → Privasi &amp; Keamanan → Layanan Lokasi dan Kamera, lalu izinkan browser atau aplikasi yang digunakan. Periksa juga pengaturan situs di Safari.</p>
                        <p class="mt-2">Kembali ke halaman ini lalu tekan Coba Lagi. Nama menu dapat berbeda pada tiap perangkat.</p>
                    </div>
                    <button type="button" :disabled="permissionBusy" @click="requestPermissions" class="mt-5 w-full rounded-xl bg-teal-700 px-4 py-3 font-bold text-white disabled:opacity-50">{{ permissionBusy ? 'Menunggu izin perangkat...' : 'Izinkan Kamera dan Lokasi / Coba Lagi' }}</button>
                    <button type="button" :disabled="permissionBusy" @click="permissionDialog = false" class="mt-2 w-full rounded-xl border px-4 py-3 text-sm font-bold text-slate-600">Nanti</button>
                </div>
            </div>
        </Teleport>
        <main class="mx-auto max-w-md space-y-4 px-4 pb-10 pt-3 sm:max-w-xl sm:px-6 sm:py-8">
            <div class="flex items-center gap-3">
                <Link
                    href="/dashboard/pegawai/absensi"
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-[#d8c9aa] bg-white text-[#9a6b16] shadow-sm transition hover:border-[#c99a3d]"
                    aria-label="Kembali ke daftar absensi"
                >
                    <ArrowLeft class="h-5 w-5" />
                </Link>
                <div class="min-w-0">
                    <h1 class="font-serif text-2xl font-black leading-tight text-[#17120a] sm:text-3xl">{{ pageTitle }}</h1>
                    <p class="mt-0.5 text-xs font-semibold text-[#766d5d]">{{ todayLabel }} · {{ wibTime }} WIB</p>
                </div>
            </div>

            <p v-if="attendancePage.props.flash?.success" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ attendancePage.props.flash.success }}</p>
            <div v-if="!hasStaff && attendanceDisabled" class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-amber-950 shadow-sm">
                <p class="font-black">Absensi tidak berlaku untuk akun Anda</p>
                <p class="mt-2 text-sm">Akun ini tidak termasuk daftar absensi. Jika ini keliru, hubungi administrator.</p>
            </div>
            <div v-else-if="!hasStaff" class="rounded-2xl border border-rose-200 bg-rose-50 p-6 font-bold text-rose-700 shadow-sm">
                Profil staff tidak ditemukan pada akun ini.
            </div>

            <section v-if="hasStaff && !isOvertime && today?.checkOut" class="rounded-[24px] border border-[#EAE3D2] bg-white p-8 text-center shadow-[0_10px_26px_rgba(70,50,15,.06)]">
                <span class="mx-auto grid h-20 w-20 place-items-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-600">
                    <CheckCircle2 class="h-10 w-10" />
                </span>
                <h2 class="mt-5 font-serif text-xl font-bold text-[#17120a]">Absensi Hari Ini Selesai</h2>
                <p class="mt-2 text-sm text-[#766d5d]">Waktu masuk dan pulang Anda sudah tercatat.</p>
                <Link href="/dashboard/pegawai/absensi" class="mt-6 inline-flex h-11 items-center gap-2 rounded-xl border border-[#d8c9aa] bg-[#f5ead1] px-5 text-sm font-black text-[#8a611c]">
                    <ArrowLeft class="h-4 w-4" /> Lihat Riwayat Absensi
                </Link>
            </section>

            <section v-else-if="hasStaff && checkInComplete" class="rounded-[24px] border border-[#EAE3D2] bg-white p-8 text-center shadow-[0_10px_26px_rgba(70,50,15,.06)]">
                <span class="mx-auto grid h-20 w-20 place-items-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-600"><CheckCircle2 class="h-10 w-10" /></span>
                <h2 class="mt-5 font-serif text-xl font-bold text-[#17120a]">Absen Masuk Berhasil</h2>
                <p class="mt-2 text-sm text-[#766d5d]">Absen masuk hari ini sudah tercatat. Pilih tombol berikut saat waktunya absen pulang.</p>
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <Link href="/dashboard/pegawai/absensi" class="inline-flex h-11 items-center justify-center rounded-xl border border-[#d8c9aa] bg-white px-5 text-sm font-bold text-[#514a3e]">Lihat Riwayat</Link>
                    <Link href="/dashboard/pegawai/absensi/absenku?action=checkout" class="inline-flex h-11 items-center justify-center rounded-xl bg-gradient-to-b from-[#FFDC7B] to-[#E7A62F] px-5 text-sm font-black text-[#241b0c]">Absen Pulang</Link>
                </div>
            </section>

            <section v-else-if="hasStaff && needsOvertimeChoice" class="rounded-[24px] border border-amber-200 bg-amber-50 p-6 shadow-[0_10px_26px_rgba(70,50,15,.06)]" role="dialog" aria-labelledby="overtime-choice-title">
                <span class="grid h-12 w-12 place-items-center rounded-2xl border border-amber-200 bg-white text-amber-800"><Clock class="h-6 w-6" /></span>
                <h2 id="overtime-choice-title" class="mt-4 font-serif text-xl font-bold text-[#17120a]">Anda sudah melewati jam pulang</h2>
                <p class="mt-2 text-sm leading-relaxed text-amber-950">Jam pulang kantor sudah lewat lebih dari 1 jam. Apakah Anda ingin mengajukan lembur?</p>
                <p class="mt-2 text-xs text-amber-900">Jika mengajukan lembur, Anda melakukan absen lembur. Jika tidak, Anda melakukan absen pulang.</p>
                <div class="mt-5 grid gap-3">
                    <button type="button" class="flex h-12 items-center justify-center gap-2 rounded-2xl bg-rose-600 px-4 text-sm font-black text-white shadow-md transition hover:bg-rose-700" @click="chooseCheckout">
                        <Fingerprint class="h-4 w-4" /> Absen Pulang
                    </button>
                    <button type="button" class="flex h-12 items-center justify-center gap-2 rounded-2xl bg-gradient-to-b from-[#FFDC7B] to-[#E7A62F] px-4 text-sm font-black text-[#241b0c] shadow-[0_8px_18px_rgba(120,80,10,.25)] transition hover:brightness-105" @click="chooseOvertime">
                        <Clock class="h-4 w-4" /> Mengajukan Lembur
                    </button>
                </div>
            </section>

            <form v-else-if="hasStaff" class="space-y-4" @submit.prevent="submit">
                <div v-if="isOvertime" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                    <p>Waktu {{ overtimeAction === 'overtime-finish' ? 'selesai' : 'mulai' }} dicatat otomatis saat absensi berhasil. Hasil lembur diperiksa setelah selesai.</p>
                    <p v-if="activeOvertime" class="mt-2 font-semibold">Alasan: {{ activeOvertime.reason }}</p>
                    <label v-if="overtimeAction === 'overtime-start'" class="mt-3 block font-bold">Alasan lembur<textarea v-model="f.reason" required minlength="5" maxlength="2000" rows="3" class="mt-2 w-full rounded-xl border border-amber-300 bg-white p-3 text-stone-900"/></label>
                    <p v-if="f.errors.reason" role="alert" class="mt-2 text-rose-700">{{ f.errors.reason }}</p>
                </div>

                <!-- Sinyal GPS -->
                <section class="rounded-[18px] border border-[#EAE3D2] bg-white p-4">
                    <div class="flex items-center justify-between text-[13px] font-extrabold">
                        <span>Sinyal GPS</span>
                        <span :class="gpsState.tone">{{ gpsState.label }}</span>
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-[#EFE8D8]">
                        <div class="h-full rounded-full bg-gradient-to-r from-[#0f8f72] to-[#064636] transition-all duration-500" :style="{ width: gpsBarWidth }"></div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-1.5">
                        <div class="rounded-xl bg-[#FBF8F1] p-2 text-[10px] font-bold text-stone-500">Akurasi<b class="mt-0.5 block text-[12.5px] text-stone-900">{{ accuracyLabel }}</b></div>
                        <div class="rounded-xl bg-[#FBF8F1] p-2 text-[10px] font-bold text-stone-500">Jarak kantor<b class="mt-0.5 block text-[12.5px] text-stone-900">{{ distanceLabel }}</b></div>
                        <div class="rounded-xl bg-[#FBF8F1] p-2 text-[10px] font-bold text-stone-500">Sampel<b class="mt-0.5 block text-[12.5px] text-stone-900">{{ gpsSamples }}/{{ gpsSampleTarget }}</b></div>
                    </div>
                    <p v-if="locating && gpsProgress" class="mt-2 text-center text-xs font-bold text-[#8a611c]">{{ gpsProgress }}</p>
                </section>

                <!-- Peta -->
                <section v-if="f.latitude !== null && f.longitude !== null" class="h-[150px] overflow-hidden rounded-[22px] border border-[#EAE3D2] bg-white">
                    <AttendanceLocationMap :latitude="f.latitude" :longitude="f.longitude" title="Peta lokasi GPS saat ini" />
                </section>
                <section v-else class="relative h-[150px] overflow-hidden rounded-[22px] border border-[#EAE3D2] bg-[#EEF3E6]" aria-hidden="true">
                    <span class="absolute inset-x-0 top-[58%] h-3.5 bg-white shadow-[0_0_0_1px_#e7e0cf]"></span>
                    <span class="absolute inset-y-0 left-[30%] w-3 bg-white shadow-[0_0_0_1px_#e7e0cf]"></span>
                    <span class="absolute left-1/2 top-1/2 h-[120px] w-[120px] -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-dashed border-[#0f8f72] bg-[#0f8f72]/15"></span>
                    <span class="absolute left-1/2 top-1/2 h-[34px] w-[34px] -translate-x-1/2 -translate-y-full -rotate-45 rounded-[50%_50%_50%_0] border-[3px] border-white bg-[#064636] shadow-lg"></span>
                    <span class="absolute bottom-3 left-3 flex items-center gap-1.5 rounded-xl bg-white px-2.5 py-1.5 text-[11.5px] font-extrabold text-emerald-800 shadow-md">
                        <CheckCircle2 class="h-4 w-4 text-emerald-700" />{{ locating ? 'Menunggu GPS akurat' : 'Belum ada lokasi' }}
                    </span>
                </section>

                <!-- Jenis kehadiran -->
                <div>
                    <p class="mb-2 text-[12.5px] font-extrabold text-stone-600">Jenis kehadiran</p>
                    <div class="grid grid-cols-4 gap-1 rounded-2xl bg-[#EFEAE0] p-1">
                        <button
                            v-for="mode in workModes"
                            :key="mode.value"
                            type="button"
                            :aria-pressed="f.workLocationType === mode.value"
                            class="h-10 rounded-xl text-xs font-extrabold transition"
                            :class="f.workLocationType === mode.value ? 'bg-[#064636] text-white shadow-md' : 'text-stone-500 hover:text-stone-800'"
                            @click="f.workLocationType = mode.value"
                        >{{ mode.label }}</button>
                    </div>
                    <p v-if="f.errors.workLocationType" role="alert" class="mt-2 text-sm font-bold text-rose-700">{{ f.errors.workLocationType }}</p>
                </div>

                <div v-if="f.workLocationType === 'Office' && officeWarning" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-bold text-rose-800">{{ officeWarning }}</div>

                <!-- Alamat -->
                <label class="block">
                    <span class="label"><Navigation class="h-3.5 w-3.5" />Alamat saat ini</span>
                    <textarea
                        v-model="f.locationLabel"
                        :readonly="!manualAddress"
                        :disabled="locating"
                        maxlength="255"
                        rows="2"
                        :placeholder="findingAddress ? 'Lokasi didapat, mencari nama alamat…' : locating ? 'Sedang mendeteksi lokasi GPS dan alamat...' : manualAddress ? 'Masukkan alamat lokasi Anda saat ini' : 'Alamat akan terisi otomatis dari GPS'"
                        class="w-full resize-none rounded-xl border border-[#d8c9aa] bg-[#f4efe5] px-4 py-2 text-xs leading-relaxed text-[#514a3e] read-only:cursor-not-allowed"
                    ></textarea>
                </label>

                <div v-if="locationResolved" class="flex items-center justify-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-bold text-emerald-700">
                    <CheckCircle2 class="h-4 w-4" />{{ manualAddress ? "GPS terdeteksi · alamat diisi manual" : "Lokasi dan alamat terdeteksi otomatis" }}
                </div>
                <div v-if="locationError" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">{{ locationError }}</div>
                <p v-if="f.errors.locationLabel || f.errors.latitude || f.errors.longitude" class="text-sm font-bold text-rose-600">
                    {{ f.errors.locationLabel || f.errors.latitude || f.errors.longitude }}
                </p>

                <div class="flex items-center justify-between gap-3">
                    <button type="button" :disabled="locating" class="flex h-11 items-center gap-2 rounded-xl border border-[#e0c58f] bg-[#f5ead1] px-4 text-sm font-black text-[#8a611c] transition hover:border-[#c99a3d] disabled:opacity-50" @click="locate">
                        <Navigation class="h-4 w-4" :class="locating ? 'animate-pulse' : ''" />
                        {{ locating ? "Mendeteksi..." : locationResolved ? "Perbarui GPS" : "Coba Deteksi Lokasi" }}
                    </button>
                    <button type="button" class="text-xs font-bold text-teal-700 underline" @click="permissionDialog = true">Bantuan izin</button>
                </div>

                <!-- Selfie -->
                <p v-if="photoNotice" class="text-sm font-bold text-amber-800">{{ photoNotice }}</p>
                <div class="overflow-hidden rounded-[22px] border-2 border-dashed border-[#C9B68A] bg-[#FFFCF3]">
                    <div v-if="photoPreview" class="relative bg-[#12110e]">
                        <img :src="photoPreview" alt="Hasil foto selfie" class="aspect-[4/3] w-full object-cover" />
                        <div class="absolute inset-x-0 bottom-0 flex justify-center bg-gradient-to-t from-black/80 to-transparent p-4 pt-16">
                            <button type="button" class="flex h-11 items-center gap-2 rounded-full border border-[#d8c9aa] bg-[#fffdf8] px-5 text-sm font-black text-[#1d1a15] shadow-xl" @click="retakePhoto">
                                <RefreshCcw class="h-4 w-4 text-[#9a6b16]" />Ambil Ulang
                            </button>
                        </div>
                        <div class="absolute right-3 top-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3 py-1 text-xs font-bold text-white shadow">
                            <CheckCircle2 class="h-3.5 w-3.5" />Foto siap
                        </div>
                    </div>
                    <button v-else type="button" :disabled="cameraLoading" class="flex h-[150px] w-full flex-col items-center justify-center gap-2 px-4 text-center text-[#8A6420] transition hover:bg-[#fbf3df] disabled:opacity-50" @click="startCamera">
                        <span class="grid h-16 w-16 place-items-center rounded-full border border-[#e0c58f] bg-[#f5ead1]">
                            <Camera class="h-7 w-7" />
                        </span>
                        <span class="text-[12.5px] font-bold">{{ cameraLoading ? "Membuka Kamera..." : "Ambil foto selfie untuk verifikasi" }}</span>
                        <span class="text-[11px] font-semibold text-[#766d5d]">Wajib dari kamera, tidak dapat dipilih dari galeri.</span>
                    </button>
                </div>
                <canvas ref="canvasElement" class="hidden"></canvas>

                <div v-if="cameraError" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">{{ cameraError }}</div>
                <p v-if="f.errors.attendanceAction" class="text-sm font-bold text-rose-600">{{ f.errors.attendanceAction }}</p>
                <p v-if="f.errors.photo" class="text-sm font-bold text-rose-600">{{ f.errors.photo }}</p>

                <div v-if="f.workLocationType === 'Office'" class="flex items-start gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs leading-relaxed text-amber-950">
                    <TriangleAlert class="mt-0.5 h-4 w-4 shrink-0 text-amber-800" />
                    <span v-if="isDesktop">Absen kantor dari PC/laptop memakai lokasi perkiraan browser (akurasi ≤ {{ officeMaxAccuracy }} m, lingkaran lokasi harus menyentuh area kantor). Nyalakan Wi-Fi agar lokasi lebih tepat.</span>
                    <span v-else>Untuk absen di kantor, akurasi GPS harus ≤ {{ GPS_MAX_ACCURACY_M }} m. Jika sinyal lemah, pindah ke area terbuka.</span>
                </div>

                <button
                    type="submit"
                    :disabled="f.processing || !f.photo || !locationResolved || Boolean(officeWarning)"
                    class="flex h-[52px] w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-b from-[#FFDC7B] to-[#E7A62F] text-[15px] font-black text-[#241b0c] shadow-[0_8px_18px_rgba(120,80,10,.25)] transition disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <Fingerprint class="h-5 w-5" />
                    {{ f.processing ? "Mengirim..." : isOvertime ? `Absen ${actionTitle}` : checkoutRequested ? "Kirim Absen Pulang" : "Kirim Absen Masuk" }}
                </button>
                <p class="text-center text-[11.5px] text-stone-500">Urutan: Absen Masuk → Absen Pulang → Absen Lembur → Pulang Lembur.</p>
            </form>
        </main>

        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="cameraActive" class="fixed inset-0 z-[200] h-[100dvh] overflow-hidden bg-black" role="dialog" aria-modal="true" aria-label="Kamera selfie absensi">
                    <video
                        ref="videoElement"
                        autoplay
                        muted
                        playsinline
                        class="h-full w-full object-cover"
                        :class="cameraFacing === 'user' ? 'scale-x-[-1]' : ''"
                    ></video>

                    <div class="pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between bg-gradient-to-b from-black/75 via-black/25 to-transparent p-4 pb-16 sm:p-6">
                        <button
                            type="button"
                            aria-label="Tutup kamera"
                            class="pointer-events-auto grid h-11 w-11 place-items-center rounded-full bg-black/45 text-white shadow-lg backdrop-blur-md transition hover:bg-black/65 active:scale-95"
                            @click="stopCamera"
                        >
                            <X class="h-6 w-6" />
                        </button>
                        <div class="rounded-full bg-black/45 px-4 py-2 text-center text-xs font-bold text-white backdrop-blur-md">
                            {{ cameraFacing === "user" ? "Kamera Depan" : "Kamera Belakang" }}
                        </div>
                        <button
                            type="button"
                            aria-label="Ganti kamera depan atau belakang"
                            class="pointer-events-auto grid h-11 w-11 place-items-center rounded-full bg-black/45 text-white shadow-lg backdrop-blur-md transition hover:bg-black/65 active:scale-95"
                            @click="switchCamera"
                        >
                            <SwitchCamera class="h-6 w-6" />
                        </button>
                    </div>

                    <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 via-black/55 to-transparent px-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-12 text-white sm:px-8 sm:pb-8">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="font-mono text-base font-black tracking-wide sm:text-xl">{{ currentDateTime }}</p>
                            <p class="mx-auto mt-2 max-w-2xl text-xs font-semibold leading-relaxed text-white/90 sm:text-sm">
                                <MapPin class="mr-1 inline h-4 w-4 text-[#d7aa4d]" />
                                {{ locationResolved ? f.locationLabel : "Menunggu lokasi GPS dan alamat..." }}
                            </p>
                            <p class="mt-1 text-xs font-bold text-[#d7aa4d]">Lokasi Kerja: {{ f.workLocationType }}</p>

                            <p v-if="cameraError" role="alert" class="mx-auto mt-3 max-w-md rounded-xl bg-red-900/90 p-3 text-xs font-bold text-white">{{ cameraError }}</p>
                            <button
                                type="button"
                                aria-label="Ambil foto selfie"
                                class="pointer-events-auto mx-auto mt-5 grid h-16 w-16 place-items-center rounded-full border-4 border-[#fff8e9] bg-[#c99a3d] text-[#17120a] shadow-2xl transition hover:bg-[#d9ad52] active:scale-90 sm:h-20 sm:w-20"
                                title="Ambil foto"
                                @click="capturePhoto"
                            >
                                <Camera class="h-7 w-7 sm:h-9 sm:w-9" />
                            </button>
                            <p v-if="!locationResolved" class="mt-2 text-xs font-bold text-amber-300">Foto bisa diambil, tetapi GPS dan alamat tetap diperlukan untuk mengirim absensi. Jika lokasi berubah, foto perlu diambil ulang.</p>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AppLayout>
</template>

<style scoped>
.label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
    font-size: 0.7rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: #806d4c;
}
</style>
