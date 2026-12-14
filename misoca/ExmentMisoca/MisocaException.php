<?php

namespace App\Plugins\ExmentMisoca;

/**
 * Something Misoca did not give. The message has the reason and a path or a status, never a
 * secret (no token, no client secret).
 */
class MisocaException extends \RuntimeException
{
    public string $reason;

    public function __construct(string $reason, string $detail = '')
    {
        $this->reason = $reason;
        parent::__construct('Misoca: ' . $reason . ($detail !== '' ? ' (' . $detail . ')' : ''));
    }
}
