<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use PDO;

class ArchiveAuditLogs extends Command
{
    protected $signature = 'audit:archive {--execute : Move records instead of showing the count}';

    protected $description = 'Archive audit logs older than one year in compressed, checksummed batches.';

    public function handle(): int
    {
        if (! function_exists('gzencode')) {
            $this->error('Archive stopped: PHP zlib extension is required.');

            return self::FAILURE;
        }

        $cutoff = now()->subYear()->startOfDay();
        $query = DB::table('audit_logs')->where('created_at', '<', $cutoff);
        $count = (clone $query)->count();
        if ($count === 0) {
            $this->info('No audit logs require archiving.');

            return self::SUCCESS;
        }

        if (! $this->option('execute')) {
            $this->warn("Preview: {$count} audit logs older than {$cutoff->toDateString()} would be archived. Run with --execute to continue.");

            return self::SUCCESS;
        }

        $archived = 0;
        $query->orderBy('id')->chunkById(500, function ($rows) use (&$archived): void {
            DB::transaction(function () use ($rows, &$archived): void {
                $entries = $rows->map(static fn (object $row) => (array) $row)->all();
                try {
                    $json = json_encode($entries, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    throw new \RuntimeException('Audit archive serialization failed.', previous: $exception);
                }

                $payload = gzencode($json, 9);
                if ($payload === false) {
                    throw new \RuntimeException('Audit archive compression failed.');
                }

                $this->insertArchive($payload, count($entries), hash('sha256', $json));
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("SELECT set_config('sentanu.audit_archive', 'on', true)");
                }
                DB::table('audit_logs')->whereIn('id', $rows->pluck('id'))->delete();
                $archived += count($entries);
            }, attempts: 3);
        }, 'id');

        $this->info("Archived {$archived} audit logs.");

        return self::SUCCESS;
    }

    private function insertArchive(string $payload, int $entryCount, string $sha256): void
    {
        $statement = DB::connection()->getPdo()->prepare(
            'INSERT INTO audit_log_archives (id, payload, entry_count, sha256, archived_at) VALUES (:id, :payload, :entry_count, :sha256, :archived_at)'
        );
        $statement->bindValue(':id', (string) Str::uuid());
        $statement->bindValue(':payload', $payload, PDO::PARAM_LOB);
        $statement->bindValue(':entry_count', $entryCount, PDO::PARAM_INT);
        $statement->bindValue(':sha256', $sha256);
        $statement->bindValue(':archived_at', now()->toDateTimeString());
        $statement->execute();
    }
}
