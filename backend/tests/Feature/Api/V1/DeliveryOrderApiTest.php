<?php

namespace Tests\Feature\Api\V1;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerItem;
use App\Models\CustodyBalance;
use App\Models\CustodyLocation;
use App\Models\DeliveryOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $company = Company::create(['name' => 'PT Sentanu', 'code' => 'SJ', 'tax_id' => '123']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'HQ']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer A', 'code' => 'CA']);
        $item = CustomerItem::create(['customer_id' => $customer->id, 'name' => 'Velg R17', 'code' => 'VR17']);
        $loc = CustodyLocation::create(['branch_id' => $branch->id, 'code' => 'WH1', 'name' => 'Warehouse 1']);

        $po = \App\Models\CustomerPo::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'po_number' => 'PO-BASE-01',
            'po_date' => '2026-10-01',
            'status' => 'OPEN',
        ]);
        $poLine = \App\Models\CustomerPoLine::create([
            'customer_po_id' => $po->id,
            'customer_item_id' => $item->id,
            'quantity' => 1000,
        ]);

        // Seed custody balance (as if STB was posted)
        CustodyBalance::create([
            'customer_id' => $customer->id,
            'customer_item_id' => $item->id,
            'custody_location_id' => $loc->id,
            'stage' => 'RAW',
            'balance_quantity' => 20,
        ]);

        return compact('company', 'branch', 'customer', 'item', 'loc', 'po', 'poLine');
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'username' => $role . '_user',
            'email' => $role . '@test.com',
            'password' => 'secret',
            'full_name' => ucfirst($role),
            'role' => strtoupper($role),
            'is_active' => true,
        ]);
    }

    public function test_delivery_order_rejects_branch_customer_and_po_from_wrong_company(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $otherCompany = Company::create(['name' => 'Other Company', 'code' => 'OTHER', 'tax_id' => '456']);
        $otherBranch = Branch::create(['company_id' => $otherCompany->id, 'name' => 'Other Branch', 'code' => 'OTHER-B']);
        $otherCustomer = Customer::create(['company_id' => $otherCompany->id, 'name' => 'Other Customer', 'code' => 'OTHER-C']);
        $otherItem = CustomerItem::create(['customer_id' => $otherCustomer->id, 'name' => 'Other Item', 'code' => 'OTHER-I']);

        $otherPo = \App\Models\CustomerPo::create([
            'company_id' => $otherCompany->id,
            'customer_id' => $otherCustomer->id,
            'po_number' => 'PO-OTHER',
            'po_date' => '2026-10-01',
            'status' => 'OPEN',
        ]);
        $otherPoLine = \App\Models\CustomerPoLine::create([
            'customer_po_id' => $otherPo->id,
            'customer_item_id' => $otherItem->id,
            'quantity' => 100,
        ]);

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 1,
            ]],
        ];

        $wrongBranch = $payload;
        $wrongBranch['branch_id'] = $otherBranch->id;
        $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $wrongBranch)
            ->assertStatus(422)->assertJsonValidationErrors('branch_id');

        $wrongCustomerPo = \App\Models\CustomerPo::create([
            'company_id' => $s['company']->id,
            'customer_id' => $otherCustomer->id,
            'po_number' => 'PO-WRONG-CUSTOMER-COMPANY',
            'po_date' => '2026-10-01',
            'status' => 'OPEN',
        ]);
        $wrongCustomerPoLine = \App\Models\CustomerPoLine::create([
            'customer_po_id' => $wrongCustomerPo->id,
            'customer_item_id' => $otherItem->id,
            'quantity' => 100,
        ]);
        $wrongCustomer = $payload;
        $wrongCustomer['customer_id'] = $otherCustomer->id;
        $wrongCustomer['customer_po_id'] = $wrongCustomerPo->id;
        $wrongCustomer['lines'][0]['customer_item_id'] = $otherItem->id;
        $wrongCustomer['lines'][0]['customer_po_line_id'] = $wrongCustomerPoLine->id;
        $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $wrongCustomer)
            ->assertStatus(422)->assertJsonValidationErrors('customer_id');

        $foreignCompanyPo = \App\Models\CustomerPo::create([
            'company_id' => $otherCompany->id,
            'customer_id' => $s['customer']->id,
            'po_number' => 'PO-FOREIGN-COMPANY',
            'po_date' => '2026-10-01',
            'status' => 'OPEN',
        ]);
        $foreignCompanyPoLine = \App\Models\CustomerPoLine::create([
            'customer_po_id' => $foreignCompanyPo->id,
            'customer_item_id' => $s['item']->id,
            'quantity' => 100,
        ]);
        $wrongPoCompany = $payload;
        $wrongPoCompany['customer_po_id'] = $foreignCompanyPo->id;
        $wrongPoCompany['lines'][0]['customer_po_line_id'] = $foreignCompanyPoLine->id;
        $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $wrongPoCompany)
            ->assertStatus(422)->assertJsonValidationErrors('customer_po_id');

        $this->assertDatabaseCount('delivery_orders', 0);
    }

    public function test_update_draft_sj_cannot_exceed_po_quantity_across_duplicate_lines(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [
                [
                    'customer_item_id' => $s['item']->id,
                    'customer_po_line_id' => $s['poLine']->id,
                    'quantity' => 6,
                ],
                [
                    'customer_item_id' => $s['item']->id,
                    'customer_po_line_id' => $s['poLine']->id,
                    'quantity' => 6,
                ],
            ],
        ];

        $created = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $created->assertStatus(201);
        $doId = $created->json('data.id');
        $lineIds = collect($created->json('data.lines'))->pluck('id')->all();

        $update = $this->actingAs($admin)->putJson("/api/v1/delivery-orders/$doId", [
            'lines' => [
                ['id' => $lineIds[0], 'quantity' => 995],
                ['id' => $lineIds[1], 'quantity' => 6],
            ],
        ]);

        $update->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->assertDatabaseHas('delivery_order_lines', [
            'id' => $lineIds[0],
            'quantity' => 6,
        ]);
        $this->assertDatabaseHas('delivery_order_lines', [
            'id' => $lineIds[1],
            'quantity' => 6,
        ]);
    }

    public function test_staff_can_create_draft_but_cannot_submit(): void
    {
        $s = $this->seedBase();
        $staff = $this->makeUser('staff');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 5,
            ]],
        ];

        // Can create
        $res = $this->actingAs($staff)->postJson('/api/v1/delivery-orders', $payload);
        $res->assertStatus(201);
        $this->assertTrue($res->json('success'));
        $this->assertEquals('DRAFT', $res->json('data.status'));
        $this->assertNotNull($res->json('data.sj_number'));

        $doId = $res->json('data.id');

        // Cannot submit or cancel the draft; denied actions must preserve state.
        $this->actingAs($staff)->postJson("/api/v1/delivery-orders/$doId/submit")
            ->assertStatus(403);
        $this->actingAs($staff)->postJson("/api/v1/delivery-orders/$doId/cancel")
            ->assertStatus(403);

        $this->assertDatabaseHas('delivery_orders', [
            'id' => $doId,
            'status' => 'DRAFT',
        ]);

        // ADMIN may submit the SJ; STAFF must still be denied the delivery action.
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $this->actingAs($staff)->postJson("/api/v1/delivery-orders/$doId/deliver")
            ->assertForbidden();

        $this->assertDatabaseHas('delivery_orders', [
            'id' => $doId,
            'status' => 'SUBMITTED',
        ]);
        $this->assertDatabaseMissing('custody_ledger', [
            'reference_type' => 'DELIVERY_ORDER',
            'reference_id' => $doId,
        ]);
        $this->assertDatabaseHas('custody_balances', [
            'customer_item_id' => $s['item']->id,
            'balance_quantity' => 20,
        ]);
    }

    public function test_admin_full_lifecycle_draft_submit_deliver(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 10,
            ]],
        ];

        // Create
        $res = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $res->assertStatus(201);
        $doId = $res->json('data.id');

        // Submit
        $res2 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit");
        $res2->assertOk();
        $this->assertEquals('SUBMITTED', $res2->json('data.status'));

        // Deliver — should create OUT_TO_CUSTOMER custody movement
        $res3 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/deliver");
        $res3->assertOk();
        $this->assertEquals('DELIVERED', $res3->json('data.status'));

        // Verify custody balance decreased
        $balance = CustodyBalance::where('customer_item_id', $s['item']->id)->first();
        $this->assertEquals(10, (float) $balance->balance_quantity); // 20 - 10

        // Verify ledger entry
        $this->assertDatabaseHas('custody_ledger', [
            'reference_type' => 'DELIVERY_ORDER',
            'movement_type' => 'OUT_TO_CUSTOMER',
            'quantity_out' => 10,
        ]);
    }

    public function test_deliver_fails_with_insufficient_custody(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 999, // more than balance (20)
            ]],
        ];

        $res = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $doId = $res->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit")->assertOk();
        $res3 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/deliver");
        $res3->assertStatus(422);
        $this->assertFalse($res3->json('success'));
    }

    public function test_cancel_draft_by_admin(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 5,
            ]],
        ];

        $res = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $doId = $res->json('data.id');

        $res2 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/cancel");
        $res2->assertOk();
        $this->assertEquals('CANCELLED', $res2->json('data.status'));
    }

    public function test_admin_cannot_cancel_submitted_sj_and_state_remains_unchanged(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 5,
            ]],
        ];

        $created = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $created->assertCreated();
        $doId = $created->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        // ADMIN has delivery.cancel_draft, but only OWNER has delivery.cancel_posted.
        $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/cancel")
            ->assertForbidden();

        $this->assertDatabaseHas('delivery_orders', [
            'id' => $doId,
            'status' => 'SUBMITTED',
        ]);
        $this->assertDatabaseMissing('custody_ledger', [
            'reference_type' => 'DELIVERY_ORDER',
            'reference_id' => $doId,
        ]);
        $this->assertDatabaseHas('custody_balances', [
            'customer_item_id' => $s['item']->id,
            'balance_quantity' => 20,
        ]);
    }

    public function test_owner_can_cancel_delivered(): void
    {
        $s = $this->seedBase();
        $owner = $this->makeUser('owner');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 5,
            ]],
        ];

        $res = $this->actingAs($owner)->postJson('/api/v1/delivery-orders', $payload);
        $doId = $res->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/delivery-orders/$doId/submit")->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/delivery-orders/$doId/deliver")->assertOk();

        // A delivered SJ has already generated an OUT_TO_CUSTOMER custody movement.
        // Cancelling it without a return workflow would corrupt physical stock history.
        $res2 = $this->actingAs($owner)->postJson("/api/v1/delivery-orders/$doId/cancel");
        $res2->assertStatus(422);
        $this->assertDatabaseHas('delivery_orders', [
            'id' => $doId,
            'status' => 'DELIVERED',
        ]);

        $balance = CustodyBalance::where('customer_item_id', $s['item']->id)->first();
        $this->assertEquals(15, (float) $balance->balance_quantity);
        $this->assertDatabaseHas('custody_ledger', [
            'reference_type' => 'DELIVERY_ORDER',
            'movement_type' => 'OUT_TO_CUSTOMER',
            'quantity_out' => 5,
        ]);
    }

    public function test_lifecycle_violations_are_rejected(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $payload = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 5,
            ]],
        ];

        $res = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $payload);
        $doId = $res->json('data.id');

        // Can't deliver a draft (must submit first)
        $res2 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/deliver");
        $res2->assertStatus(422);

        // Can't submit twice
        $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit")->assertOk();
        $res3 = $this->actingAs($admin)->postJson("/api/v1/delivery-orders/$doId/submit");
        $res3->assertStatus(422);
    }

    public function test_do_number_sequence(): void
    {
        $s = $this->seedBase();
        $admin = $this->makeUser('admin');

        $base = [
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'delivery_date' => '2026-10-04',
            'lines' => [[
                'customer_item_id' => $s['item']->id,
                'customer_po_line_id' => $s['poLine']->id,
                'quantity' => 1,
            ]],
        ];

        $r1 = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $base);
        $r2 = $this->actingAs($admin)->postJson('/api/v1/delivery-orders', $base);

        $n1 = $r1->json('data.sj_number');
        $n2 = $r2->json('data.sj_number');

        $this->assertNotEquals($n1, $n2);
        $this->assertEquals((int) substr($n1, -4) + 1, (int) substr($n2, -4));
    }

    public function test_staff_cannot_submit_deliver_or_cancel_delivery_orders(): void
    {
        $s = $this->seedBase();
        $staff = $this->makeUser('staff');

        $draftForSubmit = DeliveryOrder::create([
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'sj_number' => 'SJ-STAFF-SUBMIT',
            'delivery_date' => '2026-12-01',
            'status' => DeliveryOrder::STATUS_DRAFT,
        ]);
        $draftForCancel = DeliveryOrder::create([
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'sj_number' => 'SJ-STAFF-CANCEL',
            'delivery_date' => '2026-12-01',
            'status' => DeliveryOrder::STATUS_DRAFT,
        ]);
        $submittedForDeliver = DeliveryOrder::create([
            'company_id' => $s['company']->id,
            'branch_id' => $s['branch']->id,
            'customer_id' => $s['customer']->id,
            'customer_po_id' => $s['po']->id,
            'sj_number' => 'SJ-STAFF-DELIVER',
            'delivery_date' => '2026-12-01',
            'status' => DeliveryOrder::STATUS_SUBMITTED,
        ]);

        $this->actingAs($staff)
            ->postJson("/api/v1/delivery-orders/{$draftForSubmit->id}/submit")
            ->assertForbidden();
        $this->actingAs($staff)
            ->postJson("/api/v1/delivery-orders/{$submittedForDeliver->id}/deliver")
            ->assertForbidden();
        $this->actingAs($staff)
            ->postJson("/api/v1/delivery-orders/{$draftForCancel->id}/cancel")
            ->assertForbidden();

        $this->assertDatabaseHas('delivery_orders', [
            'id' => $draftForSubmit->id,
            'status' => DeliveryOrder::STATUS_DRAFT,
        ]);
        $this->assertDatabaseHas('delivery_orders', [
            'id' => $submittedForDeliver->id,
            'status' => DeliveryOrder::STATUS_SUBMITTED,
        ]);
        $this->assertDatabaseHas('delivery_orders', [
            'id' => $draftForCancel->id,
            'status' => DeliveryOrder::STATUS_DRAFT,
        ]);
        $this->assertDatabaseMissing('custody_ledger', [
            'reference_type' => 'DELIVERY_ORDER',
            'reference_id' => $submittedForDeliver->id,
        ]);
    }

}
