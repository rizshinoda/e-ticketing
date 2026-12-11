<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';

interface Evaluation {
    productivity_score: number | null;
    quality_score: number | null;
    final_score: number | null;
    status: 'draft' | 'finalized';
    finalized_at: string | null;
}

interface Contribution {
    ticket_id: number;
    ticket_number: string;
    ticket_type: 'individual' | 'gamas';
    closed_at: string;
    credit: number | string;
}

interface QualitySnapshot {
    id: number;
    ticket_id: number;
    ticket_number: string;
    incident_id: number;
    credit: number;
    snapshot_closed_at: string;
    site_name: string | null;
    no_jaringan: string | null;
    repeat_type: 'reopen' | 'new_ticket' | null;
    repeat_detected_at: string | null;
    repeat_ticket_number: string | null;
}

interface Pagination<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    next_page_url: string | null;
    prev_page_url: string | null;
}

interface Props {
    employee: {
        id: number;
        name: string;
        email: string;
        status: string;
    };
    period: {
        year: number;
        month: number;
    };
    evaluation: Evaluation | null;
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
        detected_repeat_credit: number;
        detected_repeat_records: number;
        pending_credit: number;
        pending_records: number;
        is_available: boolean;
        is_period_matured: boolean;
    };
    speed: {
        total_seconds: number;
        average_seconds: number | null;
        period_count: number;
    };
    quality_snapshots: QualitySnapshot[];
    contributions: Pagination<Contribution>;
}

const props = defineProps<Props>();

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

/* ---------- Skala warna (sama dengan halaman KPI lainnya) ---------- */
const SCORE_LOW = 33;
const SCORE_HIGH = 66;

const clampPercent = (value: number) => Math.min(Math.max(value, 0), 100);

const scoreTone = (score: number | null | undefined) => {
    if (score === null || score === undefined) {
        return {
            bar: 'bg-muted-foreground/40',
            stroke: 'stroke-muted-foreground/30',
            dot: 'bg-muted-foreground/50',
        };
    }
    if (score < SCORE_LOW) {
        return {
            bar: 'bg-rose-500',
            stroke: 'stroke-rose-500',
            dot: 'bg-rose-500',
        };
    }
    if (score < SCORE_HIGH) {
        return {
            bar: 'bg-sky-500',
            stroke: 'stroke-sky-500',
            dot: 'bg-sky-500',
        };
    }
    return {
        bar: 'bg-emerald-500',
        stroke: 'stroke-emerald-500',
        dot: 'bg-emerald-500',
    };
};

/* ---------- Periode ---------- */
const periodLabel = computed(
    () => `${monthNames[props.period.month - 1]} ${props.period.year}`,
);

const selectedPeriod = computed(
    () => `${props.period.year}-${String(props.period.month).padStart(2, '0')}`,
);

const maxPeriod = computed(() => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
});

const isCurrentOrFuture = computed(() => {
    const now = new Date();
    return (
        props.period.year * 12 + props.period.month >=
        now.getFullYear() * 12 + now.getMonth() + 1
    );
});

function goToPeriod(year: number, month: number) {
    router.get(
        `/kpi-karyawan/${props.employee.id}`,
        { year, month },
        { preserveScroll: true, preserveState: true },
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

function backToMonitoring() {
    router.get(
        '/kpi-karyawan',
        { year: props.period.year, month: props.period.month },
        { preserveScroll: true },
    );
}

function goToPage(url: string | null) {
    if (!url) return;
    router.get(url, {}, { preserveScroll: true, preserveState: true });
}

/* ---------- Status dasar ---------- */
const productivityAvailable = computed(() => props.productivity.target > 0);
const qualityAvailable = computed(
    () => props.quality.is_available && props.quality.score !== null,
);
const qualityPending = computed(() => props.quality.pending_records > 0);

const finalScore = computed(() => props.evaluation?.final_score ?? null);
const finalScoreAvailable = computed(() => finalScore.value !== null);
const finalScoreProvisional = computed(
    () =>
        props.evaluation?.status !== 'finalized' &&
        (!props.quality.is_period_matured || qualityPending.value),
);

/* ---------- Gauge ---------- */
const RING_RADIUS = 80;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const ringOffset = computed(() => {
    const pct = finalScoreAvailable.value
        ? clampPercent(finalScore.value ?? 0)
        : 0;
    return RING_CIRCUMFERENCE * (1 - pct / 100);
});

const ringStroke = computed(() => scoreTone(finalScore.value).stroke);

/* ---------- Productivity ---------- */
const productivityProgress = computed(() =>
    clampPercent(props.productivity.score),
);
const productivityRemaining = computed(() =>
    Math.max(props.productivity.target - props.productivity.credit, 0),
);
const productivitySurplus = computed(() =>
    Math.max(props.productivity.credit - props.productivity.target, 0),
);

const productivityStatus = computed(() => {
    const score = props.productivity.score;
    const tone = scoreTone(productivityAvailable.value ? score : null);

    if (!productivityAvailable.value) {
        return {
            label: 'Target belum ditetapkan',
            badge: 'bg-muted text-muted-foreground',
            ...tone,
        };
    }
    if (score >= 100) {
        return {
            label: 'Target tercapai',
            badge: 'bg-emerald-500/10 text-emerald-600',
            ...tone,
        };
    }
    if (score >= SCORE_HIGH) {
        return {
            label: 'Hampir tercapai',
            badge: 'bg-emerald-500/10 text-emerald-600',
            ...tone,
        };
    }
    if (score >= SCORE_LOW) {
        return {
            label: 'Sedang berjalan',
            badge: 'bg-sky-500/10 text-sky-600',
            ...tone,
        };
    }
    return {
        label: 'Perlu dikejar',
        badge: 'bg-rose-500/10 text-rose-600',
        ...tone,
    };
});

const productivitySummary = computed(() => {
    if (!productivityAvailable.value) {
        return 'Target Productivity belum tersedia.';
    }
    if (productivitySurplus.value > 0) {
        return `Target terlampaui, kelebihan ${formatNumber(productivitySurplus.value)} kredit.`;
    }
    if (productivityRemaining.value === 0) {
        return 'Target bulan ini tercapai tepat.';
    }
    return `Sisa ${formatNumber(productivityRemaining.value)} kredit untuk mencapai target.`;
});

const progressMarks = [
    { value: SCORE_LOW, shift: '-translate-x-1/2' },
    { value: SCORE_HIGH, shift: '-translate-x-1/2' },
    { value: 100, shift: '-translate-x-full' },
];

/* ---------- Quality ---------- */
const qualityProgress = computed(() =>
    qualityAvailable.value ? clampPercent(props.quality.score ?? 0) : 0,
);

const qualityBadge = computed(() => {
    if (props.evaluation?.status === 'finalized') {
        return {
            label: 'Final',
            badge: 'bg-emerald-500/10 text-emerald-600',
            dot: 'bg-emerald-500',
        };
    }
    if (!qualityAvailable.value && !qualityPending.value) {
        return {
            label: 'Belum tersedia',
            badge: 'bg-muted text-muted-foreground',
            dot: 'bg-muted-foreground/50',
        };
    }
    return {
        label: 'Nilai sementara',
        badge: 'bg-amber-500/10 text-amber-600',
        dot: 'bg-amber-500',
    };
});

const qualitySummary = computed(() => {
    if (!qualityAvailable.value) {
        return props.quality.pending_records > 0
            ? 'Belum ada kredit Individual yang melewati observasi 24 jam. Skor tersedia setelah masa observasi terpenuhi.'
            : 'Belum ada tiket Individual yang dapat dinilai pada periode ini.';
    }

    if (qualityPending.value) {
        return `${formatNumber(props.quality.pending_credit)} kredit masih menunggu observasi 24 jam. Skor sementara hanya menggunakan kredit yang sudah lolos observasi.`;
    }

    if (!props.quality.is_period_matured) {
        return 'Skor masih sementara karena periode bulan ini belum melewati masa observasi akhir.';
    }

    return 'Seluruh snapshot Individual pada periode ini sudah melewati masa observasi 24 jam.';
});

/* ---------- Rincian nilai akhir ---------- */
const pointsOf = (score: number | null, weight: number) =>
    score === null ? null : (clampPercent(score) * weight) / 100;

const breakdown = computed(() => {
    const pScore = productivityAvailable.value
        ? props.productivity.score
        : null;
    const qScore = qualityAvailable.value ? props.quality.score : null;

    return [
        {
            key: 'productivity',
            name: 'Productivity',
            hint: 'Jumlah kredit tiket dibanding target',
            weight: props.productivity.weight,
            score: pScore,
            points: pointsOf(pScore, props.productivity.weight),
            bar: scoreTone(pScore).bar,
            dot: scoreTone(pScore).dot,
        },
        {
            key: 'quality',
            name: 'Quality',
            hint: 'Tiket Individual yang tidak berulang',
            weight: props.quality.weight,
            score: qScore,
            points: pointsOf(qScore, props.quality.weight),
            bar: scoreTone(qScore).bar,
            dot: scoreTone(qScore).dot,
        },
    ];
});

/* ---------- Speed ---------- */
const speedAvailable = computed(() => props.speed.period_count > 0);

/* ---------- Format ---------- */
function formatNumber(value: number | string | null | undefined): string {
    if (value === null || value === undefined) return '-';
    return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatScore(value: number | null | undefined): string {
    return value === null || value === undefined
        ? '-'
        : `${formatNumber(value)}%`;
}

function formatDate(value: string | null | undefined): string {
    if (!value) return '-';
    return new Date(value).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatDuration(seconds: number | null): string {
    if (seconds === null) return '-';

    const total = Math.max(0, Math.round(seconds));
    if (total === 0) return '0 detik';

    const days = Math.floor(total / 86400);
    const hours = Math.floor((total % 86400) / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = total % 60;
    const parts: string[] = [];

    if (days) parts.push(`${days} hari`);
    if (hours) parts.push(`${hours} jam`);
    if (minutes) parts.push(`${minutes} menit`);
    if (secs) parts.push(`${secs} detik`);

    return parts.join(' ');
}
</script>

<template>
    <Head :title="`Detail KPI - ${employee.name}`" />

    <div class="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <!-- Header -->
        <header
            class="sticky top-0 z-20 flex flex-col justify-between gap-4 bg-background/80 py-3 backdrop-blur sm:flex-row sm:items-center"
        >
            <div>
                <button
                    type="button"
                    class="mb-2 inline-flex items-center gap-1 rounded-lg text-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="backToMonitoring"
                >
                    <span aria-hidden="true">←</span>
                    Kembali ke Monitoring KPI
                </button>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Detail KPI Karyawan
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ employee.name }} · {{ employee.email }} ·
                    {{ periodLabel }}
                </p>
            </div>

            <!-- Pemilih periode: satu kontrol terpadu -->
            <div
                class="inline-flex w-fit items-center rounded-xl border bg-card p-1 shadow-xs"
            >
                <button
                    type="button"
                    aria-label="Bulan sebelumnya"
                    class="flex h-9 w-9 items-center justify-center rounded-lg text-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="shiftMonth(-1)"
                >
                    ‹
                </button>

                <input
                    id="employee-kpi-period"
                    type="month"
                    :value="selectedPeriod"
                    :max="maxPeriod"
                    aria-label="Pilih periode"
                    class="h-9 rounded-lg bg-transparent px-2 text-center text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @change="
                        changePeriod(($event.target as HTMLInputElement).value)
                    "
                />

                <button
                    type="button"
                    aria-label="Bulan berikutnya"
                    :disabled="isCurrentOrFuture"
                    class="flex h-9 w-9 items-center justify-center rounded-lg text-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                    @click="shiftMonth(1)"
                >
                    ›
                </button>
            </div>
        </header>

        <!-- Belum ada evaluasi -->
        <section
            v-if="!evaluation"
            class="rounded-3xl border border-dashed bg-card p-10 text-center"
        >
            <h2 class="text-lg font-semibold">Belum ada evaluasi KPI</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-muted-foreground">
                Belum ada data evaluasi tersimpan untuk {{ employee.name }} pada
                {{ periodLabel }}. Halaman detail ini hanya membaca data dan
                tidak membuat evaluasi baru.
            </p>
        </section>

        <template v-else>
            <!-- 1. Nilai KPI -->
            <section
                class="overflow-hidden rounded-3xl border bg-card shadow-sm"
            >
                <div class="grid lg:grid-cols-[minmax(0,22rem)_1fr]">
                    <!-- Gauge -->
                    <div
                        class="flex flex-col items-center justify-center gap-4 bg-muted/40 p-8 lg:border-r"
                    >
                        <div class="relative h-56 w-56">
                            <svg
                                viewBox="0 0 200 200"
                                class="h-full w-full -rotate-90"
                                aria-hidden="true"
                            >
                                <circle
                                    cx="100"
                                    cy="100"
                                    :r="RING_RADIUS"
                                    fill="none"
                                    stroke-width="14"
                                    class="stroke-border"
                                />
                                <circle
                                    cx="100"
                                    cy="100"
                                    :r="RING_RADIUS"
                                    fill="none"
                                    stroke-width="14"
                                    stroke-linecap="round"
                                    class="transition-[stroke-dashoffset] duration-1000 ease-out motion-reduce:transition-none"
                                    :class="ringStroke"
                                    :stroke-dasharray="RING_CIRCUMFERENCE"
                                    :stroke-dashoffset="ringOffset"
                                />
                            </svg>

                            <div
                                class="absolute inset-0 flex flex-col items-center justify-center"
                            >
                                <span
                                    class="text-5xl font-semibold tracking-tight tabular-nums"
                                    :class="
                                        finalScoreAvailable
                                            ? ''
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ formatScore(evaluation.final_score) }}
                                </span>
                                <span
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    {{
                                        finalScoreProvisional
                                            ? 'Nilai KPI sementara'
                                            : 'Nilai KPI'
                                    }}
                                </span>
                            </div>
                        </div>

                        <span
                            v-if="evaluation.status === 'finalized'"
                            class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-600"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                            ></span>
                            Final
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-600"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full bg-amber-500"
                            ></span>
                            {{
                                finalScoreProvisional
                                    ? 'Masih bisa berubah'
                                    : 'Draft'
                            }}
                        </span>
                    </div>

                    <!-- Rincian -->
                    <div class="flex flex-col justify-center p-6 sm:p-8">
                        <h2 class="text-lg font-semibold">
                            Rincian nilai akhir
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                finalScoreProvisional
                                    ? 'Nilai masih dapat berubah selama periode dan observasi Quality belum selesai.'
                                    : evaluation.status === 'finalized'
                                      ? `Evaluasi difinalisasi pada ${formatDate(evaluation.finalized_at)}.`
                                      : 'Evaluasi masih berstatus draft.'
                            }}
                        </p>

                        <p
                            class="mt-4 w-fit rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            Final Score = Productivity
                            {{ productivity.weight }}% + Quality
                            {{ quality.weight }}%. Speed hanya informasi.
                        </p>

                        <ul class="mt-6 space-y-5">
                            <li v-for="item in breakdown" :key="item.key">
                                <div
                                    class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                                >
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="h-2.5 w-2.5 shrink-0 rounded-full"
                                            :class="item.dot"
                                        ></span>
                                        <span class="font-medium">
                                            {{ item.name }}
                                        </span>
                                        <span
                                            class="rounded-md bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"
                                        >
                                            bobot {{ item.weight }}%
                                        </span>
                                    </div>

                                    <span class="text-sm tabular-nums">
                                        <template v-if="item.points !== null">
                                            <span class="text-muted-foreground">
                                                {{ formatScore(item.score) }}
                                                × {{ item.weight }}% =
                                            </span>
                                            <span class="font-semibold">
                                                {{ formatNumber(item.points) }}
                                                poin
                                            </span>
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                        >
                                            Belum tersedia
                                        </span>
                                    </span>
                                </div>

                                <div
                                    class="mt-2.5 h-2 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full transition-all duration-700 ease-out motion-reduce:transition-none"
                                        :class="item.bar"
                                        :style="{
                                            width: `${item.points !== null && item.weight > 0 ? (item.points / item.weight) * 100 : 0}%`,
                                        }"
                                    ></div>
                                </div>
                                <p class="mt-1.5 text-xs text-muted-foreground">
                                    {{ item.hint }}
                                </p>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- 2. Productivity & Quality -->
            <div class="grid gap-6 lg:grid-cols-2">
                <!-- Productivity -->
                <section
                    class="flex flex-col rounded-3xl border bg-card p-6 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold">Productivity</h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ productivitySummary }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                            :class="productivityStatus.badge"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="productivityStatus.dot"
                            ></span>
                            {{ productivityStatus.label }}
                        </span>
                    </div>

                    <div class="mt-6">
                        <div class="flex items-baseline justify-between">
                            <span
                                class="text-4xl font-semibold tracking-tight tabular-nums"
                            >
                                {{
                                    productivityAvailable
                                        ? formatScore(productivity.score)
                                        : '-'
                                }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                dari target
                            </span>
                        </div>
                        <div
                            class="mt-3 h-3 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="productivityProgress"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Progres Productivity"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-700 ease-out motion-reduce:transition-none"
                                :class="productivityStatus.bar"
                                :style="{ width: `${productivityProgress}%` }"
                            ></div>
                        </div>

                        <div class="relative mt-1.5 h-4" aria-hidden="true">
                            <span
                                v-for="mark in progressMarks"
                                :key="mark.value"
                                class="absolute text-[11px] text-muted-foreground tabular-nums"
                                :class="mark.shift"
                                :style="{ left: `${mark.value}%` }"
                            >
                                {{ mark.value }}%
                            </span>
                        </div>
                    </div>

                    <dl
                        class="mt-auto grid grid-cols-3 divide-x rounded-2xl border bg-muted/30"
                    >
                        <div class="p-4">
                            <dt class="text-xs text-muted-foreground">
                                Kredit aktual
                            </dt>
                            <dd class="mt-1 text-xl font-semibold tabular-nums">
                                {{ formatNumber(productivity.credit) }}
                            </dd>
                        </div>
                        <div class="p-4">
                            <dt class="text-xs text-muted-foreground">
                                Target
                            </dt>
                            <dd class="mt-1 text-xl font-semibold tabular-nums">
                                {{ formatNumber(productivity.target) }}
                            </dd>
                        </div>
                        <div class="p-4">
                            <dt class="text-xs text-muted-foreground">
                                {{
                                    productivitySurplus > 0
                                        ? 'Kelebihan'
                                        : 'Sisa'
                                }}
                            </dt>
                            <dd class="mt-1 text-xl font-semibold tabular-nums">
                                {{
                                    !productivityAvailable
                                        ? '-'
                                        : formatNumber(
                                              productivitySurplus > 0
                                                  ? productivitySurplus
                                                  : productivityRemaining,
                                          )
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Quality -->
                <section
                    class="flex flex-col rounded-3xl border bg-card p-6 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold">Quality</h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ qualitySummary }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                            :class="qualityBadge.badge"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="qualityBadge.dot"
                            ></span>
                            {{ qualityBadge.label }}
                        </span>
                    </div>

                    <div class="mt-6">
                        <div class="flex items-baseline justify-between gap-3">
                            <span
                                class="text-4xl font-semibold tracking-tight tabular-nums"
                            >
                                {{
                                    qualityAvailable
                                        ? formatScore(quality.score)
                                        : '-'
                                }}
                            </span>
                            <span
                                class="text-right text-xs text-muted-foreground"
                            >
                                Repeat Rate (kredit dinilai)
                                <span
                                    class="ml-1 font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        quality.repeat_rate === null
                                            ? '-'
                                            : `${formatNumber(quality.repeat_rate)}%`
                                    }}
                                </span>
                            </span>
                        </div>
                        <div
                            class="mt-3 h-3 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="qualityProgress"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Progres Quality"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-700 ease-out motion-reduce:transition-none"
                                :class="
                                    scoreTone(
                                        qualityAvailable ? quality.score : null,
                                    ).bar
                                "
                                :style="{ width: `${qualityProgress}%` }"
                            ></div>
                        </div>
                    </div>

                    <div class="mt-auto pt-6">
                        <dl
                            class="grid grid-cols-3 divide-x rounded-2xl border bg-muted/30"
                        >
                            <div class="p-4">
                                <dt class="text-xs text-muted-foreground">
                                    Kredit dinilai
                                </dt>
                                <dd
                                    class="mt-1 text-xl font-semibold tabular-nums"
                                >
                                    {{ formatNumber(quality.total_credit) }}
                                </dd>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Lolos observasi 24 jam
                                </p>
                            </div>
                            <div class="p-4">
                                <dt class="text-xs text-muted-foreground">
                                    Repeat terdeteksi
                                </dt>
                                <dd
                                    class="mt-1 text-xl font-semibold text-amber-500 tabular-nums"
                                >
                                    {{
                                        formatNumber(
                                            quality.detected_repeat_credit,
                                        )
                                    }}
                                </dd>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ quality.detected_repeat_records }}
                                    snapshot terdampak
                                </p>
                            </div>
                            <div class="p-4">
                                <dt class="text-xs text-muted-foreground">
                                    Menunggu observasi
                                </dt>
                                <dd
                                    class="mt-1 text-xl font-semibold tabular-nums"
                                >
                                    {{ formatNumber(quality.pending_credit) }}
                                </dd>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ quality.pending_records }} snapshot
                                </p>
                            </div>
                        </dl>

                        <p
                            class="mt-4 text-xs leading-relaxed text-muted-foreground"
                        >
                            Repeat terdeteksi mencakup seluruh kredit yang
                            ditandai berulang. Hanya kredit Repeat Incident yang
                            lolos observasi 24 jam yang memengaruhi Quality
                            Score.
                        </p>
                    </div>
                </section>
            </div>
        </template>

        <!-- 3. Speed -->
        <section class="rounded-3xl border bg-card p-6 shadow-sm">
            <div
                class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"
            >
                <div>
                    <h2 class="text-lg font-semibold">Speed</h2>
                    <p class="mt-1 max-w-xl text-sm text-muted-foreground">
                        Durasi keterlibatan {{ employee.name }} pada tiket yang
                        selesai di {{ periodLabel }}.
                    </p>
                </div>
                <span
                    class="w-fit shrink-0 rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground"
                >
                    Informasi saja, tidak memengaruhi Final Score
                </span>
            </div>

            <dl
                v-if="speedAvailable"
                class="mt-5 grid divide-y rounded-2xl border bg-muted/30 sm:grid-cols-3 sm:divide-x sm:divide-y-0"
            >
                <div class="p-5">
                    <dt class="text-xs text-muted-foreground">
                        Rata-rata durasi
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ formatDuration(speed.average_seconds) }}
                    </dd>
                </div>
                <div class="p-5">
                    <dt class="text-xs text-muted-foreground">
                        Jumlah periode handle
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ speed.period_count }}
                    </dd>
                </div>
                <div class="p-5">
                    <dt class="text-xs text-muted-foreground">Total durasi</dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ formatDuration(speed.total_seconds) }}
                    </dd>
                </div>
            </dl>

            <div
                v-else
                class="mt-5 rounded-2xl border border-dashed p-8 text-center"
            >
                <p class="font-medium">Belum ada data Speed</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    Data muncul setelah ada tiket yang selesai ditangani pada
                    {{ periodLabel }}.
                </p>
            </div>
        </section>

        <!-- 5. Kontribusi tiket -->
        <section class="rounded-3xl border bg-card p-6 shadow-sm">
            <div
                class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="text-lg font-semibold">
                        Riwayat Kontribusi Tiket
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Tiket Closed yang memberikan kredit Productivity kepada
                        {{ employee.name }}.
                    </p>
                </div>
                <span
                    class="w-fit rounded-full bg-muted px-3 py-1 text-sm font-medium tabular-nums"
                >
                    {{ contributions.total }} tiket
                </span>
            </div>

            <ul
                v-if="contributions.data.length"
                class="mt-5 divide-y overflow-hidden rounded-2xl border"
            >
                <li
                    v-for="item in contributions.data"
                    :key="item.ticket_id"
                    class="flex items-center gap-4 px-4 py-3.5 transition-colors hover:bg-muted/40"
                >
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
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
                        <p
                            class="text-lg font-semibold text-emerald-600 tabular-nums"
                        >
                            +{{ formatNumber(item.credit) }}
                        </p>
                        <p class="text-xs text-muted-foreground">Kredit</p>
                    </div>
                </li>
            </ul>

            <div
                v-else
                class="mt-5 rounded-2xl border border-dashed p-10 text-center"
            >
                <p class="font-medium">Belum ada kontribusi tiket</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    Belum ada kontribusi tiket pada periode ini.
                </p>
            </div>

            <div
                v-if="contributions.last_page > 1"
                class="mt-5 flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
            >
                <p class="text-sm text-muted-foreground tabular-nums">
                    Menampilkan {{ contributions.from }}–{{
                        contributions.to
                    }}
                    dari {{ contributions.total }} tiket
                </p>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="!contributions.prev_page_url"
                        class="rounded-xl border bg-background px-4 py-2 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-background"
                        @click="goToPage(contributions.prev_page_url)"
                    >
                        ← Sebelumnya
                    </button>
                    <button
                        type="button"
                        :disabled="!contributions.next_page_url"
                        class="rounded-xl border bg-background px-4 py-2 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-background"
                        @click="goToPage(contributions.next_page_url)"
                    >
                        Berikutnya →
                    </button>
                </div>
            </div>
        </section>
    </div>
</template>
