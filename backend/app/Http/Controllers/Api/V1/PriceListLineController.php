<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\PriceListLine;
use App\Services\SecurityAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PriceListLineController extends BaseApiController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('master.view'), 403, 'Forbidden');
        $perPage = (int) $request->input('per_page', 20);
        $query = PriceListLine::query()->with(['priceList', 'customerItem']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('color_code', 'LIKE', '%' . $search . '%') ->orwhere('treatment_type', 'LIKE', '%' . $search . '%') ->orwhere('size', 'LIKE', '%' . $search . '%');
            });
        }

        $items = $query->paginate($perPage);
        return $this->sendResponse($items, 'PriceListLine list retrieved successfully.');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('master.manage'), 403, 'Forbidden');
        $validator = Validator::make($request->all(), [
            'price_list_id' => 'required|uuid|exists:price_lists,id',
            'customer_item_id' => 'required|uuid|exists:customer_items,id',
            'color_code' => 'nullable|string|max:50',
            'treatment_type' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:50',
            'unit_price' => 'required|numeric|min:0',
            'minimum_charge' => 'numeric|min:0',
            'discount_percent' => 'numeric|min:0|max:100',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors(), 422);
        }

        $item = PriceListLine::create($validator->validated());
        return $this->sendResponse($item, 'PriceListLine created successfully.', 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        abort_unless(request()->user()?->hasPermission('master.view'), 403, 'Forbidden');
        $item = PriceListLine::with(['priceList', 'customerItem'])->find($id);

        if (!$item) {
            return $this->sendError('PriceListLine not found.', [], 404);
        }

        return $this->sendResponse($item, 'PriceListLine retrieved successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('master.manage'), 403, 'Forbidden');
        $item = PriceListLine::find($id);

        if (!$item) {
            return $this->sendError('PriceListLine not found.', [], 404);
        }

        $validator = Validator::make($request->all(), [
            'price_list_id' => 'sometimes|required|uuid|exists:price_lists,id',
            'customer_item_id' => 'sometimes|required|uuid|exists:customer_items,id',
            'color_code' => 'nullable|string|max:50',
            'treatment_type' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:50',
            'unit_price' => 'sometimes|required|numeric|min:0',
            'minimum_charge' => 'sometimes|numeric|min:0',
            'discount_percent' => 'sometimes|numeric|min:0|max:100',
            'is_active' => 'boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors(), 422);
        }

        $data = $validator->validated();
        $reason = $data['reason'] ?? null;
        unset($data['reason']);

        $item->fill($data);
        $priceChanged = $item->isDirty('unit_price');
        if ($priceChanged && blank($reason)) {
            return $this->sendError('Reason is required when changing a unit price.', [
                'reason' => ['Reason is required when changing a unit price.'],
            ], 422);
        }

        if (! $item->isDirty()) {
            return $this->sendResponse($item, 'PriceListLine updated successfully.');
        }

        $oldValue = $priceChanged ? ['unit_price' => $item->getOriginal('unit_price')] : null;
        DB::transaction(function () use ($item, $priceChanged, $oldValue, $reason, $request): void {
            $item->save();

            if ($priceChanged) {
                app(SecurityAuditLogger::class)->log(
                    $request->user()->id,
                    'UPDATE_PRICE_LIST_LINE',
                    'PRICE_LIST_LINE',
                    $item->id,
                    $oldValue,
                    ['unit_price' => $item->unit_price],
                    $reason,
                    $request->ip(),
                );
            }
        });

        return $this->sendResponse($item->fresh(), 'PriceListLine updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        abort_unless(request()->user()?->hasPermission('master.manage'), 403, 'Forbidden');
        $item = PriceListLine::find($id);

        if (!$item) {
            return $this->sendError('PriceListLine not found.', [], 404);
        }


        $item->delete();
        return $this->sendResponse(null, 'PriceListLine deleted successfully.');
    }
}
