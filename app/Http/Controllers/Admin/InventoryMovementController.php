<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryMovementController extends Controller
{
    /**
     * Display the immutable, read-only inventory movements ledger.
     * Authorized for Owner and Sales staff.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to inventory movement history is restricted to active Owner and Sales staff.');
        }

        $movementType = (string) $request->query('type', 'all');
        $reason = (string) $request->query('reason', 'all');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $productId = $request->query('product_id');

        $query = InventoryMovement::with(['product', 'staff'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if (in_array($movementType, ['physical', 'reservation', 'reconciliation'], true)) {
            $query->where('movement_type', $movementType);
        }

        $allowedReasons = [
            'restock',
            'damaged',
            'count_adjustment',
            'order_reserved',
            'order_expired',
            'order_cancelled',
            'order_fulfilled',
        ];
        if (in_array($reason, $allowedReasons, true)) {
            $query->where('reason', $reason);
        }

        if ($productId !== null && is_numeric($productId)) {
            $query->where('product_id', (int) $productId);
        }

        if ($search !== '') {
            $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('reference_id', 'like', "%{$escapedSearch}%")
                    ->orWhere('notes', 'like', "%{$escapedSearch}%")
                    ->orWhereHas('product', function ($sub) use ($escapedSearch) {
                        $sub->where('name', 'like', "%{$escapedSearch}%")
                            ->orWhere('sku', 'like', "%{$escapedSearch}%");
                    });
            });
        }

        $paginator = $query->paginate(20)->withQueryString();

        $transformed = $paginator->getCollection()->map(function (InventoryMovement $m) {
            return [
                'id' => $m->id,
                'product_id' => $m->product_id,
                'product_name' => $m->product?->name ?? 'Unknown Product',
                'product_sku' => $m->product?->sku ?? '—',
                'movement_type' => $m->movement_type,
                'inventory_version' => $m->inventory_version,
                'delta_on_hand' => $m->delta_on_hand,
                'delta_reserved' => $m->delta_reserved,
                'before_on_hand' => $m->before_on_hand,
                'after_on_hand' => $m->after_on_hand,
                'before_reserved' => $m->before_reserved,
                'after_reserved' => $m->after_reserved,
                'reason' => $m->reason,
                'reference_id' => $m->reference_id ?? '—',
                'staff_name' => $m->staff?->name ?? 'System',
                'notes' => $m->notes,
                'created_at' => $m->created_at?->toISOString(),
            ];
        });

        $paginator->setCollection($transformed);

        $summary = [
            'total' => InventoryMovement::count(),
            'physical' => InventoryMovement::where('movement_type', 'physical')->count(),
            'reservation' => InventoryMovement::where('movement_type', 'reservation')->count(),
            'reconciliation' => InventoryMovement::where('movement_type', 'reconciliation')->count(),
        ];

        return Inertia::render('Admin/Inventory/Movements', [
            'movements' => $paginator,
            'summary' => $summary,
            'filters' => [
                'type' => $movementType,
                'reason' => $reason,
                'search' => $search,
                'product_id' => $productId,
            ],
        ]);
    }
}
