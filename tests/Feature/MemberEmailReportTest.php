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

        Schema::create('mpos_sales_h', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_customer')->nullable();
            $table->string('cstatus')->nullable();
            $table->dateTime('dtransaction')->nullable();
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

    public function test_only_categorized_customers_are_sent_to_member_recipients(): void
    {
        $this->createSetting(MposReportEmailSetting::TYPE_MEMBER, 'member@example.com');
        $this->createSetting(MposReportEmailSetting::TYPE_SALES, 'sales@example.com');

        DB::table('mpos_cust')->insert([
            ['cname' => 'Budi', 'nid_type' => 1, 'nid_outlet' => 1],
            ['cname' => 'Sari', 'nid_type' => 2, 'nid_outlet' => 1],
            ['cname' => 'Tono', 'nid_type' => null, 'nid_outlet' => 1],
        ]);

        $this->artisan('member-report:send')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(MemberReportMail::class, function (MemberReportMail $mail): bool {
            $mail->assertSeeInHtml('Total Member');

            return $mail->hasTo('member@example.com')
                && $mail->categoryTotals === ['MEMBER' => 1]
                && count($mail->attachments()) === 1;
        });
    }

    public function test_unit_without_members_is_skipped(): void
    {
        $this->createSetting(MposReportEmailSetting::TYPE_MEMBER, 'member@example.com');

        $this->artisan('member-report:send')->assertSuccessful();

        Mail::assertNothingSent();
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
