<?php

namespace App\Notifications;

/** An HR notice to a person (posting, status change, retirements due). */
class HrNotice extends OfficeNotice
{
    public function __construct(string $headline, string $detail, string $route, array $params = [], ?string $reference = null)
    {
        parent::__construct($headline, $detail, $route, $params, $reference ?? 'HR');
    }
}
