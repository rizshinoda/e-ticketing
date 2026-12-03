<?php

namespace App\Http\Controllers;

use App\Events\TicketClosed;
use App\Events\TicketCreated;
use App\Events\TicketDeleted;
use App\Events\TicketEdited;
use App\Events\TicketReopened;
use App\Events\TicketResolved;
use App\Events\TicketStopClockEnded;
use App\Events\TicketStopClockStarted;
use App\Events\TicketUpdated;
use App\Models\OnlineBilling;
use App\Models\Pelanggan;
use App\Models\Rfo;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketIncident;
use App\Models\TicketKpiContribution;
use App\Models\TicketParticipant;
use App\Models\TicketQualityRecord;
use App\Models\User;
use App\Services\TicketRepeatIncidentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    /**
     * Daftar ticket.
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $ticketType = $request->query('ticket_type');
        $status = $request->query('status');
        $priority = $request->query('priority');
        $kendala = $request->query('kendala');

        /*
    |--------------------------------------------------------------------------
    | Validasi filter tanggal
    |--------------------------------------------------------------------------
    */

        $dateFilters = $request->validate([
            'date_type' => [
                'nullable',
                'in:day,month,year',
            ],

            'date' => [
                'nullable',
                'string',
                'max:10',
            ],
        ]);

        $dateType = $dateFilters['date_type'] ?? 'month';
        $date = $dateFilters['date'] ?? null;

        /*
     * Validasi format tanggal sesuai jenis filter.
     */
        if ($date !== null && $date !== '') {
            $dateRules = match ($dateType) {
                'day' => [
                    'required',
                    'date_format:Y-m-d',
                ],

                'month' => [
                    'required',
                    'date_format:Y-m',
                ],

                'year' => [
                    'required',
                    'integer',
                    'digits:4',
                    'min:2000',
                    'max:' . now()->year,
                ],
            };

            $request->validate([
                'date' => $dateRules,
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Rentang tanggal laporan
    |--------------------------------------------------------------------------
    |
    | Gunakan awal periode inklusif dan akhir periode eksklusif.
    | Cara ini mencakup seluruh jam dalam tanggal, bulan, atau tahun
    | yang dipilih.
    */

        $dateStart = null;
        $dateEnd = null;

        if ($date !== null && $date !== '') {
            switch ($dateType) {
                case 'day':
                    [$year, $month, $day] = array_map(
                        'intval',
                        explode('-', $date)
                    );

                    $dateStart = Carbon::create(
                        $year,
                        $month,
                        $day
                    )->startOfDay();

                    $dateEnd = $dateStart->copy()->addDay();

                    break;

                case 'month':
                    [$year, $month] = array_map(
                        'intval',
                        explode('-', $date)
                    );

                    $dateStart = Carbon::create(
                        $year,
                        $month,
                        1
                    )->startOfDay();

                    $dateEnd = $dateStart->copy()->addMonth();

                    break;

                case 'year':
                    $dateStart = Carbon::create(
                        (int) $date,
                        1,
                        1
                    )->startOfDay();

                    $dateEnd = $dateStart->copy()->addYear();

                    break;
            }
        }

        /*
    |--------------------------------------------------------------------------
    | Query tiket
    |--------------------------------------------------------------------------
    */

        $tickets = Ticket::query()
            ->with([
                'creator',
                'customers',
                'latestIncident.category',
            ])
            ->withCount('incidents')

            // SEARCH: nomor tiket, pelanggan, site, dan nomor jaringan
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->where(
                            'ticket_number',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhereHas('customers', function ($query) use ($search) {
                            $query
                                ->where(
                                    'customer_name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'site_name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'no_jaringan',
                                    'like',
                                    "%{$search}%"
                                );
                        });
                });
            })

            // TICKET TYPE
            ->when(
                $ticketType,
                fn($query, $ticketType) => $query->where(
                    'ticket_type',
                    $ticketType
                )
            )

            // STATUS
            ->when(
                $status,
                fn($query, $status) => $query->where(
                    'status',
                    $status
                )
            )

            // PRIORITY
            ->when(
                $priority,
                fn($query, $priority) => $query->where(
                    'priority',
                    $priority
                )
            )

            // DATE REPORTED: harian, bulanan, atau tahunan
            ->when(
                $dateStart !== null && $dateEnd !== null,
                function ($query) use ($dateStart, $dateEnd) {
                    $query
                        ->where('reported_at', '>=', $dateStart)
                        ->where('reported_at', '<', $dateEnd);
                }
            )

            // KENDALA
            ->when($kendala, function ($query, $kendala) {
                $query->whereHas('latestIncident', function ($query) use ($kendala) {
                    $query->where('kendala_id', $kendala);
                });
            })

            // URUTAN DAN PAGINATION
            ->latest()
            ->paginate(10)
            ->withQueryString();

        /*
    |--------------------------------------------------------------------------
    | Master data kendala
    |--------------------------------------------------------------------------
    */

        $kendalas = TicketCategory::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        /*
    |--------------------------------------------------------------------------
    | Response Inertia
    |--------------------------------------------------------------------------
    */

        return Inertia::render('Tickets/Index', [
            'tickets' => $tickets,

            'ticketStats' => Ticket::dashboardStats(),

            'kendalas' => $kendalas,

            'filters' => [
                'search' => $search,
                'ticket_type' => $ticketType,
                'status' => $status,
                'priority' => $priority,
                'date' => $date,
                'date_type' => $dateType,
                'kendala' => $kendala,
            ],
        ]);
    }
    public function searchOnlineBillings(Request $request)
    {
        $search = trim($request->input('search', ''));

        if ($search === '') {
            return response()->json([]);
        }

        $onlineBillings = OnlineBilling::query()
            ->with('pelanggan')
            ->where('status', 'active')
            ->where(function ($query) use ($search) {
                $query
                    ->where('nama_site', 'like', "%{$search}%")
                    ->orWhere('no_jaringan', 'like', "%{$search}%")
                    ->orWhere('layanan', 'like', "%{$search}%")
                    ->orWhereHas('pelanggan', function ($q) use ($search) {
                        $q->where(
                            'nama_pelanggan',
                            'like',
                            "%{$search}%"
                        );
                    });
            })
            ->limit(20)
            ->get();

        return response()->json(
            $onlineBillings->map(function ($billing) {
                return [
                    'id' => $billing->id,
                    'customer_name' => $billing->pelanggan?->nama_pelanggan,
                    'site_name' => $billing->nama_site,
                    'no_jaringan' => $billing->no_jaringan,
                    'layanan' => $billing->layanan,
                    'bandwidth' => $billing->bandwidth,
                ];
            })
        );
    }
    /**
     * Form membuat ticket.
     */
    public function create(Request $request): Response
    {
        $categories = TicketCategory::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'is_downtime',
            ]);

        $search = trim($request->input('search', ''));
        $pelanggans = Pelanggan::query()
            ->orderBy('nama_pelanggan')
            ->get([
                'id',
                'nama_pelanggan',
            ]);
        $onlineBillings = collect();

        if ($search !== '') {
            $onlineBillings = OnlineBilling::query()
                ->with('pelanggan')
                ->where('status', 'active')
                ->where(function ($query) use ($search) {
                    $query->where(
                        'nama_site',
                        'like',
                        "%{$search}%"
                    )
                        ->orWhere(
                            'no_jaringan',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'layanan',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhereHas(
                            'pelanggan',
                            function ($q) use ($search) {
                                $q->where(
                                    'nama_pelanggan',
                                    'like',
                                    "%{$search}%"
                                );
                            }
                        );
                })
                ->limit(20)
                ->get([
                    'id',
                    'pelanggan_id',
                    'nama_site',
                    'no_jaringan',
                    'layanan',
                    'bandwidth',
                ]);
        }

        return Inertia::render('Tickets/Create', [
            'categories' => $categories,
            'pelanggans' => $pelanggans,
            'onlineBillings' => $onlineBillings
                ->map(function ($billing) {
                    return [
                        'id' => $billing->id,

                        'customer_name' =>
                        $billing->pelanggan?->nama_pelanggan,

                        'site_name' =>
                        $billing->nama_site,

                        'no_jaringan' =>
                        $billing->no_jaringan,

                        'layanan' =>
                        $billing->layanan,

                        'bandwidth' =>
                        $billing->bandwidth,
                    ];
                })
                ->values(),

            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Simpan ticket baru.
     */


    public function store(
        Request $request,
        TicketRepeatIncidentService $repeatIncidentService
    ) {
        /*
    |--------------------------------------------------------------------------
    | 1. VALIDASI INPUT
    |--------------------------------------------------------------------------
    */

        $validated = $request->validate([
            'ticket_type' => [
                'required',
                'in:individual,gamas',
            ],

            'customer_source' => [
                'required',
                'in:online_billing,manual',
            ],

            'online_billing_ids' => [
                'exclude_unless:customer_source,online_billing',
                'required',
                'array',
                'min:1',
            ],

            'online_billing_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:online_billings,id',
            ],

            'pelanggan_id' => [
                'required_if:customer_source,manual',
                'nullable',
                'integer',
                'exists:pelanggans,id',
            ],

            'customer_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'manual_sites' => [
                'exclude_unless:customer_source,manual',
                'required',
                'array',
                'min:1',
            ],

            'manual_sites.*.site_name' => [
                'required',
                'string',
                'max:255',
            ],

            'manual_sites.*.no_jaringan' => [
                'nullable',
                'string',
                'max:255',
            ],

            'kendala_id' => [
                'required',
                'exists:ticket_categories,id',
            ],

            'reported_via' => [
                'nullable',
                'string',
                'max:255',
            ],

            'priority' => [
                'required',
                'in:low,medium,high,critical',
            ],

            'reported_at' => [
                'required',
                'date',
            ],

            'report_type' => [
                'required',
                'in:current,historical',
            ],

            'incident_reported_at' => [
                'required_if:report_type,historical',
                'nullable',
                'date',
            ],

            'incident_resolved_at' => [
                'required_if:report_type,historical',
                'nullable',
                'date',
                'after:incident_reported_at',
            ],

            'description' => [
                'required',
                'string',
            ],

        ], [
            'incident_resolved_at.required_if' =>
            'Gangguan selesai wajib diisi untuk laporan historical.',

            'incident_resolved_at.after' =>
            'Gangguan selesai harus setelah gangguan mulai.',
        ]);

        /*
    |--------------------------------------------------------------------------
    | 2. VALIDASI JUMLAH SITE UNTUK INDIVIDUAL
    |--------------------------------------------------------------------------
    */

        if (
            $validated['customer_source'] === 'manual' &&
            $validated['ticket_type'] === 'individual' &&
            count($validated['manual_sites']) !== 1
        ) {
            return back()
                ->withErrors([
                    'manual_sites' =>
                    'Ticket individual hanya dapat memiliki satu site.',
                ])
                ->withInput();
        }

        /*
    |--------------------------------------------------------------------------
    | 3. VALIDASI PEMBUAT TIKET
    |--------------------------------------------------------------------------
    */

        $creator = Auth::user();

        if (
            !$creator ||
            $creator->status !== 'active' ||
            !$creator->is_ticketing_staff
        ) {
            abort(
                403,
                'Hanya staf ticketing aktif yang dapat membuat tiket.'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | 4. AMBIL CUSTOMER
    |--------------------------------------------------------------------------
    */

        $pelanggan = null;

        if ($validated['customer_source'] === 'manual') {
            $pelanggan = Pelanggan::findOrFail(
                $validated['pelanggan_id']
            );
        }

        /*
    |--------------------------------------------------------------------------
    | 5. AMBIL ONLINE BILLING
    |--------------------------------------------------------------------------
    */

        $onlineBillings = collect();

        if ($validated['customer_source'] === 'online_billing') {
            $onlineBillings = OnlineBilling::query()
                ->with('pelanggan')
                ->where('status', 'active')
                ->whereIn(
                    'id',
                    $validated['online_billing_ids']
                )
                ->get();

            if (
                $onlineBillings->count() !==
                count($validated['online_billing_ids'])
            ) {
                return back()
                    ->withErrors([
                        'online_billing_ids' =>
                        'Salah satu Online Billing tidak ditemukan atau sudah tidak aktif.',
                    ])
                    ->withInput();
            }
        }

        /*
    |--------------------------------------------------------------------------
    | 6. INDIVIDUAL HANYA BOLEH 1 SITE
    |--------------------------------------------------------------------------
    */

        if (
            $validated['ticket_type'] === 'individual' &&
            $validated['customer_source'] === 'online_billing' &&
            $onlineBillings->count() !== 1
        ) {
            return back()
                ->withErrors([
                    'online_billing_ids' =>
                    'Ticket individual hanya dapat memiliki satu site.',
                ])
                ->withInput();
        }

        /*
    |--------------------------------------------------------------------------
    | 7. GAMAS HANYA BOLEH 1 CUSTOMER
    |--------------------------------------------------------------------------
    */

        if (
            $validated['ticket_type'] === 'gamas' &&
            $validated['customer_source'] === 'online_billing'
        ) {
            $customerIds = $onlineBillings
                ->pluck('pelanggan_id')
                ->filter()
                ->unique();

            if ($customerIds->count() !== 1) {
                return back()
                    ->withErrors([
                        'online_billing_ids' =>
                        'Ticket GAMAS hanya dapat memiliki site dari customer yang sama.',
                    ])
                    ->withInput();
            }
        }

        /*
    |--------------------------------------------------------------------------
    | 8. BUAT TICKET, PIC AWAL, DAN PARTICIPANT AWAL
    |--------------------------------------------------------------------------
    */

        $ticket = DB::transaction(function () use (
            $validated,
            $onlineBillings,
            $pelanggan,
            $creator,
            $repeatIncidentService
        ) {

            /*
        |--------------------------------------------------------------------------
        | 8.1 GENERATE NOMOR TICKET
        |--------------------------------------------------------------------------
        */

            $today = now();

            $datePrefix = $today->format('dmy');

            $lastTicket = Ticket::query()
                ->where('ticket_number', 'like', $datePrefix . '.%')
                ->orderByDesc('ticket_number')
                ->lockForUpdate()
                ->first();

            if ($lastTicket) {
                $lastSequence = (int) explode(
                    '.',
                    $lastTicket->ticket_number
                )[1];

                $sequence = $lastSequence + 1;
            } else {
                $sequence = 1;
            }

            $ticketNumber = $datePrefix . '.' . str_pad(
                $sequence,
                3,
                '0',
                STR_PAD_LEFT
            );

            /*
        |--------------------------------------------------------------------------
        | 8.2 CREATE TICKET
        |--------------------------------------------------------------------------
        */

            $ticket = Ticket::create([
                'ticket_number' => $ticketNumber,
                'ticket_type' => $validated['ticket_type'],
                'description' => $validated['description'],
                'priority' => $validated['priority'],
                'status' => 'open',
                'created_by' => $creator->id,
                'reported_at' => $validated['reported_at'],
            ]);

            /*
        |--------------------------------------------------------------------------
        | 8.3 PIC AWAL
        |--------------------------------------------------------------------------
        */

            $ticket->assignments()->create([
                'user_id' => $creator->id,
                'assigned_by' => $creator->id,
                'assigned_at' => now(),
            ]);

            /*
        |--------------------------------------------------------------------------
        | 8.4 PARTICIPANT AWAL
        |--------------------------------------------------------------------------
        */

            $ticket->participants()->create([
                'user_id' => $creator->id,
                'added_by' => $creator->id,
                'joined_at' => now(),
                'notes' => 'PIC awal saat tiket dibuat.',
            ]);

            /*
        |--------------------------------------------------------------------------
        | 8.5 CREATE CUSTOMER / SITE
        |--------------------------------------------------------------------------
        */

            if ($validated['customer_source'] === 'online_billing') {

                foreach ($onlineBillings as $onlineBilling) {
                    $ticket->customers()->create([
                        'pelanggan_id' =>
                        $onlineBilling->pelanggan_id,

                        'online_billing_id' =>
                        $onlineBilling->id,

                        'customer_name' =>
                        $onlineBilling->pelanggan?->nama_pelanggan,

                        'site_name' =>
                        $onlineBilling->nama_site,

                        'no_jaringan' =>
                        $onlineBilling->no_jaringan,

                        'reported_via' =>
                        $validated['reported_via'] ?? null,
                    ]);
                }
            } else {

                foreach ($validated['manual_sites'] as $site) {
                    $ticket->customers()->create([
                        'pelanggan_id' => $pelanggan->id,

                        'online_billing_id' => null,

                        'customer_name' =>
                        $pelanggan->nama_pelanggan,

                        'site_name' =>
                        $site['site_name'],

                        'no_jaringan' =>
                        $site['no_jaringan'] ?? null,

                        'reported_via' =>
                        $validated['reported_via'] ?? null,
                    ]);
                }
            }

            /*
        |--------------------------------------------------------------------------
        | 8.6 CREATE INCIDENT PERTAMA
        |--------------------------------------------------------------------------
        */

            $newIncident = $ticket->incidents()->create([
                'incident_number' => 1,

                'kendala_id' =>
                $validated['kendala_id'],

                'reported_at' =>
                $validated['report_type'] === 'historical'
                    ? $validated['incident_reported_at']
                    : $validated['reported_at'],

                'resolved_at' =>
                $validated['report_type'] === 'historical'
                    ? $validated['incident_resolved_at']
                    : null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | 8.7 DETEKSI REPEAT INCIDENT
        |--------------------------------------------------------------------------
        |
        | Hanya tiket Individual yang dinilai Quality.
        | GAMAS tetap mendapatkan kredit Productivity.
        |
        */

            if ($ticket->ticket_type === 'individual') {

                // Individual hanya memiliki satu site.
                $site = $ticket->customers()->first();

                $repeatIncidentService->detectOnNewTicket(
                    $ticket,
                    $newIncident,
                    $site
                );
            }

            /*
        |--------------------------------------------------------------------------
        | 8.8 HISTORY AWAL TICKET
        |--------------------------------------------------------------------------
        */

            $ticket->updates()->create([
                'user_id' => $creator->id,
                'message' => 'Ticket dibuat.',
            ]);

            return $ticket;
        });

        /*
    |--------------------------------------------------------------------------
    | 9. LOAD RELASI TICKET
    |--------------------------------------------------------------------------
    */

        $ticket->load([
            'creator',
            'latestUpdate.user',
            'customers',
        ]);

        /*
    |--------------------------------------------------------------------------
    | 10. DISPATCH EVENT
    |--------------------------------------------------------------------------
    */

        event(new TicketCreated($ticket));

        /*
    |--------------------------------------------------------------------------
    | 11. REDIRECT KE DETAIL TICKET
    |--------------------------------------------------------------------------
    */

        return to_route(
            'tickets.show',
            $ticket
        )->with(
            'success',
            'Ticket berhasil dibuat.'
        );
    }



    /**
     * Detail ticket.
     */
    public function show(Ticket $ticket): Response
    {
        /*
    |--------------------------------------------------------------------------
    | LOAD DATA TICKET
    |--------------------------------------------------------------------------
    */

        $ticket->load([
            'creator',
            'resolver',
            'closer',

            /*
         * Customer/site ticket.
         *
         * onlineBilling tetap di-load karena
         * Show.vue masih membutuhkan data Online Billing
         * jika site berasal dari Online Billing.
         */
            'customers.pelanggan',
            'customers.onlineBilling',

            'incidents.category',
            'stopClocks',
            'rfos.creator',
            'updates.user',
            'updates.attachments',


            // Pemilik tiket
            'activeAssignment.user',
            'assignments.user',

            // Peserta penanganan
            'activeParticipants.user',
        ]);

        /*
    |--------------------------------------------------------------------------
    | KATEGORI KENDALA
    |--------------------------------------------------------------------------
    */

        $categories = TicketCategory::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'is_downtime',
            ]);

        /*
    |--------------------------------------------------------------------------
    | SITE YANG TERSEDIA UNTUK GAMAS
    |--------------------------------------------------------------------------
    */

        $availableSites = collect();

        if ($ticket->ticket_type === 'gamas') {

            /*
        |--------------------------------------------------------------------------
        | AMBIL CUSTOMER UTAMA GAMAS
        |--------------------------------------------------------------------------
        |
        | Sekarang pelanggan_id berada langsung di
        | ticket_customers.
        |
        | Jadi tidak peduli site pertama:
        |
        | - Manual
        | - Online Billing
        |
        | customer tetap dapat ditemukan.
        |
        */

            $firstCustomer = $ticket->customers->first();

            $pelangganId = $firstCustomer?->pelanggan_id;

            /*
        |--------------------------------------------------------------------------
        | CUSTOMER HARUS DITEMUKAN
        |--------------------------------------------------------------------------
        */

            if ($pelangganId) {

                /*
            |--------------------------------------------------------------------------
            | AMBIL SEMUA ONLINE BILLING AKTIF
            |--------------------------------------------------------------------------
            |
            | Hanya site milik customer GAMAS yang ditampilkan.
            |
            */

                $availableSites = OnlineBilling::query()
                    ->with('pelanggan')
                    ->where('status', 'active')
                    ->where('pelanggan_id', $pelangganId)
                    ->orderBy('nama_site')
                    ->get([
                        'id',
                        'pelanggan_id',
                        'nama_site',
                        'no_jaringan',
                    ]);

                /*
            |--------------------------------------------------------------------------
            | AMBIL SITE ONLINE BILLING YANG SUDAH ADA
            |--------------------------------------------------------------------------
            */

                $existingOnlineBillingIds = $ticket->customers
                    ->pluck('online_billing_id')
                    ->filter()
                    ->values();

                /*
            |--------------------------------------------------------------------------
            | HANYA TAMPILKAN SITE YANG BELUM ADA
            |--------------------------------------------------------------------------
            */

                $availableSites = $availableSites
                    ->whereNotIn(
                        'id',
                        $existingOnlineBillingIds
                    )
                    ->values();
            }
        }

        /*
    |--------------------------------------------------------------------------
    | RETURN KE INERTIA
    |--------------------------------------------------------------------------
    */
        $ticketingStaff = User::query()
            ->where('status', 'active')
            ->where('is_ticketing_staff', true)
            ->where('id', '!=', Auth::id())
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        $canHandover = $ticket->activeAssignment?->user_id === Auth::id()
            && in_array($ticket->status, ['open', 'on_progress']);

        $activeParticipantIds = $ticket->activeParticipants
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();

        // Daftar staf yang belum menjadi participant aktif.
        $availableParticipants = User::query()
            ->where('status', 'active')
            ->where('is_ticketing_staff', true)
            ->whereNotIn('id', $activeParticipantIds)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        // Pastikan user yang login adalah PIC aktif.
        $isActivePic = $ticket->activeAssignment?->user_id === Auth::id();

        // Tambah hanya ketika Open atau On Progress.
        $canAddParticipants = $ticket->ticket_type === 'gamas'
            && $isActivePic
            && in_array($ticket->status, ['open', 'on_progress']);

        // Remove boleh sampai sebelum Closed.
        $canRemoveParticipants = $ticket->ticket_type === 'gamas'
            && $isActivePic
            && $ticket->status !== 'closed';
        return Inertia::render('Tickets/Show', [
            'ticket' => $ticket,
            'categories' => $categories,
            'availableSites' => $availableSites,
            'ticketingStaff' => $ticketingStaff,
            'availableParticipants' => $availableParticipants,
            'canAddParticipants' => $canAddParticipants,
            'canRemoveParticipants' => $canRemoveParticipants,
            'canHandover' => $canHandover,
        ]);
    }



    public function storeUpdate(
        Request $request,
        Ticket $ticket
    ) {
        $validated = $request->validate([
            'message' => [
                'required',
                'string',
            ],

            'attachments' => [
                'nullable',
                'array',
            ],

            'attachments.*' => [
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
        ]);

        DB::transaction(function () use (
            $validated,
            $request,
            $ticket
        ) {

            /*
        |--------------------------------------------------------------------------
        | Buat Update
        |--------------------------------------------------------------------------
        */

            $update = $ticket->updates()->create([
                'user_id' => Auth::id(),

                'message' =>
                $validated['message'],
            ]);


            /*
        |--------------------------------------------------------------------------
        | First Response
        |--------------------------------------------------------------------------
        |
        | Update pertama dianggap sebagai response
        | pertama Support.
        |
        */

            if (!$ticket->first_response_at) {

                $firstResponseAt = now();

                /*
            |--------------------------------------------------------------------------
            | Update Ticket
            |--------------------------------------------------------------------------
            */

                $ticket->update([
                    'first_response_at' =>
                    $firstResponseAt,

                    'status' =>
                    'on_progress',
                ]);
            }


            /*
        |--------------------------------------------------------------------------
        | Upload Attachment
        |--------------------------------------------------------------------------
        */

            if (
                $request->hasFile(
                    'attachments'
                )
            ) {

                foreach (
                    $request->file(
                        'attachments'
                    ) as $file
                ) {

                    $fileName =
                        time()
                        . '_'
                        . uniqid()
                        . '_'
                        . $file->getClientOriginalName();


                    $path = $file->storeAs(
                        'tickets/'
                            . $ticket->id
                            . '/updates',

                        $fileName,

                        'public'
                    );


                    $update
                        ->attachments()
                        ->create([
                            'file_path' =>
                            $path,

                            'file_name' =>
                            $file
                                ->getClientOriginalName(),

                            'mime_type' =>
                            $file
                                ->getClientMimeType(),

                            'file_size' =>
                            $file
                                ->getSize(),
                        ]);
                }
            }
        });
        $ticket->load([
            'latestUpdate.user',
        ]);
        event(new TicketUpdated($ticket));

        return back()->with(
            'success',
            'Update berhasil ditambahkan.'
        );
    }

    public function startStopClock(
        Request $request,
        Ticket $ticket,
    ) {
        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                'max:2000',
            ],
        ]);


        /*
    |--------------------------------------------------------------------------
    | Ticket harus sedang On Progress
    |--------------------------------------------------------------------------
    */

        if ($ticket->status !== 'on_progress') {
            return back()->withErrors([
                'stop_clock' =>
                'Stop Clock hanya dapat digunakan ketika ticket sedang On Progress.',
            ]);
        }
        // tidak boleh stop clock
        $latestIncident = $ticket->incidents()
            ->with('category')
            ->latest('incident_number')
            ->first();

        if (!$latestIncident || !$latestIncident->category?->is_downtime) {

            Log::info('STOP CLOCK DITOLAK - NON DOWNTIME', [
                'ticket_id' => $ticket->id,
                'is_downtime' => $latestIncident?->category?->is_downtime,
            ]);

            return back()->withErrors([
                'stop_clock' =>
                'Stop Clock hanya dapat digunakan untuk kendala downtime.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Cek apakah sudah ada Stop Clock aktif
    |--------------------------------------------------------------------------
    */

        $activeStopClock = $ticket
            ->stopClocks()
            ->whereNull('ended_at')
            ->exists();
        if ($activeStopClock) {
            return back()->withErrors([
                'stop_clock' =>
                'Ticket sedang dalam kondisi Stop Clock.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Buat Stop Clock
    |--------------------------------------------------------------------------
    */

        $ticket->stopClocks()->create([
            'started_at' => now(),
            'reason' => $validated['reason'],
            'started_by' => Auth::id(),
        ]);
        $ticket->updates()->create([
            'user_id' => Auth::id(),
            'message' => 'Stop Clock dimulai. Alasan: ' . $validated['reason'],
        ]);
        event(new TicketStopClockStarted($ticket));
        return back()->with(
            'success',
            'Stop Clock berhasil dimulai.'
        );
    }

    public function endStopClock(
        Ticket $ticket
    ) {
        /*
    |--------------------------------------------------------------------------
    | Cari Stop Clock aktif
    |--------------------------------------------------------------------------
    */

        $stopClock = $ticket
            ->stopClocks()
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();

        if (!$stopClock) {
            return back()->withErrors([
                'stop_clock' =>
                'Tidak ada Stop Clock yang sedang aktif.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Akhiri Stop Clock
    |--------------------------------------------------------------------------
    */

        $stopClock->update([
            'ended_at' => now(),
            'ended_by' => Auth::id(),
        ]);
        $ticket->updates()->create([
            'user_id' => Auth::id(),
            'message' => 'Stop Clock dihentikan.',
        ]);
        event(new TicketStopClockEnded($ticket));
        return back()->with(
            'success',
            'Stop Clock berhasil dihentikan.'
        );
    }
    public function resolve(Request $request, Ticket $ticket)
    {
        // Validasi resolution
        $validated = $request->validate([
            'resolution' => [
                'required',
                'in:provider_issue,no_issue',
            ],
        ]);

        // Ticket hanya boleh di-resolve ketika On Progress
        if ($ticket->status !== 'on_progress') {
            return back()->withErrors([
                'resolve' => 'Ticket hanya dapat di-resolve ketika status On Progress.',
            ]);
        }

        // Pastikan tidak ada Stop Clock yang masih aktif
        $activeStopClock = $ticket->stopClocks()
            ->whereNull('ended_at')
            ->exists();

        if ($activeStopClock) {
            return back()->withErrors([
                'resolve' => 'Ticket tidak dapat di-resolve karena masih ada Stop Clock yang aktif.',
            ]);
        }

        // Ambil incident terakhir beserta kategori kendalanya
        $latestIncident = $ticket->incidents()
            ->with('category')
            ->latest('incident_number')
            ->first();

        if (!$latestIncident) {
            return back()->withErrors([
                'resolve' => 'Ticket tidak memiliki incident.',
            ]);
        }

        /*
     * Waktu Ticket di-Resolve
     */
        $resolvedAt = now();

        /*
     * Tentukan waktu selesai Incident.
     *
     * Current:
     * resolved_at masih NULL
     * → gunakan waktu sekarang.
     *
     * Historical:
     * resolved_at sudah ada
     * → gunakan waktu historical tersebut.
     */
        $incidentResolvedAt = $latestIncident->resolved_at ?? $resolvedAt;

        /*
     * ==========================================================
     * TENTUKAN APAKAH DOWNTIME DIHITUNG
     * ==========================================================
     *
     * Downtime hanya dihitung jika:
     *
     * 1. Resolution = provider_issue
     * 2. Category = is_downtime true
     *
     * Jika:
     *
     * - Resolution = no_issue
     * - Category = is_downtime false
     *
     * maka downtime tidak bertambah.
     */
        if (
            $validated['resolution'] === 'no_issue' ||
            !$latestIncident->category->is_downtime
        ) {
            DB::transaction(function () use (
                $ticket,
                $latestIncident,
                $incidentResolvedAt,
                $resolvedAt,
                $validated
            ) {
                /*
             * Untuk historical:
             * resolved_at yang sudah ada tetap dipertahankan.
             *
             * Untuk current:
             * resolved_at diisi dengan waktu sekarang.
             */
                $latestIncident->update([
                    'resolved_at' => $incidentResolvedAt,
                    'resolution' => $validated['resolution'],

                ]);

                // Update Ticket
                $ticket->update([
                    'status' => 'resolved',
                    'resolution' => $validated['resolution'],
                    'resolved_by' => Auth::id(),
                    'resolved_at' => $resolvedAt,
                ]);

                // Catat Activity
                $ticket->updates()->create([
                    'user_id' => Auth::id(),
                    'message' => 'Ticket berhasil di-Resolve.',
                ]);
            });
            event(new TicketResolved($ticket));

            return back()->with(
                'success',
                'Ticket berhasil di-resolve.'
            );
        }

        /*
     * ==========================================================
     * INCIDENT = PROVIDER ISSUE + DOWNTIME
     * ==========================================================
     */

        /*
     * Hitung Stop Clock dalam satuan DETIK.
     *
     * Kita tidak langsung menggunakan diffInMinutes()
     * agar detik tidak hilang pada setiap periode Stop Clock.
     */
        $totalStopClockSeconds = $ticket->stopClocks()
            ->whereNotNull('ended_at')
            ->where(
                'started_at',
                '>=',
                $latestIncident->reported_at
            )
            ->get()
            ->sum(function ($stopClock) {
                return $stopClock->started_at->diffInSeconds(
                    $stopClock->ended_at
                );
            });

        /*
     * Hitung total durasi Incident dalam DETIK.
     *
     * Current:
     * Incident mulai → waktu Resolve
     *
     * Historical:
     * Incident mulai → waktu Incident selesai
     */
        $totalIncidentSeconds = $latestIncident->reported_at->diffInSeconds(
            $incidentResolvedAt
        );

        /*
     * Kurangi waktu Stop Clock.
     */
        $currentDowntimeSeconds = max(
            0,
            $totalIncidentSeconds - $totalStopClockSeconds
        );

        /*
     * Konversi hasil akhir ke menit.
     *
     * Dibulatkan ke menit terdekat.
     */
        $currentDowntimeMinutes = intdiv(
            $currentDowntimeSeconds,
            60
        );
        /*
     * Tambahkan downtime periode ini
     * ke downtime sebelumnya.
     */
        $totalDowntimeMinutes =
            ($ticket->downtime_minutes ?? 0)
            + $currentDowntimeMinutes;

        DB::transaction(function () use (
            $ticket,
            $latestIncident,
            $incidentResolvedAt,
            $resolvedAt,
            $totalDowntimeMinutes,
            $validated
        ) {
            /*
         * Simpan resolved_at Incident.
         *
         * Historical:
         * tetap menggunakan waktu historical.
         *
         * Current:
         * menggunakan waktu Resolve.
         */
            $latestIncident->update([
                'resolved_at' => $incidentResolvedAt,
                'resolution' => $validated['resolution'],

            ]);

            // Update Ticket
            $ticket->update([
                'status' => 'resolved',
                'resolution' => $validated['resolution'],
                'resolved_by' => Auth::id(),
                'resolved_at' => $resolvedAt,
                'downtime_minutes' => $totalDowntimeMinutes,
            ]);

            // Catat Activity
            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'Ticket berhasil di-Resolve.',
            ]);
        });

        $ticket->load([
            'latestIncident.category',
            'stopClocks',
        ]);

        event(new TicketResolved($ticket));

        return back()->with(
            'success',
            'Ticket berhasil di-resolve.'
        );
    }



    public function reopen(
        Request $request,
        Ticket $ticket,
        TicketRepeatIncidentService $repeatIncidentService
    ) {
        // Validasi data Re-Open.
        $validated = $request->validate([
            'kendala_id' => [
                'required',
                'exists:ticket_categories,id',
            ],
            'reported_at' => [
                'required',
                'date',
            ],
            'reason' => [
                'required',
                'string',
                'max:2000',
            ],
        ]);

        $reopenedBy = Auth::id();

        if (!$reopenedBy) {
            abort(403, 'User tidak terautentikasi.');
        }

        $reopenedTicket = DB::transaction(function () use (
            $ticket,
            $validated,
            $reopenedBy,
            $repeatIncidentService
        ) {
            /*
        |--------------------------------------------------------------------------
        | 1. LOCK DAN VALIDASI TIKET
        |--------------------------------------------------------------------------
        */

            $ticket = Ticket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ticket->status !== 'closed') {
                throw ValidationException::withMessages([
                    'reopen' => 'Ticket hanya dapat di-Re-Open ketika status Closed.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | 2. SIMPAN HISTORI PENUTUPAN SEBELUMNYA
        |--------------------------------------------------------------------------
        |
        | Jangan kehilangan waktu penyelesaian sebelumnya
        | karena akan digunakan untuk menghentikan assignment PIC lama.
        |
        */

            $previousResolvedAt = $ticket->resolved_at
                ?? $ticket->closed_at;

            if (!$previousResolvedAt) {
                throw ValidationException::withMessages([
                    'reopen' => 'Waktu penyelesaian sebelumnya tidak ditemukan. Ticket tidak dapat di-Re-Open.',
                ]);
            }

            $reopenedAt = now();

            /*
        |--------------------------------------------------------------------------
        | 3. AMBIL INCIDENT SEBELUMNYA
        |--------------------------------------------------------------------------
        */

            $previousIncident = $ticket->incidents()
                ->orderByDesc('incident_number')
                ->lockForUpdate()
                ->first();

            if (!$previousIncident) {
                throw ValidationException::withMessages([
                    'reopen' => 'Incident sebelumnya tidak ditemukan.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | 4. BUAT INCIDENT BARU
        |--------------------------------------------------------------------------
        */

            $lastIncidentNumber = $previousIncident->incident_number;

            $newIncident = $ticket->incidents()->create([
                'incident_number' => $lastIncidentNumber + 1,
                'kendala_id' => $validated['kendala_id'],
                'reported_at' => $validated['reported_at'],
            ]);

            /*
        |--------------------------------------------------------------------------
        | 5. DETEKSI REPEAT INCIDENT
        |--------------------------------------------------------------------------
        |
        | Hanya berlaku untuk Individual.
        | Membandingkan site, kategori kendala, dan waktu Closed.
        |
        */

            if ($ticket->ticket_type === 'individual') {
                $repeatIncidentService->detectOnReopen(
                    $ticket,
                    $previousIncident,
                    $newIncident
                );
            }

            /*
        |--------------------------------------------------------------------------
        | 6. USER RE-OPEN OTOMATIS MENJADI PARTICIPANT
        |--------------------------------------------------------------------------
        */

            $alreadyParticipant = $ticket->participants()
                ->where('user_id', $reopenedBy)
                ->whereNull('left_at')
                ->exists();

            if (!$alreadyParticipant) {
                $ticket->participants()->create([
                    'user_id' => $reopenedBy,
                    'added_by' => $reopenedBy,
                    'joined_at' => $reopenedAt,
                    'notes' => 'Participant saat melakukan Re-Open.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | 7. PIC LAMA BERAKHIR, PIC BARU DIBUAT
        |--------------------------------------------------------------------------
        |
        | Khusus Individual.
        | User yang melakukan Re-Open menjadi PIC baru.
        |
        */

            if ($ticket->ticket_type === 'individual') {

                $activeAssignments = $ticket->assignments()
                    ->whereNull('ended_at')
                    ->lockForUpdate()
                    ->get();

                foreach ($activeAssignments as $assignment) {
                    $assignment->update([
                        'ended_at' => $previousResolvedAt,
                        'ended_by' => $reopenedBy,
                        'handover_note' =>
                        'Assignment berakhir karena tiket di-Re-Open.',
                    ]);
                }

                $ticket->assignments()->create([
                    'user_id' => $reopenedBy,
                    'assigned_by' => $reopenedBy,
                    'assigned_at' => $reopenedAt,
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | 8. UBAH STATUS TIKET
        |--------------------------------------------------------------------------
        */

            $ticket->update([
                'status' => 'on_progress',

                'resolved_at' => null,
                'resolved_by' => null,

                'closed_at' => null,
                'closed_by' => null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | 9. CATAT AKTIVITAS RE-OPEN
        |--------------------------------------------------------------------------
        */

            $ticket->updates()->create([
                'user_id' => $reopenedBy,
                'message' => 'Ticket di-Re-Open. Alasan: '
                    . $validated['reason'],
            ]);

            return $ticket;
        });

        /*
    |--------------------------------------------------------------------------
    | 10. LOAD RELASI TIKET
    |--------------------------------------------------------------------------
    */

        $reopenedTicket->load([
            'creator',
            'customers',
            'latestIncident.category',
            'latestUpdate.user',
            'stopClocks',
            'activeParticipants.user',
            'activeAssignment.user',
        ]);

        /*
    |--------------------------------------------------------------------------
    | 11. DISPATCH EVENT
    |--------------------------------------------------------------------------
    */

        event(new TicketReopened($reopenedTicket));

        /*
    |--------------------------------------------------------------------------
    | 12. REDIRECT
    |--------------------------------------------------------------------------
    */

        return back()->with(
            'success',
            'Ticket berhasil di-Re-Open.'
        );
    }




    public function storeRfo(Request $request, Ticket $ticket)
    {
        if ($ticket->status !== 'resolved' && $ticket->status !== 'closed') {
            return back()->withErrors([
                'rfo' => 'RFO hanya dapat dibuat ketika ticket sudah Resolved.',
            ]);
        }

        $validated = $request->validate([
            'content' => [
                'required',
                'string',
            ],
        ]);

        DB::transaction(function () use ($ticket, $validated) {

            $rfoNumber = 'RFO-' . now()->format('YmdHis') . '-' . $ticket->id;

            $ticket->rfos()->create([
                'rfo_number' => $rfoNumber,
                'content' => $validated['content'],
                'created_by' => Auth::id(),
            ]);

            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'RFO dibuat dengan nomor ' . $rfoNumber . '.',
            ]);
        });

        return back()->with(
            'success',
            'RFO berhasil dibuat.'
        );
    }
    public function updateRfo(
        Request $request,
        Ticket $ticket,
        Rfo $rfo
    ) {
        if ($ticket->status !== 'resolved' && $ticket->status !== 'closed') {
            return back()->withErrors([
                'rfo' => 'RFO hanya dapat diedit ketika ticket masih Resolved.',
            ]);
        }

        if ($rfo->ticket_id !== $ticket->id) {
            abort(404);
        }

        $validated = $request->validate([
            'content' => [
                'required',
                'string',
            ],
        ]);

        DB::transaction(function () use ($ticket, $rfo, $validated) {

            $rfo->update([
                'content' => $validated['content'],
            ]);

            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'RFO ' . $rfo->rfo_number . ' diperbarui.',
            ]);
        });

        return back()->with(
            'success',
            'RFO berhasil diperbarui.'
        );
    }




    public function close(Ticket $ticket)
    {
        $closedTicket = DB::transaction(function () use ($ticket) {

            // Lock tiket agar tidak terjadi proses Close bersamaan.
            $ticket = Ticket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ticket->status !== 'resolved') {
                throw ValidationException::withMessages([
                    'close' => 'Ticket hanya dapat di-Close ketika status Resolved.',
                ]);
            }

            // Periksa Stop Clock aktif.
            $activeStopClock = $ticket->stopClocks()
                ->whereNull('ended_at')
                ->exists();

            if ($activeStopClock) {
                throw ValidationException::withMessages([
                    'close' => 'Ticket tidak dapat di-Close karena masih ada Stop Clock yang aktif.',
                ]);
            }

            // Periksa RFO.
            if (!$ticket->rfos()->exists()) {
                throw ValidationException::withMessages([
                    'close' => 'Ticket tidak dapat di-Close karena belum memiliki RFO.',
                ]);
            }

            // Ambil incident terakhir.
            $latestIncident = $ticket->incidents()
                ->orderByDesc('incident_number')
                ->first();

            if (!$latestIncident) {
                throw ValidationException::withMessages([
                    'close' => 'Ticket tidak dapat di-Close karena belum memiliki incident.',
                ]);
            }

            /*
         * Ambil seluruh participant aktif.
         * Berlaku untuk Individual maupun GAMAS.
         */
            $participantIds = $ticket->participants()
                ->whereNull('left_at')
                ->distinct()
                ->orderBy('user_id')
                ->pluck('user_id')
                ->unique()
                ->values();

            if ($participantIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'close' => 'Tidak ada participant aktif. Kredit KPI tidak dapat dihitung.',
                ]);
            }

            /*
         * Pembagian kredit KPI.
         * Total kredit setiap tiket = 1.000000.
         */
            $totalCreditUnits = 1000000;
            $totalParticipants = $participantIds->count();

            $baseCredit = intdiv(
                $totalCreditUnits,
                $totalParticipants
            );

            $remainder = $totalCreditUnits % $totalParticipants;

            // Waktu penutupan digunakan bersama untuk semua snapshot.
            $closedAt = now();

            /*
         * Proses Close.
         */
            $ticket->update([
                'status' => 'closed',
                'closed_by' => Auth::id(),
                'closed_at' => $closedAt,
            ]);

            /*
         * Hapus kontribusi Productivity peserta
         * yang sudah tidak aktif.
         */
            TicketKpiContribution::where('ticket_id', $ticket->id)
                ->whereNotIn('user_id', $participantIds->all())
                ->delete();

            /*
         * Ambil snapshot site.
         * Tiket Individual hanya memiliki satu site.
         */
            $site = null;

            if ($ticket->ticket_type === 'individual') {
                $site = $ticket->customers()->first();
            }

            /*
         * Simpan kontribusi Productivity terkini
         * dan snapshot Quality setiap participant.
         */
            foreach ($participantIds as $index => $userId) {

                $creditUnits = $baseCredit
                    + ($index < $remainder ? 1 : 0);

                $credit = sprintf(
                    '%d.%06d',
                    intdiv($creditUnits, 1000000),
                    $creditUnits % 1000000
                );

                // -----------------------------------------
                // A. CONTRIBUTION PRODUCTIVITY
                // -----------------------------------------

                TicketKpiContribution::updateOrCreate(
                    [
                        'ticket_id' => $ticket->id,
                        'user_id' => $userId,
                    ],
                    [
                        'credit' => $credit,
                    ]
                );

                // -----------------------------------------
                // B. SNAPSHOT QUALITY
                // Hanya untuk tiket Individual.
                // -----------------------------------------

                if ($ticket->ticket_type === 'individual') {

                    TicketQualityRecord::firstOrCreate(
                        [
                            'ticket_id' => $ticket->id,
                            'incident_id' => $latestIncident->id,
                            'user_id' => $userId,
                        ],
                        [
                            'credit' => $credit,

                            'snapshot_closed_at' => $closedAt,

                            'snapshot_online_billing_id' =>
                            $site?->online_billing_id,

                            'snapshot_pelanggan_id' =>
                            $site?->pelanggan_id,

                            'snapshot_no_jaringan' =>
                            $site?->no_jaringan,

                            'snapshot_site_name' =>
                            $site?->site_name,

                            'snapshot_kendala_id' =>
                            $latestIncident->kendala_id,
                        ]
                    );
                }
            }

            // Catat aktivitas Close.
            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'Ticket berhasil di-Close.',
            ]);

            return $ticket;
        });

        // Event dijalankan setelah transaksi berhasil.
        event(new TicketClosed($closedTicket));

        return back()->with(
            'success',
            'Ticket berhasil di-Close.'
        );
    }



    public function addGamasSite(Request $request, Ticket $ticket)
    {
        $validated = $request->validate([
            'online_billing_id' => [
                'required',
                'integer',
                'exists:online_billings,id',
            ],
        ]);

        // Pastikan ticket adalah GAMAS
        if ($ticket->ticket_type !== 'gamas') {
            return back()->withErrors([
                'site' => 'Site tambahan hanya dapat ditambahkan ke ticket GAMAS.',
            ]);
        }

        // Ambil Online Billing yang dipilih
        $onlineBilling = OnlineBilling::query()
            ->with('pelanggan')
            ->where('status', 'active')
            ->find($validated['online_billing_id']);

        if (!$onlineBilling) {
            return back()->withErrors([
                'site' => 'Online Billing tidak ditemukan atau sudah tidak aktif.',
            ]);
        }

        // Pastikan GAMAS sudah memiliki customer/site
        $existingCustomer = $ticket->customers()->first();

        if (!$existingCustomer) {
            return back()->withErrors([
                'site' => 'Ticket GAMAS belum memiliki pelanggan.',
            ]);
        }

        /*
     * Pastikan pelanggan site baru
     * sama dengan pelanggan GAMAS.
     */
        if (
            $onlineBilling->pelanggan_id !==
            $existingCustomer->onlineBilling?->pelanggan_id
        ) {
            return back()->withErrors([
                'site' => 'Site yang ditambahkan harus berasal dari pelanggan yang sama dengan GAMAS.',
            ]);
        }

        // Pastikan site belum ada di ticket
        $alreadyExists = $ticket->customers()
            ->where('online_billing_id', $onlineBilling->id)
            ->exists();

        if ($alreadyExists) {
            return back()->withErrors([
                'site' => 'Site tersebut sudah ada di ticket GAMAS.',
            ]);
        }

        DB::transaction(function () use ($ticket, $onlineBilling) {

            // Tambahkan site ke GAMAS
            $ticket->customers()->create([
                'online_billing_id' => $onlineBilling->id,
                'customer_name' => $onlineBilling->pelanggan?->nama_pelanggan,
                'site_name' => $onlineBilling->nama_site,
                'no_jaringan' => $onlineBilling->no_jaringan,
                'reported_via' => null,
            ]);

            // Catat Activity
            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'Site "' . $onlineBilling->nama_site . '" ditambahkan ke GAMAS.',
            ]);
        });

        return back()->with(
            'success',
            'Site berhasil ditambahkan ke GAMAS.'
        );
    }
    public function addSite(Request $request, Ticket $ticket)
    {
        /*
    |--------------------------------------------------------------------------
    | VALIDASI
    |--------------------------------------------------------------------------
    */

        $validated = $request->validate([
            'source' => [
                'required',
                'in:online_billing,manual',
            ],

            'online_billing_id' => [
                'nullable',
                'integer',
                'exists:online_billings,id',
            ],

            'site_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'no_jaringan' => [
                'nullable',
                'string',
                'max:255',
            ],

            'reported_via' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        /*
    |--------------------------------------------------------------------------
    | PASTIKAN TICKET GAMAS
    |--------------------------------------------------------------------------
    */

        if ($ticket->ticket_type !== 'gamas') {
            return back()->withErrors([
                'site' =>
                'Site hanya dapat ditambahkan ke ticket GAMAS.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | AMBIL CUSTOMER UTAMA GAMAS
    |--------------------------------------------------------------------------
    |
    | Sekarang customer utama ditentukan berdasarkan pelanggan_id,
    | bukan berdasarkan online_billing_id.
    |
    */

        $existingCustomer = $ticket->customers()
            ->first();

        if (!$existingCustomer) {
            return back()->withErrors([
                'site' =>
                'Customer utama ticket GAMAS tidak ditemukan.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | PASTIKAN GAMAS MEMILIKI PELANGGAN_ID
    |--------------------------------------------------------------------------
    */

        if (!$existingCustomer->pelanggan_id) {
            return back()->withErrors([
                'site' =>
                'Customer ticket GAMAS belum memiliki identitas pelanggan.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | SITE DARI ONLINE BILLING
    |--------------------------------------------------------------------------
    */

        if ($validated['source'] === 'online_billing') {

            /*
        |--------------------------------------------------------------------------
        | Online Billing ID wajib
        |--------------------------------------------------------------------------
        */

            if (!$validated['online_billing_id']) {
                return back()->withErrors([
                    'online_billing_id' =>
                    'Silakan pilih site dari Online Billing.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | AMBIL ONLINE BILLING
        |--------------------------------------------------------------------------
        */

            $onlineBilling = OnlineBilling::query()
                ->with('pelanggan')
                ->where('status', 'active')
                ->find($validated['online_billing_id']);

            if (!$onlineBilling) {
                return back()->withErrors([
                    'online_billing_id' =>
                    'Online Billing tidak ditemukan atau sudah tidak aktif.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | PASTIKAN CUSTOMER SAMA
        |--------------------------------------------------------------------------
        |
        | Customer ticket:
        |   $existingCustomer->pelanggan_id
        |
        | Customer site Online Billing:
        |   $onlineBilling->pelanggan_id
        |
        | Keduanya harus sama.
        |
        */

            if (
                $onlineBilling->pelanggan_id !==
                $existingCustomer->pelanggan_id
            ) {
                return back()->withErrors([
                    'online_billing_id' =>
                    'Site harus berasal dari customer yang sama dengan ticket GAMAS.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | PASTIKAN SITE BELUM ADA DI TICKET
        |--------------------------------------------------------------------------
        */

            $alreadyExists = $ticket->customers()
                ->where(
                    'online_billing_id',
                    $onlineBilling->id
                )
                ->exists();

            if ($alreadyExists) {
                return back()->withErrors([
                    'online_billing_id' =>
                    'Site tersebut sudah ada di ticket.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | SIMPAN SITE ONLINE BILLING
        |--------------------------------------------------------------------------
        */

            $ticket->customers()->create([
                /*
             * Identitas customer.
             */
                'pelanggan_id' =>
                $onlineBilling->pelanggan_id,

                /*
             * Referensi Online Billing.
             */
                'online_billing_id' =>
                $onlineBilling->id,

                /*
             * Snapshot nama customer.
             */
                'customer_name' =>
                $onlineBilling->pelanggan?->nama_pelanggan,

                /*
             * Snapshot nama site.
             */
                'site_name' =>
                $onlineBilling->nama_site,

                /*
             * Snapshot nomor jaringan.
             */
                'no_jaringan' =>
                $onlineBilling->no_jaringan,

                /*
             * Media/tempat customer melaporkan.
             */
                'reported_via' =>
                $validated['reported_via'] ?? null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | HISTORY
        |--------------------------------------------------------------------------
        */

            $ticket->updates()->create([
                'user_id' =>
                Auth::id(),

                'message' =>
                'Site dari Online Billing ditambahkan: ' .
                    ($onlineBilling->nama_site ?? '-'),
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | SITE MANUAL
    |--------------------------------------------------------------------------
    */ else {

            /*
        |--------------------------------------------------------------------------
        | NAMA SITE WAJIB
        |--------------------------------------------------------------------------
        */

            if (empty($validated['site_name'])) {
                return back()->withErrors([
                    'site_name' =>
                    'Nama site wajib diisi.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | PASTIKAN SITE MANUAL BELUM ADA
        |--------------------------------------------------------------------------
        */

            $alreadyExists = $ticket->customers()
                ->whereNull('online_billing_id')
                ->where(
                    'site_name',
                    $validated['site_name']
                )
                ->exists();

            if ($alreadyExists) {
                return back()->withErrors([
                    'site_name' =>
                    'Site tersebut sudah ada di ticket.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | SIMPAN SITE MANUAL
        |--------------------------------------------------------------------------
        */

            $ticket->customers()->create([
                /*
             * Gunakan customer utama GAMAS.
             */
                'pelanggan_id' =>
                $existingCustomer->pelanggan_id,

                /*
             * Belum ada di Online Billing.
             */
                'online_billing_id' =>
                null,

                /*
             * Snapshot nama customer.
             */
                'customer_name' =>
                $existingCustomer->customer_name,

                /*
             * Nama site manual.
             */
                'site_name' =>
                $validated['site_name'],

                /*
             * Nomor jaringan jika ada.
             */
                'no_jaringan' =>
                $validated['no_jaringan'] ?? null,

                /*
             * Media/tempat customer melaporkan.
             */
                'reported_via' =>
                $validated['reported_via'] ?? null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | HISTORY
        |--------------------------------------------------------------------------
        */

            $ticket->updates()->create([
                'user_id' =>
                Auth::id(),

                'message' =>
                'Site manual ditambahkan: ' .
                    $validated['site_name'],
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

        return back()->with(
            'success',
            'Site berhasil ditambahkan ke ticket.'
        );
    }

    public function removeSite(
        Request $request,
        Ticket $ticket,
        $ticketCustomerId
    ) {
        if ($ticket->ticket_type !== 'gamas') {
            return back()->withErrors([
                'site' => 'Site hanya dapat dilepas dari ticket GAMAS.',
            ]);
        }

        $ticketCustomer = $ticket->customers()
            ->where('id', $ticketCustomerId)
            ->first();

        if (!$ticketCustomer) {
            return back()->withErrors([
                'site' => 'Site tidak ditemukan di ticket ini.',
            ]);
        }

        $siteCount = $ticket->customers()->count();

        if ($siteCount <= 1) {
            return back()->withErrors([
                'site' => 'Site terakhir tidak dapat dilepas dari ticket GAMAS.',
            ]);
        }

        $siteName = $ticketCustomer->site_name ?? '-';

        DB::transaction(function () use (
            $ticket,
            $ticketCustomer,
            $siteName
        ) {
            $ticketCustomer->delete();

            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'Site dilepas dari ticket: ' . $siteName,
            ]);
        });

        return back()->with(
            'success',
            'Site berhasil dilepas dari ticket.'
        );
    }
    public function edit(Ticket $ticket): Response
    {
        /*
    |--------------------------------------------------------------------------
    | CEK APAKAH TICKET MASIH BOLEH DIEDIT
    |--------------------------------------------------------------------------
    */

        // Resolved / Closed tidak boleh diedit
        if (in_array($ticket->status, ['resolved', 'closed'])) {
            abort(403, 'Ticket yang sudah selesai tidak dapat diedit.');
        }

        // Ticket yang pernah di-reopen memiliki lebih dari 1 incident
        if ($ticket->incidents()->count() > 1) {
            abort(403, 'Ticket yang pernah di-re-open tidak dapat diedit.');
        }

        /*
    |--------------------------------------------------------------------------
    | LOAD DATA TICKET
    |--------------------------------------------------------------------------
    */

        $ticket->load([
            'customers.pelanggan',
            'customers.onlineBilling',
            'incidents.category',
        ]);

        /*
    |--------------------------------------------------------------------------
    | MASTER CUSTOMER
    |--------------------------------------------------------------------------
    */

        $pelanggans = Pelanggan::query()
            ->orderBy('nama_pelanggan')
            ->get([
                'id',
                'nama_pelanggan',
            ]);

        /*
    |--------------------------------------------------------------------------
    | MASTER KENDALA
    |--------------------------------------------------------------------------
    */

        $categories = TicketCategory::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'is_downtime',
            ]);

        /*
    |--------------------------------------------------------------------------
    | ONLINE BILLING
    |--------------------------------------------------------------------------
    |
    | Ambil Online Billing yang masih aktif.
    |
    | Site yang sudah dipilih ticket tetap dimasukkan walaupun nantinya
    | statusnya berubah, supaya data lama tetap dapat ditampilkan di form.
    |
    */

        $selectedBillingIds = $ticket->customers
            ->pluck('online_billing_id')
            ->filter()
            ->values();

        $onlineBillings = OnlineBilling::query()
            ->with('pelanggan')
            ->where(function ($query) use ($selectedBillingIds) {
                $query->where('status', 'active');

                if ($selectedBillingIds->isNotEmpty()) {
                    $query->orWhereIn('id', $selectedBillingIds);
                }
            })
            ->get([
                'id',
                'pelanggan_id',
                'nama_site',
                'no_jaringan',
                'layanan',
                'bandwidth',
                'status',
            ]);

        /*
    |--------------------------------------------------------------------------
    | FORMAT ONLINE BILLING UNTUK VUE
    |--------------------------------------------------------------------------
    */

        $onlineBillings = $onlineBillings
            ->map(function ($billing) {
                return [
                    'id' => $billing->id,
                    'customer_name' => $billing->pelanggan?->nama_pelanggan,
                    'site_name' => $billing->nama_site,
                    'no_jaringan' => $billing->no_jaringan,
                    'layanan' => $billing->layanan,
                    'bandwidth' => $billing->bandwidth,
                    'pelanggan_id' => $billing->pelanggan_id,
                    'status' => $billing->status,
                ];
            })
            ->values();

        /*
    |--------------------------------------------------------------------------
    | SEARCH
    |--------------------------------------------------------------------------
    */

        $search = trim(request()->input('search', ''));

        if ($search !== '') {

            $searchBillings = OnlineBilling::query()
                ->with('pelanggan')
                ->where('status', 'active')
                ->where(function ($query) use ($search) {

                    $query->where(
                        'nama_site',
                        'like',
                        "%{$search}%"
                    )
                        ->orWhere(
                            'no_jaringan',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere(
                            'layanan',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhereHas(
                            'pelanggan',
                            function ($q) use ($search) {
                                $q->where(
                                    'nama_pelanggan',
                                    'like',
                                    "%{$search}%"
                                );
                            }
                        );
                })
                ->limit(20)
                ->get([
                    'id',
                    'pelanggan_id',
                    'nama_site',
                    'no_jaringan',
                    'layanan',
                    'bandwidth',
                    'status',
                ]);

            /*
        |--------------------------------------------------------------------------
        | Gabungkan hasil search dengan site yang sudah dipilih
        |--------------------------------------------------------------------------
        */

            $onlineBillings = $onlineBillings
                ->merge(
                    $searchBillings->map(function ($billing) {
                        return [
                            'id' => $billing->id,
                            'customer_name' =>
                            $billing->pelanggan?->nama_pelanggan,
                            'site_name' =>
                            $billing->nama_site,
                            'no_jaringan' =>
                            $billing->no_jaringan,
                            'layanan' =>
                            $billing->layanan,
                            'bandwidth' =>
                            $billing->bandwidth,
                            'pelanggan_id' =>
                            $billing->pelanggan_id,
                            'status' =>
                            $billing->status,
                        ];
                    })
                )
                ->unique('id')
                ->values();
        }

        return Inertia::render('Tickets/Edit', [
            'ticket' => $ticket,
            'categories' => $categories,
            'pelanggans' => $pelanggans,
            'onlineBillings' => $onlineBillings,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function update(Request $request, Ticket $ticket)
    {
        /*
    |--------------------------------------------------------------------------
    | CEK APAKAH TICKET BOLEH DIEDIT
    |--------------------------------------------------------------------------
    */

        if (in_array($ticket->status, ['resolved', 'closed'])) {
            abort(403, 'Ticket yang sudah selesai tidak dapat diedit.');
        }

        /*
    |--------------------------------------------------------------------------
    | TICKET YANG PERNAH DI-REOPEN TIDAK BOLEH DIEDIT
    |--------------------------------------------------------------------------
    */

        if ($ticket->incidents()->count() > 1) {
            abort(403, 'Ticket yang pernah di-re-open tidak dapat diedit.');
        }

        /*
    |--------------------------------------------------------------------------
    | VALIDASI
    |--------------------------------------------------------------------------
    */

        $validated = $request->validate([

            /*
        |--------------------------------------------------------------------------
        | TICKET TYPE
        |--------------------------------------------------------------------------
        */

            'ticket_type' => [
                'required',
                'in:individual,gamas',
            ],

            /*
        |--------------------------------------------------------------------------
        | CUSTOMER SOURCE
        |--------------------------------------------------------------------------
        */

            'customer_source' => [
                'required',
                'in:online_billing,manual',
            ],

            /*
        |--------------------------------------------------------------------------
        | ONLINE BILLING
        |--------------------------------------------------------------------------
        */

            'online_billing_ids' => [
                'exclude_unless:customer_source,online_billing',
                'required',
                'array',
                'min:1',
            ],

            'online_billing_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:online_billings,id',
            ],

            /*
        |--------------------------------------------------------------------------
        | CUSTOMER MANUAL
        |--------------------------------------------------------------------------
        */

            'pelanggan_id' => [
                'required_if:customer_source,manual',
                'nullable',
                'integer',
                'exists:pelanggans,id',
            ],

            /*
        |--------------------------------------------------------------------------
        | CUSTOMER NAME
        |--------------------------------------------------------------------------
        |
        | Tetap diterima supaya struktur form sama dengan Create.
        | Sumber customer sebenarnya tetap dari pelanggan_id.
        |
        */

            'customer_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            /*
        |--------------------------------------------------------------------------
        | MANUAL SITES
        |--------------------------------------------------------------------------
        */

            'manual_sites' => [
                'exclude_unless:customer_source,manual',
                'required',
                'array',
                'min:1',
            ],

            'manual_sites.*.site_name' => [
                'required',
                'string',
                'max:255',
            ],

            'manual_sites.*.no_jaringan' => [
                'nullable',
                'string',
                'max:255',
            ],

            /*
        |--------------------------------------------------------------------------
        | INCIDENT
        |--------------------------------------------------------------------------
        */

            'kendala_id' => [
                'required',
                'exists:ticket_categories,id',
            ],

            'reported_via' => [
                'nullable',
                'string',
                'max:255',
            ],

            /*
        |--------------------------------------------------------------------------
        | PRIORITY
        |--------------------------------------------------------------------------
        */

            'priority' => [
                'required',
                'in:low,medium,high,critical',
            ],

            /*
        |--------------------------------------------------------------------------
        | REPORTED AT
        |--------------------------------------------------------------------------
        */

            'reported_at' => [
                'required',
                'date',
            ],

            /*
        |--------------------------------------------------------------------------
        | REPORT TYPE
        |--------------------------------------------------------------------------
        */

            'report_type' => [
                'required',
                'in:current,historical',
            ],

            /*
        |--------------------------------------------------------------------------
        | HISTORICAL INCIDENT
        |--------------------------------------------------------------------------
        */

            'incident_reported_at' => [
                'required_if:report_type,historical',
                'nullable',
                'date',
            ],

            'incident_resolved_at' => [
                'required_if:report_type,historical',
                'nullable',
                'date',
                'after:incident_reported_at',
            ],

            /*
    |--------------------------------------------------------------------------
    | DESCRIPTION
    |--------------------------------------------------------------------------
    */

            'description' => [
                'required',
                'string',
            ],

        ], [

            'incident_resolved_at.required_if' =>
            'Gangguan selesai wajib diisi untuk laporan historical.',

            'incident_resolved_at.after' =>
            'Gangguan selesai harus setelah gangguan mulai.',

        ]);

        /*
    |--------------------------------------------------------------------------
    | VALIDASI JUMLAH SITE MANUAL UNTUK INDIVIDUAL
    |--------------------------------------------------------------------------
    */

        if (
            $validated['customer_source'] === 'manual' &&
            $validated['ticket_type'] === 'individual' &&
            count($validated['manual_sites']) !== 1
        ) {
            return back()
                ->withErrors([
                    'manual_sites' =>
                    'Ticket individual hanya dapat memiliki satu site.',
                ])
                ->withInput();
        }

        /*
    |--------------------------------------------------------------------------
    | AMBIL CUSTOMER MASTER
    |--------------------------------------------------------------------------
    */

        $pelanggan = null;

        if ($validated['customer_source'] === 'manual') {
            $pelanggan = Pelanggan::findOrFail(
                $validated['pelanggan_id']
            );
        }

        /*
    |--------------------------------------------------------------------------
    | AMBIL ONLINE BILLING
    |--------------------------------------------------------------------------
    */

        $onlineBillings = collect();

        if ($validated['customer_source'] === 'online_billing') {

            $onlineBillings = OnlineBilling::query()
                ->with('pelanggan')
                ->where('status', 'active')
                ->whereIn(
                    'id',
                    $validated['online_billing_ids']
                )
                ->get();

            /*
        |--------------------------------------------------------------------------
        | Pastikan semua Online Billing masih valid dan aktif
        |--------------------------------------------------------------------------
        */

            if (
                $onlineBillings->count() !==
                count($validated['online_billing_ids'])
            ) {
                return back()
                    ->withErrors([
                        'online_billing_ids' =>
                        'Salah satu Online Billing tidak ditemukan atau sudah tidak aktif.',
                    ])
                    ->withInput();
            }
        }

        /*
    |--------------------------------------------------------------------------
    | INDIVIDUAL HANYA 1 SITE
    |--------------------------------------------------------------------------
    */

        if (
            $validated['ticket_type'] === 'individual' &&
            $validated['customer_source'] === 'online_billing' &&
            $onlineBillings->count() !== 1
        ) {
            return back()
                ->withErrors([
                    'online_billing_ids' =>
                    'Ticket individual hanya dapat memiliki satu site.',
                ])
                ->withInput();
        }

        /*
    |--------------------------------------------------------------------------
    | GAMAS + ONLINE BILLING
    |--------------------------------------------------------------------------
    |
    | Semua site harus berasal dari customer yang sama.
    |
    */

        if (
            $validated['ticket_type'] === 'gamas' &&
            $validated['customer_source'] === 'online_billing'
        ) {

            $customerIds = $onlineBillings
                ->pluck('pelanggan_id')
                ->filter()
                ->unique();

            if ($customerIds->count() !== 1) {
                return back()
                    ->withErrors([
                        'online_billing_ids' =>
                        'Ticket GAMAS hanya dapat memiliki site dari customer yang sama.',
                    ])
                    ->withInput();
            }
        }

        /*
    |--------------------------------------------------------------------------
    | UPDATE DALAM TRANSACTION
    |--------------------------------------------------------------------------
    */

        DB::transaction(function () use (
            $ticket,
            $validated,
            $onlineBillings,
            $pelanggan
        ) {

            /*
        |--------------------------------------------------------------------------
        | 1. UPDATE DATA UTAMA TICKET
        |--------------------------------------------------------------------------
        */

            $ticket->update([
                'ticket_type' => $validated['ticket_type'],
                'description' => $validated['description'],
                'priority' => $validated['priority'],
                'reported_at' => $validated['reported_at'],
            ]);

            /*
        |--------------------------------------------------------------------------
        | 2. UPDATE CUSTOMER / SITE
        |--------------------------------------------------------------------------
        |
        | Karena customer/site dapat berubah, kita rebuild snapshot
        | ticket_customers.
        |
        */

            $ticket->customers()->delete();

            /*
        |--------------------------------------------------------------------------
        | CUSTOMER DARI ONLINE BILLING
        |--------------------------------------------------------------------------
        */

            if ($validated['customer_source'] === 'online_billing') {

                foreach ($onlineBillings as $onlineBilling) {

                    $ticket->customers()->create([

                        'pelanggan_id' =>
                        $onlineBilling->pelanggan_id,

                        'online_billing_id' =>
                        $onlineBilling->id,

                        'customer_name' =>
                        $onlineBilling->pelanggan?->nama_pelanggan,

                        'site_name' =>
                        $onlineBilling->nama_site,

                        'no_jaringan' =>
                        $onlineBilling->no_jaringan,

                        'reported_via' =>
                        $validated['reported_via'] ?? null,
                    ]);
                }
            } else {

                /*
            |--------------------------------------------------------------------------
            | CUSTOMER MANUAL
            |--------------------------------------------------------------------------
            */

                foreach ($validated['manual_sites'] as $site) {

                    $ticket->customers()->create([

                        'pelanggan_id' =>
                        $pelanggan->id,

                        'online_billing_id' =>
                        null,

                        'customer_name' =>
                        $pelanggan->nama_pelanggan,

                        'site_name' =>
                        $site['site_name'],

                        'no_jaringan' =>
                        $site['no_jaringan'] ?? null,

                        'reported_via' =>
                        $validated['reported_via'] ?? null,
                    ]);
                }
            }

            /*
        |--------------------------------------------------------------------------
        | 3. UPDATE INCIDENT TERAKHIR
        |--------------------------------------------------------------------------
        */

            $incident = $ticket->incidents()
                ->latest('incident_number')
                ->firstOrFail();

            $incident->update([

                'kendala_id' =>
                $validated['kendala_id'],

                'reported_at' =>
                $validated['report_type'] === 'historical'
                    ? $validated['incident_reported_at']
                    : $validated['reported_at'],

                'resolved_at' =>
                $validated['report_type'] === 'historical'
                    ? $validated['incident_resolved_at']
                    : null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | 4. HISTORY
        |--------------------------------------------------------------------------
        */

            $ticket->updates()->create([
                'user_id' => Auth::id(),
                'message' => 'Data ticket diperbarui.',
            ]);
        });
        $ticket->refresh();

        $ticket->load([
            'creator',
            'customers',
            'latestIncident.category',
            'latestUpdate.user',
            'stopClocks',
        ]);

        event(new TicketEdited($ticket));
        /*
    |--------------------------------------------------------------------------
    | REDIRECT
    |--------------------------------------------------------------------------
    */

        return to_route(
            'tickets.show',
            $ticket
        )->with(
            'success',
            'Ticket berhasil diperbarui.'
        );
    }
    public function destroy(Ticket $ticket)
    {
        /*
    |--------------------------------------------------------------------------
    | HANYA TICKET OPEN YANG BOLEH DIHAPUS
    |--------------------------------------------------------------------------
    */

        if ($ticket->status !== 'open') {
            return back()
                ->withErrors([
                    'delete' =>
                    'Hanya ticket dengan status Open yang dapat dihapus.',
                ]);
        }

        /*
    |--------------------------------------------------------------------------
    | TICKET YANG PERNAH DI-REOPEN TIDAK BOLEH DIHAPUS
    |--------------------------------------------------------------------------
    */

        if ($ticket->incidents()->count() > 1) {
            return back()
                ->withErrors([
                    'delete' =>
                    'Ticket yang pernah di-re-open tidak dapat dihapus.',
                ]);
        }

        /*
    |--------------------------------------------------------------------------
    | HAPUS TICKET
    |--------------------------------------------------------------------------
    |
    | ticket_customers, incidents, updates, stop_clocks, dan rfos
    | akan ikut terhapus karena menggunakan cascadeOnDelete().
    |
    */

        $ticket->delete();
        event(new TicketDeleted($ticket->id));

        return to_route('tickets.index')
            ->with('success', 'Ticket berhasil dihapus.');
    }
    public function monitor()
    {
        $tickets = Ticket::query()
            ->whereIn('status', ['open', 'on_progress', 'resolved'])
            ->get([
                'id',
                'ticket_number',
                'reported_at',
                'priority',
                'status',
            ]);

        return response()->json(
            $tickets->map(fn($ticket) => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'current_priority' => $ticket->current_priority,
                'ticket_age' => $ticket->ticket_age,
            ])
        );
    }

    public function monitoring(): Response
    {

        $tickets = Ticket::query()
            ->with([
                'customers',
                'creator',
                'latestIncident.category',
                'latestUpdate.user',
                'stopClocks',
            ])
            ->whereIn('status', [
                'open',
                'on_progress',
                'resolved',
            ])
            ->latest('reported_at')
            ->get();
        $calculatedAt = now();
        $tickets->each(function ($ticket) use ($calculatedAt) {            /*
         * Cek apakah ada Stop Clock yang masih aktif.
         */
            $hasActiveStopClock = $ticket->stopClocks
                ->contains(
                    fn($stopClock) => $stopClock->ended_at === null
                );

            /*
         * Hitung SLA Timer.
         */
            $ticket->sla_timer_seconds =
                $ticket->calculateDowntimeSeconds($calculatedAt);

            $ticket->setAttribute(
                'sla_timer_calculated_at',
                $calculatedAt->toISOString()
            );

            /*
         * Tentukan apakah SLA sedang berjalan.
         */
            $ticket->sla_timer_running =
                $ticket->latestIncident?->category?->is_downtime
                && $ticket->latestIncident?->resolved_at === null
                && $ticket->status !== 'resolved'
                && ! $hasActiveStopClock;
            /*
         * Tentukan status SLA.
         *
         * running
         * stop_clock
         * not_applicable
         */
            if (! $ticket->latestIncident?->category?->is_downtime) {
                $ticket->sla_timer_status = 'not_applicable';
            } elseif (
                $ticket->status === 'resolved'
                || $ticket->latestIncident?->resolved_at !== null
            ) {
                $ticket->sla_timer_status = 'resolved';
            } elseif ($hasActiveStopClock) {
                $ticket->sla_timer_status = 'stop_clock';
            } else {
                $ticket->sla_timer_status = 'running';
            }
            /*
         * Durasi total ticket.
         *
         * Tidak terpengaruh Stop Clock.
         *
         * Open / On Progress / Resolved
         *   → sampai sekarang
         *
         * Closed
         *   → sampai closed_at
         */
            $ticket->ticket_duration_seconds =
                $ticket->calculateTicketDurationSeconds();
        });

        return Inertia::render('Tickets/Monitoring', [
            'tickets' => $tickets,
            'ticketStats' => Ticket::dashboardStats(),
        ]);
    }


    public function handover(Request $request, Ticket $ticket)
    {
        /*
    |--------------------------------------------------------------------------
    | 1. VALIDASI INPUT
    |--------------------------------------------------------------------------
    */

        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],

            'handover_note' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        /*
    |--------------------------------------------------------------------------
    | 2. VALIDASI TIKET
    |--------------------------------------------------------------------------
    |
    | Handover hanya diperbolehkan untuk tiket yang masih aktif.
    |
    */

        if (!in_array($ticket->status, ['open', 'on_progress'])) {
            return back()->withErrors([
                'handover' => 'Tiket yang sudah selesai tidak dapat diserahkan.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | 3. VALIDASI PEMILIK BARU
    |--------------------------------------------------------------------------
    */

        $newOwner = \App\Models\User::query()
            ->where('id', $validated['user_id'])
            ->where('status', 'active')
            ->where('is_ticketing_staff', true)
            ->first();

        if (!$newOwner) {
            return back()->withErrors([
                'user_id' => 'Pemilik tiket baru harus merupakan staf ticketing aktif.',
            ]);
        }

        if ($newOwner->id === Auth::id()) {
            return back()->withErrors([
                'user_id' => 'Kamu sudah menjadi pemilik tiket saat ini.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | 4. PROSES HANDOVER
    |--------------------------------------------------------------------------
    */

        DB::transaction(function () use (
            $ticket,
            $newOwner,
            $validated
        ) {

            /*
        |--------------------------------------------------------------------------
        | LOCK TICKET
        |--------------------------------------------------------------------------
        |
        | Mencegah dua proses handover berjalan bersamaan.
        |
        */

            $lockedTicket = Ticket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
        |--------------------------------------------------------------------------
        | VALIDASI STATUS ULANG
        |--------------------------------------------------------------------------
        */

            if (!in_array($lockedTicket->status, ['open', 'on_progress'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'handover' => 'Tiket sudah tidak dapat diserahkan.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | AMBIL PEMILIK TIKET SAAT INI
        |--------------------------------------------------------------------------
        */

            $currentAssignment = $lockedTicket
                ->assignments()
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if (!$currentAssignment) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'handover' => 'Pemilik tiket aktif tidak ditemukan.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | PASTIKAN PENGGUNA ADALAH PEMILIK SAAT INI
        |--------------------------------------------------------------------------
        */

            if ($currentAssignment->user_id !== Auth::id()) {
                abort(403, 'Hanya pemilik tiket saat ini yang dapat menyerahkan tiket.');
            }

            /*
        |--------------------------------------------------------------------------
        | CEGAH MENYERAHKAN KE DIRI SENDIRI
        |--------------------------------------------------------------------------
        */

            if ($currentAssignment->user_id === $newOwner->id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'user_id' => 'Pemilik baru tidak boleh sama dengan pemilik saat ini.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | AKHIRI ASSIGNMENT PEMILIK LAMA
        |--------------------------------------------------------------------------
        */

            $currentAssignment->update([
                'ended_at' => now(),
                'ended_by' => Auth::id(),
                'handover_note' => $validated['handover_note'] ?? null,
            ]);

            /*
        |--------------------------------------------------------------------------
        | BUAT ASSIGNMENT PEMILIK BARU
        |--------------------------------------------------------------------------
        */

            $lockedTicket->assignments()->create([
                'user_id' => $newOwner->id,
                'assigned_by' => Auth::id(),
                'assigned_at' => now(),
            ]);

            /*
        |--------------------------------------------------------------------------
        | TAMBAHKAN SEBAGAI PESERTA JIKA BELUM AKTIF
        |--------------------------------------------------------------------------
        |
        | Pemilik lama tetap menjadi peserta.
        | Peserta yang sudah aktif tidak dibuat ulang.
        |
        */

            $alreadyParticipant = $lockedTicket
                ->participants()
                ->where('user_id', $newOwner->id)
                ->whereNull('left_at')
                ->exists();

            if (!$alreadyParticipant) {
                $lockedTicket->participants()->create([
                    'user_id' => $newOwner->id,
                    'added_by' => Auth::id(),
                    'joined_at' => now(),
                    'notes' => 'Ditambahkan otomatis saat menjadi pemilik tiket.',
                ]);
            }
        });

        /*
    |--------------------------------------------------------------------------
    | 5. REDIRECT
    |--------------------------------------------------------------------------
    */

        return back()->with(
            'success',
            'Tiket berhasil diserahkan kepada ' . $newOwner->name . '.'
        );
    }

    public function addParticipant(Request $request, Ticket $ticket)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        DB::transaction(function () use ($ticket, $validated) {

            // Lock tiket untuk mencegah perubahan bersamaan.
            $lockedTicket = Ticket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedTicket->load('activeAssignment');

            // Hanya tiket GAMAS.
            if ($lockedTicket->ticket_type !== 'gamas') {
                abort(422, 'Peserta tambahan hanya tersedia untuk tiket GAMAS.');
            }

            // Tiket harus masih berjalan.
            if (!in_array($lockedTicket->status, ['open', 'on_progress'])) {
                abort(422, 'Peserta tidak dapat ditambahkan pada tiket yang sudah selesai.');
            }

            // Hanya PIC aktif yang boleh menambahkan peserta.
            if ($lockedTicket->activeAssignment?->user_id !== Auth::id()) {
                abort(403, 'Hanya PIC aktif yang dapat menambahkan peserta.');
            }

            // Pastikan staf merupakan ticketing staff aktif.
            $participant = User::query()
                ->whereKey($validated['user_id'])
                ->where('status', 'active')
                ->where('is_ticketing_staff', true)
                ->first();

            if (!$participant) {
                abort(422, 'Staf yang dipilih tidak aktif atau bukan staf ticketing.');
            }

            // Cegah participant aktif ganda.
            $alreadyParticipant = $lockedTicket->activeParticipants()
                ->where('user_id', $participant->id)
                ->exists();

            if ($alreadyParticipant) {
                abort(422, 'Staf tersebut sudah menjadi peserta penanganan.');
            }

            // Tambahkan participant.
            $lockedTicket->participants()->create([
                'user_id' => $participant->id,
                'added_by' => Auth::id(),
                'joined_at' => now(),
            ]);
        });

        return back()->with(
            'success',
            'Peserta penanganan berhasil ditambahkan.'
        );
    }

    public function removeParticipant(Ticket $ticket, TicketParticipant $participant)
    {
        DB::transaction(function () use ($ticket, $participant) {

            // Lock tiket agar tidak berbenturan dengan proses Close.
            $lockedTicket = Ticket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTicket->ticket_type !== 'gamas') {
                abort(422, 'Pengelolaan participant hanya tersedia untuk tiket GAMAS.');
            }

            if ($lockedTicket->status === 'closed') {
                abort(422, 'Participant tidak dapat dihapus karena tiket sudah Closed.');
            }

            // Hanya PIC aktif yang boleh menghapus participant.
            $activeAssignment = $lockedTicket->activeAssignment()
                ->first();

            if (!$activeAssignment || $activeAssignment->user_id !== Auth::id()) {
                abort(403, 'Hanya PIC aktif yang dapat menghapus participant.');
            }

            // Pastikan participant memang milik tiket ini.
            $participant = TicketParticipant::query()
                ->whereKey($participant->id)
                ->where('ticket_id', $lockedTicket->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($participant->left_at !== null) {
                abort(422, 'Participant tersebut sudah tidak aktif.');
            }

            // Jangan menghapus PIC yang sedang bertanggung jawab atas tiket.
            if ($participant->user_id === $activeAssignment->user_id) {
                abort(422, 'PIC aktif tidak dapat menghapus dirinya sendiri dari participant.');
            }

            // Soft remove: simpan riwayat participant.
            $participant->update([
                'left_at' => now(),
            ]);
        });

        return back()->with(
            'success',
            'Participant berhasil dihapus dari tiket.'
        );
    }
}
