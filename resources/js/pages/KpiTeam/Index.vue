<script setup lang="ts">
import { computed, ref } from 'vue';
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

interface Props {
    period: {
        year: number;
        month: number;
    };
    employees: TeamEmployee[];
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

const search = ref('');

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

const filteredEmployees = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    if (!keyword) return props.employees;

    return props.employees.filter(
        (employee) =>
            employee.name.toLowerCase().includes(keyword) ||
            employee.email.toLowerCase().includes(keyword),
    );
});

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

function changePeriod(value: string) {
    if (!value) return;

    const [year, month] = value.split('-').map(Number);

    router.get(
        '/kpi-karyawan',
        { year, month },
        { preserveState: true, preserveScroll: true },
    );
}

function evaluationStatus(employee: TeamEmployee): string {
    if (!employee.is_ticketing_staff) return 'Tidak mengikuti KPI ticketing';
    if (!employee.evaluation) return 'Belum ada evaluasi';

    return employee.evaluation.status === 'finalized' ? 'Final' : 'Draft';
}

function evaluationStatusClass(employee: TeamEmployee): string {
    if (!employee.is_ticketing_staff || !employee.evaluation) {
        return 'bg-muted text-muted-foreground';
    }

    return employee.evaluation.status === 'finalized'
        ? 'bg-emerald-500/10 text-emerald-600'
        : 'bg-amber-500/10 text-amber-600';
}
</script>

<template>
    <Head title="Monitoring KPI Karyawan" />

    <div class="space-y-6">
        <!-- Header dan pemilih periode -->
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"
        >
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Monitoring KPI Karyawan
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Pemantauan KPI seluruh anggota Support pada
                    {{ periodLabel }}.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <label for="kpi-period" class="text-sm text-muted-foreground">
                    Periode
                </label>
                <input
                    id="kpi-period"
                    type="month"
                    :value="selectedPeriod"
                    :max="maxPeriod"
                    class="h-10 rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @change="
                        changePeriod(($event.target as HTMLInputElement).value)
                    "
                />
            </div>
        </div>

        <!-- Ringkasan -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">
                    Total anggota Support
                </p>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.total_employees }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Seluruh pengguna Role 3
                </p>
            </section>

            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">Staf ticketing</p>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.total_ticketing_staff }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Mengikuti penilaian KPI ticketing
                </p>
            </section>

            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">Non-ticketing</p>
                <p class="mt-2 text-3xl font-semibold">
                    {{ summary.total_non_ticketing_staff }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Tidak memiliki penilaian KPI ticketing
                </p>
            </section>

            <section class="rounded-2xl border bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">
                    Rata-rata Final Score
                </p>
                <p class="mt-2 text-3xl font-semibold">
                    {{ formatScore(summary.average_final_score) }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Dari evaluasi yang memiliki skor akhir
                </p>
            </section>
        </div>

        <!-- Tabel karyawan -->
        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div
                class="flex flex-col justify-between gap-3 border-b p-5 sm:flex-row sm:items-center"
            >
                <div>
                    <h2 class="font-semibold">Daftar KPI Karyawan</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Staf non-ticketing tetap ditampilkan, tetapi tidak
                        diberi skor KPI ticketing.
                    </p>
                </div>

                <input
                    v-model="search"
                    type="search"
                    placeholder="Cari nama atau email..."
                    aria-label="Cari karyawan"
                    class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:max-w-xs"
                />
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 font-medium">Karyawan</th>
                            <th class="px-4 py-3 font-medium">Keikutsertaan</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Productivity
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Quality
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Final Score
                            </th>
                            <th class="px-5 py-3 font-medium">
                                Status evaluasi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y">
                        <tr
                            v-for="employee in filteredEmployees"
                            :key="employee.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-5 py-4">
                                <p class="font-medium">{{ employee.name }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ employee.email }}
                                </p>
                            </td>

                            <td class="px-4 py-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="
                                        employee.is_ticketing_staff
                                            ? 'bg-sky-500/10 text-sky-600'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{
                                        employee.is_ticketing_staff
                                            ? 'Ticketing'
                                            : 'Non-ticketing'
                                    }}
                                </span>
                            </td>

                            <td class="px-4 py-4 text-right tabular-nums">
                                {{
                                    employee.is_ticketing_staff
                                        ? formatScore(
                                              employee.evaluation
                                                  ?.productivity_score,
                                          )
                                        : '-'
                                }}
                            </td>

                            <td class="px-4 py-4 text-right tabular-nums">
                                {{
                                    employee.is_ticketing_staff
                                        ? formatScore(
                                              employee.evaluation
                                                  ?.quality_score,
                                          )
                                        : '-'
                                }}
                            </td>

                            <td
                                class="px-4 py-4 text-right font-semibold tabular-nums"
                            >
                                {{
                                    employee.is_ticketing_staff
                                        ? formatScore(
                                              employee.evaluation?.final_score,
                                          )
                                        : '-'
                                }}
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="evaluationStatusClass(employee)"
                                >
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

                        <tr v-if="filteredEmployees.length === 0">
                            <td colspan="6" class="px-5 py-12 text-center">
                                <p class="font-medium">
                                    Karyawan tidak ditemukan
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Coba gunakan kata pencarian lain.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="border-t px-5 py-3 text-xs text-muted-foreground">
                Menampilkan {{ filteredEmployees.length }} dari
                {{ employees.length }} anggota Support. Speed tidak ditampilkan
                sebagai skor karena hanya menjadi informasi pendukung dan tidak
                masuk Final Score.
            </div>
        </section>
    </div>
</template>
