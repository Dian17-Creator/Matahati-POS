<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\MposLoyaltyReward;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Traits\ResolvesOutletScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoyaltyRewardController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request): View
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');

        $rewards = $this->visibleRewardsQuery()
            ->when($selectedOutletId !== null, fn (Builder $query) => $query->where(function (Builder $q) use ($selectedOutletId): void {
                $q->whereNull('nid_outlet')->orWhere('nid_outlet', $selectedOutletId);
            }))
            ->with('outlet')
            ->orderBy('npoint_required')
            ->orderBy('nid', 'desc')
            ->paginate(10);

        $productNames = MposProduct::query()
            ->whereIn('nid', $rewards->pluck('nid_product')->filter()->all())
            ->pluck('cname', 'nid');

        return view('loyalty-rewards.index', array_merge($this->formData($request), compact('rewards', 'productNames')));
    }

    public function store(Request $request): RedirectResponse
    {
        MposLoyaltyReward::create($this->validatedPayload($request));

        return redirect()->route('loyalty-rewards.index')
            ->with('success', 'Reward loyalty berhasil ditambahkan.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $reward = $this->visibleRewardsQuery()->findOrFail($id);
        $reward->update($this->validatedPayload($request));

        return redirect()->route('loyalty-rewards.index')
            ->with('success', 'Reward loyalty berhasil diperbarui.');
    }

    /**
     * Riwayat penukaran menyimpan salinan nama reward, jadi menghapus reward tidak merusak riwayat.
     */
    public function destroy(string $id): RedirectResponse
    {
        $this->visibleRewardsQuery()->findOrFail($id)->delete();

        return redirect()->route('loyalty-rewards.index')
            ->with('success', 'Reward loyalty berhasil dihapus.');
    }

    /**
     * Reward yang boleh dilihat user: reward semua outlet dan reward di outlet yang dapat diakses.
     */
    private function visibleRewardsQuery(): Builder
    {
        $query = MposLoyaltyReward::query();

        if ($this->isSuperAdminUser()) {
            return $query;
        }

        $allowedOutletIds = $this->getUserAllowedOutletIds();

        return $query->where(function ($q) use ($allowedOutletIds): void {
            $q->whereNull('nid_outlet')->orWhereIn('nid_outlet', $allowedOutletIds);
        });
    }

    /**
     * Outlet aktif user (pilihan di header, atau satu-satunya outlet miliknya). Menjadi pilihan awal di form.
     */
    private function activeOutletId(Request $request): ?int
    {
        $activeOutletId = $this->resolveOutletIdFromRequest($request, 'active_outlet');

        if ($activeOutletId === null && ! $this->isSuperAdminUser()) {
            $activeOutletId = $this->resolveUserDefaultOutletId();
        }

        return $activeOutletId;
    }

    /**
     * @return array{outlets: Collection, products: Collection, canChooseAllOutlets: bool, activeOutletId: int|null}
     */
    private function formData(Request $request): array
    {
        $outlets = $this->getAvailableOutlets()->load('department');

        $products = MposProduct::query()
            ->whereIn('nid_outlet', $outlets->pluck('nid')->all())
            ->whereNotNull('cname')
            ->where('cname', '!=', '')
            ->orderBy('cname')
            ->get(['nid', 'cname', 'nid_outlet']);

        return [
            'outlets' => $outlets,
            'products' => $products,
            'canChooseAllOutlets' => $this->isSuperAdminUser(),
            'activeOutletId' => $this->activeOutletId($request),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request): array
    {
        $validated = $request->validate([
            'ctype' => ['required', Rule::in([MposLoyaltyReward::TYPE_DISCOUNT, MposLoyaltyReward::TYPE_PRODUCT])],
            'npoint_required' => 'required|numeric|gt:0|max:9999999999',
            'nid_outlet' => 'nullable|integer|exists:mpos_outlet,nid',
            'bactive' => 'nullable|boolean',
            'cdiscount_type' => ['nullable', Rule::in([MposLoyaltyReward::DISCOUNT_AMOUNT, MposLoyaltyReward::DISCOUNT_PERCENT])],
            'ndiscount_value' => 'nullable|numeric|gt:0|max:999999999999',
            'nid_product' => 'nullable|integer|exists:mpos_product,nid',
            'nproduct_qty' => 'nullable|numeric|gt:0|max:9999999999',
        ]);

        $outletId = $validated['nid_outlet'] ?? null;
        $this->ensureOutletAllowed($outletId);

        $isDiscount = $validated['ctype'] === MposLoyaltyReward::TYPE_DISCOUNT;

        return $isDiscount
            ? $this->discountPayload($validated, $outletId)
            : $this->productPayload($validated, $outletId);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function discountPayload(array $validated, ?int $outletId): array
    {
        if (empty($validated['cdiscount_type']) || empty($validated['ndiscount_value'])) {
            throw ValidationException::withMessages([
                'ndiscount_value' => 'Jenis dan nilai diskon wajib diisi untuk reward diskon.',
            ]);
        }

        if ($validated['cdiscount_type'] === MposLoyaltyReward::DISCOUNT_PERCENT && (float) $validated['ndiscount_value'] > 100) {
            throw ValidationException::withMessages([
                'ndiscount_value' => 'Diskon persen tidak boleh lebih dari 100.',
            ]);
        }

        $name = $validated['cdiscount_type'] === MposLoyaltyReward::DISCOUNT_PERCENT
            ? 'Diskon '.$this->formatNumber((float) $validated['ndiscount_value']).'%'
            : 'Diskon Rp '.number_format((float) $validated['ndiscount_value'], 0, ',', '.');

        return $this->basePayload($validated, $outletId, $name) + [
            'cdiscount_type' => $validated['cdiscount_type'],
            'ndiscount_value' => $validated['ndiscount_value'],
            'nid_product' => null,
            'nproduct_qty' => null,
        ];
    }

    /**
     * Produk bersifat per outlet, sehingga reward produk wajib dikaitkan ke satu outlet.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function productPayload(array $validated, ?int $outletId): array
    {
        if ($outletId === null) {
            throw ValidationException::withMessages([
                'nid_outlet' => 'Reward gratis produk harus dipilih untuk satu outlet.',
            ]);
        }

        if (empty($validated['nid_product'])) {
            throw ValidationException::withMessages([
                'nid_product' => 'Produk wajib dipilih untuk reward gratis produk.',
            ]);
        }

        $product = MposProduct::where('nid', $validated['nid_product'])
            ->where('nid_outlet', $outletId)
            ->first(['nid', 'cname']);

        if ($product === null) {
            throw ValidationException::withMessages([
                'nid_product' => 'Produk tidak ditemukan pada outlet yang dipilih.',
            ]);
        }

        $quantity = (float) ($validated['nproduct_qty'] ?? 1);

        return $this->basePayload($validated, $outletId, 'Gratis '.$product->cname.' '.$this->formatNumber($quantity).'x') + [
            'cdiscount_type' => null,
            'ndiscount_value' => null,
            'nid_product' => (int) $validated['nid_product'],
            'nproduct_qty' => $quantity,
        ];
    }

    /**
     * Angka tanpa nol desimal di belakang koma, misalnya 10,00 menjadi 10 dan 12,50 menjadi 12,5.
     */
    private function formatNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, ',', '.'), '0'), ',');
    }

    /**
     * Nama reward dibuat otomatis dari isi reward. Departemen mengikuti departemen outlet yang dipilih.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function basePayload(array $validated, ?int $outletId, string $name): array
    {
        return [
            'cname' => Str::limit($name, 150, ''),
            'ctype' => $validated['ctype'],
            'npoint_required' => $validated['npoint_required'],
            'nid_outlet' => $outletId,
            'nid_dept' => $outletId !== null ? MposOutlet::where('nid', $outletId)->value('nid_dept') : null,
            'bactive' => (bool) ($validated['bactive'] ?? false),
        ];
    }

    private function ensureOutletAllowed(?int $outletId): void
    {
        if ($this->isSuperAdminUser()) {
            return;
        }

        if ($outletId === null || ! in_array($outletId, $this->getUserAllowedOutletIds(), true)) {
            throw ValidationException::withMessages([
                'nid_outlet' => 'Anda tidak memiliki akses ke outlet yang dipilih.',
            ]);
        }
    }
}
