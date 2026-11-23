<?php

namespace App\Payments\Hbl;

/** HBL answered a request with an error. `$reason` is HBL's own code and description when its answer could be read ("PC-B050013 Payment is not found"). */
class HblRequestFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }
}
