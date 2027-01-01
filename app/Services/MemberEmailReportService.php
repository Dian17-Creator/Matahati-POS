<?php

namespace App\Services;

use App\Exports\CustomersExport;
use App\Mail\MemberReportMail;
use App\Models\MposCust;
use App\Models\MposReportEmailSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class MemberEmailReportService
{
    /**
     * Kirim data member. Satu email untuk setiap unit: satu outlet atau satu departemen.
     * Unit tanpa member dilewati. Jika $outletId diisi, hanya unit yang memuat outlet tersebut yang dikirim.
     *
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function send(?int $outletId = null): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach (MposReportEmailSetting::activeUnits(MposReportEmailSetting::TYPE_MEMBER, $outletId) as $unit) {
            try {
                $members = $this->members($unit['outlets']->pluck('nid')->all());

                if ($members->isEmpty()) {
                    $result['skipped']++;

                    continue;
                }

                $this->sendUnit($unit['title'], $unit['recipients'], $members);
                $result['sent']++;
            } catch (Throwable $e) {
                $result['failed']++;
                Log::error("Data member {$unit['title']} gagal dikirim: ".$e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        return $result;
    }

    /**
     * Pelanggan berkategori (selain "Umum") yang terlihat di outlet-outlet tersebut.
     * Baris duplikat (nama + HP sama) hanya diambil satu, sama seperti export menu Pelanggan.
     *
     * @param  array<int, int>  $outletIds
     * @return Collection<int, MposCust>
     */
    private function members(array $outletIds): Collection
    {
        $ids = MposCust::query()
            ->visibleInOutlets($outletIds)
            ->whereHas('type', function (Builder $type): void {
                $type->whereRaw('LOWER(TRIM(cname)) <> ?', ['umum']);
            })
            ->select(DB::raw('MIN(nid) as nid'))
            ->groupBy('cname', 'cphone')
            ->pluck('nid');

        return MposCust::withExportData()
            ->whereIn('nid', $ids)
            ->orderBy('cname')
            ->get();
    }

    /**
     * @param  array<int, string>  $recipients
     * @param  Collection<int, MposCust>  $members
     */
    private function sendUnit(string $title, array $recipients, Collection $members): void
    {
        $date = now();
        $slug = str($title)->slug('_');

        Mail::to($recipients)->send(new MemberReportMail(
            $title,
            $date->format('d-m-Y'),
            $members->countBy(fn (MposCust $member): string => (string) $member->type?->cname)->sortKeys()->all(),
            "data_member_{$slug}_{$date->format('d-m-Y')}.xlsx",
            Excel::raw(new CustomersExport($members), ExcelType::XLSX),
        ));
    }
}
