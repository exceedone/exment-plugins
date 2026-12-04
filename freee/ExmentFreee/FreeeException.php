<?php

namespace App\Plugins\ExmentFreee;

/**
 * Something freee did not give. The message has the reason and a path or a status, never a token,
 * a secret or a value that was sent.
 */
class FreeeException extends \RuntimeException
{
    public string $reason;

    public function __construct(string $reason, string $detail = '')
    {
        $this->reason = $reason;
        parent::__construct('freee: ' . $reason . ($detail !== '' ? ' (' . $detail . ')' : ''));
    }
}
