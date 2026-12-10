<?php

namespace App\Services;

use RuntimeException;

/**
 * Kegagalan validasi penukaran poin; membawa kode mesin yang dibaca aplikasi Android.
 */
class LoyaltyRedemptionException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
