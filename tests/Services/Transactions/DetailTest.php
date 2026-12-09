<?php

namespace Tests\Services\Transactions;

use Laragear\Transbank\Services\Transactions\Detail;
use PHPUnit\Framework\TestCase;

class DetailTest extends TestCase
{
    public function test_to_array_uses_the_transbank_installments_key(): void
    {
        static::assertSame([
            'commerce_code' => 'foo',
            'buy_order' => 'bar',
            'amount' => 1000.0,
            'installments_number' => 3,
        ], Detail::make('foo', 'bar', 1000, 3)->toArray());
    }

    public function test_to_array_omits_installments_when_absent(): void
    {
        static::assertSame([
            'commerce_code' => 'foo',
            'buy_order' => 'bar',
            'amount' => 1000.0,
        ], Detail::make('foo', 'bar', 1000)->toArray());
    }
}
