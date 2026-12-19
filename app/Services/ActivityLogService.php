<?php

namespace App\Services;

use App\Models\MposActivityDetail;
use App\Models\MposActivityLog;
use App\Models\MposOutlet;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use App\Models\MposUser;
use App\Models\Muser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Mencatat log aktivitas ke mpos_activity_log (header) dan mpos_activity_detail (item/field yang berubah).
 *
 * Service ini tidak membuka transaksi database sendiri: panggil di dalam DB::beginTransaction() milik pemanggil,
 * sebelum DB::commit(), supaya log ikut batal kalau perubahan datanya di-rollback.
 */
class ActivityLogService
{
    /**
     * Batas jumlah item yang dirinci per kejadian agar dokumen besar tidak membengkakkan tabel detail.
     */
    public const MAX_DETAIL_ITEMS = 200;

    private const ITEM_FIELD_LABELS = [
        'nqty_aktif' => 'Sisa qty aktif',
        'nprice' => 'Harga',
        'nqty_void' => 'Qty dibatalkan',
        'nqty_refund' => 'Qty dikembalikan',
    ];

    /**
     * Catat satu kejadian beserta rinciannya.
     *
     * @param  array{cmodule: string, caction: string, cdescription: string, centity_type?: string|null, nentity_id?: int|null, nparent_entity_id?: int|null, centity_label?: string|null, nid_outlet?: int|null, nid_user?: int|null, cuser_name?: string|null}  $header
     * @param  array<int, array{cdetail_type: string, nid_ref?: int|null, cref_label?: string|null, cfield_name: string, cfield_label?: string|null, cold_value?: mixed, cnew_value?: mixed}>  $details
     */
    public function record(Request $request, array $header, array $details = []): MposActivityLog
    {
        $actor = $this->resolveActor($request);
        $isSystem = $actor === null && app()->runningInConsole();

        $activity = MposActivityLog::create([
            'dcreated_at' => now(),
            'nid_user' => array_key_exists('nid_user', $header) ? $header['nid_user'] : $actor?->nid,
            'cuser_name' => array_key_exists('cuser_name', $header)
                ? Str::limit((string) $header['cuser_name'], 100, '')
                : ($actor !== null
                    ? Str::limit((string) ($actor->name ?? $actor->cname), 100, '')
                    : ($isSystem ? 'System' : null)),
            'nid_outlet' => $header['nid_outlet'] ?? null,
            'cmodule' => $header['cmodule'],
            'caction' => $header['caction'],
            'centity_type' => $header['centity_type'] ?? null,
            'nentity_id' => $header['nentity_id'] ?? null,
            'nparent_entity_id' => $header['nparent_entity_id'] ?? null,
            'centity_label' => isset($header['centity_label']) ? Str::limit($header['centity_label'], 255, '') : null,
            'cdescription' => Str::limit($header['cdescription'], 500, ''),
            'csource' => $isSystem
                ? MposActivityLog::SOURCE_SYSTEM
                : ($request->is('api/*') ? MposActivityLog::SOURCE_API : MposActivityLog::SOURCE_WEB),
            'crequest_url' => Str::limit('/' . ltrim($request->path(), '/'), 255, ''),
            'cip_address' => $request->ip(),
            'cuser_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);

        if ($details !== []) {
            $rows = array_map(fn (array $detail): array => [
                'nid_activity' => $activity->nid,
                'cdetail_type' => $detail['cdetail_type'],
                'nid_ref' => $detail['nid_ref'] ?? null,
                'cref_label' => isset($detail['cref_label']) ? Str::limit((string) $detail['cref_label'], 255, '') : null,
                'cfield_name' => $detail['cfield_name'],
                'cfield_label' => $detail['cfield_label'] ?? null,
                'cold_value' => $this->stringifyValue($detail['cold_value'] ?? null),
                'cnew_value' => $this->stringifyValue($detail['cnew_value'] ?? null),
            ], $details);

            MposActivityDetail::insert($rows);
        }

        return $activity;
    }

    /**
     * Catat login, logout, atau login gagal.
     *
     * Berbeda dari log perubahan data, kegagalan menulis log akses tidak boleh menghalangi pengguna masuk atau keluar,
     * jadi error hanya ditulis ke log aplikasi.
     *
     * @param  string  $attemptedLogin  Email atau nama yang diketik, dipakai saat login gagal dan pengguna tidak dikenali.
     */
    public function logAccess(
        Request $request,
        string $action,
        string $description,
        ?Muser $user = null,
        ?string $attemptedLogin = null,
    ): void {
        try {
            $outletId = $user !== null ? MposUser::where('nid_user', $user->nid)->value('nid_outlet') : null;
            $name = $user !== null ? ($user->name ?? $user->cname) : $attemptedLogin;

            $this->record($request, [
                'cmodule' => 'Akses',
                'caction' => $action,
                'centity_type' => $user !== null ? class_basename($user) : null,
                'nentity_id' => $user?->nid,
                'centity_label' => $name,
                'nid_user' => $user?->nid,
                'cuser_name' => $name,
                'nid_outlet' => filled($outletId) ? (int) $outletId : null,
                'cdescription' => $description,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat log akses: ' . $e->getMessage());
        }
    }

    /**
     * Catat perubahan data master: hanya kolom yang benar-benar berubah, nilai lama dan baru.
     */
    public function logModelUpdated(Model $model): ?MposActivityLog
    {
        $settings = $this->modelSettings($model);
        $ignored = $this->ignoredFields($settings);
        $masked = $settings['masked'] ?? [];
        $labels = $settings['labels'] ?? [];
        $attributes = $model->getAttributes();

        $changes = [];
        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, $ignored, true)) {
                continue;
            }

            $old = $model->getRawOriginal($field);
            $new = $attributes[$field] ?? null;
            if ($this->valuesEqual($old, $new, $field)) {
                continue;
            }

            $changes[$field] = [$old, $new];
        }

        if ($changes === []) {
            return null;
        }

        $module = $settings['module'];
        $label = $this->resolveModelLabel($model, $settings);

        $parts = [];
        $details = [];
        foreach ($changes as $field => [$old, $new]) {
            $fieldLabel = $labels[$field] ?? $field;
            $isMasked = in_array($field, $masked, true);

            $parts[] = $isMasked
                ? "{$fieldLabel} diubah"
                : "{$fieldLabel} " . $this->shortValue($old) . ' → ' . $this->shortValue($new);

            $details[] = $this->fieldDetail(
                $field,
                $fieldLabel,
                $isMasked ? '***' : $this->formatLogValue($old),
                $isMasked ? '***' : $this->formatLogValue($new)
            );
        }

        return $this->record(request(), [
            'cmodule' => $module,
            'caction' => MposActivityLog::ACTION_UPDATE,
            'centity_type' => class_basename($model),
            'nentity_id' => (int) $model->getKey(),
            'centity_label' => $label,
            'nid_outlet' => $this->resolveModelOutletId($model),
            'cdescription' => "{$module} \"{$label}\" diubah: " . implode('; ', $parts),
        ], array_slice($details, 0, (int) config('activity_log.max_detail_fields', 60)));
    }

    /**
     * Catat penghapusan data master beserta isi terakhirnya, supaya masih bisa dilihat setelah barisnya hilang.
     */
    public function logModelDeleted(Model $model): MposActivityLog
    {
        $settings = $this->modelSettings($model);
        $ignored = $this->ignoredFields($settings);
        $masked = $settings['masked'] ?? [];
        $labels = $settings['labels'] ?? [];

        $details = [];
        foreach ($model->getAttributes() as $field => $value) {
            if ($value === null || in_array($field, $ignored, true) || $field === $model->getKeyName()) {
                continue;
            }

            $details[] = $this->fieldDetail(
                $field,
                $labels[$field] ?? $field,
                in_array($field, $masked, true) ? '***' : $this->formatLogValue($value),
                null
            );
        }

        $module = $settings['module'];
        $label = $this->resolveModelLabel($model, $settings);

        return $this->record(request(), [
            'cmodule' => $module,
            'caction' => MposActivityLog::ACTION_DELETE,
            'centity_type' => class_basename($model),
            'nentity_id' => (int) $model->getKey(),
            'centity_label' => $label,
            'nid_outlet' => $this->resolveModelOutletId($model),
            'cdescription' => "{$module} \"{$label}\" dihapus",
        ], array_slice($details, 0, (int) config('activity_log.max_detail_fields', 60)));
    }

    /**
     * Catat data master baru: kolom yang terisi dengan nilai lama kosong dan nilai baru sesuai input.
     */
    public function logModelCreated(Model $model): MposActivityLog
    {
        $settings = $this->modelSettings($model);
        $ignored = $this->ignoredFields($settings);
        $masked = $settings['masked'] ?? [];
        $labels = $settings['labels'] ?? [];

        $details = [];
        foreach ($model->getAttributes() as $field => $value) {
            if ($value === null || $value === '' || in_array($field, $ignored, true) || $field === $model->getKeyName()) {
                continue;
            }

            $details[] = $this->fieldDetail(
                $field,
                $labels[$field] ?? $field,
                null,
                in_array($field, $masked, true) ? '***' : $this->formatLogValue($value)
            );
        }

        $module = $settings['module'];
        $label = $this->resolveModelLabel($model, $settings);

        return $this->record(request(), [
            'cmodule' => $module,
            'caction' => MposActivityLog::ACTION_CREATE,
            'centity_type' => class_basename($model),
            'nentity_id' => (int) $model->getKey(),
            'centity_label' => $label,
            'nid_outlet' => $this->resolveModelOutletId($model),
            'cdescription' => "{$module} \"{$label}\" dibuat",
        ], array_slice($details, 0, (int) config('activity_log.max_detail_fields', 60)));
    }

    /**
     * Catat siklus hidup dokumen (draf dibuat, diposting, dibatalkan) sebagai satu header ringkasan,
     * tanpa menyalin item di dalamnya.
     *
     * @param  string  $action  ACTION_CREATE, ACTION_POST, atau ACTION_CANCEL.
     * @param  array<string, mixed>  $summary  Pasangan label => nilai yang ditampilkan di rincian, mis. 'Jumlah item' => 8.
     */
    public function logDocument(
        Request $request,
        string $module,
        string $action,
        string $entityType,
        string $number,
        ?int $outletId,
        string $description,
        array $summary = [],
        ?int $entityId = null
    ): MposActivityLog {
        $details = [];
        foreach ($summary as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $details[] = $this->fieldDetail(
                Str::slug((string) $label, '_'),
                (string) $label,
                null,
                $this->formatLogValue($value)
            );
        }

        return $this->record($request, [
            'cmodule' => $module,
            'caction' => $action,
            'centity_type' => $entityType,
            'nentity_id' => $entityId,
            'centity_label' => $number,
            'nid_outlet' => $outletId,
            'cdescription' => $description,
        ], $details);
    }

    /**
     * Catat void atau refund transaksi penjualan (semua item maupun per item).
     *
     * @param  string  $action  Salah satu konstanta ACTION_* pada MposActivityLog.
     * @param  array<int, array{nid_ref: int|null, label: string, price: float, active_before: int, active_after: int, counter?: array{0: string, 1: int, 2: int}}>  $items
     * @param  array{0: string|null, 1: string|null}|null  $statusChange  Status transaksi asal sebelum dan sesudah, jika berubah.
     */
    public function logSalesReversal(
        Request $request,
        string $action,
        MposSalesH|MposSalesoffH $transaction,
        MposSalesH|MposSalesoffH $reversal,
        array $items,
        string $reason,
        float $totalAmount,
        ?array $statusChange = null,
    ): MposActivityLog {
        $itemCount = count($items);

        $details = $this->buildItemDetails($items);
        $details[] = $this->fieldDetail('alasan', 'Alasan', null, $reason);
        $details[] = $this->fieldDetail('nomor_reversal', 'Nomor pembatalan', null, $reversal->cnotransaction);
        if ($statusChange !== null && $statusChange[0] !== $statusChange[1]) {
            $details[] = $this->fieldDetail('cstatus', 'Status transaksi', $statusChange[0], $statusChange[1]);
        }

        return $this->record($request, [
            'cmodule' => 'Penjualan',
            'caction' => $action,
            'centity_type' => class_basename($transaction),
            'nentity_id' => (int) $transaction->nid,
            'nparent_entity_id' => (int) $reversal->nid,
            'centity_label' => $transaction->cnotransaction,
            'nid_outlet' => $transaction->nid_outlet !== null ? (int) $transaction->nid_outlet : null,
            'cdescription' => $this->describeSalesReversal($action, $transaction, $reversal, $itemCount, $totalAmount, $reason),
        ], $details);
    }

    /**
     * Ubah daftar item menjadi baris detail bertipe ITEM, dibatasi MAX_DETAIL_ITEMS.
     *
     * @param  array<int, array{nid_ref: int|null, label: string, price: float, active_before: int, active_after: int, counter?: array{0: string, 1: int, 2: int}}>  $items
     * @return array<int, array{cdetail_type: string, nid_ref: int|null, cref_label: string|null, cfield_name: string, cfield_label: string|null, cold_value: mixed, cnew_value: mixed}>
     */
    public function buildItemDetails(array $items): array
    {
        $details = [];

        foreach (array_slice($items, 0, self::MAX_DETAIL_ITEMS) as $item) {
            $rows = [
                ['nqty_aktif', $item['active_before'], $item['active_after']],
                ['nprice', $item['price'], $item['price']],
            ];
            if (isset($item['counter'])) {
                $rows[] = [$item['counter'][0], $item['counter'][1], $item['counter'][2]];
            }

            foreach ($rows as [$field, $old, $new]) {
                $details[] = [
                    'cdetail_type' => MposActivityDetail::TYPE_ITEM,
                    'nid_ref' => $item['nid_ref'],
                    'cref_label' => $item['label'],
                    'cfield_name' => $field,
                    'cfield_label' => self::ITEM_FIELD_LABELS[$field] ?? null,
                    'cold_value' => $old,
                    'cnew_value' => $new,
                ];
            }
        }

        $omitted = count($items) - self::MAX_DETAIL_ITEMS;
        if ($omitted > 0) {
            $details[] = $this->fieldDetail('item_tidak_dirinci', 'Item tidak dirinci', null, $omitted);
        }

        return $details;
    }

    /**
     * @return array{cdetail_type: string, nid_ref: null, cref_label: null, cfield_name: string, cfield_label: string|null, cold_value: mixed, cnew_value: mixed}
     */
    private function fieldDetail(string $field, ?string $label, mixed $old, mixed $new): array
    {
        return [
            'cdetail_type' => MposActivityDetail::TYPE_FIELD,
            'nid_ref' => null,
            'cref_label' => null,
            'cfield_name' => $field,
            'cfield_label' => $label,
            'cold_value' => $old,
            'cnew_value' => $new,
        ];
    }

    private function describeSalesReversal(
        string $action,
        MposSalesH|MposSalesoffH $transaction,
        MposSalesH|MposSalesoffH $reversal,
        int $itemCount,
        float $totalAmount,
        string $reason,
    ): string {
        $amount = 'Rp ' . number_format(abs($totalAmount), 0, ',', '.');
        $number = $transaction->cnotransaction;

        $subject = match ($action) {
            MposActivityLog::ACTION_VOID => "Transaksi {$number} dibatalkan seluruhnya",
            MposActivityLog::ACTION_REFUND => "Transaksi {$number} di-refund seluruhnya",
            MposActivityLog::ACTION_VOID_ITEM => "Transaksi {$number}: {$itemCount} item dibatalkan",
            MposActivityLog::ACTION_REFUND_ITEM => "Transaksi {$number}: {$itemCount} item dikembalikan",
            default => "Transaksi {$number}",
        };

        return "{$subject}, {$amount} ({$reversal->cnotransaction}), alasan: {$reason}";
    }

    /**
     * Pengguna yang melakukan aksi: dari sesi web, token Sanctum, atau token POS "logged_in_{id}".
     */
    public function resolveActor(Request $request): ?Muser
    {
        $user = $request->user() ?? Auth::user();

        if ($user === null) {
            $bearer = (string) $request->bearerToken();
            if (preg_match('/^logged_in_(?:office_)?(\d+)$/', $bearer, $matches) === 1) {
                $user = Muser::find((int) $matches[1]);
            }
        }

        return $user instanceof Muser ? $user : null;
    }

    /**
     * @return array{module: string, label?: string, excluded?: array<int, string>, masked?: array<int, string>, labels?: array<string, string>}
     */
    private function modelSettings(Model $model): array
    {
        $settings = config('activity_log.models.' . $model::class, []);
        $settings['module'] = $settings['module'] ?? Str::headline(Str::after(class_basename($model), 'Mpos'));

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<int, string>
     */
    private function ignoredFields(array $settings): array
    {
        return array_merge(
            (array) config('activity_log.ignored_fields', []),
            $settings['excluded'] ?? []
        );
    }

    /**
     * Nama data untuk label log: kolom model atau relasi dengan notasi titik, jatuh ke "#ID" bila kosong.
     *
     * @param  array<string, mixed>  $settings
     */
    private function resolveModelLabel(Model $model, array $settings): string
    {
        $label = isset($settings['label']) ? data_get($model, $settings['label']) : null;
        $label = filled($label) ? (string) $label : '#' . $model->getKey();

        if (! empty($settings['label_with_outlet'])) {
            $outletId = $this->resolveModelOutletId($model);
            $outletName = $outletId !== null ? MposOutlet::whereKey($outletId)->value('cname') : null;
            if (filled($outletName)) {
                $label .= ' (' . $outletName . ')';
            }
        }

        return $label;
    }

    private function resolveModelOutletId(Model $model): ?int
    {
        $outletId = $model instanceof MposOutlet ? $model->getKey() : $model->getAttribute('nid_outlet');

        return filled($outletId) ? (int) $outletId : null;
    }

    private function valuesEqual(mixed $old, mixed $new, string $field): bool
    {
        if (is_numeric($old) && is_numeric($new)) {
            return (float) $old === (float) $new;
        }

        $oldText = (string) ($old ?? '');
        $newText = (string) ($new ?? '');

        if (in_array($field, (array) config('activity_log.case_insensitive_fields', []), true)) {
            return strcasecmp($oldText, $newText) === 0;
        }

        return $oldText === $newText;
    }

    /**
     * Nilai untuk ditampilkan: angka desimal dirapikan (13000.00 menjadi 13000).
     */
    private function formatLogValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && is_numeric($value) && str_contains($value, '.')) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return $this->stringifyValue($value);
    }

    private function shortValue(mixed $value): string
    {
        $formatted = $this->formatLogValue($value);

        return $formatted === null || $formatted === '' ? '-' : Str::limit($formatted, 40);
    }

    private function stringifyValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        }

        return (string) $value;
    }
}
