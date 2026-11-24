<?php

namespace App\Support;

/** A reserved outgoing number and its year, shown as «number/year» (for example 15/2026). */
final readonly class OutgoingNumber
{
    public function __construct(public int $number, public int $year) {}

    public function display(): string
    {
        return $this->number.'/'.$this->year;
    }
}
