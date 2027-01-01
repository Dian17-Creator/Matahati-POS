<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class MposReportEmailSetting extends Model
{
    /** Laporan penjualan harian. */
    public const TYPE_SALES = 'SALES';

    /** Data member bulanan. */
    public const TYPE_MEMBER = 'MEMBER';

    public const SCOPE_OUTLET = 'OUTLET';

    public const SCOPE_DEPARTMENT = 'DEPARTMENT';

    protected $table = 'mpos_report_email_setting';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'ctype',
        'cscope',
        'nid_outlet',
        'nid_dept',
        'cemails',
        'bactive',
    ];

    protected function casts(): array
    {
        return [
            'nid_outlet' => 'integer',
            'nid_dept' => 'integer',
            'bactive' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Mdepartment::class, 'nid_dept', 'nid');
    }

    public static function getForOutlet(int $outletId, string $type = self::TYPE_SALES): ?self
    {
        return static::where('ctype', $type)
            ->where('cscope', self::SCOPE_OUTLET)
            ->where('nid_outlet', $outletId)
            ->first();
    }

    public static function getForDepartment(int $departmentId, string $type = self::TYPE_SALES): ?self
    {
        return static::where('ctype', $type)
            ->where('cscope', self::SCOPE_DEPARTMENT)
            ->where('nid_dept', $departmentId)
            ->first();
    }

    /**
     * Susun unit pengiriman dari pengaturan aktif sesuai jenis laporan. Pengaturan departemen (gabungan)
     * dan pengaturan per outlet berdiri sendiri: masing-masing punya penerima sendiri dan dikirim terpisah.
     * Jika $outletId diisi, hanya unit yang memuat outlet itu yang dikembalikan.
     *
     * @return array<int, array{title: string, outlets: Collection<int, MposOutlet>, recipients: array<int, string>}>
     */
    public static function activeUnits(string $type, ?int $outletId = null): array
    {
        $settings = static::with(['outlet', 'department'])
            ->where('ctype', $type)
            ->where('bactive', true)
            ->get();

        $units = [];

        foreach ($settings->where('cscope', self::SCOPE_DEPARTMENT) as $row) {
            $recipients = $row->recipientList();
            $outlets = MposOutlet::where('nid_dept', $row->nid_dept)->orderBy('cname')->get();

            if ($recipients === [] || $outlets->isEmpty()) {
                continue;
            }

            $units[] = [
                'title' => $row->department?->cname ?? "Departemen #{$row->nid_dept}",
                'outlets' => $outlets,
                'recipients' => $recipients,
            ];
        }

        foreach ($settings->where('cscope', self::SCOPE_OUTLET) as $row) {
            $outlet = $row->outlet;
            $recipients = $row->recipientList();

            if ($outlet === null || $recipients === []) {
                continue;
            }

            $units[] = [
                'title' => (string) $outlet->cname,
                'outlets' => collect([$outlet]),
                'recipients' => $recipients,
            ];
        }

        if ($outletId !== null) {
            $units = array_values(array_filter(
                $units,
                fn (array $unit): bool => $unit['outlets']->contains(fn (MposOutlet $outlet): bool => (int) $outlet->nid === $outletId)
            ));
        }

        return $units;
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
