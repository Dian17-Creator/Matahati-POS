<?php

namespace App\Services;

use App\Exports\MemberTransactionExport;
use App\Mail\MemberReportMail;
use App\Models\MposCust;
use App\Models\MposLoyaltyPoint;
use App\Models\MposOutlet;
use App\Models\MposReportEmailSetting;
use App\Models\MposSalesH;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Rekap bulanan transaksi member (pelanggan berkategori selain "Umum") beserta poin yang didapat.
 */
class MemberEmailReportService
{
    public function __construct(private SalesDetailReportService $salesService)
    {
    }

    /**
     * Kirim rekap transaksi member satu bulan. Satu email untuk setiap unit: satu outlet atau satu departemen.
     * Unit tanpa transaksi member dilewati. Jika $outletId diisi, hanya unit yang memuat outlet tersebut yang dikirim.
     *
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function send(Carbon $month, ?int $outletId = null): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach (MposReportEmailSetting::activeUnits(MposReportEmailSetting::TYPE_MEMBER, $outletId) as $unit) {
            try {
                $transactions = $this->transactions($unit['outlets'], $month);

                if ($transactions->isEmpty()) {
                    $result['skipped']++;

                    continue;
                }

                $this->sendUnit($unit, $month, $transactions);
                $result['sent']++;
            } catch (Throwable $e) {
                $result['failed']++;
                Log::error("Rekap transaksi member {$unit['title']} gagal dikirim: ".$e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        return $result;
    }

    /**
     * Transaksi member yang sah (bukan draft, batal, void, atau refund penuh) dalam satu bulan.
     *
     * @param  Collection<int, MposOutlet>  $outlets
     * @return Collection<int, array{member_key: string, member_name: string, category: string, outlet_name: string, cnotransaction: string, dtransaction: Carbon, total: float, point: float}>
     */
    public function transactions(Collection $outlets, Carbon $month): Collection
    {
        $service = $this->salesService->restrictToOutlets(null);
        $rows = collect();

        foreach ($outlets as $outlet) {
            $sales = $service
                ->buildTransactionsQuery($month->copy()->startOfMonth(), $month->copy()->endOfMonth(), '', (int) $outlet->nid, '', 'dtransaction', 'asc', '')
                ->whereNotNull('nid_customer')
                ->get()
                ->filter(fn (object $sale): bool => $this->isValidSale($sale));

            foreach ($sales as $sale) {
                $sale->outlet_name = (string) $outlet->cname;
                $rows->push($sale);
            }
        }

        $members = MposCust::with('type')
            ->whereIn('nid', $rows->pluck('nid_customer')->unique()->values())
            ->whereHas('type', function (Builder $type): void {
                $type->whereRaw('LOWER(TRIM(cname)) <> ?', ['umum']);
            })
            ->get()
            ->keyBy('nid');

        $rows = $rows->filter(fn (object $sale): bool => $members->has($sale->nid_customer));
        $points = $this->pointsFor($rows);

        return $rows
            ->map(function (object $sale) use ($members, $points): array {
                $member = $members->get($sale->nid_customer);
                $name = (string) $member->cname;

                return [
                    'member_key' => MposCust::normalizePhone($member->cphone) ?? mb_strtolower(trim($name)),
                    'member_name' => $name,
                    'category' => (string) $member->type?->cname,
                    'outlet_name' => $sale->outlet_name,
                    'cnotransaction' => (string) $sale->cnotransaction,
                    'dtransaction' => Carbon::parse($sale->dtransaction),
                    'total' => (float) $sale->net_sales,
                    'point' => (float) ($points[$sale->ctransaction_category.':'.$sale->nid] ?? 0),
                ];
            })
            ->sortBy([['member_name', 'asc'], ['dtransaction', 'asc']])
            ->values();
    }

    /**
     * Rekap per member. Nomor HP yang sama dianggap member yang sama.
     *
     * @param  Collection<int, array<string, mixed>>  $transactions
     * @return Collection<int, array{member_name: string, category: string, count: int, total: float, point: float}>
     */
    private function summarize(Collection $transactions): Collection
    {
        return $transactions
            ->groupBy('member_key')
            ->map(fn (Collection $items): array => [
                'member_name' => $items->first()['member_name'],
                'category' => $items->first()['category'],
                'count' => $items->count(),
                'total' => (float) $items->sum('total'),
                'point' => (float) $items->sum('point'),
            ])
            ->sortBy('member_name')
            ->values();
    }

    private function isValidSale(object $sale): bool
    {
        if (in_array($sale->display_status, [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED], true)) {
            return true;
        }

        return ! in_array($sale->display_status, [
            MposSalesH::STATUS_DRAFT,
            MposSalesH::STATUS_CANCELLED,
            MposSalesH::STATUS_VOID,
            MposSalesH::STATUS_REFUND,
        ], true) && $sale->payment_name !== null;
    }

    /**
     * Poin yang didapat tiap transaksi, dengan kunci "SUMBER:id transaksi".
     *
     * @param  Collection<int, object>  $sales
     * @return array<string, float>
     */
    private function pointsFor(Collection $sales): array
    {
        $points = [];

        foreach ($sales->groupBy('ctransaction_category') as $source => $items) {
            foreach ($items->pluck('nid')->chunk(1000) as $ids) {
                MposLoyaltyPoint::where('ctransaction_source', $source)
                    ->whereIn('nid_transaction', $ids->values())
                    ->get(['nid_transaction', 'npoint_earned'])
                    ->each(function (MposLoyaltyPoint $row) use (&$points, $source): void {
                        $points[$source.':'.$row->nid_transaction] = (float) $row->npoint_earned;
                    });
            }
        }

        return $points;
    }

    /**
     * @param  array{title: string, outlets: Collection<int, MposOutlet>, recipients: array<int, string>}  $unit
     * @param  Collection<int, array<string, mixed>>  $transactions
     */
    private function sendUnit(array $unit, Carbon $month, Collection $transactions): void
    {
        $title = $unit['title'];
        $members = $this->summarize($transactions);
        $periodLabel = $month->copy()->locale('id')->translatedFormat('F Y');
        $slug = str($title)->slug('_');

        Mail::to($unit['recipients'])->send(new MemberReportMail(
            $title,
            $periodLabel,
            [
                'members' => $members->count(),
                'transactions' => $transactions->count(),
                'total' => (float) $transactions->sum('total'),
                'point' => (float) $transactions->sum('point'),
            ],
            "transaksi_member_{$slug}_{$month->format('m-Y')}.xlsx",
            Excel::raw(
                new MemberTransactionExport($members, $transactions, $unit['outlets']->count() > 1),
                ExcelType::XLSX
            ),
        ));
    }
}
