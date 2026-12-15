<?php

namespace App\Services;

use App\Models\MaterialBatch;
use App\Models\MaterialReceipt;
use App\Models\MaterialUsage;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private SecurityAuditLogger $auditLogger)
    {
    }

    public function postMaterialReceipt(MaterialReceipt $receipt, string $actorId, ?string $reason = null): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $actorId, $reason) {
            $locked = MaterialReceipt::query()->with(['lines.material', 'warehouse'])->lockForUpdate()->findOrFail($receipt->id);
            if ($locked->status !== 'DRAFT') {
                throw ValidationException::withMessages(['status' => ['Only DRAFT material receipts can be posted.']]);
            }

            foreach ($locked->lines as $line) {
                if ($line->quantity <= 0) {
                    throw ValidationException::withMessages(['lines' => ['Receipt quantity must be greater than zero.']]);
                }
                if (!$line->material->is_active) {
                    throw ValidationException::withMessages(['lines' => ["Material {$line->material->code} is inactive."]]);
                }

                if ($line->material->is_batch_tracked && blank($line->batch_number)) {
                    throw ValidationException::withMessages(['lines' => ["A batch number is required for batch-tracked material {$line->material->code}."]]);
                }

                $warehouseId = $locked->warehouse_id;
                $materialId = $line->material_id;

                // Lock stock record
                $stock = Stock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('material_id', $materialId)
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    $stock = Stock::create([
                        'warehouse_id' => $warehouseId,
                        'material_id' => $materialId,
                        'quantity_on_hand' => 0,
                        'average_unit_cost' => 0,
                        'total_value' => 0,
                    ]);
                    $stock = Stock::query()->lockForUpdate()->findOrFail($stock->id);
                }

                $qtyIn = (float) $line->quantity;
                $unitCost = (float) $line->unit_cost;
                $valueIn = $qtyIn * $unitCost;

                $currentQty = (float) $stock->quantity_on_hand;
                $currentVal = (float) $stock->total_value;

                $nextQty = $currentQty + $qtyIn;
                $nextVal = $currentVal + $valueIn;
                $nextAvgCost = $nextQty > 0 ? $nextVal / $nextQty : $unitCost;

                // Handle batch if tracked
                $batchId = null;
                if ($line->batch_number) {
                    $batch = MaterialBatch::firstOrCreate(
                        [
                            'material_id' => $materialId,
                            'batch_number' => $line->batch_number,
                        ],
                        [
                            'received_date' => $locked->receipt_date,
                            'expiry_date' => $line->expiry_date,
                            'quantity_received' => 0,
                            'quantity_remaining' => 0,
                            'unit_cost' => $unitCost,
                            'status' => 'ACTIVE',
                        ]
                    );
                    $batch = MaterialBatch::query()->lockForUpdate()->findOrFail($batch->id);
                    $batch->increment('quantity_received', $qtyIn);
                    $batch->increment('quantity_remaining', $qtyIn);
                    $batchId = $batch->id;
                }

                StockMovement::create([
                    'warehouse_id' => $warehouseId,
                    'material_id' => $materialId,
                    'batch_id' => $batchId,
                    'movement_type' => 'IN_PURCHASE',
                    'reference_type' => 'MATERIAL_RECEIPT',
                    'reference_id' => $locked->id,
                    'quantity_in' => $qtyIn,
                    'quantity_out' => 0,
                    'unit_cost' => $unitCost,
                    'value_in' => $valueIn,
                    'value_out' => 0,
                    'balance_qty_after' => $nextQty,
                    'balance_value_after' => $nextVal,
                    'movement_date' => $locked->receipt_date,
                    'created_by' => $actorId,
                    'notes' => "Posted from Material Receipt {$locked->receipt_number}",
                ]);

                $stock->update([
                    'quantity_on_hand' => $nextQty,
                    'average_unit_cost' => $nextAvgCost,
                    'total_value' => $nextVal,
                    'last_movement_at' => now(),
                ]);
            }

            $locked->update([
                'status' => 'POSTED',
                'posted_by' => $actorId,
                'posted_at' => now(),
            ]);

            $this->auditLogger->log($actorId, 'POST_MATERIAL_RECEIPT', 'MATERIAL_RECEIPT', $locked->id, ['status' => 'DRAFT'], ['status' => 'POSTED'], $reason);

            return $locked->fresh(['lines.material', 'warehouse', 'supplier']);
        });
    }

    public function cancelMaterialReceipt(MaterialReceipt $receipt, string $actorId, ?string $reason = null): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $actorId, $reason) {
            $locked = MaterialReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
            if ($locked->status !== 'DRAFT') {
                throw ValidationException::withMessages(['status' => ['Only DRAFT material receipts can be cancelled.']]);
            }

            $locked->update(['status' => 'CANCELLED']);
            $this->auditLogger->log($actorId, 'CANCEL_MATERIAL_RECEIPT', 'MATERIAL_RECEIPT', $locked->id, ['status' => 'DRAFT'], ['status' => 'CANCELLED'], $reason);

            return $locked->fresh(['lines.material', 'warehouse', 'supplier']);
        });
    }

    public function postMaterialUsage(MaterialUsage $usage, string $actorId, ?string $reason = null): MaterialUsage
    {
        return DB::transaction(function () use ($usage, $actorId, $reason) {
            $locked = MaterialUsage::query()->with(['lines.material', 'warehouse'])->lockForUpdate()->findOrFail($usage->id);
            if ($locked->status !== 'DRAFT') {
                throw ValidationException::withMessages(['status' => ['Only DRAFT material usages can be posted.']]);
            }

            foreach ($locked->lines as $line) {
                if ($line->quantity <= 0) {
                    throw ValidationException::withMessages(['lines' => ['Usage quantity must be greater than zero.']]);
                }

                if ($line->material->is_batch_tracked && !$line->batch_id) {
                    throw ValidationException::withMessages(['lines' => ["A batch must be selected for batch-tracked material {$line->material->code}."]]);
                }

                $warehouseId = $locked->warehouse_id;
                $materialId = $line->material_id;

                $stock = Stock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('material_id', $materialId)
                    ->lockForUpdate()
                    ->first();

                if (!$stock || (float) $stock->quantity_on_hand < (float) $line->quantity) {
                    throw ValidationException::withMessages(['lines' => ["Insufficient stock for material {$line->material->code}. Available: " . ($stock?->quantity_on_hand ?? 0)]]);
                }

                $qtyOut = (float) $line->quantity;
                if ($line->batch_id) {
                    $batch = MaterialBatch::query()->lockForUpdate()->find($line->batch_id);

                    if (!$batch || $batch->material_id !== $materialId) {
                        throw ValidationException::withMessages(['lines' => ['Selected batch does not belong to the usage material.']]);
                    }

                    if ($batch->status !== 'ACTIVE') {
                        throw ValidationException::withMessages(['lines' => ['Only ACTIVE material batches can be used.']]);
                    }

                    $batchRemaining = (float) $batch->quantity_remaining;
                    if ($batchRemaining < $qtyOut) {
                        throw ValidationException::withMessages(['lines' => ["Insufficient batch quantity for material {$line->material->code}. Available in batch: {$batchRemaining}"]]);
                    }

                    $nextBatchRemaining = round($batchRemaining - $qtyOut, 3);
                    $batch->update([
                        'quantity_remaining' => $nextBatchRemaining,
                        'status' => $nextBatchRemaining <= 0 ? 'EXHAUSTED' : 'ACTIVE',
                    ]);
                }

                $avgCost = (float) $stock->average_unit_cost;
                $valueOut = $qtyOut * $avgCost;

                $currentQty = (float) $stock->quantity_on_hand;
                $currentVal = (float) $stock->total_value;

                $nextQty = $currentQty - $qtyOut;
                $nextVal = max(0, $currentVal - $valueOut);
                $nextAvgCost = $nextQty > 0 ? $nextVal / $nextQty : $avgCost;

                StockMovement::create([
                    'warehouse_id' => $warehouseId,
                    'material_id' => $materialId,
                    'batch_id' => $line->batch_id,
                    'movement_type' => 'OUT_PRODUCTION',
                    'reference_type' => 'MATERIAL_USAGE',
                    'reference_id' => $locked->id,
                    'quantity_in' => 0,
                    'quantity_out' => $qtyOut,
                    'unit_cost' => $avgCost,
                    'value_in' => 0,
                    'value_out' => $valueOut,
                    'balance_qty_after' => $nextQty,
                    'balance_value_after' => $nextVal,
                    'movement_date' => $locked->usage_date,
                    'created_by' => $actorId,
                    'notes' => "Posted from Material Usage {$locked->usage_number}",
                ]);

                $stock->update([
                    'quantity_on_hand' => $nextQty,
                    'average_unit_cost' => $nextAvgCost,
                    'total_value' => $nextVal,
                    'last_movement_at' => now(),
                ]);
            }

            $locked->update([
                'status' => 'POSTED',
                'posted_by' => $actorId,
                'posted_at' => now(),
            ]);

            $this->auditLogger->log($actorId, 'POST_MATERIAL_USAGE', 'MATERIAL_USAGE', $locked->id, ['status' => 'DRAFT'], ['status' => 'POSTED'], $reason);

            return $locked->fresh(['lines.material', 'warehouse']);
        });
    }

    public function cancelMaterialUsage(MaterialUsage $usage, string $actorId, ?string $reason = null): MaterialUsage
    {
        return DB::transaction(function () use ($usage, $actorId, $reason) {
            $locked = MaterialUsage::query()->lockForUpdate()->findOrFail($usage->id);
            if ($locked->status !== 'DRAFT') {
                throw ValidationException::withMessages(['status' => ['Only DRAFT material usages can be cancelled.']]);
            }

            $locked->update(['status' => 'CANCELLED']);
            $this->auditLogger->log($actorId, 'CANCEL_MATERIAL_USAGE', 'MATERIAL_USAGE', $locked->id, ['status' => 'DRAFT'], ['status' => 'CANCELLED'], $reason);

            return $locked->fresh(['lines.material', 'warehouse']);
        });
    }

    public function adjustStock(array $data, string $actorId): StockMovement
    {
        return DB::transaction(function () use ($data, $actorId) {
            $warehouseId = $data['warehouse_id'];
            $materialId = $data['material_id'];
            $type = $data['type']; // IN or OUT
            $qty = (float) $data['quantity'];
            $reason = $data['reason'];

            $stock = Stock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('material_id', $materialId)
                ->lockForUpdate()
                ->first();

            if (!$stock) {
                $stock = Stock::create([
                    'warehouse_id' => $warehouseId,
                    'material_id' => $materialId,
                    'quantity_on_hand' => 0,
                    'average_unit_cost' => 0,
                    'total_value' => 0,
                ]);
                $stock = Stock::query()->lockForUpdate()->findOrFail($stock->id);
            }

            $currentQty = (float) $stock->quantity_on_hand;
            $avgCost = (float) $stock->average_unit_cost;
            $currentVal = (float) $stock->total_value;

            if ($type === 'OUT' && $currentQty < $qty) {
                throw ValidationException::withMessages(['quantity' => ["Insufficient stock for adjustment OUT. Available: {$currentQty}"]]);
            }

            $qtyIn = $type === 'IN' ? $qty : 0;
            $qtyOut = $type === 'OUT' ? $qty : 0;
            $valIn = $qtyIn * $avgCost;
            $valOut = $qtyOut * $avgCost;

            $nextQty = $currentQty + $qtyIn - $qtyOut;
            $nextVal = max(0, $currentVal + $valIn - $valOut);
            $nextAvgCost = $nextQty > 0 ? $nextVal / $nextQty : $avgCost;

            $movement = StockMovement::create([
                'warehouse_id' => $warehouseId,
                'material_id' => $materialId,
                'movement_type' => $type === 'IN' ? 'ADJUSTMENT_IN' : 'ADJUSTMENT_OUT',
                'reference_type' => 'STOCK_ADJUSTMENT',
                'reference_id' => null,
                'quantity_in' => $qtyIn,
                'quantity_out' => $qtyOut,
                'unit_cost' => $avgCost,
                'value_in' => $valIn,
                'value_out' => $valOut,
                'balance_qty_after' => $nextQty,
                'balance_value_after' => $nextVal,
                'movement_date' => now()->toDateString(),
                'created_by' => $actorId,
                'notes' => "Stock Adjustment ({$type}): {$reason}",
            ]);

            $stock->update([
                'quantity_on_hand' => $nextQty,
                'average_unit_cost' => $nextAvgCost,
                'total_value' => $nextVal,
                'last_movement_at' => now(),
            ]);

            $this->auditLogger->log($actorId, 'STOCK_ADJUSTMENT', 'STOCK', $stock->id, ['quantity_on_hand' => $currentQty], ['quantity_on_hand' => $nextQty], $reason);

            return $movement->load(['warehouse', 'material', 'creator']);
        });
    }
}
