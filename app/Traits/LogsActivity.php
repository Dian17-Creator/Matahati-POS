<?php

namespace App\Traits;

use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat perubahan dan penghapusan data master ke log aktivitas.
 * Pengaturan per model (modul, label, kolom yang diabaikan atau disamarkan) ada di config/activity_log.php.
 *
 * Hanya perubahan lewat instance model yang tercatat. Update atau delete massal
 * (Model::where(...)->update/delete) dan query builder tidak memicu event model.
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model): void {
            app(ActivityLogService::class)->logModelCreated($model);
        });

        static::updated(function (Model $model): void {
            app(ActivityLogService::class)->logModelUpdated($model);
        });

        static::deleted(function (Model $model): void {
            app(ActivityLogService::class)->logModelDeleted($model);
        });
    }
}
