<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketCustomer;
use App\Models\TicketIncident;
use App\Models\TicketQualityRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TicketRepeatIncidentService
{
    /**
     * Deteksi Repeat Incident ketika tiket Individual di-Re-Open.
     *
     * Site dianggap sama karena Re-Open menggunakan tiket
     * Individual yang sama.
     */
    public function detectOnReopen(
        Ticket $ticket,
        TicketIncident $previousIncident,
        TicketIncident $newIncident
    ): void {
        if ($ticket->ticket_type !== 'individual') {
            return;
        }

        // Ambil snapshot penutupan incident sebelumnya.
        $previousRecord = TicketQualityRecord::query()
            ->where('ticket_id', $ticket->id)
            ->where('incident_id', $previousIncident->id)
            ->orderBy('id')
            ->first();

        if (!$previousRecord) {
            return;
        }

        // Kategori kendala harus sama.
        if (
            (int) $previousRecord->snapshot_kendala_id !==
            (int) $newIncident->kendala_id
        ) {
            return;
        }

        // Incident baru harus terjadi dalam 24 jam setelah Closed.
        if (!$this->isWithin24Hours(
            $previousRecord->snapshot_closed_at,
            $newIncident->reported_at
        )) {
            return;
        }

        $this->markRepeatCycle(
            $previousRecord,
            $ticket->id,
            $newIncident->id,
            'reopen'
        );
    }

    /**
     * Deteksi Repeat Incident ketika tiket Individual baru dibuat.
     */
    public function detectOnNewTicket(
        Ticket $newTicket,
        TicketIncident $newIncident,
        ?TicketCustomer $site
    ): void {
        if (
            $newTicket->ticket_type !== 'individual' ||
            !$site
        ) {
            return;
        }

        $reportedAt = Carbon::parse($newIncident->reported_at);

        $windowStart = $reportedAt->copy()->subHours(24);

        // Kandidat tiket sebelumnya harus:
        // 1. Individual.
        // 2. Sudah memiliki snapshot Closed.
        // 3. Kategori kendalanya sama.
        // 4. Closed dalam 24 jam sebelum incident baru.
        $baseQuery = TicketQualityRecord::query()
            ->where('snapshot_kendala_id', $newIncident->kendala_id)
            ->whereBetween('snapshot_closed_at', [
                $windowStart,
                $reportedAt,
            ])
            ->whereHas('ticket', function ($query) use ($newTicket) {
                $query->where('ticket_type', 'individual')
                    ->where('id', '!=', $newTicket->id);
            });

        $previousRecord = null;

        /*
         * Prioritas pertama: Online Billing ID.
         */
        if ($site->online_billing_id) {
            $previousRecord = (clone $baseQuery)
                ->where(
                    'snapshot_online_billing_id',
                    $site->online_billing_id
                )
                ->orderByDesc('snapshot_closed_at')
                ->first();
        }

        /*
         * Prioritas kedua: Nomor jaringan.
         * Digunakan jika pencarian Online Billing tidak menemukan hasil.
         */
        if (!$previousRecord && filled($site->no_jaringan)) {
            $previousRecord = (clone $baseQuery)
                ->where(
                    'snapshot_no_jaringan',
                    $site->no_jaringan
                )
                ->orderByDesc('snapshot_closed_at')
                ->first();
        }

        // Tidak ada site yang cocok.
        if (!$previousRecord) {
            return;
        }

        $this->markRepeatCycle(
            $previousRecord,
            $newTicket->id,
            $newIncident->id,
            'new_ticket'
        );
    }

    /**
     * Tandai seluruh participant pada satu siklus penutupan.
     *
     * Satu siklus penutupan hanya boleh menghasilkan
     * satu kejadian Repeat Incident.
     *
     * Method ini dipanggil dari dalam DB::transaction().
     */
    private function markRepeatCycle(
        TicketQualityRecord $previousRecord,
        int $repeatTicketId,
        int $repeatIncidentId,
        string $type
    ): void {
        $records = TicketQualityRecord::query()
            ->where('ticket_id', $previousRecord->ticket_id)
            ->where('incident_id', $previousRecord->incident_id)
            ->lockForUpdate()
            ->get();

        if ($records->isEmpty()) {
            return;
        }

        // Jika siklus penutupan ini sudah pernah ditandai,
        // jangan memberikan pengurangan dua kali.
        if ($records->contains(
            fn($record) => $record->repeat_type !== null
        )) {
            return;
        }

        TicketQualityRecord::query()
            ->where('ticket_id', $previousRecord->ticket_id)
            ->where('incident_id', $previousRecord->incident_id)
            ->update([
                'repeat_ticket_id' => $repeatTicketId,
                'repeat_incident_id' => $repeatIncidentId,
                'repeat_type' => $type,
                'repeat_detected_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Memeriksa apakah incident terjadi dalam 24 jam
     * setelah waktu penutupan sebelumnya.
     */
    private function isWithin24Hours(
        $closedAt,
        $reportedAt
    ): bool {
        $closed = Carbon::parse($closedAt);
        $reported = Carbon::parse($reportedAt);

        return $reported->greaterThanOrEqualTo($closed)
            && $reported->lessThanOrEqualTo(
                $closed->copy()->addHours(24)
            );
    }
}
