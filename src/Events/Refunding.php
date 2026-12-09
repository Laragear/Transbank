<?php

namespace Laragear\Transbank\Events;

readonly class Refunding
{
    /**
     * Create a new Refunding instance.
     */
    public function __construct(public string $token, public int $amount)
    {
        //
    }
}
