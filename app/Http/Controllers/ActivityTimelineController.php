<?php

namespace App\Http\Controllers;

use App\Models\MposActivityDetail;
use App\Models\MposActivityLog;
use App\Traits\ResolvesOutletScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityTimelineController extends Controller
{
    use ResolvesOutletScope;

    private const PAGE_SIZE = 20;

    private const ACTION_VERBS = [
        MposActivityLog::ACTION_CREATE => 'membuat',
        MposActivityLog::ACTION_UPDATE => 'mengubah',
        MposActivityLog::ACTION_POST => 'memposting',
        MposActivityLog::ACTION_CANCEL => 'membatalkan',
        MposActivityLog::ACTION_DELETE => 'menghapus',
        MposActivityLog::ACTION_VOID => 'membatalkan transaksi',
        MposActivityLog::ACTION_VOID_ITEM => 'membatalkan item',
        MposActivityLog::ACTION_REFUND => 'me-refund transaksi',
        MposActivityLog::ACTION_REFUND_ITEM => 'me-refund item',
    ];

    /**
     * Daftar aktivitas terbaru, dibaca bertahap dengan kursor "before" (nid log terakhir yang sudah tampil).
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->canViewActivityTimeline(), 403);

        $query = $this->scopedQuery($request)
            ->withCount('details')
            ->orderByDesc('nid');

        $before = (int) $request->input('before', 0);
        if ($before > 0) {
            $query->where('nid', '<', $before);
        }

        $rows = $query->limit(self::PAGE_SIZE + 1)->get();
        $hasMore = $rows->count() > self::PAGE_SIZE;

        $items = $rows->take(self::PAGE_SIZE)->map(function (MposActivityLog $log): array {
            return [
                'id' => (int) $log->nid,
                'title' => $this->buildTitle($log),
                'description' => $log->cdescription,
                'tone' => $this->resolveTone($log->caction),
                'icon' => $this->resolveIcon($log->caction),
                'time' => $log->dcreated_at->format('d M Y H:i:s'),
                'time_human' => $log->dcreated_at->locale('id')->diffForHumans(),
                'has_details' => $log->details_count > 0 && $log->caction !== MposActivityLog::ACTION_DELETE,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'has_more' => $hasMore,
                'next_before' => $hasMore && $items->isNotEmpty() ? $items->last()['id'] : null,
            ],
        ]);
    }

    /**
     * Rincian satu aktivitas: field yang berubah dan item yang diproses.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        abort_unless($this->canViewActivityTimeline(), 403);

        $log = $this->scopedQuery($request)->findOrFail($id);
        $details = $log->details()->orderBy('nid')->get();

        $fields = $details
            ->where('cdetail_type', MposActivityDetail::TYPE_FIELD)
            ->map(fn (MposActivityDetail $detail): array => [
                'label' => $detail->cfield_label ?: $detail->cfield_name,
                'old' => $detail->cold_value,
                'new' => $detail->cnew_value,
            ])
            ->values();

        $items = $details
            ->where('cdetail_type', MposActivityDetail::TYPE_ITEM)
            ->groupBy(fn (MposActivityDetail $detail): string => ($detail->nid_ref ?? '') . '|' . $detail->cref_label)
            ->map(fn ($group): array => [
                'name' => $group->first()->cref_label,
                'fields' => $group->map(fn (MposActivityDetail $detail): array => [
                    'label' => $detail->cfield_label ?: $detail->cfield_name,
                    'old' => $detail->cold_value,
                    'new' => $detail->cnew_value,
                ])->values(),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => ['fields' => $fields, 'items' => $items],
        ]);
    }

    /**
     * Log yang boleh dilihat: Owner/Admin semua outlet, SPV hanya outlet haknya, dan mengikuti outlet aktif di header.
     */
    private function scopedQuery(Request $request): Builder
    {
        $query = MposActivityLog::query();

        if (! $this->isSuperAdminUser()) {
            $query->whereIn('nid_outlet', $this->getUserAllowedOutletIds());
        }

        $activeOutletId = $this->resolveOutletIdFromRequest($request, 'outlet_id');
        if ($activeOutletId !== null) {
            $query->where('nid_outlet', $activeOutletId);
        }

        return $query;
    }

    private function buildTitle(MposActivityLog $log): string
    {
        $user = $log->cuser_name ?: 'Sistem';

        return match ($log->caction) {
            MposActivityLog::ACTION_LOGIN => "{$user} masuk",
            MposActivityLog::ACTION_LOGOUT => "{$user} keluar",
            MposActivityLog::ACTION_LOGIN_FAILED => "{$user} gagal masuk",
            default => "{$user} " . (self::ACTION_VERBS[$log->caction] ?? strtolower($log->caction)) . ' ' . $log->cmodule,
        };
    }

    private function resolveTone(string $action): string
    {
        return match ($action) {
            MposActivityLog::ACTION_CREATE, MposActivityLog::ACTION_POST => 'success',
            MposActivityLog::ACTION_DELETE, MposActivityLog::ACTION_CANCEL, MposActivityLog::ACTION_LOGIN_FAILED => 'danger',
            MposActivityLog::ACTION_LOGIN, MposActivityLog::ACTION_LOGOUT => 'info',
            default => 'warning',
        };
    }

    private function resolveIcon(string $action): string
    {
        return match ($action) {
            MposActivityLog::ACTION_CREATE => 'bi-plus-lg',
            MposActivityLog::ACTION_DELETE, MposActivityLog::ACTION_CANCEL => 'bi-dash-lg',
            MposActivityLog::ACTION_POST => 'bi-check-lg',
            MposActivityLog::ACTION_LOGIN => 'bi-box-arrow-in-right',
            MposActivityLog::ACTION_LOGOUT => 'bi-box-arrow-right',
            MposActivityLog::ACTION_LOGIN_FAILED => 'bi-shield-exclamation',
            MposActivityLog::ACTION_VOID, MposActivityLog::ACTION_VOID_ITEM,
            MposActivityLog::ACTION_REFUND, MposActivityLog::ACTION_REFUND_ITEM => 'bi-arrow-counterclockwise',
            default => 'bi-pencil',
        };
    }
}
