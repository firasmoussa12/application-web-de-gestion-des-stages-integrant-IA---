<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Échec d'un appel au microservice Deep Learning (aucun score de remplacement n'est produit). */
final class MlException extends RuntimeException
{
    public function __construct(string $message, public readonly int $statutHttp = 503)
    {
        parent::__construct($message);
    }
}
