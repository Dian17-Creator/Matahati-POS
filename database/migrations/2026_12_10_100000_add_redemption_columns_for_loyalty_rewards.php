<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Kolom penukaran reward loyalty dibuat secara manual oleh user (pola yang sama dengan migration dapur):
     *
     * ALTER TABLE mpos_loyalty_redemption
     *     ADD COLUMN nid_reward INT(11) NULL DEFAULT NULL,
     *     ADD COLUMN nseq INT(11) NOT NULL DEFAULT 1,
     *     ADD COLUMN cclient_ref VARCHAR(64) NULL DEFAULT NULL,
     *     ADD INDEX idx_loyalty_redemption_client_ref (cclient_ref),
     *     ADD INDEX idx_loyalty_redemption_trx (ctransaction_source, nid_transaction, cstatus);
     *
     * ALTER TABLE mpos_sales_d ADD COLUMN bis_reward TINYINT(1) NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
     * ALTER TABLE mpos_sls_d   ADD COLUMN bis_reward TINYINT(1) NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
     *
     * Kode memeriksa keberadaan kolom lewat Schema::hasColumn(), sehingga aplikasi tetap berjalan
     * (tanpa fitur tebus poin) sampai SQL di atas dijalankan.
     */
    public function up(): void
    {
        // No-op: kolom dibuat manual oleh user.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op
    }
};
