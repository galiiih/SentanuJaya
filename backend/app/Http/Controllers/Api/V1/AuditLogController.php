<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\SecurityAuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends BaseApiController
{
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize($request);
        $filters = $this->filters($request);
        $items = $this->query($filters)
            ->orderByDesc('audit_logs.created_at')
            ->paginate(min($request->integer('per_page', 50), 100));

        return $this->sendResponse($items, 'Riwayat audit berhasil dimuat.');
    }

    public function exportCsv(Request $request, SecurityAuditLogger $auditLogger): StreamedResponse
    {
        $this->authorize($request);
        $filters = $this->filters($request);
        $exportId = (string) \Illuminate\Support\Str::uuid();
        $auditLogger->log($request->user()->id, 'EXPORT', 'AUDIT_LOG', $exportId, null, $filters, 'CSV audit export');

        return response()->streamDownload(function () use ($filters, $exportId): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Waktu', 'Pengguna', 'Aksi', 'Modul', 'ID Entitas', 'Sebelum', 'Sesudah', 'Alasan']);
            $this->query($filters, $exportId)->orderByDesc('audit_logs.created_at')->chunkById(500, function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    fputcsv($out, [$row->created_at, $row->actor_name ?? 'System', $row->action, $row->entity_type, $row->entity_id, $row->old_value, $row->new_value, $row->reason]);
                }
            }, 'audit_logs.id', 'id');
            fclose($out);
        }, 'riwayat-audit-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()?->role === 'OWNER', 403, 'Hanya Owner dapat membuka riwayat audit global.');
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'actor_id' => ['nullable', 'uuid'],
            'action' => ['nullable', 'string', 'max:50'],
            'entity_type' => ['nullable', 'string', 'max:100'],
            'query' => ['nullable', 'string', 'max:100'],
        ]);

        return array_filter($data, static fn ($value) => $value !== null && $value !== '');
    }

    private function query(array $filters, ?string $excludeEntityId = null): Builder
    {
        return DB::table('audit_logs')
            ->leftJoin('users as actors', 'actors.id', '=', 'audit_logs.actor_id')
            ->select('audit_logs.*', 'actors.full_name as actor_name')
            ->where('audit_logs.created_at', '>=', now()->subYear())
            ->when($excludeEntityId !== null, fn (Builder $query) => $query->where('audit_logs.entity_id', '!=', $excludeEntityId))
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('audit_logs.created_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('audit_logs.created_at', '<=', $filters['end_date']))
            ->when(isset($filters['actor_id']), fn (Builder $query) => $query->where('audit_logs.actor_id', $filters['actor_id']))
            ->when(isset($filters['action']), fn (Builder $query) => $query->where('audit_logs.action', $filters['action']))
            ->when(isset($filters['entity_type']), fn (Builder $query) => $query->where('audit_logs.entity_type', $filters['entity_type']))
            ->when(isset($filters['query']), fn (Builder $query) => $query->where(function (Builder $nested) use ($filters): void {
                $term = '%' . $filters['query'] . '%';
                $nested->where('audit_logs.entity_id', 'like', $term)
                    ->orWhere('audit_logs.action', 'like', $term)
                    ->orWhere('audit_logs.entity_type', 'like', $term)
                    ->orWhere('audit_logs.reason', 'like', $term)
                    ->orWhere('actors.full_name', 'like', $term);
            }));
    }
}
