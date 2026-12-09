<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposReportEmailSetting extends Model
{
    protected $table = 'mpos_report_email_setting';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'nid_outlet',
        'cemails',
        'bactive',
    ];

    protected function casts(): array
    {
        return [
            'nid_outlet' => 'integer',
            'bactive' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    public static function getForOutlet(int $outletId): ?self
    {
        return static::where('nid_outlet', $outletId)->first();
    }

    /**
     * Daftar email penerima yang tersimpan.
     *
     * @return array<int, string>
     */
    public function recipientList(): array
    {
        return static::parseEmails((string) $this->cemails);
    }

    /**
     * Pecah teks email (dipisah koma, titik koma, atau baris baru) menjadi daftar unik huruf kecil.
     *
     * @return array<int, string>
     */
    public static function parseEmails(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map('strtolower', $parts)));
    }
}
