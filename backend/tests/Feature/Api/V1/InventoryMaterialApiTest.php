<?php

namespace Tests\Feature\Api\V1;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Material;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryMaterialApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'username' => strtolower($role) . '_inv_' . fake()->unique()->numerify('###'),
            'email' => strtolower($role) . '_inv_' . fake()->unique()->numerify('###') . '@test.com',
            'password' => 'secret',
            'full_name' => $role,
            'role' => strtoupper($role),
            'is_active' => true,
        ]);
    }

    public function test_staff_can_view_material_receipts_and_usages_but_cannot_create_post_or_cancel(): void
    {
        $staff = $this->user('STAFF');
        $company = Company::create(['name' => 'PT Sentanu Permission', 'code' => 'SJ-PERM-INV', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-PERM-INV']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-PERM-INV', 'name' => 'Permission Warehouse']);
        $uom = Uom::create(['code' => 'PCS-PERM-INV', 'name' => 'Pieces']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-PERM-INV',
            'name' => 'Permission Test Material',
            'category' => 'PAINT',
            'unit' => 'PCS',
            'minimum_stock' => 0,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        $receipt = \\App\\Models\\MaterialReceipt::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-PERM-INV-001',
            'receipt_date' => '2026-12-09',
            'status' => 'DRAFT',
        ]);
        $receipt->lines()->create([
            'material_id' => $material->id,
            'quantity' => 5,
            'uom_id' => $uom->id,
            'unit_cost' => 1000,
            'subtotal' => 5000,
        ]);

        $usage = \\App\\Models\\MaterialUsage::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-PERM-INV-001',
            'usage_date' => '2026-12-09',
            'status' => 'DRAFT',
        ]);
        $usage->lines()->create([
            'material_id' => $material->id,
            'quantity' => 2,
            'uom_id' => $uom->id,
        ]);

        // STAFF retains the read-only master.view capability.
        $this->actingAs($staff)->getJson('/api/v1/material-receipts')->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/material-receipts/{$receipt->id}")->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/material-usages')->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/material-usages/{$usage->id}")->assertOk();

        // Every inventory mutation requires master.manage.
        $this->actingAs($staff)->postJson('/api/v1/material-receipts', [])->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-receipts/{$receipt->id}/post")->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-receipts/{$receipt->id}/cancel")->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/material-usages', [])->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-usages/{$usage->id}/post")->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-usages/{$usage->id}/cancel")->assertForbidden();

        $this->assertSame('DRAFT', $receipt->fresh()->status);
        $this->assertSame('DRAFT', $usage->fresh()->status);
        $this->assertSame(0, Stock::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_material_receipt_posting_increases_stock(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu', 'code' => 'SJ-01', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-01']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-01', 'name' => 'Main Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-01', 'name' => 'Supplier Cat']);
        $uom = Uom::create(['code' => 'PCS', 'name' => 'Pieces']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-CAT-01',
            'name' => 'Cat Duco Hitam',
            'category' => 'CAT',
            'unit' => 'PCS',
            'minimum_stock' => 5,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-2026-001',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-10-18',
            'lines' => [
                [
                    'material_id' => $material->id,
                    'quantity' => 20,
                    'uom_id' => $uom->id,
                    'unit_cost' => 50000,
                ],
            ],
        ]);

        $response->assertStatus(201);
        $receiptId = $response->json('data.id');

        // Stock should not exist while draft
        $this->assertFalse(Stock::where('warehouse_id', $warehouse->id)->where('material_id', $material->id)->exists());

        // Post receipt
        $postResponse = $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$receiptId}/post");
        $postResponse->assertStatus(200);

        // Stock should now be 20
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 20,
            'average_unit_cost' => 50000,
        ]);

        // Re-posting should fail
        $repostResponse = $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$receiptId}/post");
        $repostResponse->assertStatus(422);

        // A repeated POST must not create a second movement or change the posted balance.
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 20,
            'average_unit_cost' => 50000,
        ]);
        $this->assertSame(
            1,
            StockMovement::query()
                ->where('reference_type', 'MATERIAL_RECEIPT')
                ->where('reference_id', $receiptId)
                ->count()
        );
    }

    public function test_material_usage_posting_decreases_stock_and_prevents_negative(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu', 'code' => 'SJ-02', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-02']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-02', 'name' => 'Main Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-02', 'name' => 'Supplier Thinner']);
        $uom = Uom::create(['code' => 'LTR', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-TH-01',
            'name' => 'Thinner PU',
            'category' => 'THINNER',
            'unit' => 'LTR',
            'minimum_stock' => 10,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        // First receipt 15 liters
        $receipt = \App\Models\MaterialReceipt::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-2026-002',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-10-18',
            'status' => 'DRAFT',
        ]);
        $receipt->lines()->create([
            'material_id' => $material->id,
            'quantity' => 15,
            'uom_id' => $uom->id,
            'unit_cost' => 20000,
            'subtotal' => 300000,
        ]);
        app(InventoryService::class)->postMaterialReceipt($receipt, $admin->id);

        // Try usage of 20 liters (exceeds stock of 15) -> should fail
        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-2026-001',
            'usage_date' => '2026-10-18',
            'lines' => [
                [
                    'material_id' => $material->id,
                    'quantity' => 20,
                    'uom_id' => $uom->id,
                ],
            ],
        ]);
        $usageResponse->assertStatus(201);
        $usageId = $usageResponse->json('data.id');

        $postUsageResponse = $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post");
        $postUsageResponse->assertStatus(422); // Insufficient stock

        // Try usage of 10 liters -> should succeed
        $usageResponse2 = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-2026-002',
            'usage_date' => '2026-10-18',
            'lines' => [
                [
                    'material_id' => $material->id,
                    'quantity' => 10,
                    'uom_id' => $uom->id,
                ],
            ],
        ]);
        $usageId2 = $usageResponse2->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId2}/post")->assertStatus(200);

        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 5,
        ]);

        // A repeated POST must not consume stock or write another movement.
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId2}/post")->assertStatus(422);
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 5,
        ]);
        $this->assertSame(
            1,
            StockMovement::query()
                ->where('reference_type', 'MATERIAL_USAGE')
                ->where('reference_id', $usageId2)
                ->count()
        );
    }

    public function test_material_usage_decrements_the_selected_batch_and_marks_it_exhausted(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Batch', 'code' => 'SJ-BATCH-01', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-BATCH-01']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-BATCH-01', 'name' => 'Batch Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-BATCH-01', 'name' => 'Batch Supplier']);
        $uom = Uom::create(['code' => 'LTR-BATCH-01', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-01',
            'name' => 'Cat Batch',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        $receipt = \App\Models\MaterialReceipt::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-BATCH-001',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-07',
            'status' => 'DRAFT',
        ]);
        $receipt->lines()->create([
            'material_id' => $material->id,
            'batch_number' => 'BATCH-001',
            'quantity' => 5,
            'uom_id' => $uom->id,
            'unit_cost' => 25000,
            'subtotal' => 125000,
        ]);
        app(InventoryService::class)->postMaterialReceipt($receipt, $admin->id);

        $batch = \App\Models\MaterialBatch::where('material_id', $material->id)->where('batch_number', 'BATCH-001')->firstOrFail();
        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-BATCH-001',
            'usage_date' => '2026-12-07',
            'lines' => [[
                'material_id' => $material->id,
                'batch_id' => $batch->id,
                'quantity' => 5,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);

        $usageId = $usageResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post")->assertOk();

        $this->assertDatabaseHas('material_batches', [
            'id' => $batch->id,
            'quantity_remaining' => 0,
            'status' => 'EXHAUSTED',
        ]);
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 0,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference_id' => $usageId,
            'batch_id' => $batch->id,
            'quantity_out' => 5,
        ]);
    }

    public function test_material_usage_rejects_a_batch_belonging_to_another_material(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Batch Validation', 'code' => 'SJ-BATCH-02', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-BATCH-02']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-BATCH-02', 'name' => 'Batch Warehouse']);
        $uom = Uom::create(['code' => 'LTR-BATCH-02', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-02',
            'name' => 'Cat Batch A',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);
        $otherMaterial = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-03',
            'name' => 'Cat Batch B',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 10,
            'average_unit_cost' => 25000,
            'total_value' => 250000,
        ]);
        $batch = \App\Models\MaterialBatch::create([
            'material_id' => $otherMaterial->id,
            'batch_number' => 'WRONG-MATERIAL-BATCH',
            'received_date' => '2026-12-07',
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'unit_cost' => 25000,
            'status' => 'ACTIVE',
        ]);

        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-BATCH-INVALID-001',
            'usage_date' => '2026-12-07',
            'lines' => [[
                'material_id' => $material->id,
                'batch_id' => $batch->id,
                'quantity' => 2,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);

        $usageId = $usageResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post")->assertStatus(422);

        $this->assertDatabaseHas('material_usages', ['id' => $usageId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity_on_hand' => 10]);
        $this->assertDatabaseHas('material_batches', ['id' => $batch->id, 'quantity_remaining' => 10]);
        $this->assertDatabaseMissing('stock_movements', ['reference_id' => $usageId]);
    }

    public function test_material_usage_rejects_quantity_above_batch_balance_even_when_total_stock_is_sufficient(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Batch Limit', 'code' => 'SJ-BATCH-LIMIT', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-BATCH-LIMIT']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-BATCH-LIMIT', 'name' => 'Batch Warehouse']);
        $uom = Uom::create(['code' => 'LTR-BATCH-LIMIT', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-LIMIT',
            'name' => 'Paint Batch Limit',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 10,
            'average_unit_cost' => 25000,
            'total_value' => 250000,
        ]);
        $batch = \App\Models\MaterialBatch::create([
            'material_id' => $material->id,
            'batch_number' => 'LIMITED-BATCH-001',
            'received_date' => '2026-12-07',
            'quantity_received' => 5,
            'quantity_remaining' => 3,
            'unit_cost' => 25000,
            'status' => 'ACTIVE',
        ]);

        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-BATCH-LIMIT-001',
            'usage_date' => '2026-12-07',
            'lines' => [[
                'material_id' => $material->id,
                'batch_id' => $batch->id,
                'quantity' => 4,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);

        $usageId = $usageResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post")->assertStatus(422);

        $this->assertDatabaseHas('material_usages', ['id' => $usageId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity_on_hand' => 10]);
        $this->assertDatabaseHas('material_batches', [
            'id' => $batch->id,
            'quantity_remaining' => 3,
            'status' => 'ACTIVE',
        ]);
        $this->assertDatabaseMissing('stock_movements', ['reference_id' => $usageId]);
    }

    public function test_material_usage_rejects_a_batch_that_is_not_active(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Inactive Batch', 'code' => 'SJ-BATCH-INACTIVE', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-BATCH-INACTIVE']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-BATCH-INACTIVE', 'name' => 'Batch Warehouse']);
        $uom = Uom::create(['code' => 'LTR-BATCH-INACTIVE', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-INACTIVE',
            'name' => 'Inactive Batch Paint',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 10,
            'average_unit_cost' => 25000,
            'total_value' => 250000,
        ]);
        $batch = \App\Models\MaterialBatch::create([
            'material_id' => $material->id,
            'batch_number' => 'INACTIVE-BATCH-001',
            'received_date' => '2026-12-07',
            'quantity_received' => 5,
            'quantity_remaining' => 0,
            'unit_cost' => 25000,
            'status' => 'EXHAUSTED',
        ]);

        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-BATCH-INACTIVE-001',
            'usage_date' => '2026-12-07',
            'lines' => [[
                'material_id' => $material->id,
                'batch_id' => $batch->id,
                'quantity' => 1,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);

        $usageId = $usageResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post")->assertStatus(422);

        $this->assertDatabaseHas('material_usages', ['id' => $usageId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity_on_hand' => 10]);
        $this->assertDatabaseHas('material_batches', [
            'id' => $batch->id,
            'quantity_remaining' => 0,
            'status' => 'EXHAUSTED',
        ]);
        $this->assertDatabaseMissing('stock_movements', ['reference_id' => $usageId]);
    }

    public function test_material_receipt_cancellation_only_cancels_drafts_without_stock_or_batch_mutation(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Receipt Cancel', 'code' => 'SJ-RECEIPT-CANCEL', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-RECEIPT-CANCEL']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-RECEIPT-CANCEL', 'name' => 'Receipt Cancel Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-RECEIPT-CANCEL', 'name' => 'Receipt Supplier']);
        $uom = Uom::create(['code' => 'LTR-RECEIPT-CANCEL', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-RECEIPT-CANCEL',
            'name' => 'Receipt Cancel Paint',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        $draftResponse = $this->actingAs($admin)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-RECEIPT-CANCEL-DRAFT',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-08',
            'lines' => [[
                'material_id' => $material->id,
                'batch_number' => 'DRAFT-CANCEL-BATCH',
                'quantity' => 4,
                'uom_id' => $uom->id,
                'unit_cost' => 25000,
            ]],
        ])->assertStatus(201);
        $draftId = $draftResponse->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$draftId}/cancel")->assertOk();
        $this->assertDatabaseHas('material_receipts', ['id' => $draftId, 'status' => 'CANCELLED']);
        $this->assertDatabaseMissing('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
        ]);
        $this->assertDatabaseMissing('material_batches', [
            'material_id' => $material->id,
            'batch_number' => 'DRAFT-CANCEL-BATCH',
        ]);
        $this->assertDatabaseMissing('stock_movements', [
            'reference_type' => 'MATERIAL_RECEIPT',
            'reference_id' => $draftId,
        ]);

        $postedResponse = $this->actingAs($admin)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-RECEIPT-CANCEL-POSTED',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-08',
            'lines' => [[
                'material_id' => $material->id,
                'batch_number' => 'POSTED-CANCEL-BATCH',
                'quantity' => 6,
                'uom_id' => $uom->id,
                'unit_cost' => 25000,
            ]],
        ])->assertStatus(201);
        $postedId = $postedResponse->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$postedId}/post")->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$postedId}/cancel")->assertStatus(422);

        $this->assertDatabaseHas('material_receipts', ['id' => $postedId, 'status' => 'POSTED']);
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 6,
        ]);
        $this->assertDatabaseHas('material_batches', [
            'material_id' => $material->id,
            'batch_number' => 'POSTED-CANCEL-BATCH',
            'quantity_received' => 6,
            'quantity_remaining' => 6,
            'status' => 'ACTIVE',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference_type' => 'MATERIAL_RECEIPT',
            'reference_id' => $postedId,
            'quantity_in' => 6,
        ]);
        $this->assertSame(1, StockMovement::query()->where('reference_type', 'MATERIAL_RECEIPT')->count());
    }

    public function test_staff_can_view_material_receipt_and_usage_but_cannot_create_post_or_cancel(): void
    {
        $admin = $this->user('ADMIN');
        $staff = $this->user('STAFF');
        $company = Company::create(['name' => 'PT Sentanu Inventory Access', 'code' => 'SJ-INV-ACCESS', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-INV-ACCESS']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-INV-ACCESS', 'name' => 'Main Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-INV-ACCESS', 'name' => 'Supplier']);
        $uom = Uom::create(['code' => 'PCS-INV-ACCESS', 'name' => 'Pieces']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-INV-ACCESS',
            'name' => 'Primer',
            'category' => 'PAINT',
            'unit' => 'PCS',
            'minimum_stock' => 1,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        Stock::create([
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 15,
            'average_unit_cost' => 20000,
            'total_value' => 300000,
        ]);

        $receiptResponse = $this->actingAs($admin)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-STAFF-ACCESS-001',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-04',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 5,
                'uom_id' => $uom->id,
                'unit_cost' => 20000,
            ]],
        ])->assertStatus(201);
        $receiptId = $receiptResponse->json('data.id');

        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-STAFF-ACCESS-001',
            'usage_date' => '2026-12-04',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 2,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);
        $usageId = $usageResponse->json('data.id');

        $this->actingAs($staff)->getJson('/api/v1/material-receipts')->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/material-receipts/{$receiptId}")->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/material-usages')->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/material-usages/{$usageId}")->assertOk();

        // STAFF has read-only access to stock balances, movements, and low-stock alerts.
        $this->actingAs($staff)->getJson('/api/v1/stocks')->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/stock-movements')->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/stocks/low-stock')->assertOk();

        $this->actingAs($staff)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-STAFF-DENIED-001',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-04',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 1,
                'uom_id' => $uom->id,
                'unit_cost' => 20000,
            ]],
        ])->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/material-receipts/'.$receiptId.'/post')->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/material-receipts/'.$receiptId.'/cancel')->assertForbidden();

        $this->actingAs($staff)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-STAFF-DENIED-001',
            'usage_date' => '2026-12-04',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 1,
                'uom_id' => $uom->id,
            ]],
        ])->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-usages/{$usageId}/post")->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/material-usages/{$usageId}/cancel")->assertForbidden();

        // Stock adjustment requires master.manage and must not create a movement for STAFF.
        $this->actingAs($staff)->postJson('/api/v1/stocks/adjust', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'type' => 'IN',
            'quantity' => 1,
            'reason' => 'Permission regression test',
        ])->assertForbidden();

        $this->assertDatabaseHas('material_receipts', ['id' => $receiptId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('material_usages', ['id' => $usageId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 15,
        ]);
        $this->assertSame(0, \App\Models\StockMovement::query()->count());
        $this->assertSame(1, \App\Models\MaterialReceipt::query()->count());
        $this->assertSame(1, \App\Models\MaterialUsage::query()->count());
    }


    public function test_batch_tracked_material_usage_requires_a_batch_and_preserves_inventory_when_missing(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Required Batch', 'code' => 'SJ-BATCH-REQUIRED', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-BATCH-REQUIRED']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-BATCH-REQUIRED', 'name' => 'Batch Warehouse']);
        $uom = Uom::create(['code' => 'LTR-BATCH-REQUIRED', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-BATCH-REQUIRED',
            'name' => 'Batch Tracked Paint',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
            'quantity_on_hand' => 5,
            'average_unit_cost' => 25000,
            'total_value' => 125000,
        ]);

        $usageResponse = $this->actingAs($admin)->postJson('/api/v1/material-usages', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'usage_number' => 'MU-BATCH-REQUIRED-001',
            'usage_date' => '2026-12-08',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 2,
                'uom_id' => $uom->id,
            ]],
        ])->assertStatus(201);

        $usageId = $usageResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-usages/{$usageId}/post")->assertStatus(422);

        $this->assertDatabaseHas('material_usages', ['id' => $usageId, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('stocks', [
            'id' => $stock->id,
            'quantity_on_hand' => 5,
            'total_value' => 125000,
        ]);
        $this->assertDatabaseMissing('stock_movements', [
            'reference_type' => 'MATERIAL_USAGE',
            'reference_id' => $usageId,
        ]);
    }



    public function test_batch_tracked_material_receipt_requires_batch_number_before_stock_is_posted(): void
    {
        $admin = $this->user('ADMIN');
        $company = Company::create(['name' => 'PT Sentanu Receipt Batch Required', 'code' => 'SJ-RECEIPT-BATCH-REQUIRED', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ-RECEIPT-BATCH-REQUIRED']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'WH-RECEIPT-BATCH-REQUIRED', 'name' => 'Batch Warehouse']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-RECEIPT-BATCH-REQUIRED', 'name' => 'Receipt Supplier']);
        $uom = Uom::create(['code' => 'LTR-RECEIPT-BATCH-REQUIRED', 'name' => 'Liter']);
        $material = Material::create([
            'company_id' => $company->id,
            'code' => 'MAT-RECEIPT-BATCH-REQUIRED',
            'name' => 'Batch Tracked Paint Receipt',
            'category' => 'PAINT',
            'unit' => 'LTR',
            'minimum_stock' => 0,
            'is_batch_tracked' => true,
            'is_active' => true,
            'purchase_uom_id' => $uom->id,
            'stock_uom_id' => $uom->id,
        ]);

        $receiptResponse = $this->actingAs($admin)->postJson('/api/v1/material-receipts', [
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'receipt_number' => 'MR-BATCH-REQUIRED-001',
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-08',
            'lines' => [[
                'material_id' => $material->id,
                'quantity' => 3,
                'uom_id' => $uom->id,
                'unit_cost' => 25000,
            ]],
        ])->assertStatus(201);

        $receiptId = $receiptResponse->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/material-receipts/{$receiptId}/post")->assertStatus(422);

        $this->assertDatabaseHas('material_receipts', ['id' => $receiptId, 'status' => 'DRAFT']);
        $this->assertDatabaseMissing('stocks', [
            'warehouse_id' => $warehouse->id,
            'material_id' => $material->id,
        ]);
        $this->assertDatabaseMissing('material_batches', ['material_id' => $material->id]);
        $this->assertDatabaseMissing('stock_movements', [
            'reference_type' => 'MATERIAL_RECEIPT',
            'reference_id' => $receiptId,
        ]);
    }


}
