<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';

interface TeamEvaluation {
    productivity_score: number | null;
    quality_score: number | null;
    speed_score: number | null;
    final_score: number | null;
    status: 'draft' | 'finalized' | null;
    finalized_at: string | null;
}

interface TeamEmployee {
    id: number;
    name: string;
    email: string;
    status: string;
    is_ticketing_staff: boolean;
    evaluation: TeamEvaluation | null;
}

interface Pagination<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    next_page_url: string | null;
    prev_page_url: string | null;
}

type TeamFilter = 'all' | 'ticketing' | 'non';

interface Props {
    period: {
        year: number;
        month: number;
    };
    filters: {
        search: string;
        filter: TeamFilter;
        per_page: number;
    };
    employees: Pagination<TeamEmployee>;
    summary: {
        total_employees: number;
        total_ticketing_staff: number;
        total_non_ticketing_staff: number;
        average_final_score: number | null;
        total_draft: number;
        total_finalized: number;
    };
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

const search = ref(props.filters.search ?? '');
const filter = ref<TeamFilter>(props.filters.filter ?? 'all');
const perPage = ref(props.filters.per_page ?? 10);

/* ---------- Skala warna (sama dengan halaman KPI Saya) ---------- */
const SCORE_LOW = 33;
const SCORE_HIGH = 66;

const clampPercent = (value: number) => Math.min(Math.max(value, 0), 100);

const scoreTone = (score: number | null | undefined) => {
    if (score === null || score === undefined) {
        return {
            bar: 'bg-muted-foreground/40',
            stroke: 'stroke-muted-foreground/30',
        };
    }
    if (score < SCORE_LOW) {
        return { bar: 'bg-rose-500', stroke: 'stroke-rose-500' };
    }
    if (score < SCORE_HIGH) {
        return { bar: 'bg-sky-500', stroke: 'stroke-sky-500' };
    }
    return { bar: 'bg-emerald-500', stroke: 'stroke-emerald-500' };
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

/* Query halaman ini; nilai default tidak dikirim agar URL tetap bersih */
function buildQuery(overrides: Record<string, unknown> = {}) {
    return {
        year: props.period.year,
        month: props.period.month,
        search: search.value.trim() || undefined,
        filter: filter.value !== 'all' ? filter.value : undefined,
        per_page: perPage.value !== 10 ? perPage.value : undefined,
        ...overrides,
    };
}

function goToPeriod(year: number, month: number) {
    router.get('/kpi-karyawan', buildQuery({ year, month }), {
        preserveState: true,
        preserveScroll: true,
    });
}

/* Pencarian, filter, dan ukuran halaman hanya memuat ulang daftar karyawan */
function reloadTable() {
    router.get('/kpi-karyawan', buildQuery(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['employees', 'filters'],
    });
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reloadTable, 400);
});

watch([filter, perPage], reloadTable);

onBeforeUnmount(() => clearTimeout(searchTimer));

function goToPage(url: string | null) {
    if (!url) return;

    router.get(
        url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            only: ['employees', 'filters'],
        },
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

/* ---------- Gauge rata-rata ---------- */
const RING_RADIUS = 80;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const averageAvailable = computed(
    () => props.summary.average_final_score !== null,
);

const ringOffset = computed(() => {
    const pct = averageAvailable.value
        ? clampPercent(props.summary.average_final_score ?? 0)
        : 0;
    return RING_CIRCUMFERENCE * (1 - pct / 100);
});

const ringStroke = computed(
    () => scoreTone(props.summary.average_final_score).stroke,
);

/* ---------- Status evaluasi (hanya staf ticketing) ---------- */
const totalNotEvaluated = computed(() =>
    Math.max(
        props.summary.total_ticketing_staff -
            props.summary.total_draft -
            props.summary.total_finalized,
        0,
    ),
);

const statusSegments = computed(() => {
    const total = props.summary.total_ticketing_staff;
    const pct = (n: number) => (total > 0 ? (n / total) * 100 : 0);

    return [
        {
            key: 'finalized',
            label: 'Final',
            count: props.summary.total_finalized,
            width: pct(props.summary.total_finalized),
            color: 'bg-emerald-500',
        },
        {
            key: 'draft',
            label: 'Draft',
            count: props.summary.total_draft,
            width: pct(props.summary.total_draft),
            color: 'bg-amber-500',
        },
        {
            key: 'none',
            label: 'Belum ada evaluasi',
            count: totalNotEvaluated.value,
            width: pct(totalNotEvaluated.value),
            color: 'bg-muted-foreground/30',
        },
    ];
});

/* ---------- Tabel ---------- */
const filterOptions = [
    { key: 'all', label: 'Semua' },
    { key: 'ticketing', label: 'Ticketing' },
    { key: 'non', label: 'Non-ticketing' },
] as const;

function formatScore(value: number | null | undefined): string {
    if (value === null || value === undefined) return '-';

    return `${Number(value).toLocaleString('id-ID', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}%`;
}

function formatDate(value: string | null): string {
    if (!value) return '-';

    return new Date(value).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}

function scoreOf(
    employee: TeamEmployee,
    key: 'productivity_score' | 'quality_score' | 'final_score',
): number | null {
    return employee.is_ticketing_staff
        ? (employee.evaluation?.[key] ?? null)
        : null;
}

function openEmployee(employee: TeamEmployee) {
    if (!employee.is_ticketing_staff) return;

    router.get(
        `/kpi-karyawan/${employee.id}`,
        { year: props.period.year, month: props.period.month },
        { preserveState: true, preserveScroll: true },
    );
}

function evaluationStatus(employee: TeamEmployee): string {
    if (!employee.is_ticketing_staff) return 'Tidak mengikuti KPI ticketing';
    if (!employee.evaluation) return 'Belum ada evaluasi';

    return employee.evaluation.status === 'finalized' ? 'Final' : 'Draft';
}

function evaluationStatusTone(employee: TeamEmployee) {
    if (!employee.is_ticketing_staff || !employee.evaluation) {
        return {
            badge: 'bg-muted text-muted-foreground',
            dot: 'bg-muted-foreground/50',
        };
    }

    return employee.evaluation.status === 'finalized'
        ? { badge: 'bg-emerald-500/10 text-emerald-600', dot: 'bg-emerald-500' }
        : { badge: 'bg-amber-500/10 text-amber-600', dot: 'bg-amber-500' };
}
</script>

<template>
    <Head title="Monitoring KPI Karyawan" />

    <div class="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <!-- Header -->
        <header
            class="sticky top-0 z-20 flex flex-col justify-between gap-4 bg-background/80 py-3 backdrop-blur sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Monitoring KPI Karyawan
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Pemantauan KPI seluruh anggota Support pada
                    {{ periodLabel }}.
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
                    id="kpi-period"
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

        <!-- 1. Ringkasan tim -->
        <section class="overflow-hidden rounded-3xl border bg-card shadow-sm">
            <div class="grid lg:grid-cols-[minmax(0,22rem)_1fr]">
                <!-- Gauge rata-rata -->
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
                                    averageAvailable
                                        ? ''
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ formatScore(summary.average_final_score) }}
                            </span>
                            <span class="mt-1 text-sm text-muted-foreground">
                                Rata-rata Final Score
                            </span>
                        </div>
                    </div>

                    <p
                        class="max-w-[16rem] text-center text-xs text-muted-foreground"
                    >
                        Dihitung dari evaluasi yang sudah memiliki skor akhir.
                    </p>
                </div>

                <!-- Statistik tim -->
                <div class="flex flex-col justify-center gap-6 p-6 sm:p-8">
                    <div>
                        <h2 class="text-lg font-semibold">Ringkasan tim</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Komposisi anggota Support dan progres evaluasi
                            {{ periodLabel }}.
                        </p>
                    </div>

                    <dl
                        class="grid divide-y rounded-2xl border bg-muted/30 sm:grid-cols-3 sm:divide-x sm:divide-y-0"
                    >
                        <div class="p-5">
                            <dt class="text-xs text-muted-foreground">
                                Total anggota Support
                            </dt>
                            <dd
                                class="mt-1 text-3xl font-semibold tabular-nums"
                            >
                                {{ summary.total_employees }}
                            </dd>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Seluruh pengguna Role 3
                            </p>
                        </div>
                        <div class="p-5">
                            <dt class="text-xs text-muted-foreground">
                                Staf ticketing
                            </dt>
                            <dd
                                class="mt-1 text-3xl font-semibold tabular-nums"
                            >
                                {{ summary.total_ticketing_staff }}
                            </dd>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Mengikuti penilaian KPI
                            </p>
                        </div>
                        <div class="p-5">
                            <dt class="text-xs text-muted-foreground">
                                Non-ticketing
                            </dt>
                            <dd
                                class="mt-1 text-3xl font-semibold tabular-nums"
                            >
                                {{ summary.total_non_ticketing_staff }}
                            </dd>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Tanpa penilaian KPI ticketing
                            </p>
                        </div>
                    </dl>

                    <!-- Progres evaluasi staf ticketing -->
                    <div>
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="text-sm font-medium">
                                Status evaluasi staf ticketing
                            </span>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ summary.total_finalized }} dari
                                {{ summary.total_ticketing_staff }} final
                            </span>
                        </div>

                        <div
                            class="mt-3 flex h-3 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                v-for="segment in statusSegments"
                                :key="segment.key"
                                class="h-full transition-all duration-700 ease-out motion-reduce:transition-none"
                                :class="segment.color"
                                :style="{ width: `${segment.width}%` }"
                            ></div>
                        </div>

                        <ul
                            class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-muted-foreground"
                        >
                            <li
                                v-for="segment in statusSegments"
                                :key="segment.key"
                                class="flex items-center gap-1.5"
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="segment.color"
                                ></span>
                                {{ segment.label }}
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                >
                                    {{ segment.count }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- 2. Daftar karyawan -->
        <section class="rounded-3xl border bg-card p-6 shadow-sm">
            <div
                class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center"
            >
                <div>
                    <h2 class="text-lg font-semibold">Daftar KPI Karyawan</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Staf non-ticketing tetap ditampilkan, tetapi tidak
                        diberi skor KPI ticketing.
                    </p>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <!-- Filter keikutsertaan -->
                    <div
                        class="inline-flex w-fit rounded-xl border bg-muted/40 p-1"
                        role="group"
                        aria-label="Filter keikutsertaan"
                    >
                        <button
                            v-for="option in filterOptions"
                            :key="option.key"
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                filter === option.key
                                    ? 'bg-card text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            :aria-pressed="filter === option.key"
                            @click="filter = option.key"
                        >
                            {{ option.label }}
                        </button>
                    </div>

                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari nama atau email..."
                        aria-label="Cari karyawan"
                        class="h-10 w-full rounded-xl border bg-background px-3.5 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:w-64"
                    />
                </div>
            </div>

            <div class="mt-5 overflow-x-auto rounded-2xl border">
                <table class="w-full min-w-[900px] text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th class="px-6 py-3 font-medium">Karyawan</th>
                            <th class="px-4 py-3 font-medium">Keikutsertaan</th>
                            <th class="w-44 px-4 py-3 font-medium">
                                Productivity
                            </th>
                            <th class="w-44 px-4 py-3 font-medium">Quality</th>
                            <th class="w-44 px-4 py-3 font-medium">
                                Final Score
                            </th>
                            <th class="px-6 py-3 font-medium">
                                Status evaluasi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y">
                        <tr
                            v-for="employee in employees.data"
                            :key="employee.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground"
                                        aria-hidden="true"
                                    >
                                        {{ initials(employee.name) }}
                                    </div>

                                    <div class="min-w-0">
                                        <button
                                            v-if="employee.is_ticketing_staff"
                                            type="button"
                                            class="group inline-flex items-center gap-1 text-left font-medium text-foreground transition-colors hover:text-primary focus-visible:rounded focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            @click="openEmployee(employee)"
                                        >
                                            {{ employee.name }}
                                            <span
                                                class="text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                                aria-hidden="true"
                                            >
                                                →
                                            </span>
                                        </button>
                                        <p v-else class="font-medium">
                                            {{ employee.name }}
                                        </p>
                                        <p
                                            class="mt-0.5 truncate text-xs text-muted-foreground"
                                        >
                                            {{ employee.email }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-4">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="
                                        employee.is_ticketing_staff
                                            ? 'bg-sky-500/10 text-sky-600'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            employee.is_ticketing_staff
                                                ? 'bg-sky-500'
                                                : 'bg-muted-foreground/50'
                                        "
                                    ></span>
                                    {{
                                        employee.is_ticketing_staff
                                            ? 'Ticketing'
                                            : 'Non-ticketing'
                                    }}
                                </span>
                            </td>

                            <!-- Skor: angka + bar mini dengan skala warna yang sama -->
                            <td
                                v-for="col in [
                                    'productivity_score',
                                    'quality_score',
                                    'final_score',
                                ] as const"
                                :key="col"
                                class="px-4 py-4"
                            >
                                <template
                                    v-if="scoreOf(employee, col) !== null"
                                >
                                    <span
                                        class="tabular-nums"
                                        :class="
                                            col === 'final_score'
                                                ? 'font-semibold'
                                                : ''
                                        "
                                    >
                                        {{
                                            formatScore(scoreOf(employee, col))
                                        }}
                                    </span>
                                    <div
                                        class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted"
                                    >
                                        <div
                                            class="h-full rounded-full"
                                            :class="
                                                scoreTone(
                                                    scoreOf(employee, col),
                                                ).bar
                                            "
                                            :style="{
                                                width: `${clampPercent(scoreOf(employee, col) ?? 0)}%`,
                                            }"
                                        ></div>
                                    </div>
                                </template>
                                <span v-else class="text-muted-foreground">
                                    -
                                </span>
                            </td>

                            <td class="px-6 py-4">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="
                                        evaluationStatusTone(employee).badge
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            evaluationStatusTone(employee).dot
                                        "
                                    ></span>
                                    {{ evaluationStatus(employee) }}
                                </span>
                                <p
                                    v-if="
                                        employee.evaluation?.status ===
                                        'finalized'
                                    "
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{
                                        formatDate(
                                            employee.evaluation.finalized_at,
                                        )
                                    }}
                                </p>
                            </td>
                        </tr>

                        <tr v-if="employees.data.length === 0">
                            <td colspan="6" class="px-6 py-14 text-center">
                                <p class="font-medium">
                                    Karyawan tidak ditemukan
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Coba gunakan kata pencarian atau filter
                                    lain.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div
                class="mt-5 flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
            >
                <p class="text-sm text-muted-foreground tabular-nums">
                    Menampilkan {{ employees.from ?? 0 }}–{{
                        employees.to ?? 0
                    }}
                    dari {{ employees.total }} karyawan
                    <span v-if="employees.total !== summary.total_employees">
                        (total {{ summary.total_employees }})
                    </span>
                </p>

                <div
                    v-if="employees.last_page > 1"
                    class="flex items-center gap-2"
                >
                    <button
                        type="button"
                        :disabled="!employees.prev_page_url"
                        class="rounded-xl border bg-background px-4 py-2 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-background"
                        @click="goToPage(employees.prev_page_url)"
                    >
                        ← Sebelumnya
                    </button>
                    <button
                        type="button"
                        :disabled="!employees.next_page_url"
                        class="rounded-xl border bg-background px-4 py-2 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-background"
                        @click="goToPage(employees.next_page_url)"
                    >
                        Berikutnya →
                    </button>
                </div>
            </div>
        </section>
    </div>
</template>
