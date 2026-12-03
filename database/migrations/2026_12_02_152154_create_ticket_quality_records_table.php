<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_quality_records', function (Blueprint $table) {
            $table->id();

            // Tiket dan incident yang ditutup.
            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->cascadeOnDelete();

            $table->foreignId('incident_id')
                ->constrained('ticket_incidents')
                ->cascadeOnDelete();

            // Staf yang mendapatkan kredit.
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Snapshot kredit pada saat Close.
            $table->decimal('credit', 8, 6)->default(0);

            // Snapshot waktu penutupan.
            $table->timestamp('snapshot_closed_at');

            // Snapshot identitas site.
            // Tidak menggunakan foreign key agar histori tetap tersimpan.
            $table->unsignedBigInteger('snapshot_online_billing_id')
                ->nullable();

            $table->unsignedBigInteger('snapshot_pelanggan_id')
                ->nullable();

            $table->string('snapshot_no_jaringan', 100)
                ->nullable();

            $table->string('snapshot_site_name')
                ->nullable();

            // Snapshot kategori kendala.
            $table->unsignedBigInteger('snapshot_kendala_id');

            // Informasi Repeat Incident.
            $table->foreignId('repeat_ticket_id')
                ->nullable()
                ->constrained('tickets')
                ->nullOnDelete();

            $table->foreignId('repeat_incident_id')
                ->nullable()
                ->constrained('ticket_incidents')
                ->nullOnDelete();

            $table->enum('repeat_type', [
                'reopen',
                'new_ticket',
            ])->nullable();

            $table->timestamp('repeat_detected_at')->nullable();

            $table->timestamps();

            // Satu staf hanya memiliki satu snapshot
            // untuk satu incident/penutupan.
            $table->unique(
                ['ticket_id', 'incident_id', 'user_id'],
                'tqr_ticket_incident_user_unique'
            );

            // Pencarian histori Quality per staf.
            $table->index(
                ['user_id', 'snapshot_closed_at'],
                'tqr_user_closed_idx'
            );

            // Pencarian Repeat Incident berdasarkan Online Billing.
            $table->index(
                [
                    'snapshot_online_billing_id',
                    'snapshot_kendala_id',
                    'snapshot_closed_at',
                ],
                'tqr_billing_repeat_idx'
            );

            // Pencarian berdasarkan nomor jaringan.
            $table->index(
                [
                    'snapshot_no_jaringan',
                    'snapshot_kendala_id',
                    'snapshot_closed_at',
                ],
                'tqr_network_repeat_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_quality_records');
    }
};
