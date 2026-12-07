<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';

interface Props {
    user: {
        id: number;
        name: string;
    };
    period: {
        year: number;
        month: number;
    };
    productivity: {
        credit: number;
        target: number;
        score: number;
        weight: number;
    };
    quality: {
        total_credit: number;
        repeat_credit: number;
        repeat_rate: number | null;
        score: number | null;
        weight: number;
        total_records: number;
        repeat_records: number;
        pending_credit: number;
        pending_records: number; // Tambahkan ini

        is_available: boolean;
        is_period_matured: boolean;
        detected_repeat_credit: number;
        detected_repeat_records: number;
    };
    final_score: number | null;
    speed: {
        total_seconds: number;
        average_seconds: number | null;
        average_minutes: number | null;
        period_count: number;
    };
    contributions: Pagination<Contribution>;
}
interface Contribution {
    ticket_id: number;
    ticket_number: string;
    ticket_type: 'individual' | 'gamas';
    closed_at: string;
    credit: string | number;
}
interface Pagination<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: {
        url: string | null;
        label: string;
        active: boolean;
    }[];
    next_page_url: string | null;
    prev_page_url: string | null;
}
const props = defineProps<Props>();

/* ---------- Helper format ---------- */
const monthNames = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const formatDate = (value: string) =>
    new Date(value).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });

const formatNumber = (value: number | string) =>
    Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });

const clampPercent = (value: number) => Math.min(Math.max(value, 0), 100);

/* Durasi mempertahankan sisa detik agar angka Speed tidak hilang karena pembulatan menit. */
const formatDuration = (seconds: number | null) => {
    if (seconds === null) return '-';

    const totalSeconds = Math.max(0, Math.round(seconds));
    if (totalSeconds === 0) return '0 detik';

    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const secs = totalSeconds % 60;

    const parts: string[] = [];
    if (days > 0) parts.push(`${days} hari`);
    if (hours > 0) parts.push(`${hours} jam`);
    if (minutes > 0) parts.push(`${minutes} menit`);
    if (secs > 0) parts.push(`${secs} detik`);

    return parts.join(' ');
};

/* ---------- Periode ---------- */
const selectedPeriod = computed(
    () => `${props.period.year}-${String(props.period.month).padStart(2, '0')}`,
);

const maxPeriod = computed(() => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
});

const periodLabel = computed(
    () => `${monthNames[props.period.month - 1]} ${props.period.year}`,
);

const isCurrentOrFuture = computed(() => {
    const now = new Date();
    return (
        props.period.year * 12 + props.period.month >=
        now.getFullYear() * 12 + now.getMonth() + 1
    );
});

function goToPeriod(year: number, month: number) {
    router.get(
        '/kpi-saya',
        { year, month },
        { preserveState: true, preserveScroll: true },
    );
}

function changePeriod(value: string) {
    if (!value) return;
    const [year, month] = value.split('-').map(Number);
    goToPeriod(year, month);
}

function shiftMonth(delta: number) {
    const date = new Date(props.period.year, props.period.month - 1 + delta, 1);
    goToPeriod(date.getFullYear(), date.getMonth() + 1);
}

/* ---------- Productivity ---------- */
const productivityAvailable = computed(() => props.productivity.target > 0);

const productivityProgress = computed(() =>
    clampPercent(props.productivity.score),
);

const remaining = computed(() =>
    Math.max(props.productivity.target - props.productivity.credit, 0),
);

const surplus = computed(() =>
    Math.max(props.productivity.credit - props.productivity.target, 0),
);

const productivityStatus = computed(() => {
    const score = props.productivity.score;

    if (!productivityAvailable.value) {
        return {
            label: 'Target belum ditetapkan',
            badge: 'bg-muted text-muted-foreground',
            bar: 'bg-muted-foreground/40',
        };
    }
    if (score >= 100) {
        return {
            label: 'Target tercapai',
            badge: 'bg-emerald-500/10 text-emerald-600',
            bar: 'bg-emerald-500',
        };
    }
    if (score >= 75) {
        return {
            label: 'Hampir tercapai',
            badge: 'bg-sky-500/10 text-sky-600',
            bar: 'bg-sky-500',
        };
    }
    if (score >= 50) {
        return {
            label: 'Sedang berjalan',
            badge: 'bg-amber-500/10 text-amber-600',
            bar: 'bg-amber-500',
        };
    }
    return {
        label: 'Perlu dikejar',
        badge: 'bg-rose-500/10 text-rose-600',
        bar: 'bg-rose-500',
    };
});

const productivitySummary = computed(() => {
    if (!productivityAvailable.value) {
        return 'Target bulanan belum ditetapkan, jadi skor belum bisa dihitung.';
    }
    if (surplus.value > 0) {
        return `Target terlampaui, kelebihan ${formatNumber(surplus.value)} kredit.`;
    }
    if (remaining.value === 0) {
        return 'Target bulan ini tercapai tepat.';
    }
    return `Kumpulkan ${formatNumber(remaining.value)} kredit lagi untuk mencapai target.`;
});

/* ---------- Quality ---------- */
const qualityAvailable = computed(
    () => props.quality.is_available && props.quality.score !== null,
);

const qualityPending = computed(() => props.quality.pending_credit > 0);

const qualityProgress = computed(() =>
    qualityAvailable.value ? clampPercent(props.quality.score ?? 0) : 0,
);

const qualityStatus = computed(() => {
    if (!qualityAvailable.value) {
        return qualityPending.value
            ? {
                  label: 'Menunggu observasi',
                  badge: 'bg-amber-500/10 text-amber-600',
              }
            : {
                  label: 'Belum tersedia',
                  badge: 'bg-muted text-muted-foreground',
              };
    }

    if (!props.quality.is_period_matured || qualityPending.value) {
        return {
            label: 'Nilai sementara',
            badge: 'bg-amber-500/10 text-amber-600',
        };
    }

    return {
        label: 'Pengamatan selesai',
        badge: 'bg-emerald-500/10 text-emerald-600',
    };
});

const qualitySummary = computed(() => {
    if (!qualityAvailable.value) {
        return qualityPending.value
            ? 'Belum ada kredit Individual yang melewati masa observasi 24 jam. Skor dihitung setelah masa observasi terpenuhi.'
            : 'Belum ada tiket Individual yang dapat dinilai pada periode ini.';
    }

    if (qualityPending.value) {
        return `${formatNumber(props.quality.pending_credit)} kredit masih menunggu masa observasi 24 jam. Skor sementara dihitung dari kredit yang sudah melewati masa observasi.`;
    }

    if (!props.quality.is_period_matured) {
        return 'Skor masih sementara karena bulan ini belum selesai.';
    }

    return 'Semua kredit Individual pada periode ini sudah melewati masa observasi 24 jam.';
});

/* ---------- Nilai akhir & kontribusi per komponen ---------- */
const finalScoreAvailable = computed(() => props.final_score !== null);

const finalScoreIsProvisional = computed(
    () =>
        finalScoreAvailable.value &&
        (!props.quality.is_period_matured || qualityPending.value),
);

const pointsOf = (score: number | null, weight: number) =>
    score === null ? null : (clampPercent(score) * weight) / 100;

const breakdown = computed(() => {
    const productivityPoints = productivityAvailable.value
        ? pointsOf(props.productivity.score, props.productivity.weight)
        : null;
    const qualityPoints = qualityAvailable.value
        ? pointsOf(props.quality.score, props.quality.weight)
        : null;

    return [
        {
            key: 'productivity',
            name: 'Productivity',
            hint: 'Jumlah kredit tiket dibanding target',
            weight: props.productivity.weight,
            score: productivityAvailable.value
                ? props.productivity.score
                : null,
            points: productivityPoints,
            bar: 'bg-primary',
            dot: 'bg-primary',
        },
        {
            key: 'quality',
            name: 'Quality',
            hint: 'Tiket Individual yang tidak berulang',
            weight: props.quality.weight,
            score: qualityAvailable.value ? props.quality.score : null,
            points: qualityPoints,
            bar: 'bg-violet-500',
            dot: 'bg-violet-500',
        },
    ];
});

/* ---------- Speed (informasi saja) ---------- */
const speedAvailable = computed(() => props.speed.period_count > 0);

/* ---------- Kontribusi ---------- */
const ticketCreditShare = (credit: string | number) => {
    if (!productivityAvailable.value) return null;
    return (Number(credit) / props.productivity.target) * 100;
};

function goToPage(url: string | null) {
    if (!url) return;
    router.get(url, {}, { preserveScroll: true, preserveState: true });
}
</script>

<template>
    <Head title="KPI Saya" />

    <div class="space-y-6">
        <!-- Header -->
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"
        >
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">KPI Saya</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Pencapaian {{ user.name }} pada {{ periodLabel }}
                </p>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    aria-label="Bulan sebelumnya"
                    class="flex h-10 w-10 items-center justify-center rounded-lg border border-input bg-background text-lg transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="shiftMonth(-1)"
                >
                    ‹
                </button>

                <input
                    type="month"
                    :value="selectedPeriod"
                    :max="maxPeriod"
                    aria-label="Pilih periode"
                    class="h-10 rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @change="
                        changePeriod(($event.target as HTMLInputElement).value)
                    "
                />

                <button
                    type="button"
                    aria-label="Bulan berikutnya"
                    :disabled="isCurrentOrFuture"
                    class="flex h-10 w-10 items-center justify-center rounded-lg border border-input bg-background text-lg transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40"
                    @click="shiftMonth(1)"
                >
                    ›
                </button>
            </div>
        </div>

        <!-- 1. Nilai KPI: jawaban utama + cara menghitungnya -->
        <section class="rounded-2xl border bg-card p-6 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{
                            finalScoreIsProvisional
                                ? 'Nilai KPI sementara'
                                : 'Nilai KPI'
                        }}
                    </p>
                    <p
                        class="mt-1 text-5xl font-bold tracking-tight"
                        :class="
                            finalScoreAvailable ? '' : 'text-muted-foreground'
                        "
                    >
                        {{
                            finalScoreAvailable
                                ? `${formatNumber(final_score ?? 0)}%`
                                : '-'
                        }}
                    </p>
                </div>

                <span
                    v-if="finalScoreIsProvisional"
                    class="rounded-full bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-600"
                >
                    Masih bisa berubah
                </span>
            </div>

            <p class="mt-2 text-sm text-muted-foreground">
                <template v-if="!finalScoreAvailable">
                    Nilai muncul setelah Productivity dan Quality tersedia.
                </template>
                <template v-else-if="finalScoreIsProvisional">
                    Quality masih menunggu masa observasi 24 jam, jadi nilai ini
                    belum final.
                </template>
                <template v-else>
                    Nilai ini sudah final untuk {{ periodLabel }}.
                </template>
            </p>

            <!-- Rincian: dari mana nilai ini berasal -->
            <div class="mt-6 border-t pt-5">
                <p class="text-sm font-medium">Dari mana nilai ini berasal</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Nilai KPI = Productivity {{ productivity.weight }}% +
                    Quality {{ quality.weight }}%. Speed hanya informasi.
                </p>

                <ul class="mt-4 space-y-4">
                    <li v-for="item in breakdown" :key="item.key">
                        <div class="flex items-baseline justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="h-2.5 w-2.5 shrink-0 rounded-full"
                                    :class="item.dot"
                                ></span>
                                <span class="font-medium">{{ item.name }}</span>
                                <span class="text-xs text-muted-foreground">
                                    bobot {{ item.weight }}%
                                </span>
                            </div>

                            <span class="shrink-0 text-sm">
                                <template v-if="item.points !== null">
                                    <span class="text-muted-foreground">
                                        {{ formatNumber(item.score ?? 0) }}% ×
                                        {{ item.weight }}% =
                                    </span>
                                    <span class="font-semibold">
                                        {{ formatNumber(item.points) }} poin
                                    </span>
                                </template>
                                <span v-else class="text-muted-foreground">
                                    Belum tersedia
                                </span>
                            </span>
                        </div>

                        <!-- Bar: lebar penuh = bobot maksimal -->
                        <div
                            class="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :class="item.bar"
                                :style="{
                                    width: `${item.points !== null && item.weight > 0 ? (item.points / item.weight) * 100 : 0}%`,
                                }"
                            ></div>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ item.hint }}
                        </p>
                    </li>
                </ul>
            </div>
        </section>

        <!-- 2. Productivity & Quality berdampingan -->
        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Productivity -->
            <section class="flex flex-col rounded-2xl border bg-card p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Productivity</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ productivitySummary }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium"
                        :class="productivityStatus.badge"
                    >
                        {{ productivityStatus.label }}
                    </span>
                </div>

                <div class="mt-5">
                    <div class="flex items-baseline justify-between">
                        <span class="text-3xl font-semibold">
                            {{
                                productivityAvailable
                                    ? `${formatNumber(productivity.score)}%`
                                    : '-'
                            }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            dari target
                        </span>
                    </div>
                    <div
                        class="mt-2 h-2.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="productivityProgress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Progres Productivity"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-700 ease-out"
                            :class="productivityStatus.bar"
                            :style="{ width: `${productivityProgress}%` }"
                        ></div>
                    </div>
                </div>

                <dl class="mt-5 grid grid-cols-3 gap-3">
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">Kredit</dt>
                        <dd class="mt-1 text-lg font-semibold">
                            {{ formatNumber(productivity.credit) }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">Target</dt>
                        <dd class="mt-1 text-lg font-semibold">
                            {{ formatNumber(productivity.target) }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">
                            {{ surplus > 0 ? 'Kelebihan' : 'Sisa' }}
                        </dt>
                        <dd class="mt-1 text-lg font-semibold">
                            {{
                                !productivityAvailable
                                    ? '-'
                                    : formatNumber(
                                          surplus > 0 ? surplus : remaining,
                                      )
                            }}
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Quality -->

            <!-- Quality -->
            <section class="flex flex-col rounded-2xl border bg-card p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Quality</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ qualitySummary }}
                        </p>
                    </div>

                    <span
                        class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium"
                        :class="qualityStatus.badge"
                    >
                        {{ qualityStatus.label }}
                    </span>
                </div>

                <!-- Quality Score dan Repeat Rate -->
                <div class="mt-5">
                    <div class="flex items-baseline justify-between">
                        <span class="text-3xl font-semibold">
                            {{
                                qualityAvailable
                                    ? `${formatNumber(quality.score ?? 0)}%`
                                    : '-'
                            }}
                        </span>

                        <span class="text-xs text-muted-foreground">
                            Repeat Rate
                            {{
                                quality.repeat_rate === null
                                    ? '-'
                                    : `${formatNumber(quality.repeat_rate)}%`
                            }}
                        </span>
                    </div>

                    <div
                        class="mt-2 h-2.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="qualityProgress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Progres Quality"
                    >
                        <div
                            class="h-full rounded-full bg-violet-500 transition-all duration-700 ease-out"
                            :style="{ width: `${qualityProgress}%` }"
                        ></div>
                    </div>
                </div>

                <!-- Rincian kredit Quality -->
                <dl class="mt-5 grid grid-cols-3 gap-3">
                    <!-- Kredit yang sudah melewati observasi -->
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">Dinilai</dt>

                        <dd class="mt-1 text-lg font-semibold">
                            {{ formatNumber(quality.total_credit) }}
                        </dd>

                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Kredit memenuhi observasi
                        </p>
                    </div>

                    <!-- Repeat Incident langsung terdeteksi -->
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">Berulang</dt>

                        <dd class="mt-1 text-lg font-semibold text-amber-500">
                            {{ formatNumber(quality.detected_repeat_credit) }}
                        </dd>

                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ quality.detected_repeat_records }}
                            snapshot terdampak
                        </p>
                    </div>

                    <!-- Kredit yang menunggu observasi -->
                    <div class="rounded-xl bg-muted/60 p-3">
                        <dt class="text-xs text-muted-foreground">Menunggu</dt>

                        <dd class="mt-1 text-lg font-semibold">
                            {{ formatNumber(quality.pending_credit) }}
                        </dd>

                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ quality.pending_records }}
                            snapshot
                        </p>
                    </div>
                </dl>

                <p class="mt-2 text-xs text-muted-foreground">
                    Angka menunjukkan kredit kontribusi tiket Individual, bukan
                    tambahan kredit Productivity.
                </p>

                <!-- Keterangan Repeat Incident -->
                <details class="group mt-4 rounded-xl border p-3 text-sm">
                    <summary
                        class="cursor-pointer font-medium marker:text-muted-foreground"
                    >
                        Apa itu Repeat Incident?
                    </summary>

                    <p class="mt-2 text-muted-foreground">
                        Repeat Incident adalah gangguan yang terdeteksi kembali
                        pada site dan kategori kendala yang sama, maksimal 24
                        jam setelah tiket sebelumnya Closed.
                    </p>

                    <p class="mt-2 text-muted-foreground">
                        Repeat langsung ditampilkan ketika terdeteksi, tetapi
                        kreditnya baru memengaruhi Quality Score setelah
                        melewati masa observasi 24 jam. Penilaian tahap ini
                        hanya berlaku untuk tiket Individual.
                    </p>
                </details>
            </section>
        </div>

        <!-- 3. Speed (informasi saja) -->
        <section class="rounded-2xl border bg-card p-6">
            <div
                class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"
            >
                <div>
                    <h2 class="font-semibold">Speed</h2>
                    <p class="mt-1 max-w-xl text-sm text-muted-foreground">
                        Lama kamu menangani tiket yang selesai pada
                        {{ periodLabel }}.
                    </p>
                </div>

                <span
                    class="w-fit shrink-0 rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground"
                >
                    Hanya informasi, tidak memengaruhi nilai KPI
                </span>
            </div>

            <dl v-if="speedAvailable" class="mt-5 grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-xs text-muted-foreground">
                        Rata-rata durasi
                    </dt>
                    <dd class="mt-1 text-xl font-semibold">
                        {{ formatDuration(speed.average_seconds) }}
                    </dd>
                </div>
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-xs text-muted-foreground">
                        Jumlah periode handle
                    </dt>
                    <dd class="mt-1 text-xl font-semibold">
                        {{ speed.period_count }}
                    </dd>
                </div>
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-xs text-muted-foreground">Total durasi</dt>
                    <dd class="mt-1 text-xl font-semibold">
                        {{ formatDuration(speed.total_seconds) }}
                    </dd>
                </div>
            </dl>

            <div
                v-else
                class="mt-5 rounded-xl border border-dashed p-8 text-center"
            >
                <p class="font-medium">Belum ada data Speed</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    Data muncul setelah ada tiket yang selesai kamu tangani pada
                    {{ periodLabel }}.
                </p>
            </div>
        </section>

        <!-- 4. Riwayat kontribusi tiket -->
        <section class="rounded-2xl border bg-card p-6">
            <div
                class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="font-semibold">Riwayat Kontribusi Tiket</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Tiket Closed yang menambah kredit Productivity pada
                        {{ periodLabel }}.
                    </p>
                </div>

                <span
                    class="w-fit rounded-full bg-muted px-3 py-1 text-sm font-medium"
                >
                    {{ contributions.total }} tiket
                </span>
            </div>

            <ul v-if="contributions.data.length" class="mt-5 space-y-2.5">
                <li
                    v-for="item in contributions.data"
                    :key="item.ticket_id"
                    class="flex items-center gap-4 rounded-xl border p-4 transition-colors hover:bg-muted/40"
                >
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-xs font-bold"
                        :class="
                            item.ticket_type === 'gamas'
                                ? 'bg-orange-500/10 text-orange-600'
                                : 'bg-blue-500/10 text-blue-600'
                        "
                        aria-hidden="true"
                    >
                        {{ item.ticket_type === 'gamas' ? 'G' : 'I' }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ item.ticket_number }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{
                                item.ticket_type === 'gamas'
                                    ? 'GAMAS'
                                    : 'Individual'
                            }}, Closed {{ formatDate(item.closed_at) }}
                        </p>
                    </div>

                    <div class="shrink-0 text-right">
                        <p class="text-lg font-semibold text-emerald-600">
                            +{{ formatNumber(item.credit) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            <template
                                v-if="ticketCreditShare(item.credit) !== null"
                            >
                                {{
                                    formatNumber(
                                        ticketCreditShare(item.credit) ?? 0,
                                    )
                                }}% dari target
                            </template>
                            <template v-else>Kredit</template>
                        </p>
                    </div>
                </li>
            </ul>

            <div
                v-else
                class="mt-5 rounded-xl border border-dashed p-10 text-center"
            >
                <p class="font-medium">Belum ada kontribusi tiket</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    Kredit muncul di sini setelah tiketmu berstatus Closed. Coba
                    pilih bulan lain untuk melihat riwayat sebelumnya.
                </p>
            </div>

            <div
                v-if="contributions.last_page > 1"
                class="mt-6 flex flex-col justify-between gap-3 border-t pt-4 sm:flex-row sm:items-center"
            >
                <p class="text-sm text-muted-foreground">
                    Menampilkan {{ contributions.from }}–{{
                        contributions.to
                    }}
                    dari {{ contributions.total }} tiket
                    <span class="hidden sm:inline">
                        · Halaman {{ contributions.current_page }} dari
                        {{ contributions.last_page }}
                    </span>
                </p>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="!contributions.prev_page_url"
                        class="rounded-lg border px-4 py-2 text-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40"
                        @click="goToPage(contributions.prev_page_url)"
                    >
                        ← Sebelumnya
                    </button>

                    <button
                        type="button"
                        :disabled="!contributions.next_page_url"
                        class="rounded-lg border px-4 py-2 text-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40"
                        @click="goToPage(contributions.next_page_url)"
                    >
                        Berikutnya →
                    </button>
                </div>
            </div>
        </section>
    </div>
</template>
