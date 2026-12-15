<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArchiveAuditLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_archives_only_records_older_than_one_year(): void
    {
        $oldId = (string) Str::uuid();
        $currentId = (string) Str::uuid();
        DB::table('audit_logs')->insert([
            ['id' => $oldId, 'action' => 'UPDATE', 'entity_type' => 'MATERIAL', 'entity_id' => (string) Str::uuid(), 'old_value' => json_encode(['quantity' => 1]), 'new_value' => json_encode(['quantity' => 2]), 'created_at' => now()->subYear()->subDay()],
            ['id' => $currentId, 'action' => 'UPDATE', 'entity_type' => 'MATERIAL', 'entity_id' => (string) Str::uuid(), 'old_value' => null, 'new_value' => null, 'created_at' => now()],
        ]);

        $this->artisan('audit:archive')->expectsOutputToContain('Preview: 1 audit logs')->assertSuccessful();
        $this->assertDatabaseCount('audit_logs', 2);

        $this->artisan('audit:archive --execute')->expectsOutput('Archived 1 audit logs.')->assertSuccessful();
        $this->assertDatabaseMissing('audit_logs', ['id' => $oldId]);
        $this->assertDatabaseHas('audit_logs', ['id' => $currentId]);

        $archive = DB::table('audit_log_archives')->first();
        $payload = is_resource($archive->payload)
            ? stream_get_contents($archive->payload)
            : $archive->payload;
        $json = gzdecode($payload);
        $this->assertSame(hash('sha256', $json), $archive->sha256);
        $this->assertSame($oldId, json_decode($json, true, 512, JSON_THROW_ON_ERROR)[0]['id']);
    }
}
