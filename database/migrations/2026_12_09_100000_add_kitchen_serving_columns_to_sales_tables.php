<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Kolom layar dapur (Pesanan Real-Time) dibuat secara manual oleh user:
     *
     * ALTER TABLE mpos_sales_h ADD COLUMN dcompleted_at DATETIME NULL DEFAULT NULL, ALGORITHM=INSTANT;
     * ALTER TABLE mpos_sls_h   ADD COLUMN dcompleted_at DATETIME NULL DEFAULT NULL, ALGORITHM=INSTANT;
     * ALTER TABLE mpos_sales_d ADD COLUMN dserved_at DATETIME NULL DEFAULT NULL, ADD COLUMN nid_served_by INT(11) NULL DEFAULT NULL, ALGORITHM=INSTANT;
     * ALTER TABLE mpos_sls_d   ADD COLUMN dserved_at DATETIME NULL DEFAULT NULL, ADD COLUMN nid_served_by INT(11) NULL DEFAULT NULL, ALGORITHM=INSTANT;
     *
     * Pemicu "Kirim ke Dapur" (jumlah terkirim & tersaji per item):
     *
     * ALTER TABLE mpos_sales_d ADD COLUMN nqty_sent INT(11) NOT NULL DEFAULT 0, ADD COLUMN nqty_served INT(11) NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
     * ALTER TABLE mpos_sls_d   ADD COLUMN nqty_sent INT(11) NOT NULL DEFAULT 0, ADD COLUMN nqty_served INT(11) NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
     *
     * Opsional (index query dapur):
     * ALTER TABLE mpos_sales_h ADD INDEX idx_mpos_sales_h_kitchen (nid_outlet, cstatus, dtransaction), ALGORITHM=INPLACE, LOCK=NONE;
     * ALTER TABLE mpos_sls_h   ADD INDEX idx_mpos_sls_h_kitchen (nid_outlet, cstatus, dtransaction), ALGORITHM=INPLACE, LOCK=NONE;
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
