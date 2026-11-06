<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordDamageWriteOffRequest;
use App\Models\User;
use App\Services\PhysicalInventoryService;
use Illuminate\Http\RedirectResponse;
use LogicException;

class InventoryAdjustmentController extends Controller
{
    public function __construct(
        protected PhysicalInventoryService $inventoryService
    ) {}

    /**
     * Record physical damaged write-off (Owner only).
     * Strictly bounded by Available = on_hand - reserved.
     */
    public function recordDamage(RecordDamageWriteOffRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $movement = $this->inventoryService->recordDamageWriteOff(
                $user,
                (int) $request->validated('product_id'),
                (int) $request->validated('quantity'),
                (string) $request->validated('reason')
            );

            return back()->with(
                'success',
                "Damage write-off recorded: -{$request->validated('quantity')} units removed from on-hand stock."
            );
        } catch (LogicException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }
    }
}
