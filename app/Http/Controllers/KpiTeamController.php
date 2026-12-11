<?php

namespace App\Http\Controllers;

use App\Models\KpiEvaluation;
use App\Models\User;
use App\Services\KpiSpeedService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class KpiTeamController extends Controller
{
    /**
     * Daftar seluruh anggota Support (Role 3) beserta ringkasan KPI.
     * Halaman ini hanya membaca evaluasi yang sudah tersimpan.
     */
    /**
     * Daftar seluruh anggota Support (Role 3) beserta ringkasan KPI.
     * Halaman ini hanya membaca evaluasi yang sudah tersimpan.
     *
     * Daftar karyawan dipaginasi di server, sedangkan ringkasan (summary)
     * selalu dihitung dari seluruh anggota, tidak terpengaruh pencarian,
     * filter, atau halaman yang sedang dibuka.
     */
    public function index(Request $request): Response
    {
        $this->authorizeTeamMonitoring($request);

        [$year, $month, $periodStart, $periodEnd] = $this->resolvePeriod($request);

        $search = trim((string) $request->query('search', ''));
        $filter = in_array($request->query('filter'), ['ticketing', 'non'], true)
            ? $request->query('filter')
            : 'all';
        $perPage = in_array((int) $request->query('per_page'), [10, 25, 50], true)
            ? (int) $request->query('per_page')
            : 10;

        $baseQuery = User::query()->where('is_role', 3);

        /* ---------- Ringkasan: seluruh anggota Support ---------- */
        $totalEmployees = (clone $baseQuery)->count();
        $totalTicketingStaff = (clone $baseQuery)
            ->where('is_ticketing_staff', true)
            ->count();

        $periodEvaluations = KpiEvaluation::query()
            ->whereIn(
                'user_id',
                (clone $baseQuery)->where('is_ticketing_staff', true)->select('id')
            )
            ->whereDate('period_start', $periodStart->toDateString())
            ->whereDate('period_end', $periodEnd->toDateString());

        $averageFinalScore = (clone $periodEvaluations)
            ->whereNotNull('final_score')
            ->avg('final_score');

        $totalDraft = (clone $periodEvaluations)->where('status', 'draft')->count();
        $totalFinalized = (clone $periodEvaluations)->where('status', 'finalized')->count();

        /* ---------- Daftar karyawan (dipaginasi) ---------- */
        $employees = (clone $baseQuery)
            ->when($filter === 'ticketing', fn($query) => $query->where('is_ticketing_staff', true))
            ->when($filter === 'non', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('is_ticketing_staff', false)
                    ->orWhereNull('is_ticketing_staff')
            ))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . $search . '%';

                $query->where(
                    fn($inner) => $inner
                        ->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                );
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage, [
                'id',
                'name',
                'email',
                'is_role',
                'is_ticketing_staff',
                'status',
            ])
            ->withQueryString();

        // Evaluasi hanya dimuat untuk staf ticketing yang tampil di halaman ini.
        $pageTicketingIds = $employees->getCollection()
            ->filter(fn(User $employee) => (bool) $employee->is_ticketing_staff)
            ->pluck('id');

        $evaluations = KpiEvaluation::query()
            ->whereIn('user_id', $pageTicketingIds)
            ->whereDate('period_start', $periodStart->toDateString())
            ->whereDate('period_end', $periodEnd->toDateString())
            ->get([
                'id',
                'user_id',
                'productivity_score',
                'quality_score',
                'speed_score',
                'final_score',
                'status',
                'finalized_at',
            ])
            ->keyBy('user_id');

        $employees->through(function (User $employee) use ($evaluations) {
            $isTicketingStaff = (bool) $employee->is_ticketing_staff;
            $evaluation = $isTicketingStaff
                ? $evaluations->get($employee->id)
                : null;

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'status' => $employee->status,
                'is_ticketing_staff' => $isTicketingStaff,
                'evaluation' => $evaluation ? [
                    'productivity_score' => $evaluation->productivity_score !== null
                        ? (float) $evaluation->productivity_score
                        : null,
                    'quality_score' => $evaluation->quality_score !== null
                        ? (float) $evaluation->quality_score
                        : null,
                    'speed_score' => $evaluation->speed_score !== null
                        ? (float) $evaluation->speed_score
                        : null,
                    'final_score' => $evaluation->final_score !== null
                        ? (float) $evaluation->final_score
                        : null,
                    'status' => $evaluation->status,
                    'finalized_at' => $evaluation->finalized_at,
                ] : null,
            ];
        });

        return Inertia::render('KpiTeam/Index', [
            'period' => [
                'year' => $year,
                'month' => $month,
            ],
            'filters' => [
                'search' => $search,
                'filter' => $filter,
                'per_page' => $perPage,
            ],
            'employees' => $employees,
            'summary' => [
                'total_employees' => $totalEmployees,
                'total_ticketing_staff' => $totalTicketingStaff,
                'total_non_ticketing_staff' => $totalEmployees - $totalTicketingStaff,
                'average_final_score' => $averageFinalScore !== null
                    ? round((float) $averageFinalScore, 2)
                    : null,
                'total_draft' => $totalDraft,
                'total_finalized' => $totalFinalized,
            ],
        ]);
    }

    /**
     * Detail KPI seorang staf ticketing.
     * Seluruh data evaluasi dibaca saja; tidak memanggil service kalkulasi
     * Productivity atau Quality agar membuka detail tidak mengubah evaluasi.
     */
    public function show(
        Request $request,
        User $user,
        KpiSpeedService $speedService
    ): Response {
        $this->authorizeTeamMonitoring($request);

        // Detail KPI hanya tersedia untuk anggota Support yang mengikuti KPI ticketing.
        abort_unless(
            (int) $user->is_role === 3 && (bool) $user->is_ticketing_staff,
            404,
            'Karyawan tidak mengikuti KPI ticketing.'
        );

        [$year, $month, $periodStart, $periodEnd] = $this->resolvePeriod($request);
        $nextPeriodStart = $periodStart->copy()->addMonth()->startOfMonth();

        $evaluation = KpiEvaluation::query()
            ->with('details')
            ->where('user_id', $user->id)
            ->whereDate('period_start', $periodStart->toDateString())
            ->whereDate('period_end', $periodEnd->toDateString())
            ->first();

        $productivityDetail = $evaluation?->details
            ?->firstWhere('indicator_code', 'productivity');

        $productivity = [
            'credit' => (float) ($productivityDetail?->actual_value ?? 0),
            'target' => (float) ($evaluation?->productivity_target ?? 0),
            'score' => $evaluation?->productivity_score !== null
                ? (float) $evaluation->productivity_score
                : 0,
            'weight' => 60,
        ];

        /*
         * Baca snapshot Quality tanpa menjalankan KpiQualityService,
         * sebab service tersebut juga memperbarui tabel evaluasi.
         */
        $now = now();
        $observationCutoff = $now->copy()->subHours(24);
        $isPeriodMatured = $now->greaterThanOrEqualTo(
            $nextPeriodStart->copy()->addHours(24)
        );

        $allQualityQuery = DB::table('ticket_quality_records as qr')
            ->join('tickets as t', 't.id', '=', 'qr.ticket_id')
            ->where('qr.user_id', $user->id)
            ->where('t.ticket_type', 'individual')
            ->where('qr.snapshot_closed_at', '>=', $periodStart)
            ->where('qr.snapshot_closed_at', '<', $nextPeriodStart)
            ->where('qr.snapshot_closed_at', '<=', $now);

        $detectedRepeatQuery = (clone $allQualityQuery)
            ->whereNotNull('qr.repeat_type');

        $eligibleQuery = (clone $allQualityQuery)
            ->where('qr.snapshot_closed_at', '<=', $observationCutoff);

        $eligibleRepeatQuery = (clone $eligibleQuery)
            ->whereNotNull('qr.repeat_type');

        $pendingQuery = (clone $allQualityQuery)
            ->where('qr.snapshot_closed_at', '>', $observationCutoff);

        $totalQualityCredit = (float) (clone $eligibleQuery)->sum('qr.credit');
        $repeatQualityCredit = (float) (clone $eligibleRepeatQuery)->sum('qr.credit');
        $repeatQualityCredit = min($repeatQualityCredit, $totalQualityCredit);

        $qualityScore = $evaluation?->quality_score !== null
            ? (float) $evaluation->quality_score
            : null;

        $quality = [
            'total_credit' => round($totalQualityCredit, 6),
            'repeat_credit' => round($repeatQualityCredit, 6),
            'repeat_rate' => $totalQualityCredit > 0
                ? round(($repeatQualityCredit / $totalQualityCredit) * 100, 2)
                : null,
            'score' => $qualityScore,
            'weight' => 40,
            'total_records' => (clone $eligibleQuery)->count(),
            'repeat_records' => (clone $eligibleRepeatQuery)->count(),
            'detected_repeat_credit' => round(
                (float) (clone $detectedRepeatQuery)->sum('qr.credit'),
                6
            ),
            'detected_repeat_records' => (clone $detectedRepeatQuery)->count(),
            'pending_credit' => round((float) (clone $pendingQuery)->sum('qr.credit'), 6),
            'pending_records' => (clone $pendingQuery)->count(),
            'is_available' => $totalQualityCredit > 0,
            'is_period_matured' => $isPeriodMatured,
        ];

        // Snapshot Quality terbaru untuk transparansi Repeat Incident.
        $qualitySnapshots = DB::table('ticket_quality_records as qr')
            ->join('tickets as t', 't.id', '=', 'qr.ticket_id')
            ->leftJoin('tickets as rt', 'rt.id', '=', 'qr.repeat_ticket_id')
            ->where('qr.user_id', $user->id)
            ->where('t.ticket_type', 'individual')
            ->where('qr.snapshot_closed_at', '>=', $periodStart)
            ->where('qr.snapshot_closed_at', '<', $nextPeriodStart)
            ->where('qr.snapshot_closed_at', '<=', $now)
            ->orderByDesc('qr.snapshot_closed_at')
            ->limit(20)
            ->get([
                'qr.id',
                'qr.ticket_id',
                'qr.incident_id',
                'qr.credit',
                'qr.snapshot_closed_at',
                'qr.snapshot_site_name',
                'qr.snapshot_no_jaringan',
                'qr.repeat_type',
                'qr.repeat_detected_at',
                't.ticket_number',
                'rt.ticket_number as repeat_ticket_number',
            ])
            ->map(fn($row) => [
                'id' => $row->id,
                'ticket_id' => $row->ticket_id,
                'ticket_number' => $row->ticket_number,
                'incident_id' => $row->incident_id,
                'credit' => (float) $row->credit,
                'snapshot_closed_at' => $row->snapshot_closed_at,
                'site_name' => $row->snapshot_site_name,
                'no_jaringan' => $row->snapshot_no_jaringan,
                'repeat_type' => $row->repeat_type,
                'repeat_detected_at' => $row->repeat_detected_at,
                'repeat_ticket_number' => $row->repeat_ticket_number,
            ])
            ->values();

        $speed = $speedService->calculate($user, $year, $month);

        $contributions = DB::table('ticket_kpi_contributions as c')
            ->join('tickets as t', 't.id', '=', 'c.ticket_id')
            ->where('c.user_id', $user->id)
            ->where('t.status', 'closed')
            ->whereBetween('t.closed_at', [$periodStart, $periodEnd])
            ->orderByDesc('t.closed_at')
            ->select([
                't.id as ticket_id',
                't.ticket_number',
                't.ticket_type',
                't.closed_at',
                'c.credit',
            ])
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('KpiTeam/Show', [
            'employee' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
            ],
            'period' => [
                'year' => $year,
                'month' => $month,
            ],
            'evaluation' => $evaluation ? [
                'productivity_score' => $evaluation->productivity_score !== null
                    ? (float) $evaluation->productivity_score
                    : null,
                'quality_score' => $evaluation->quality_score !== null
                    ? (float) $evaluation->quality_score
                    : null,
                'final_score' => $evaluation->final_score !== null
                    ? (float) $evaluation->final_score
                    : null,
                'status' => $evaluation->status,
                'finalized_at' => $evaluation->finalized_at,
            ] : null,
            'productivity' => $productivity,
            'quality' => $quality,
            'speed' => [
                'total_seconds' => $speed['total_seconds'],
                'average_seconds' => $speed['average_seconds'],
                'period_count' => $speed['period_count'],
            ],
            'quality_snapshots' => $qualitySnapshots,
            'contributions' => $contributions,
        ]);
    }

    private function authorizeTeamMonitoring(Request $request): void
    {
        $viewer = $request->user();

        abort_unless(
            $viewer
                && $viewer->status === 'active'
                && (int) $viewer->is_role === 3
                && !$viewer->is_ticketing_staff,
            403,
            'Anda tidak memiliki akses monitoring KPI karyawan.'
        );
    }

    /** @return array{0:int,1:int,2:Carbon,3:Carbon} */
    private function resolvePeriod(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        abort_if(
            $year < 2020 || $month < 1 || $month > 12,
            422,
            'Periode KPI tidak valid.'
        );

        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        return [$year, $month, $periodStart, $periodEnd];
    }
}
