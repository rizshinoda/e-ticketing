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
        pending_records: number;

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

/* Skala warna tunggal untuk semua skor: merah < 33%, biru 33–65%, hijau >= 66% */
const SCORE_LOW = 33;
const SCORE_HIGH = 66;

const scoreTone = (score: number | null) => {
    if (score === null) {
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

const isCurrentMonth = computed(() => {
    const now = new Date();
    return (
        props.period.year === now.getFullYear() &&
        props.period.month === now.getMonth() + 1
    );
});

/* Sisa hari termasuk hari ini */
const daysLeft = computed(() => {
    if (!isCurrentMonth.value) return 0;
    const lastDay = new Date(
        props.period.year,
        props.period.month,
        0,
    ).getDate();
    return lastDay - new Date().getDate() + 1;
});

const dailyNeeded = computed(() =>
    isCurrentMonth.value && remaining.value > 0 && daysLeft.value > 0
        ? remaining.value / daysLeft.value
        : null,
);

const averageCredit = computed(() =>
    props.contributions.total > 0
        ? props.productivity.credit / props.contributions.total
        : null,
);

const progressMarks = [
    { value: SCORE_LOW, shift: '-translate-x-1/2' },
    { value: SCORE_HIGH, shift: '-translate-x-1/2' },
    { value: 100, shift: '-translate-x-full' },
];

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
                  dot: 'bg-amber-500',
              }
            : {
                  label: 'Belum tersedia',
                  badge: 'bg-muted text-muted-foreground',
                  dot: 'bg-muted-foreground/50',
              };
    }

    if (!props.quality.is_period_matured || qualityPending.value) {
        return {
            label: 'Nilai sementara',
            badge: 'bg-amber-500/10 text-amber-600',
            dot: 'bg-amber-500',
        };
    }

    return {
        label: 'Pengamatan selesai',
        badge: 'bg-emerald-500/10 text-emerald-600',
        dot: 'bg-emerald-500',
    };
});

const qualitySummary = computed(() => {
    if (!qualityAvailable.value) {
        return qualityPending.value
            ? `${formatNumber(props.quality.pending_credit)} kredit dari ${props.quality.pending_records} snapshot belum melewati masa observasi 24 jam. Skor akan tersedia setelah ada kredit yang lolos observasi.`
            : 'Belum ada tiket Individual yang dapat dinilai pada periode ini.';
    }

    if (qualityPending.value) {
        return `${formatNumber(props.quality.pending_credit)} kredit dari ${props.quality.pending_records} snapshot masih menunggu observasi 24 jam. Skor sementara hanya menggunakan kredit yang sudah lolos observasi.`;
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

/* Gauge melingkar untuk Nilai KPI */
const RING_RADIUS = 80;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const ringOffset = computed(() => {
    const pct = finalScoreAvailable.value
        ? clampPercent(props.final_score ?? 0)
        : 0;
    return RING_CIRCUMFERENCE * (1 - pct / 100);
});

const ringStroke = computed(() => scoreTone(props.final_score).stroke);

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
            bar: scoreTone(
                productivityAvailable.value ? props.productivity.score : null,
            ).bar,
            dot: scoreTone(
                productivityAvailable.value ? props.productivity.score : null,
            ).dot,
        },
        {
            key: 'quality',
            name: 'Quality',
            hint: 'Tiket Individual yang tidak berulang',
            weight: props.quality.weight,
            score: qualityAvailable.value ? props.quality.score : null,
            points: qualityPoints,
            bar: scoreTone(qualityAvailable.value ? props.quality.score : null)
                .bar,
            dot: scoreTone(qualityAvailable.value ? props.quality.score : null)
                .dot,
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

    <div class="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <!-- Header -->
        <header
            class="sticky top-0 z-20 flex flex-col justify-between gap-4 bg-background/80 py-3 backdrop-blur sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">KPI Saya</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Pencapaian {{ user.name }} pada {{ periodLabel }}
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

        <!-- 1. Nilai KPI -->
        <section class="overflow-hidden rounded-3xl border bg-card shadow-sm">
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
                                {{
                                    finalScoreAvailable
                                        ? `${formatNumber(final_score ?? 0)}%`
                                        : '-'
                                }}
                            </span>
                            <span class="mt-1 text-sm text-muted-foreground">
                                {{
                                    finalScoreIsProvisional
                                        ? 'Nilai KPI sementara'
                                        : 'Nilai KPI'
                                }}
                            </span>
                        </div>
                    </div>

                    <span
                        v-if="finalScoreIsProvisional"
                        class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-600"
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full bg-amber-500"
                        ></span>
                        Masih bisa berubah
                    </span>
                    <span
                        v-else-if="finalScoreAvailable"
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-600"
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                        ></span>
                        Nilai final
                    </span>
                </div>

                <!-- Rincian -->
                <div class="flex flex-col justify-center p-6 sm:p-8">
                    <h2 class="text-lg font-semibold">
                        Dari mana nilai ini berasal
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <template v-if="!finalScoreAvailable">
                            Nilai muncul setelah Productivity dan Quality
                            tersedia.
                        </template>
                        <template v-else-if="finalScoreIsProvisional">
                            Quality masih menunggu masa observasi 24 jam, jadi
                            nilai ini belum final.
                        </template>
                        <template v-else>
                            Nilai ini sudah final untuk {{ periodLabel }}.
                        </template>
                    </p>

                    <p
                        class="mt-4 w-fit rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                    >
                        Nilai KPI = Productivity {{ productivity.weight }}% +
                        Quality {{ quality.weight }}%. Speed hanya informasi.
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
                                            {{ formatNumber(item.score ?? 0) }}%
                                            × {{ item.weight }}% =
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
                                    ? `${formatNumber(productivity.score)}%`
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

                    <!-- Penanda ambang status -->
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

                <div class="mt-auto pt-6">
                    <dl
                        class="grid grid-cols-3 divide-x rounded-2xl border bg-muted/30"
                    >
                        <div class="p-4">
                            <dt class="text-xs text-muted-foreground">
                                Kredit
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
                                {{ surplus > 0 ? 'Kelebihan' : 'Sisa' }}
                            </dt>
                            <dd class="mt-1 text-xl font-semibold tabular-nums">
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

                    <ul class="mt-4 divide-y rounded-2xl border text-sm">
                        <li
                            class="flex items-center justify-between gap-3 px-4 py-3"
                        >
                            <span class="text-muted-foreground"
                                >Tiket Closed</span
                            >
                            <span class="font-medium tabular-nums">
                                {{ contributions.total }} tiket
                            </span>
                        </li>
                        <li
                            class="flex items-center justify-between gap-3 px-4 py-3"
                        >
                            <span class="text-muted-foreground">
                                Rata-rata kredit per tiket
                            </span>
                            <span class="font-medium tabular-nums">
                                {{
                                    averageCredit === null
                                        ? '-'
                                        : formatNumber(averageCredit)
                                }}
                            </span>
                        </li>
                        <li
                            class="flex items-center justify-between gap-3 px-4 py-3"
                        >
                            <span class="text-muted-foreground">
                                Kebutuhan per hari
                            </span>
                            <span class="text-right font-medium tabular-nums">
                                <template v-if="dailyNeeded !== null">
                                    {{ formatNumber(dailyNeeded) }} kredit
                                    <span
                                        class="font-normal text-muted-foreground"
                                    >
                                        · sisa {{ daysLeft }} hari
                                    </span>
                                </template>
                                <template
                                    v-else-if="
                                        productivityAvailable && remaining === 0
                                    "
                                >
                                    Target sudah tercapai
                                </template>
                                <template v-else>-</template>
                            </span>
                        </li>
                    </ul>
                </div>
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
                        :class="qualityStatus.badge"
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full"
                            :class="qualityStatus.dot"
                        ></span>
                        {{ qualityStatus.label }}
                    </span>
                </div>

                <!-- Quality Score dan Repeat Rate -->
                <div class="mt-6">
                    <div class="flex items-baseline justify-between gap-3">
                        <span
                            class="text-4xl font-semibold tracking-tight tabular-nums"
                        >
                            {{
                                qualityAvailable
                                    ? `${formatNumber(quality.score ?? 0)}%`
                                    : '-'
                            }}
                        </span>

                        <span class="text-right text-xs text-muted-foreground">
                            Repeat Rate (kredit yang dinilai)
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

                <!-- Rincian kredit Quality -->
                <dl
                    class="mt-6 grid grid-cols-3 divide-x rounded-2xl border bg-muted/30"
                >
                    <div class="p-4">
                        <dt class="text-xs text-muted-foreground">
                            Kredit dinilai
                        </dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">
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
                            {{ formatNumber(quality.detected_repeat_credit) }}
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
                        <dd class="mt-1 text-xl font-semibold tabular-nums">
                            {{ formatNumber(quality.pending_credit) }}
                        </dd>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ quality.pending_records }}
                            snapshot belum 24 jam
                        </p>
                    </div>
                </dl>

                <div
                    class="mt-4 space-y-2 text-xs leading-relaxed text-muted-foreground"
                >
                    <p>
                        Angka menunjukkan kredit kontribusi tiket Individual,
                        bukan tambahan kredit Productivity.
                    </p>
                    <p>
                        Repeat terdeteksi mencakup snapshot yang masih menunggu
                        observasi. Hanya kredit Repeat Incident yang sudah lolos
                        observasi 24 jam yang masuk ke Repeat Rate dan
                        memengaruhi Quality Score. Karena itu, Repeat terdeteksi
                        bisa lebih besar daripada kredit berulang yang sedang
                        dinilai.
                    </p>
                </div>

                <details
                    class="group mt-4 rounded-2xl border bg-muted/30 p-4 text-sm open:bg-card"
                >
                    <summary
                        class="flex cursor-pointer list-none items-center justify-between font-medium [&::-webkit-details-marker]:hidden"
                    >
                        Apa itu Repeat Incident?
                        <span
                            class="text-muted-foreground transition-transform group-open:rotate-90"
                            aria-hidden="true"
                        >
                            ›
                        </span>
                    </summary>

                    <p class="mt-3 text-muted-foreground">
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
        <section class="rounded-3xl border bg-card p-6 shadow-sm">
            <div
                class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"
            >
                <div>
                    <h2 class="text-lg font-semibold">Speed</h2>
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
                    Data muncul setelah ada tiket yang selesai kamu tangani pada
                    {{ periodLabel }}.
                </p>
            </div>
        </section>

        <!-- 4. Riwayat kontribusi tiket -->
        <section class="rounded-3xl border bg-card p-6 shadow-sm">
            <div
                class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="text-lg font-semibold">
                        Riwayat Kontribusi Tiket
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Tiket Closed yang menambah kredit Productivity pada
                        {{ periodLabel }}.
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
                        <p class="text-xs text-muted-foreground tabular-nums">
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
                class="mt-5 rounded-2xl border border-dashed p-10 text-center"
            >
                <p class="font-medium">Belum ada kontribusi tiket</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    Kredit muncul di sini setelah tiketmu berstatus Closed. Coba
                    pilih bulan lain untuk melihat riwayat sebelumnya.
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
                    <span class="hidden sm:inline">
                        · Halaman {{ contributions.current_page }} dari
                        {{ contributions.last_page }}
                    </span>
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
