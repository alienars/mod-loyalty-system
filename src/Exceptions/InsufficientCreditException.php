<?php

namespace LoyaltySystem\Exceptions;

class InsufficientCreditException extends \RuntimeException
{
    /** @var float */
    private $requested;
    /** @var float */
    private $available;

    public function __construct($message, $requested = 0.0, $available = 0.0)
    {
        parent::__construct($message);
        $this->requested = (float) $requested;
        $this->available = (float) $available;
    }

    public function requested()
    {
        return $this->requested;
    }

    public function available()
    {
        return $this->available;
    }

    public function shortfall()
    {
        return max(0.0, $this->requested - $this->available);
    }
}
