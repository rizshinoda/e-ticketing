<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_ticketing_staff' => 'boolean',

        ];
    }

    /**
     * Ticket yang dibuat user.
     */
    public function createdTickets(): HasMany
    {
        return $this->hasMany(
            Ticket::class,
            'created_by'
        );
    }

    public function resolvedTickets(): HasMany
    {
        return $this->hasMany(
            Ticket::class,
            'resolved_by'
        );
    }

    public function closedTickets(): HasMany
    {
        return $this->hasMany(
            Ticket::class,
            'closed_by'
        );
    }

    public function ticketUpdates(): HasMany
    {
        return $this->hasMany(
            TicketUpdate::class
        );
    }

    public function createdRfos(): HasMany
    {
        return $this->hasMany(
            Rfo::class,
            'created_by'
        );
    }


    /**
     * Riwayat sebagai PIC tiket.
     */
    public function ticketAssignments(): HasMany
    {
        return $this->hasMany(
            TicketAssignment::class,
            'user_id'
        );
    }

    /**
     * Riwayat sebagai participant tiket.
     */
    public function ticketParticipations(): HasMany
    {
        return $this->hasMany(
            TicketParticipant::class,
            'user_id'
        );
    }

    /**
     * Riwayat evaluasi KPI.
     */
    public function kpiEvaluations(): HasMany
    {
        return $this->hasMany(
            KpiEvaluation::class,
            'user_id'
        );
    }

    public function ticketKpiContributions(): HasMany
    {
        return $this->hasMany(TicketKpiContribution::class);
    }
    public function ticketQualityRecords(): HasMany
    {
        return $this->hasMany(TicketQualityRecord::class);
    }
}
