<?php

namespace Laragear\Transbank\Events;

use Laragear\Transbank\ApiRequest;
use Laragear\Transbank\Services\Transactions\Transaction;

readonly class Refunded
{
    /**
     * Create a new Refunded instance.
     */
    public function __construct(
        public string $token,
        public int $amount,
        public ApiRequest $apiRequest,
        public Transaction $transaction
    ) {
        //
    }
}
