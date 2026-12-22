<?php

namespace Tests\Feature;

use App\Models\MposActivityDetail;
use App\Models\MposActivityLog;
use App\Models\MposLoyaltyPoint;
use App\Models\MposOutlet;
use App\Models\MposPayment;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use App\Models\MposShift;
use App\Models\MposTaxSetting;
use App\Models\MposUser;
use App\Models\Muser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Tekan Bayar ulang dengan client_request_id yang sama tidak boleh membuat transaksi baru.
 */
class TransactionIdempotencyTest extends TestCase
{
    private Muser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        Cache::flush();

        $this->user = Muser::create(['cname' => 'Test User']);
        $mposUser = MposUser::create([
            'nid_user' => $this->user->nid,
            'nid_outlet' => 1,
            'fcashier' => true,
        ]);

        MposShift::create([
            'nid_outlet' => 1,
            'nid_user' => $mposUser->nid,
            'cshift_no' => 'SH-IDEM-1',
            'dopened_at' => now(),
            'cstatus' => 'OPEN',
        ]);
    }

    /**
     * Migrasi proyek memakai sintaks khusus MySQL, jadi skema minimal dibuat langsung di sini
     * (sama seperti KitchenOrderTriggerTest).
     */
    private function createSchema(): void
    {
        $models = [
            new Muser, new MposUser, new MposShift, new MposSalesH, new MposSalesoffH,
            new MposActivityLog, new MposActivityDetail, new MposOutlet, new MposPayment, new MposTaxSetting, new MposLoyaltyPoint,
        ];

        foreach ($models as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model): void {
                $table->increments($model->getKeyName());
                foreach (array_diff($model->getFillable(), [$model->getKeyName(), 'created_at', 'updated_at']) as $column) {
                    $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }

        (require database_path('migrations/0001_01_01_000001_create_cache_table.php'))->up();

        foreach (['mpos_sales_d', 'mpos_sls_d'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->increments('nid');
                $table->integer('nid_transaction');
                $table->integer('nid_product')->nullable();
            });
        }
    }

    private function submit(?string $clientRequestId): TestResponse
    {
        return $this->actingAs($this->user)->postJson('/api/pos/transactions', array_filter([
            'nid_outlet' => 1,
            'cordertype' => 'DINE_IN',
            'cstatus' => 'DRAFT',
            'client_request_id' => $clientRequestId,
            'details' => [],
        ], fn ($value) => $value !== null));
    }

    private function transactionCount(): int
    {
        return MposSalesH::count() + MposSalesoffH::count();
    }

    public function test_retry_with_same_client_request_id_returns_the_existing_transaction(): void
    {
        $first = $this->submit('req-1')->assertCreated();
        $second = $this->submit('req-1')->assertOk();

        $this->assertSame($first->json('data.transaction.cnotransaction'), $second->json('data.transaction.cnotransaction'));
        $this->assertSame(1, $this->transactionCount());
    }

    public function test_different_client_request_ids_create_separate_transactions(): void
    {
        $this->submit('req-1')->assertCreated();
        $this->submit('req-2')->assertCreated();

        $this->assertSame(2, $this->transactionCount());
    }

    public function test_requests_without_client_request_id_are_processed_as_before(): void
    {
        $this->submit(null)->assertCreated();
        $this->submit(null)->assertCreated();

        $this->assertSame(2, $this->transactionCount());
    }
}
