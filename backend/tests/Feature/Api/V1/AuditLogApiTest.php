<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_filter_and_export_audit_logs(): void
    {
        $owner = User::factory()->create(['role' => 'OWNER', 'full_name' => 'Audit Owner']);
        $actor = User::factory()->create(['role' => 'ADMIN', 'full_name' => 'Audit Admin']);
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'actor_id' => $actor->id,
            'action' => 'POST_RETURN',
            'entity_type' => 'CUSTOMER_RETURN',
            'entity_id' => (string) Str::uuid(),
            'old_value' => json_encode(['status' => 'DRAFT']),
            'new_value' => json_encode(['status' => 'POSTED']),
            'reason' => 'Retur diterima',
            'created_at' => now(),
        ]);

        $this->actingAs($owner)->getJson('/api/v1/audit-logs?action=POST_RETURN')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.actor_name', 'Audit Admin');

        $this->actingAs($owner)->get('/api/v1/audit-logs/export.csv?action=POST_RETURN')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload();
    }

    public function test_non_owner_cannot_read_or_export_global_audit_logs(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);

        $this->actingAs($admin)->getJson('/api/v1/audit-logs')->assertForbidden();
        $this->actingAs($admin)->get('/api/v1/audit-logs/export.csv')->assertForbidden();
    }
}
