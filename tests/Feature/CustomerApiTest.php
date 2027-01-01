<?php

namespace Tests\Feature;

use App\Models\MposCust;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Log aktivitas (event model) di luar cakupan test ini.
        Event::fake();

        // Migration lama project tidak bisa dijalankan di SQLite, jadi hanya tabel yang dipakai yang dibuat.
        Schema::create('mpos_cust_type', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
        });

        Schema::create('mpos_cust', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_type')->nullable();
            $table->integer('nid_outlet')->nullable();
            $table->string('cname');
            $table->string('cphone')->nullable();
            $table->date('dbirth')->nullable();
            $table->boolean('factive')->default(true);
            $table->dateTime('dcreated')->nullable()->useCurrent();
        });
    }

    public function test_placeholder_birth_date_is_saved_as_null(): void
    {
        $this->postJson('/api/customers', [
            'cname' => 'Budi',
            'cphone' => '081200001111',
            'dbirth' => '01 Jan 1900',
        ])->assertCreated();

        $this->assertDatabaseHas('mpos_cust', ['cname' => 'Budi', 'dbirth' => null]);
    }

    public function test_new_customer_response_includes_created_date(): void
    {
        $response = $this->postJson('/api/customers', ['cname' => 'Budi'])->assertCreated();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $response->json('data.dcreated'));
    }

    public function test_birth_date_is_stored_in_database_format(): void
    {
        $this->postJson('/api/customers', ['cname' => 'Sari', 'dbirth' => '20 May 1990'])->assertCreated();

        $this->assertSame('1990-05-20', MposCust::where('cname', 'Sari')->sole()->getRawOriginal('dbirth'));
    }

    public function test_unknown_customer_type_does_not_block_saving(): void
    {
        $this->postJson('/api/customers', ['cname' => 'Andi', 'nid_type' => 999])->assertCreated();

        $this->assertDatabaseHas('mpos_cust', ['cname' => 'Andi', 'nid_type' => null]);
    }

    public function test_update_accepts_placeholder_birth_date(): void
    {
        $customer = MposCust::create(['cname' => 'Rina', 'factive' => true]);

        $this->putJson("/api/customers/{$customer->nid}", ['cname' => 'Rina Baru', 'dbirth' => '01 Jan 1900'])
            ->assertOk();

        $this->assertDatabaseHas('mpos_cust', ['nid' => $customer->nid, 'cname' => 'Rina Baru', 'dbirth' => null]);
    }

    public function test_invalid_birth_date_is_rejected(): void
    {
        $this->postJson('/api/customers', ['cname' => 'Dewi', 'dbirth' => 'bukan tanggal'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dbirth');
    }
}
