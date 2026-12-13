<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class AnalyseException extends RuntimeException
{
    public int $statutHttp;

    public function __construct(string $message, int $statutHttp = 422)
    {
        parent::__construct($message);
        $this->statutHttp = $statutHttp;
    }
}
