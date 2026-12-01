<?php

namespace App\Services;

use DomainException;

/**
 * Why a renewal was refused. $kind lets each caller react its own way (the
 * customer profile redirects on a balance; the Terminal shows the message
 * in its panel).
 */
class SubscriptionRenewalException extends DomainException
{
    public const NOT_ACTIVE = 'not_active';

    public const CYCLE_STILL_OPEN = 'cycle_still_open';

    public const NO_CUSTOMER = 'no_customer';

    public const OUTSTANDING_BALANCE = 'outstanding_balance';

    public function __construct(string $message, public readonly string $kind, public readonly ?int $customerId = null)
    {
        parent::__construct($message);
    }
}
