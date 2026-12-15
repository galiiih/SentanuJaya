<?php

namespace Tests\Feature\Api\V1;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerItem;
use App\Models\PriceList;
use App\Models\PriceListLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PriceListLineAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_change_requires_reason_and_records_auditable_diff(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);
        $company = Company::create([
            'code' => 'AUDIT-CO',
            'name' => 'Audit Company',
            'legal_name' => 'Audit Company',
            'npwp' => '01.234.567.8-901.000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);
        $customer = Customer::create([
            'company_id' => $company->id,
            'code' => 'AUDIT-CUST',
            'name' => 'Audit Customer',
            'type' => 'REGULAR',
        ]);
        $item = CustomerItem::create([
            'customer_id' => $customer->id,
            'code' => 'AUDIT-ITEM',
            'name' => 'Audit Item',
        ]);
        $priceList = PriceList::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'code' => 'AUDIT-PL',
            'name' => 'Audit Price List',
            'currency' => 'IDR',
            'effective_date' => now(),
        ]);
        $line = PriceListLine::create([
            'price_list_id' => $priceList->id,
            'customer_item_id' => $item->id,
            'unit_price' => 100000,
        ]);

        $this->actingAs($admin)->patchJson('/api/v1/price-list-lines/' . $line->id, [
            'unit_price' => 125000,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.reason.0', 'Reason is required when changing a unit price.');

        $this->assertDatabaseHas('price_list_lines', [
            'id' => $line->id,
            'unit_price' => 100000,
        ]);

        $this->actingAs($admin)->patchJson('/api/v1/price-list-lines/' . $line->id, [
            'unit_price' => 125000,
            'reason' => 'Penyesuaian biaya bahan baku.',
        ])->assertOk();

        $audit = DB::table('audit_logs')
            ->where('action', 'UPDATE_PRICE_LIST_LINE')
            ->where('entity_id', $line->id)
            ->sole();

        $this->assertEquals(['unit_price' => 100000], json_decode($audit->old_value, true, flags: JSON_THROW_ON_ERROR));
        $this->assertEquals(['unit_price' => 125000], json_decode($audit->new_value, true, flags: JSON_THROW_ON_ERROR));
    }
}
