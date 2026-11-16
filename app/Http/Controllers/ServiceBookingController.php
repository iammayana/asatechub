<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreServiceBookingRequest;
use App\Models\LaunchSetting;
use App\Models\ServiceJob;
use App\Services\ServiceJobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceBookingController extends Controller
{
    public function __construct(
        protected ServiceJobService $serviceJobService
    ) {}

    /**
     * Show the online service booking form.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();
        $selectedCategory = $request->query('category', ServiceJob::CATEGORY_LAPTOPS);

        return Inertia::render('Services/Book', [
            'initialCategory' => in_array($selectedCategory, ServiceJob::CATEGORIES, true) ? $selectedCategory : ServiceJob::CATEGORY_LAPTOPS,
            'categories' => ServiceJob::CATEGORIES,
            'serviceTypes' => ServiceJob::SERVICE_TYPES,
            'prefilledCustomer' => $user ? [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
            ] : null,
            'storeAddress' => LaunchSetting::get('business.address') ?? 'ASATECHUB Service Center, Kaduna State, Nigeria',
            'supportPhone' => LaunchSetting::get('business.phone') ?? '0800-ASATECHUB',
        ]);
    }

    /**
     * Handle incoming service booking submission.
     */
    public function store(StoreServiceBookingRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $job = $this->serviceJobService->createJob($validated, $request->user());

        // Bind verified lookup session for immediate tracking access
        $request->session()->put("service_verified_{$job->reference}", true);

        return redirect()->route('services.show', ['reference' => $job->reference])
            ->with('success', "Service booking registered successfully! Your tracking reference is {$job->reference}. Please bring your device to our Kaduna store for physical check-in.");
    }
}
