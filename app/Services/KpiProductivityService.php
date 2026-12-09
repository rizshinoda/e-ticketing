<?php

namespace App\Services;

use App\Models\User;
use App\Models\Ticket;
use App\Models\KpiEvaluation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KpiProductivityService
{
    public function calculate(
        User $user,
        int $year,
        int $month
    ): KpiEvaluation {
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        // Tiga bulan kalender sebelum periode KPI.
        $previousStart = $periodStart->copy()
            ->subMonths(3)
            ->startOfMonth();

        $previousEnd = $periodStart->copy()
            ->subDay()
            ->endOfDay();

        return DB::transaction(function () use (
            $user,
            $periodStart,
            $periodEnd,
            $previousStart,
            $previousEnd
        ) {
            $evaluation = KpiEvaluation::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                ],
                [
                    'status' => 'draft',
                ]
            );

            // Jangan mengubah evaluasi yang sudah difinalisasi.
            if ($evaluation->status === 'finalized') {
                return $evaluation->fresh('details');
            }

            /*
             * Baseline hanya menggunakan bulan kalender
             * yang sudah selesai.
             *
             * Contoh:
             * Jika sekarang 17 November, bulan terakhir
             * yang lengkap adalah Oktober.
             */
            $lastCompletedMonthEnd = Carbon::now()
                ->startOfMonth()
                ->subSecond();

            // Batasi akhir histori pada bulan yang sudah selesai
            // dan tidak melewati awal periode KPI.
            $historicalEnd = $previousEnd->lt($lastCompletedMonthEnd)
                ? $previousEnd->copy()
                : $lastCompletedMonthEnd->copy();

            $totalIncoming = 0;
            $availableMonths = 0;

            // Cari tanggal tiket pertama sejak aplikasi digunakan.
            $firstTicketDate = Ticket::query()
                ->oldest('created_at')
                ->value('created_at');

            if ($firstTicketDate) {
                $firstTicketMonth = Carbon::parse($firstTicketDate)
                    ->startOfMonth();

                // Awal histori adalah yang paling akhir antara:
                // bulan pertama aplikasi memiliki tiket atau awal
                // rentang tiga bulan historis.
                $availableStart = $firstTicketMonth->gt($previousStart)
                    ? $firstTicketMonth->copy()
                    : $previousStart->copy();

                $availableEndMonth = $historicalEnd->copy()
                    ->startOfMonth();

                if ($availableStart->lte($availableEndMonth)) {
                    // Menghitung jumlah bulan kalender yang tersedia.
                    $availableMonths = (int) $availableStart
                        ->copy()
                        ->startOfMonth()
                        ->diffInMonths($availableEndMonth) + 1;

                    // Hitung seluruh tiket masuk pada bulan historis
                    // yang tersedia.
                    $totalIncoming = Ticket::query()
                        ->whereBetween('created_at', [
                            $availableStart->copy()->startOfMonth(),
                            $historicalEnd,
                        ])
                        ->count();
                }
            }

            // Seluruh staf ticketing aktif menjadi pembagi target.
            $activeStaffCount = User::query()
                ->where('status', 'active')
                ->where('is_ticketing_staff', true)
                ->count();

            // Rata-rata tiket masuk per bulan yang tersedia.
            $averageIncoming = $availableMonths > 0
                ? $totalIncoming / $availableMonths
                : 0;

            // Target per staf.
            $target = ($availableMonths > 0 && $activeStaffCount > 0)
                ? $averageIncoming / $activeStaffCount
                : 0;

            $baseline = [
                'total_incoming_tickets' => $totalIncoming,
                'active_staff_count' => $activeStaffCount,
                'productivity_target' => round($target, 2),
            ];

            /*
             * Sinkronkan baseline ke SELURUH evaluasi draft
             * pada periode yang sama.
             *
             * Dengan demikian Rizal, Udin, dan Asdad menggunakan
             * total tiket historis, jumlah staf, serta target
             * Productivity yang sama.
             */
            KpiEvaluation::query()
                ->whereDate('period_start', $periodStart->toDateString())
                ->whereDate('period_end', $periodEnd->toDateString())
                ->where('status', 'draft')
                ->update($baseline);

            // Ambil ulang evaluasi setelah baseline disinkronkan.
            $evaluation = $evaluation->fresh();

            /*
             * Hitung total kredit tiket yang diselesaikan
             * pada periode KPI.
             */
            $totalCredit = DB::table('ticket_kpi_contributions')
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
                ->sum('ticket_kpi_contributions.credit');

            $target = (float) $evaluation->productivity_target;

            // Skor maksimal 100.
            $score = $target > 0
                ? min(($totalCredit / $target) * 100, 100)
                : 0;

            $score = round($score, 2);

            $evaluation->update([
                'productivity_score' => $score,
            ]);

            // Simpan detail indikator Productivity.
            $evaluation->details()->updateOrCreate(
                [
                    'indicator_code' => 'productivity',
                ],
                [
                    'actual_value' => round((float) $totalCredit, 2),
                    'target_value' => $target,
                    'weight' => 60,
                    'score' => $score,
                ]
            );

            return $evaluation->fresh('details');
        });
    }
}
