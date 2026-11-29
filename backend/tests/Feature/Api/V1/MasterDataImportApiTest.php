<?php

namespace Tests\Feature\Api\V1;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataImportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'username' => 'master_import_admin',
            'email' => 'master_import_admin@sentanu.local',
            'password' => bcrypt('password'),
            'full_name' => 'Master Import Admin',
            'role' => 'ADMIN',
        ]);
    }

    public function test_company_batch_import_creates_all_rows_atomically(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/companies', [
            'rows' => [
                ['code' => 'IMP-COMP-01', 'name' => 'Import Company 1', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
                ['code' => 'IMP-COMP-02', 'name' => 'Import Company 2', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created_count', 2);

        $this->assertDatabaseHas('companies', ['code' => 'IMP-COMP-01']);
        $this->assertDatabaseHas('companies', ['code' => 'IMP-COMP-02']);
    }

    public function test_invalid_later_row_rolls_back_earlier_rows(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/companies', [
            'rows' => [
                ['code' => 'IMP-ROLLBACK-01', 'name' => 'Must Roll Back', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
                ['code' => 'IMP-ROLLBACK-02', 'name' => '', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.row', 3);

        $this->assertDatabaseMissing('companies', ['code' => 'IMP-ROLLBACK-01']);
        $this->assertDatabaseMissing('companies', ['code' => 'IMP-ROLLBACK-02']);
    }

    public function test_duplicate_code_in_later_row_rolls_back_entire_batch(): void
    {
        Company::create([
            'code' => 'IMP-EXISTING-CODE',
            'name' => 'Existing Company',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/companies', [
            'rows' => [
                ['code' => 'IMP-DUP-ROLLBACK-01', 'name' => 'Must Roll Back', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
                ['code' => 'IMP-EXISTING-CODE', 'name' => 'Duplicate Company', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR'],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.row', 3);

        $this->assertDatabaseMissing('companies', ['code' => 'IMP-DUP-ROLLBACK-01']);
        $this->assertDatabaseHas('companies', ['code' => 'IMP-EXISTING-CODE', 'name' => 'Existing Company']);
    }

    public function test_every_supported_resource_reports_row_validation_errors(): void
    {
        $resources = [
            'companies',
            'branches',
            'customers',
            'customer_contacts',
            'customer_items',
            'price_lists',
            'price_list_lines',
            'uoms',
            'materials',
            'warehouses',
            'suppliers',
        ];

        foreach ($resources as $resource) {
            // A non-empty row passes the outer rows.* required rule, then
            // reaches the resource-specific store validation.
            $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/' . $resource, [
                'rows' => [['__invalid' => 'test']],
            ]);

            $response->assertUnprocessable()
                ->assertJsonPath('success', false);
            $this->assertSame(2, data_get($response->json(), 'errors.row'), $resource . ': ' . json_encode($response->json()));
        }
    }

    public function test_batch_import_enforces_master_manage_permission(): void
    {
        $staff = User::create([
            'username' => 'master_import_staff',
            'email' => 'master_import_staff@sentanu.local',
            'password' => bcrypt('password'),
            'full_name' => 'Master Import Staff',
            'role' => 'STAFF',
        ]);

        $this->actingAs($staff)->postJson('/api/v1/master-data/import/companies', [
            'rows' => [['code' => 'IMP-STAFF-01', 'name' => 'Forbidden']],
        ])->assertForbidden();

        $this->assertDatabaseMissing('companies', ['code' => 'IMP-STAFF-01']);
    }

    public function test_batch_import_rejects_unknown_resources_and_oversized_batches(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/not-a-table', [
            'rows' => [['code' => 'X', 'name' => 'X']],
        ])->assertNotFound();

        $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/companies', [
            'rows' => array_fill(0, 501, ['code' => 'X', 'name' => 'X']),
        ])->assertUnprocessable();
    }

    public function test_warehouse_database_unique_constraint_rolls_back_batch(): void
    {
        $company = Company::create([
            'code' => 'IMP-WH-COMP-01',
            'name' => 'Warehouse Import Company',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'code' => 'IMP-WH-BR-01',
            'name' => 'Warehouse Import Branch',
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/warehouses', [
            'rows' => [
                ['branch_id' => $branch->id, 'code' => 'IMP-WH-DUP', 'name' => 'First warehouse'],
                ['branch_id' => $branch->id, 'code' => 'IMP-WH-DUP', 'name' => 'Duplicate warehouse'],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.row', 3);

        // The second row violates the database unique index (branch_id, code).
        // The first row must be rolled back with the failed batch.
        $this->assertDatabaseMissing('warehouses', [
            'branch_id' => $branch->id,
            'code' => 'IMP-WH-DUP',
        ]);
    }

    public function test_warehouse_code_can_repeat_across_different_branches(): void
    {
        $company = Company::create([
            'code' => 'IMP-WH-COMP-02',
            'name' => 'Warehouse Scope Company',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);
        $branchOne = Branch::create([
            'company_id' => $company->id,
            'code' => 'IMP-WH-BR-02',
            'name' => 'Warehouse Branch One',
        ]);
        $branchTwo = Branch::create([
            'company_id' => $company->id,
            'code' => 'IMP-WH-BR-03',
            'name' => 'Warehouse Branch Two',
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/v1/master-data/import/warehouses', [
            'rows' => [
                ['branch_id' => $branchOne->id, 'code' => 'IMP-WH-SCOPED', 'name' => 'Warehouse One'],
                ['branch_id' => $branchTwo->id, 'code' => 'IMP-WH-SCOPED', 'name' => 'Warehouse Two'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created_count', 2);

        $this->assertDatabaseHas('warehouses', ['branch_id' => $branchOne->id, 'code' => 'IMP-WH-SCOPED']);
        $this->assertDatabaseHas('warehouses', ['branch_id' => $branchTwo->id, 'code' => 'IMP-WH-SCOPED']);
    }

}
