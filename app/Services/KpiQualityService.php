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
     * Repeat yang terdeteksi ditampilkan langsung, sedangkan
     * skor hanya menggunakan snapshot yang telah melewati observasi 24 jam.
     */
    public function calculate(User $user, int $year, int $month): array
    {
        /* -------------------------------------------------------------
         | 1. Periode KPI dan batas observasi
         |--------------------------------------------------------------
         */
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        // Batas eksklusif agar record pada detik/mikrodetik terakhir bulan tetap masuk.
        $nextPeriodStart = $periodStart->copy()->addMonth()->startOfMonth();

        $now = now();
        $observationCutoff = $now->copy()->subHours(24);

        // Seluruh snapshot periode sudah matang setelah awal bulan berikutnya + 24 jam.
        $isPeriodMatured = $now->greaterThanOrEqualTo(
            $nextPeriodStart->copy()->addHours(24)
        );

        /* -------------------------------------------------------------
         | 2. Semua snapshot Individual dalam periode
         |--------------------------------------------------------------
         */
        $allPeriodQuery = TicketQualityRecord::query()
            ->where('user_id', $user->id)
            ->where('snapshot_closed_at', '>=', $periodStart)
            ->where('snapshot_closed_at', '<', $nextPeriodStart)
            ->where('snapshot_closed_at', '<=', $now)
            ->whereHas('ticket', function ($query) {
                $query->where('ticket_type', 'individual');
            });

        $allRecords = (clone $allPeriodQuery)->count();

        /* -------------------------------------------------------------
         | 3. Repeat yang sudah terdeteksi (tidak menunggu 24 jam)
         |--------------------------------------------------------------
         */
        $detectedRepeatQuery = (clone $allPeriodQuery)
            ->whereNotNull('repeat_type');

        $detectedRepeatCredit = (float) (clone $detectedRepeatQuery)
            ->sum('credit');

        $detectedRepeatRecords = (clone $detectedRepeatQuery)->count();

        /* -------------------------------------------------------------
         | 4. Snapshot yang sudah melewati observasi 24 jam
         |--------------------------------------------------------------
         */
        $eligibleQuery = (clone $allPeriodQuery)
            ->where('snapshot_closed_at', '<=', $observationCutoff);

        $totalCredit = (float) (clone $eligibleQuery)->sum('credit');
        $totalRecords = (clone $eligibleQuery)->count();

        $eligibleRepeatQuery = (clone $eligibleQuery)
            ->whereNotNull('repeat_type');

        $repeatCredit = (float) (clone $eligibleRepeatQuery)->sum('credit');
        $repeatRecords = (clone $eligibleRepeatQuery)->count();

        // Pengaman agar numerator tidak melebihi denominator.
        $repeatCredit = min($repeatCredit, $totalCredit);

        /* -------------------------------------------------------------
         | 5. Snapshot yang masih menunggu observasi
         |--------------------------------------------------------------
         */
        $pendingQuery = (clone $allPeriodQuery)
            ->where('snapshot_closed_at', '>', $observationCutoff);

        $pendingCredit = (float) (clone $pendingQuery)->sum('credit');
        $pendingRecords = (clone $pendingQuery)->count();

        /* -------------------------------------------------------------
         | 6. Hitung skor jika sudah ada kredit matang
         |--------------------------------------------------------------
         */
        $isAvailable = $totalCredit > 0;

        $repeatRate = null;
        $qualityScore = null;

        if ($isAvailable) {
            $repeatRate = round(($repeatCredit / $totalCredit) * 100, 2);
            $qualityScore = round(max(0, 100 - $repeatRate), 2);
        }

        /* -------------------------------------------------------------
         | 7. Siapkan catatan evaluasi
         |--------------------------------------------------------------
         */
        $notes = $this->makeNotes(
            $isAvailable,
            $isPeriodMatured,
            $totalCredit,
            $repeatCredit,
            $repeatRate,
            $totalRecords,
            $repeatRecords,
            $detectedRepeatCredit,
            $detectedRepeatRecords,
            $pendingCredit,
            $pendingRecords,
            $allRecords
        );

        /* -------------------------------------------------------------
         | 8. Simpan hasil evaluasi KPI
         |--------------------------------------------------------------
         */
        DB::transaction(function () use (
            $user,
            $periodStart,
            $nextPeriodStart,
            $isAvailable,
            $qualityScore,
            $repeatCredit,
            $totalCredit,
            $notes
        ) {
            $evaluation = KpiEvaluation::query()
                ->where('user_id', $user->id)
                ->whereDate('period_start', $periodStart)
                ->whereDate('period_end', $nextPeriodStart->copy()->subDay())
                ->lockForUpdate()
                ->first();

            // Productivity biasanya membuat evaluasi lebih dahulu.
            // Tetap buat di sini agar service aman dipanggil mandiri.
            if (!$evaluation) {
                $evaluation = new KpiEvaluation();
                $evaluation->user_id = $user->id;
                $evaluation->period_start = $periodStart;
                $evaluation->period_end = $nextPeriodStart->copy()->subDay();
                $evaluation->status = 'draft';
                $evaluation->save();
            }

            // Evaluasi finalized tidak boleh ditimpa oleh kalkulasi biasa.
            if ($evaluation->status === 'finalized') {
                return;
            }

            // Jika Quality belum tersedia, kosongkan skor lama agar tidak stale.
            $evaluation->quality_score = $isAvailable ? $qualityScore : null;

            // Final score hanya valid jika Quality dan Productivity tersedia.
            $productivityDetail = $evaluation->details()
                ->where('indicator_code', 'productivity')
                ->first();

            if ($isAvailable && $productivityDetail) {
                $evaluation->final_score = round(
                    ((float) $productivityDetail->score * 0.60)
                        + ($qualityScore * 0.40),
                    2
                );
            } else {
                $evaluation->final_score = null;
            }

            $evaluation->save();

            // actual_value = kredit Repeat yang sudah matang.
            // target_value = seluruh kredit Individual yang sudah matang.
            $evaluation->details()->updateOrCreate(
                ['indicator_code' => 'quality_repeat'],
                [
                    'actual_value' => $isAvailable ? $repeatCredit : 0,
                    'target_value' => $isAvailable ? $totalCredit : 0,
                    'weight' => 40,
                    'score' => $isAvailable ? $qualityScore : null,
                    'notes' => $notes,
                ]
            );
        });

        /* -------------------------------------------------------------
         | 9. Kembalikan data ke controller / Vue
         |--------------------------------------------------------------
         */
        return [
            // Data yang sudah melewati observasi.
            'total_credit' => round($totalCredit, 6),
            'repeat_credit' => round($repeatCredit, 6),
            'repeat_rate' => $repeatRate,
            'score' => $qualityScore,
            'weight' => 40,
            'total_records' => $totalRecords,
            'repeat_records' => $repeatRecords,

            // Repeat yang langsung terlihat saat terdeteksi.
            'detected_repeat_credit' => round($detectedRepeatCredit, 6),
            'detected_repeat_records' => $detectedRepeatRecords,

            // Data yang masih menunggu 24 jam.
            'pending_credit' => round($pendingCredit, 6),
            'pending_records' => $pendingRecords,

            'is_available' => $isAvailable,
            'is_period_matured' => $isPeriodMatured,
        ];
    }

    /**
     * Membuat catatan evaluasi yang mudah dibaca admin.
     */
    private function makeNotes(
        bool $isAvailable,
        bool $isPeriodMatured,
        float $totalCredit,
        float $repeatCredit,
        ?float $repeatRate,
        int $totalRecords,
        int $repeatRecords,
        float $detectedRepeatCredit,
        int $detectedRepeatRecords,
        float $pendingCredit,
        int $pendingRecords,
        int $allRecords
    ): string {
        if (!$isAvailable) {
            if ($pendingRecords > 0) {
                return sprintf(
                    'Menunggu observasi 24 jam. Kredit menunggu: %.6f (%d snapshot). Repeat terdeteksi: %.6f (%d snapshot).',
                    $pendingCredit,
                    $pendingRecords,
                    $detectedRepeatCredit,
                    $detectedRepeatRecords
                );
            }

            if ($isPeriodMatured) {
                return 'Tidak ada kredit tiket Individual yang dapat dinilai pada periode ini.';
            }

            if ($allRecords === 0) {
                return 'Belum ada snapshot tiket Individual pada periode ini.';
            }

            return 'Belum ada kredit Individual yang memenuhi observasi 24 jam.';
        }

        return sprintf(
            'Repeat matang: %.6f dari %.6f kredit (%.2f%%). Record dinilai: %d; record Repeat matang: %d. Repeat terdeteksi: %.6f kredit (%d record). Menunggu observasi: %.6f kredit (%d record). Status periode: %s.',
            $repeatCredit,
            $totalCredit,
            $repeatRate ?? 0,
            $totalRecords,
            $repeatRecords,
            $detectedRepeatCredit,
            $detectedRepeatRecords,
            $pendingCredit,
            $pendingRecords,
            $isPeriodMatured
                ? 'Masa observasi periode selesai'
                : 'Masih ada masa observasi'
        );
    }
}
