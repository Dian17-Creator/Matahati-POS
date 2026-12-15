<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('mpos_customer_business')) {
            return;
        }

        Schema::create('mpos_customer_business', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_customer');
            $table->integer('nid_business');

            $table->unique(['nid_customer', 'nid_business'], 'mpos_customer_business_unique');
            $table->index('nid_business', 'mpos_customer_business_business_idx');

            $table->foreign('nid_customer', 'mpos_customer_business_customer_fk')
                ->references('nid')
                ->on('mpos_cust')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('nid_business', 'mpos_customer_business_business_fk')
                ->references('nid')
                ->on('mpos_business')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mpos_customer_business');
    }
};
