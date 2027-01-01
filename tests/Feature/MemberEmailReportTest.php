<?php

namespace Tests\Feature;

use App\Mail\MemberReportMail;
use App\Models\MposReportEmailSetting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberEmailReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Log aktivitas (event model) di luar cakupan test ini.
        Event::fake();
        Mail::fake();

        // Migration lama project tidak bisa dijalankan di SQLite, jadi hanya tabel yang dipakai yang dibuat.
        Schema::create('mpos_outlet', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->integer('nid_dept')->nullable();
            $table->integer('nid_business')->nullable();
        });

        Schema::create('mpos_business', function (Blueprint $table): void {
            $table->increments('nid');
        });

        Schema::create('mpos_customer_business', function (Blueprint $table): void {
            $table->integer('nid_customer');
            $table->integer('nid_business');
        });

        Schema::create('mpos_cust_type', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
        });

        Schema::create('mpos_cust', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_type')->nullable();
            $table->integer('nid_outlet')->nullable();
            $table->string('cname');

            foreach (['cphone', 'cmembership_no', 'cemail', 'cgender', 'dbirth', 'caddress', 'cpostal_code', 'cdistrict', 'ccity', 'cprovince', 'ccountry', 'cnotes', 'dlast_transaction'] as $column) {
                $table->string($column)->nullable();
            }

            $table->boolean('factive')->default(true);
        });

        // Query rincian penjualan memakai GREATEST milik MySQL.
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn (...$values) => max($values));

        Schema::create('mpos_sales_h', function (Blueprint $table): void {
            $table->increments('nid');

            foreach (['nid_customer', 'nid_outlet', 'nid_parent_transaction', 'nid_payment', 'nid_payment_dual', 'nid_user', 'nvisitor'] as $column) {
                $table->integer($column)->nullable();
            }

            foreach (['nsubtotal', 'ndiscount', 'ntax', 'ngrandtotal', 'nservice_charge', 'nrounding', 'nshipping_cost', 'ntotal_cost', 'ntotal_profit', 'npayment', 'npayment_dual', 'ndp_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }

            foreach (['cnotransaction', 'cname_customer', 'cnote', 'cstatus', 'csource', 'dtransaction', 'dpayment_date'] as $column) {
                $table->string($column)->nullable();
            }
        });

        Schema::create('mpos_sales_d', function (Blueprint $table): void {
            $table->increments('nid');

            foreach (['nid_transaction', 'nid_product', 'nqty', 'nqty_void', 'nqty_refund', 'nprice', 'ncost'] as $column) {
                $table->integer($column)->default(0);
            }
        });

        Schema::create('mpos_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('fcombo')->default(0);
            $table->decimal('nprice_buy', 15, 2)->default(0);
        });

        foreach (['mpos_recipe' => 'nid_product', 'mpos_payment' => 'cname', 'mpos_user' => 'nid_user', 'muser' => 'cname'] as $tableName => $column) {
            Schema::create($tableName, function (Blueprint $table) use ($column): void {
                $table->increments('nid');
                $table->string($column)->nullable();
            });
        }

        Schema::create('mpos_loyalty_points', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('ctransaction_source');
            $table->integer('nid_transaction');
            $table->decimal('npoint_earned', 12, 2);
        });

        Schema::create('mpos_report_email_setting', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('ctype')->default('SALES');
            $table->string('cscope')->default('OUTLET');
            $table->integer('nid_outlet')->nullable();
            $table->integer('nid_dept')->nullable();
            $table->text('cemails')->nullable();
            $table->boolean('bactive')->default(false);
            $table->timestamps();
            $table->unique(['ctype', 'nid_outlet']);
        });

        DB::table('mpos_outlet')->insert(['nid' => 1, 'cname' => 'Blitar']);
        DB::table('mpos_cust_type')->insert([['nid' => 1, 'cname' => 'MEMBER'], ['nid' => 2, 'cname' => 'Umum']]);
    }

    public function test_monthly_member_transactions_and_points_are_sent_to_member_recipients(): void
    {
        $this->createSetting(MposReportEmailSetting::TYPE_MEMBER, 'member@example.com');
        $this->createSetting(MposReportEmailSetting::TYPE_SALES, 'sales@example.com');
        $this->createCustomers();

        $first = $this->createSale(1, '2026-12-01 09:00:00', 50000);
        $this->createSale(1, '2026-12-31 23:00:00', 25000);
        $this->createSale(1, '2026-11-30 12:00:00', 99000);
        $this->createSale(1, '2026-12-10 12:00:00', 88000, 'VOID');
        $this->createSale(2, '2026-12-10 12:00:00', 77000);
        $this->createSale(3, '2026-12-10 12:00:00', 66000);
        DB::table('mpos_loyalty_points')->insert(['ctransaction_source' => 'ONLINE', 'nid_transaction' => $first, 'npoint_earned' => 5]);

        $this->travelTo('2027-01-01 07:30:00');
        $this->artisan('member-report:send')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(MemberReportMail::class, function (MemberReportMail $mail): bool {
            $mail->assertSeeInHtml('Total Point');

            return $mail->hasTo('member@example.com')
                && $mail->totals === ['members' => 1, 'transactions' => 2, 'total' => 75000.0, 'point' => 5.0]
                && count($mail->attachments()) === 1;
        });
    }

    public function test_unit_without_member_transactions_is_skipped(): void
    {
        $this->createSetting(MposReportEmailSetting::TYPE_MEMBER, 'member@example.com');
        $this->createCustomers();
        $this->createSale(3, '2026-12-10 12:00:00', 66000);

        $this->artisan('member-report:send', ['--month' => '2026-12'])->assertSuccessful();

        Mail::assertNothingSent();
    }

    private function createCustomers(): void
    {
        DB::table('mpos_cust')->insert([
            ['nid' => 1, 'cname' => 'Budi', 'nid_type' => 1, 'nid_outlet' => 1],
            ['nid' => 2, 'cname' => 'Sari', 'nid_type' => 2, 'nid_outlet' => 1],
            ['nid' => 3, 'cname' => 'Tono', 'nid_type' => null, 'nid_outlet' => 1],
        ]);
    }

    private function createSale(int $customerId, string $date, int $total, string $status = 'PAID'): int
    {
        return DB::table('mpos_sales_h')->insertGetId([
            'nid_outlet' => 1,
            'nid_customer' => $customerId,
            'cnotransaction' => "TRX-{$customerId}-{$total}",
            'dtransaction' => $date,
            'nsubtotal' => $total,
            'ngrandtotal' => $total,
            'cstatus' => $status,
        ]);
    }

    public function test_saving_member_settings_keeps_sales_settings(): void
    {
        $this->createSetting(MposReportEmailSetting::TYPE_SALES, 'sales@example.com');

        $this->withoutMiddleware()->put(route('settings.pos.report-email.update'), [
            'nid_outlet' => 1,
            'ctype' => MposReportEmailSetting::TYPE_MEMBER,
            'cscope' => MposReportEmailSetting::SCOPE_OUTLET,
            'new_emails' => 'member@example.com',
            'bactive' => '1',
        ])->assertRedirect(route('settings.pos.report-email', ['tab' => 'member', 'scope' => 'outlet']));

        $this->assertSame('sales@example.com', MposReportEmailSetting::getForOutlet(1)?->cemails);
        $this->assertSame('member@example.com', MposReportEmailSetting::getForOutlet(1, MposReportEmailSetting::TYPE_MEMBER)?->cemails);
    }

    private function createSetting(string $type, string $email): void
    {
        MposReportEmailSetting::create([
            'ctype' => $type,
            'cscope' => MposReportEmailSetting::SCOPE_OUTLET,
            'nid_outlet' => 1,
            'cemails' => $email,
            'bactive' => true,
        ]);
    }
}
