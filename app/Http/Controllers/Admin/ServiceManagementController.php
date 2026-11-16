<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignTechnicianRequest;
use App\Http\Requests\StoreServiceIntakeRequest;
use App\Models\LaunchSetting;
use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\ServiceIntakeConsentService;
use App\Services\ServiceJobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceManagementController extends Controller
{
    public function __construct(
        protected ServiceJobService $serviceJobService,
        protected ServiceIntakeConsentService $consentService
    ) {}

    /**
     * Display the Owner/Sales service workbench with filtering and metrics.
     */
    public function index(Request $request): Response
    {
        $query = ServiceJob::with(['assignedTechnician', 'customer'])
            ->orderByRaw("CASE WHEN priority = 'urgent' THEN 0 ELSE 1 END")
            ->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->input('priority'));
        }

        if ($request->filled('technician_id')) {
            $query->where('assigned_technician_id', $request->input('technician_id'));
        }

        if ($request->filled('search')) {
            $search = '%' . trim($request->input('search')) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', $search)
                    ->orWhere('customer_name', 'like', $search)
                    ->orWhere('customer_email', 'like', $search)
                    ->orWhere('customer_phone', 'like', $search)
                    ->orWhere('device_brand', 'like', $search)
                    ->orWhere('device_model', 'like', $search)
                    ->orWhere('serial_number', 'like', $search);
            });
        }

        $jobs = $query->paginate(15)->withQueryString();

        $technicians = User::whereHas('role', fn ($q) => $q->where('name', Role::TECHNICIAN))
            ->where('is_active', true)
            ->get(['id', 'name']);

        $statusCounts = [
            'all' => ServiceJob::count(),
            'booked' => ServiceJob::where('status', ServiceJob::STATUS_BOOKED)->count(),
            'received' => ServiceJob::where('status', ServiceJob::STATUS_RECEIVED)->count(),
            'diagnosing' => ServiceJob::where('status', ServiceJob::STATUS_DIAGNOSING)->count(),
            'in_repair' => ServiceJob::where('status', ServiceJob::STATUS_IN_REPAIR)->count(),
            'awaiting_parts' => ServiceJob::where('status', ServiceJob::STATUS_AWAITING_PARTS)->count(),
            'ready' => ServiceJob::where('status', ServiceJob::STATUS_READY)->count(),
            'completed' => ServiceJob::where('status', ServiceJob::STATUS_COMPLETED)->count(),
        ];

        return Inertia::render('Admin/Services/Index', [
            'jobs' => $jobs,
            'technicians' => $technicians,
            'statusCounts' => $statusCounts,
            'filters' => $request->only(['status', 'category', 'priority', 'technician_id', 'search']),
            'categories' => ServiceJob::CATEGORIES,
            'statuses' => ServiceJob::STATUSES,
        ]);
    }

    /**
     * Show the counter intake screen (new or from existing booking).
     */
    public function create(Request $request): Response
    {
        $existingJob = null;
        if ($request->filled('reference')) {
            $existingJob = ServiceJob::where('reference', $request->input('reference'))->first();
        }

        $feeSetting = LaunchSetting::get('service_diagnosis_fee_kobo')
            ?? LaunchSetting::get('service.diagnosis_fee_kobo');
        $feeKobo = is_numeric($feeSetting) ? (int) $feeSetting : null;

        return Inertia::render('Admin/Services/Intake', [
            'existingJob' => $existingJob,
            'categories' => ServiceJob::CATEGORIES,
            'serviceTypes' => ServiceJob::SERVICE_TYPES,
            'diagnosisFeeKobo' => $feeKobo,
            'diagnosisFeeNaira' => $feeKobo !== null && $feeKobo > 0 ? number_format($feeKobo / 100, 2) : null,
            'policyTextPreview' => $feeKobo !== null && $feeKobo > 0 ? $this->consentService->generatePolicySnapshot($feeKobo) : null,
        ]);
    }

    /**
     * Store physical counter intake, capture condition and immutable consent snapshot.
     */
    public function intake(StoreServiceIntakeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        // 1. Locate or create job
        if (!empty($validated['service_job_id'])) {
            $job = ServiceJob::findOrFail($validated['service_job_id']);
        } elseif (!empty($validated['reference'])) {
            $job = ServiceJob::where('reference', $validated['reference'])->firstOrFail();
        } else {
            // Desk-initiated walk-in without prior online booking
            $job = $this->serviceJobService->createJob($validated, $user);
        }

        // 2. Handle private photograph uploads
        $photoPaths = [];
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $file) {
                if ($file->isValid()) {
                    $path = $file->store("service_intakes/{$job->id}", 'local');
                    $photoPaths[] = $path;
                }
            }
        }
        $validated['intake_photos'] = $photoPaths;

        // 3. Complete intake & snapshot legal consent (fail-closed if diagnosis fee unconfigured)
        $this->serviceJobService->performIntake($job, $validated, $user);

        return redirect()->route('admin.services.show', ['reference' => $job->reference])
            ->with('success', "Device physical intake completed successfully for {$job->reference}. Legal consent snapshot recorded.");
    }

    /**
     * Display service job detail view on admin workbench.
     */
    public function show(string $reference, Request $request): Response
    {
        $job = ServiceJob::where('reference', $reference)
            ->with([
                'customer',
                'assignedTechnician',
                'intake.intakeStaff',
                'statusHistories.author',
            ])
            ->firstOrFail();

        $technicians = User::whereHas('role', fn ($q) => $q->where('name', Role::TECHNICIAN))
            ->where('is_active', true)
            ->get(['id', 'name', 'email']);

        return Inertia::render('Admin/Services/Show', [
            'job' => $job,
            'technicians' => $technicians,
            'statuses' => ServiceJob::STATUSES,
        ]);
    }

    /**
     * Assign or reassign technician to service job.
     */
    public function assign(string $reference, AssignTechnicianRequest $request): RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $technician = User::findOrFail($request->input('assigned_technician_id'));

        $this->serviceJobService->assignTechnician($job, $technician, $request->user());

        return redirect()->back()
            ->with('success', "Technician {$technician->name} assigned to service job {$job->reference}.");
    }

    /**
     * Stream private intake photo securely with role authorization.
     */
    public function photo(string $reference, int $index, Request $request): StreamedResponse
    {
        $job = ServiceJob::where('reference', $reference)->with('intake')->firstOrFail();
        $user = $request->user();

        // Check policy: Owner, Sales, or assigned Technician
        if (!$user->isOwner() && !$user->isSales() && $job->assigned_technician_id !== $user->id) {
            abort(403, 'Unauthorized access to service device intake photographs.');
        }

        $photos = $job->intake?->intake_photos ?? [];
        if (!isset($photos[$index])) {
            abort(404, 'Intake photograph not found.');
        }

        $path = $photos[$index];
        if (!Storage::disk('local')->exists($path)) {
            abort(404, 'Photograph file missing from private storage.');
        }

        return Storage::disk('local')->response($path);
    }
}
