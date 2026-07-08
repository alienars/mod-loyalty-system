<?php

namespace LoyaltySystem\Exceptions;

/**
 * Thrown when point earning is attempted on an invoice that has
 * already consumed loyalty credit (anti-double-dip guarantee).
 */
class DoubleAwardPreventedException extends \RuntimeException
{
}
