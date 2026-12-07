<?php

namespace App\Console\Commands;

use App\Models\KpiEvaluation;
use App\Models\User;
use App\Services\KpiProductivityService;
use App\Services\KpiQualityService;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecalculateKpi extends Command
{
    protected $signature = 'kpi:recalculate';

    protected $description = 'Menghitung ulang Productivity dan Quality serta memfinalisasi KPI bulanan.';

    public function handle(
        KpiProductivityService $productivityService,
        KpiQualityService $qualityService
    ): int {
        $now = now();

        /*
        |--------------------------------------------------------------------------
        | 1. HITUNG PERIODE BULAN BERJALAN
        |--------------------------------------------------------------------------
        */

        $currentPeriodStart = $now->copy()->startOfMonth();
        $currentPeriodEndExclusive = $currentPeriodStart
            ->copy()
            ->addMonthNoOverflow()
            ->startOfMonth();

        $this->info(sprintf(
            'Memulai perhitungan KPI periode %s.',
            $currentPeriodStart->format('F Y')
        ));

        $currentUsers = $this->getUsersForPeriod(
            $currentPeriodStart,
            $currentPeriodEndExclusive
        );

        $this->processPeriod(
            $currentUsers,
            $currentPeriodStart,
            false,
            $productivityService,
            $qualityService
        );

        /*
        |--------------------------------------------------------------------------
        | 2. PROSES BULAN SEBELUMNYA
        |--------------------------------------------------------------------------
        |
        | Bulan sebelumnya tetap dihitung setiap kali command berjalan agar
        | snapshot yang sudah matang dapat masuk ke Quality. Finalisasi baru
        | dilakukan setelah batas observasi seluruh periode terlewati.
        */

        $previousPeriodStart = $currentPeriodStart
            ->copy()
            ->subMonthNoOverflow()
            ->startOfMonth();

        $previousPeriodEndExclusive = $currentPeriodStart->copy();

        // Harus sama dengan aturan KpiQualityService:
        // awal bulan berikutnya + 24 jam.
        $finalizationTime = $previousPeriodEndExclusive
            ->copy()
            ->addHours(24);

        $shouldFinalizePreviousPeriod = $now->greaterThanOrEqualTo(
            $finalizationTime
        );

        $this->newLine();
        $this->info(sprintf(
            'Memproses KPI periode %s.',
            $previousPeriodStart->format('F Y')
        ));

        $previousUsers = $this->getUsersForPeriod(
            $previousPeriodStart,
            $previousPeriodEndExclusive
        );

        if ($shouldFinalizePreviousPeriod) {
            $this->info('Masa observasi periode sebelumnya sudah selesai. Finalisasi akan diproses.');
        } else {
            $this->warn(sprintf(
                'Masa observasi periode sebelumnya belum selesai. Finalisasi menunggu sampai %s.',
                $finalizationTime->format('d-m-Y H:i:s')
            ));
        }

        $this->processPeriod(
            $previousUsers,
            $previousPeriodStart,
            $shouldFinalizePreviousPeriod,
            $productivityService,
            $qualityService
        );

        $this->newLine();
        $this->info('Proses perhitungan KPI selesai.');

        return self::SUCCESS;
    }

    /**
     * Mengambil staf aktif dan staf yang memiliki kontribusi atau snapshot
     * pada periode yang dihitung. Staf yang sudah tidak aktif tetapi memiliki
     * histori KPI tetap dapat diproses selama masih ditandai sebagai staf tiket.
     */
    private function getUsersForPeriod(
        CarbonInterface $periodStart,
        CarbonInterface $periodEndExclusive
    ): Collection {
        // Staf ticketing yang saat ini aktif.
        $activeUserIds = User::query()
            ->where('status', 'active')
            ->where('is_ticketing_staff', true)
            ->pluck('id');

        /*
         * Ambil pemilik kredit Productivity berdasarkan timestamp baris
         * kontribusi. updated_at ikut dipakai agar histori penutupan yang
         * kemudian di-Re-Open tetap dapat ditemukan pada bulan penutupannya.
         */
        $productivityUserIds = DB::table('ticket_kpi_contributions')
            ->where(function ($query) use ($periodStart, $periodEndExclusive) {
                $query->where(function ($subQuery) use ($periodStart, $periodEndExclusive) {
                    $subQuery
                        ->where('created_at', '>=', $periodStart)
                        ->where('created_at', '<', $periodEndExclusive);
                })->orWhere(function ($subQuery) use ($periodStart, $periodEndExclusive) {
                    $subQuery
                        ->where('updated_at', '>=', $periodStart)
                        ->where('updated_at', '<', $periodEndExclusive);
                });
            })
            ->pluck('user_id');

        // Ambil staf yang mempunyai snapshot Quality pada periode tersebut.
        $qualityUserIds = DB::table('ticket_quality_records')
            ->where('snapshot_closed_at', '>=', $periodStart)
            ->where('snapshot_closed_at', '<', $periodEndExclusive)
            ->pluck('user_id');

        $userIds = $activeUserIds
            ->merge($productivityUserIds)
            ->merge($qualityUserIds)
            ->unique()
            ->values();

        return User::query()
            ->where('is_ticketing_staff', true)
            ->whereIn('id', $userIds)
            ->orderBy('id')
            ->get();
    }

    /**
     * Menghitung Productivity dan Quality untuk setiap staf.
     *
     * Jika $finalize bernilai true, evaluasi periode akan difinalisasi setelah
     * masa observasi 24 jam selesai. Quality yang tidak memiliki data disimpan
     * sebagai NULL, bukan 0. Final score juga NULL jika salah satu komponen
     * tidak tersedia.
     */
    private function processPeriod(
        Collection $users,
        CarbonInterface $periodStart,
        bool $finalize,
        KpiProductivityService $productivityService,
        KpiQualityService $qualityService
    ): void {
        $year = (int) $periodStart->format('Y');
        $month = (int) $periodStart->format('n');
        $periodEnd = $periodStart->copy()->endOfMonth();

        if ($users->isEmpty()) {
            $this->comment('Tidak ada staf yang perlu diproses pada periode ini.');
            return;
        }

        foreach ($users as $user) {
            try {
                // Jangan mengubah evaluasi yang sudah finalized.
                $existingEvaluation = KpiEvaluation::query()
                    ->where('user_id', $user->id)
                    ->whereDate('period_start', $periodStart)
                    ->whereDate('period_end', $periodEnd)
                    ->first();

                if ($existingEvaluation?->status === 'finalized') {
                    $this->line(
                        "User {$user->id}: periode sudah finalized, dilewati."
                    );
                    continue;
                }

                // 1. Hitung Productivity.
                $productivityEvaluation = $productivityService->calculate(
                    $user,
                    $year,
                    $month
                );

                // 2. Hitung Quality.
                $quality = $qualityService->calculate(
                    $user,
                    $year,
                    $month
                );

                $this->line(sprintf(
                    'User %d: Productivity %.2f | Quality %s | Repeat terdeteksi %.6f | Menunggu %.6f',
                    $user->id,
                    (float) $productivityEvaluation->productivity_score,
                    $quality['is_available'] && $quality['score'] !== null
                        ? number_format((float) $quality['score'], 2)
                        : 'Belum tersedia',
                    (float) $quality['detected_repeat_credit'],
                    (float) $quality['pending_credit']
                ));

                // Bulan berjalan dan periode yang belum matang tetap draft.
                if (!$finalize) {
                    continue;
                }

                // Validasi lagi berdasarkan hasil service Quality.
                if (!$quality['is_period_matured']) {
                    $this->warn(
                        "User {$user->id}: masa observasi belum selesai; belum difinalisasi."
                    );
                    continue;
                }

                $this->finalizeEvaluation(
                    $user,
                    $periodStart,
                    $periodEnd,
                    $quality
                );
            } catch (Throwable $exception) {
                report($exception);

                $this->error(
                    "User {$user->id}: {$exception->getMessage()}"
                );
            }
        }
    }

    /**
     * Finalisasi evaluasi bulanan.
     *
     * Evaluasi tetap dapat difinalisasi jika Quality tidak memiliki data.
     * Dalam kondisi tersebut quality_score dan final_score bernilai NULL.
     */
    private function finalizeEvaluation(
        User $user,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        array $quality
    ): void {
        DB::transaction(function () use (
            $user,
            $periodStart,
            $periodEnd,
            $quality
        ) {
            $evaluation = KpiEvaluation::query()
                ->where('user_id', $user->id)
                ->whereDate('period_start', $periodStart)
                ->whereDate('period_end', $periodEnd)
                ->lockForUpdate()
                ->first();

            if (!$evaluation) {
                $this->warn(
                    "User {$user->id}: evaluasi tidak ditemukan; finalisasi dilewati."
                );
                return;
            }

            if ($evaluation->status === 'finalized') {
                return;
            }

            $productivityDetail = $evaluation->details()
                ->where('indicator_code', 'productivity')
                ->first();

            $productivityAvailable = $productivityDetail !== null
                && (float) $evaluation->productivity_target > 0;

            $qualityAvailable = (bool) $quality['is_available']
                && $quality['score'] !== null;

            $productivityScore = $productivityAvailable
                ? (float) $productivityDetail->score
                : null;

            $qualityScore = $qualityAvailable
                ? (float) $quality['score']
                : null;

            // Nilai akhir hanya valid jika kedua komponen tersedia.
            $finalScore = null;

            if ($productivityAvailable && $qualityAvailable) {
                $finalScore = round(
                    ($productivityScore * 0.60)
                        + ($qualityScore * 0.40),
                    2
                );
            }

            $evaluation->update([
                'productivity_score' => $productivityScore ?? 0,
                'quality_score' => $qualityScore,
                'final_score' => $finalScore,
                'status' => 'finalized',
                'finalized_at' => now(),
            ]);

            if (!$qualityAvailable) {
                $this->warn(
                    "User {$user->id}: KPI difinalisasi tanpa skor akhir karena Quality tidak memiliki data yang dapat dinilai."
                );
            } elseif (!$productivityAvailable) {
                $this->warn(
                    "User {$user->id}: KPI difinalisasi tanpa skor akhir karena Productivity belum tersedia."
                );
            } else {
                $this->info(sprintf(
                    'User %d: KPI berhasil difinalisasi. Nilai akhir %.2f.',
                    $user->id,
                    $finalScore
                ));
            }
        });
    }
}
