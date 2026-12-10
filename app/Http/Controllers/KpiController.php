<?php

namespace App\Http\Controllers;

use App\Services\KpiProductivityService;
use App\Services\KpiQualityService;
use App\Services\KpiSpeedService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class KpiController extends Controller
{

    public function index(
        Request $request,
        KpiProductivityService $productivityService,
        KpiSpeedService $speedService,
        KpiQualityService $qualityService
    ): Response {
        $user = $request->user();

        /*
    |--------------------------------------------------------------------------
    | 1. VALIDASI AKSES KPI
    |--------------------------------------------------------------------------
    */

        abort_unless(
            $user->status === 'active'
                && $user->is_ticketing_staff,
            403,
            'Anda tidak memiliki akses ke halaman KPI.'
        );

        /*
    |--------------------------------------------------------------------------
    | 2. VALIDASI PERIODE
    |--------------------------------------------------------------------------
    */

        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        abort_if(
            $year < 2020
                || $month < 1
                || $month > 12,
            422,
            'Periode KPI tidak valid.'
        );

        /*
    |--------------------------------------------------------------------------
    | 3. HITUNG PRODUCTIVITY
    |--------------------------------------------------------------------------
    */

        $evaluation = $productivityService->calculate(
            $user,
            $year,
            $month
        );

        /*
    |--------------------------------------------------------------------------
    | 4. HITUNG SPEED
    |--------------------------------------------------------------------------
    |
    | Speed hanya sebagai informasi.
    | Tidak masuk perhitungan final_score.
    |
    */

        $speed = $speedService->calculate(
            $user,
            $year,
            $month
        );

        /*
    |--------------------------------------------------------------------------
    | 5. HITUNG QUALITY
    |--------------------------------------------------------------------------
    |
    | Quality menggunakan Repeat Incident.
    | Hanya tiket Individual yang dinilai.
    |
    */

        $quality = $qualityService->calculate(
            $user,
            $year,
            $month
        );

        /*
    |--------------------------------------------------------------------------
    | 6. REFRESH EVALUASI
    |--------------------------------------------------------------------------
    |
    | KpiQualityService dapat memperbarui:
    | - quality_score
    | - final_score
    | - kpi_evaluation_details
    |
    | Refresh diperlukan agar data terbaru digunakan.
    |
    */

        $evaluation->refresh()->load('details');

        $productivityDetail = $evaluation->details
            ->firstWhere('indicator_code', 'productivity');

        $productivityCredit = (float) (
            $productivityDetail?->actual_value ?? 0
        );

        $productivityTarget = (float) $evaluation->productivity_target;

        $productivityScore = (float) $evaluation->productivity_score;

        $productivityAvailable = $productivityTarget > 0;

        /*
    |--------------------------------------------------------------------------
    | 7. NILAI AKHIR KPI
    |--------------------------------------------------------------------------
    |
    | Nilai akhir hanya tersedia jika Productivity dan Quality
    | sama-sama memiliki data penilaian.
    |
    | Productivity = 60%
    | Quality      = 40%
    | Speed        = tidak dihitung.
    |
    */

        $finalScore = (
            $productivityAvailable &&
            $quality['is_available']
        )
            ? (float) $evaluation->final_score
            : null;

        /*
    |--------------------------------------------------------------------------
    | 8. PERIODE
    |--------------------------------------------------------------------------
    */

        $periodStart = Carbon::create(
            $year,
            $month,
            1
        )->startOfMonth();

        $periodEnd = $periodStart->copy()->endOfMonth();

        /*
    |--------------------------------------------------------------------------
    | 9. RIWAYAT KONTRIBUSI TIKET
    |--------------------------------------------------------------------------
    */

        $contributions = DB::table('ticket_kpi_contributions')
            ->join(
                'tickets',
                'tickets.id',
                '=',
                'ticket_kpi_contributions.ticket_id'
            )
            ->where(
                'ticket_kpi_contributions.user_id',
                $user->id
            )
            ->where('tickets.status', 'closed')
            ->whereBetween('tickets.closed_at', [
                $periodStart,
                $periodEnd,
            ])
            ->orderByDesc('tickets.closed_at')
            ->select([
                'tickets.id as ticket_id',
                'tickets.ticket_number',
                'tickets.ticket_type',
                'tickets.closed_at',
                'ticket_kpi_contributions.credit',
            ])
            ->paginate(3)
            ->withQueryString();

        /*
    |--------------------------------------------------------------------------
    | 10. RESPONSE INERTIA
    |--------------------------------------------------------------------------
    */

        return Inertia::render('Kpi/Index', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
            ],

            'period' => [
                'year' => $year,
                'month' => $month,
            ],

            /*
         * PRODUCTIVITY
         */
            'productivity' => [
                'credit' => $productivityCredit,
                'target' => $productivityTarget,
                'score' => $productivityScore,
                'weight' => 60,
            ],

            /*
         * QUALITY
         */
            'quality' => [
                'total_credit' => $quality['total_credit'],
                'repeat_credit' => $quality['repeat_credit'],

                'repeat_rate' => $quality['repeat_rate'],
                'score' => $quality['score'],

                'weight' => 40,

                'total_records' => $quality['total_records'],
                'repeat_records' => $quality['repeat_records'],

                'pending_credit' => $quality['pending_credit'],
                'pending_records' => $quality['pending_records'],
                'is_available' => $quality['is_available'],
                'is_period_matured' => $quality['is_period_matured'],


                // Repeat yang sudah terdeteksi tanpa menunggu 24 jam.
                'detected_repeat_credit' => $quality['detected_repeat_credit'],
                'detected_repeat_records' => $quality['detected_repeat_records'],
            ],

            /*
         * FINAL SCORE
         */
            'final_score' => $finalScore,

            /*
         * SPEED - INFORMASI SAJA
         */
            'speed' => [
                'total_seconds' => $speed['total_seconds'],
                'average_seconds' => $speed['average_seconds'],
                'average_minutes' => $speed['average_minutes'],
                'period_count' => $speed['period_count'],
            ],

            /*
         * RIWAYAT KONTRIBUSI
         */
            'contributions' => $contributions,
        ]);
    }
}
