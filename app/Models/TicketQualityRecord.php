<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketQualityRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'incident_id',
        'user_id',
        'credit',
        'snapshot_closed_at',
        'snapshot_online_billing_id',
        'snapshot_pelanggan_id',
        'snapshot_no_jaringan',
        'snapshot_site_name',
        'snapshot_kendala_id',
        'repeat_ticket_id',
        'repeat_incident_id',
        'repeat_type',
        'repeat_detected_at',
    ];

    protected $casts = [
        'credit' => 'decimal:6',
        'snapshot_closed_at' => 'datetime',
        'repeat_detected_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(
            TicketIncident::class,
            'incident_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repeatTicket(): BelongsTo
    {
        return $this->belongsTo(
            Ticket::class,
            'repeat_ticket_id'
        );
    }

    public function repeatIncident(): BelongsTo
    {
        return $this->belongsTo(
            TicketIncident::class,
            'repeat_incident_id'
        );
    }
}
