<?php

namespace App\Services;

use App\Models\KpiEvaluation;
use App\Models\TicketQualityRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KpiQualityService
{
    /**
     * Menghitung Quality individu berdasarkan Repeat Incident.
     *
     * Hanya snapshot dari tiket Individual yang dihitung.
     * Repeat Incident ditampilkan segera setelah terdeteksi,
     * sedangkan skor hanya menggunakan snapshot yang sudah
     * melewati masa observasi 24 jam.
     */
    public function calculate(
        User $user,
        int $year,
        int $month
    ): array {
        /*
        |--------------------------------------------------------------------------
        | 1. PERIODE KPI DAN BATAS OBSERVASI
        |--------------------------------------------------------------------------
        */

        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $now = now();
        $observationCutoff = $now->copy()->subHours(24);

        // Seluruh tiket dalam bulan tersebut sudah melewati jendela 24 jam
        // setelah penutupan apabila waktu sekarang mencapai akhir bulan + 24 jam.
        $isPeriodMatured = $now->greaterThanOrEqualTo(
            $periodEnd->copy()->addHours(24)
        );

        /*
        |--------------------------------------------------------------------------
        | 2. QUERY SEMUA SNAPSHOT INDIVIDUAL DALAM PERIODE
        |--------------------------------------------------------------------------
        |
        | Query ini tidak membatasi umur snapshot. Digunakan untuk menampilkan
        | Repeat Incident yang sudah terdeteksi, termasuk yang masih menunggu
        | observasi 24 jam.
        |
        */

        $allPeriodQuery = TicketQualityRecord::query()
            ->where('user_id', $user->id)
            ->whereBetween('snapshot_closed_at', [
                $periodStart,
                $periodEnd,
            ])
            ->whereHas('ticket', function ($query) {
                $query->where('ticket_type', 'individual');
            });

        /*
        |--------------------------------------------------------------------------
        | 3. REPEAT INCIDENT YANG SUDAH TERDETEKSI
        |--------------------------------------------------------------------------
        |
        | Bagian ini langsung menghitung record dengan repeat_type, tanpa
        | menunggu 24 jam. Hasilnya digunakan untuk kartu "Berulang" di UI.
        |
        */

        $detectedRepeatQuery = (clone $allPeriodQuery)
            ->whereNotNull('repeat_type');

        $detectedRepeatCredit = (float) (clone $detectedRepeatQuery)
            ->sum('credit');

        $detectedRepeatRecords = (clone $detectedRepeatQuery)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | 4. SNAPSHOT YANG SUDAH MELEWATI OBSERVASI 24 JAM
        |--------------------------------------------------------------------------
        |
        | Hanya snapshot yang sudah berumur minimal 24 jam yang masuk ke
        | denominator dan numerator perhitungan Quality Score.
        |
        */

        $eligibleQuery = (clone $allPeriodQuery)
            ->where('snapshot_closed_at', '<=', $observationCutoff);

        $totalCredit = (float) (clone $eligibleQuery)
            ->sum('credit');

        $eligibleRepeatQuery = (clone $eligibleQuery)
            ->whereNotNull('repeat_type');

        $repeatCredit = (float) (clone $eligibleRepeatQuery)
            ->sum('credit');

        $totalRecords = (clone $eligibleQuery)->count();
        $repeatRecords = (clone $eligibleRepeatQuery)->count();

        /*
        |--------------------------------------------------------------------------
        | 5. KREDIT YANG MASIH MENUNGGU OBSERVASI
        |--------------------------------------------------------------------------
        */

        $pendingQuery = (clone $allPeriodQuery)
            ->where('snapshot_closed_at', '>', $observationCutoff)
            ->where('snapshot_closed_at', '<=', $now);

        $pendingCredit = (float) (clone $pendingQuery)
            ->sum('credit');

        $pendingRecords = (clone $pendingQuery)->count();

        /*
        |--------------------------------------------------------------------------
        | 6. BELUM ADA SNAPSHOT YANG MEMENUHI OBSERVASI
        |--------------------------------------------------------------------------
        |
        | Tetap kembalikan Repeat Incident yang sudah terdeteksi agar UI dapat
        | menampilkan angkanya. Skor Quality tetap null sampai ada kredit
        | yang memenuhi masa observasi.
        |
        */

        if ($totalCredit <= 0) {
            return [
                'total_credit' => 0,
                'repeat_credit' => 0,
                'repeat_rate' => null,
                'score' => null,
                'weight' => 40,

                'total_records' => 0,
                'repeat_records' => 0,

                // Repeat terdeteksi ditampilkan langsung, tanpa menunggu 24 jam.
                'detected_repeat_credit' => round($detectedRepeatCredit, 6),
                'detected_repeat_records' => $detectedRepeatRecords,

                'pending_credit' => round($pendingCredit, 6),
                'pending_records' => $pendingRecords,

                'is_available' => false,
                'is_period_matured' => $isPeriodMatured,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | 7. HITUNG REPEAT RATE DAN QUALITY SCORE
        |--------------------------------------------------------------------------
        */

        // Pengaman agar kredit Repeat tidak melebihi total kredit yang dinilai.
        $repeatCredit = min($repeatCredit, $totalCredit);

        $repeatRate = ($repeatCredit / $totalCredit) * 100;
        $qualityScore = max(0, 100 - $repeatRate);

        $repeatRate = round($repeatRate, 2);
        $qualityScore = round($qualityScore, 2);

        /*
        |--------------------------------------------------------------------------
        | 8. SIMPAN HASIL EVALUASI KPI
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use (
            $user,
            $periodStart,
            $periodEnd,
            $totalCredit,
            $repeatCredit,
            $repeatRate,
            $qualityScore,
            $totalRecords,
            $repeatRecords,
            $detectedRepeatCredit,
            $detectedRepeatRecords,
            $pendingCredit,
            $pendingRecords,
            $isPeriodMatured
        ) {
            $evaluation = KpiEvaluation::query()
                ->where('user_id', $user->id)
                ->whereDate('period_start', $periodStart)
                ->whereDate('period_end', $periodEnd)
                ->lockForUpdate()
                ->first();

            // Buat evaluasi jika belum tersedia.
            if (!$evaluation) {
                $evaluation = new KpiEvaluation();
                $evaluation->user_id = $user->id;
                $evaluation->period_start = $periodStart;
                $evaluation->period_end = $periodEnd;
                $evaluation->status = 'draft';
                $evaluation->save();
            }

            // Evaluasi finalized tidak boleh ditimpa oleh kalkulasi otomatis.
            if ($evaluation->status === 'finalized') {
                return;
            }

            $evaluation->quality_score = $qualityScore;
            $evaluation->save();

            // Detail Quality: actual = Repeat Credit yang sudah matang,
            // target = seluruh kredit Individual yang sudah matang.
            $evaluation->details()->updateOrCreate(
                [
                    'indicator_code' => 'quality_repeat',
                ],
                [
                    'actual_value' => $repeatCredit,
                    'target_value' => $totalCredit,
                    'weight' => 40,
                    'score' => $qualityScore,
                    'notes' => sprintf(
                        'Repeat matang: %.6f dari %.6f kredit (%.2f%%). '
                            . 'Record dinilai: %d; record Repeat matang: %d. '
                            . 'Repeat terdeteksi: %.6f kredit (%d record). '
                            . 'Menunggu observasi: %.6f kredit (%d record). '
                            . 'Status periode: %s.',
                        $repeatCredit,
                        $totalCredit,
                        $repeatRate,
                        $totalRecords,
                        $repeatRecords,
                        $detectedRepeatCredit,
                        $detectedRepeatRecords,
                        $pendingCredit,
                        $pendingRecords,
                        $isPeriodMatured
                            ? 'Masa observasi periode selesai'
                            : 'Masih ada masa observasi',
                    ),
                ]
            );

            /*
            |------------------------------------------------------------------
            | 9. HITUNG NILAI AKHIR
            |------------------------------------------------------------------
            |
            | Productivity 60% + Quality 40%.
            | Speed tidak dimasukkan ke nilai akhir.
            */

            $productivityDetail = $evaluation->details()
                ->where('indicator_code', 'productivity')
                ->first();

            if ($productivityDetail) {
                $productivityScore = (float) $productivityDetail->score;

                $evaluation->final_score = round(
                    ($productivityScore * 0.60)
                        + ($qualityScore * 0.40),
                    2
                );

                $evaluation->save();
            }
        });

        /*
        |--------------------------------------------------------------------------
        | 10. KEMBALIKAN DATA KE CONTROLLER
        |--------------------------------------------------------------------------
        */

        return [
            'total_credit' => round($totalCredit, 6),
            'repeat_credit' => round($repeatCredit, 6),
            'repeat_rate' => $repeatRate,
            'score' => $qualityScore,
            'weight' => 40,

            'total_records' => $totalRecords,
            'repeat_records' => $repeatRecords,

            // Angka ini dipakai UI untuk menampilkan Repeat secara langsung.
            'detected_repeat_credit' => round($detectedRepeatCredit, 6),
            'detected_repeat_records' => $detectedRepeatRecords,

            'pending_credit' => round($pendingCredit, 6),
            'pending_records' => $pendingRecords,

            'is_available' => true,
            'is_period_matured' => $isPeriodMatured,
        ];
    }
}
