<?php

namespace App\Http\Controllers;

use App\Models\KpiEvaluation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KpiTeamController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        // Hanya Support non-ticketing yang boleh melihat KPI tim.
        abort_unless(
            $viewer
                && $viewer->status === 'active'
                && (int) $viewer->is_role === 3
                && !$viewer->is_ticketing_staff,
            403,
            'Anda tidak memiliki akses monitoring KPI karyawan.'
        );

        // Validasi periode.
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        abort_if(
            $year < 2020 || $month < 1 || $month > 12,
            422,
            'Periode KPI tidak valid.'
        );

        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        // Ambil seluruh pengguna Role 3,
        // termasuk yang bukan staf ticketing.
        $employees = User::query()
            ->where('is_role', 3)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
                'is_role',
                'is_ticketing_staff',
                'status',
            ]);

        // Evaluasi hanya diambil untuk staf ticketing.
        $ticketingStaffIds = $employees
            ->filter(fn(User $employee) => $employee->is_ticketing_staff)
            ->pluck('id');

        $evaluations = KpiEvaluation::query()
            ->whereIn('user_id', $ticketingStaffIds)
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

        // Gabungkan data karyawan dengan evaluasi KPI.
        $employeeRows = $employees->map(function (User $employee) use ($evaluations) {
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

        // Statistik monitoring.
        $ticketingEmployees = $employeeRows
            ->where('is_ticketing_staff', true);

        $finalScores = $ticketingEmployees
            ->pluck('evaluation.final_score')
            ->filter(fn($score) => $score !== null);

        return Inertia::render('KpiTeam/Index', [
            'period' => [
                'year' => $year,
                'month' => $month,
            ],

            'employees' => $employeeRows->values(),

            'summary' => [
                'total_employees' => $employeeRows->count(),

                'total_ticketing_staff' => $ticketingEmployees->count(),

                'total_non_ticketing_staff' => $employeeRows
                    ->where('is_ticketing_staff', false)
                    ->count(),

                'average_final_score' => $finalScores->isNotEmpty()
                    ? round($finalScores->avg(), 2)
                    : null,

                'total_draft' => $ticketingEmployees
                    ->filter(
                        fn($employee) => ($employee['evaluation']['status'] ?? null) === 'draft'
                    )
                    ->count(),

                'total_finalized' => $ticketingEmployees
                    ->filter(
                        fn($employee) => ($employee['evaluation']['status'] ?? null) === 'finalized'
                    )
                    ->count(),
            ],
        ]);
    }
}
