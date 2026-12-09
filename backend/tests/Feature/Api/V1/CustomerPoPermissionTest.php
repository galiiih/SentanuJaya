<?php

namespace Tests\Feature\Api\V1;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPoPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_cannot_activate_cancel_or_close_customer_pos(): void
    {
        $company = Company::create([
            'name' => 'PT Sentanu',
            'code' => 'SJ',
            'tax_id' => '123',
        ]);
        $customer = Customer::create([
            'company_id' => $company->id,
            'name' => 'Customer A',
            'code' => 'CA',
        ]);
        $staff = User::factory()->create(['role' => 'STAFF']);

        $draftPo = CustomerPo::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'po_number' => 'PO-STAFF-ACTIVATE',
            'po_date' => '2026-12-01',
            'status' => CustomerPo::STATUS_DRAFT,
        ]);
        $openPoForCancel = CustomerPo::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'po_number' => 'PO-STAFF-CANCEL',
            'po_date' => '2026-12-01',
            'status' => CustomerPo::STATUS_OPEN,
        ]);
        $openPoForClose = CustomerPo::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'po_number' => 'PO-STAFF-CLOSE',
            'po_date' => '2026-12-01',
            'status' => CustomerPo::STATUS_OPEN,
        ]);

        $this->actingAs($staff)
            ->postJson("/api/v1/customer-pos/{$draftPo->id}/activate")
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson("/api/v1/customer-pos/{$openPoForCancel->id}/cancel")
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson("/api/v1/customer-pos/{$openPoForClose->id}/close")
            ->assertForbidden();

        $this->assertDatabaseHas('customer_pos', [
            'id' => $draftPo->id,
            'status' => CustomerPo::STATUS_DRAFT,
        ]);
        $this->assertDatabaseHas('customer_pos', [
            'id' => $openPoForCancel->id,
            'status' => CustomerPo::STATUS_OPEN,
        ]);
        $this->assertDatabaseHas('customer_pos', [
            'id' => $openPoForClose->id,
            'status' => CustomerPo::STATUS_OPEN,
        ]);
    }
}
