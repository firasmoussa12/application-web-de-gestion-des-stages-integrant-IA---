<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\Request;
use App\Core\Response;

interface Middleware
{
    /** @param callable(Request): Response $suivant */
    public function handle(Request $requete, callable $suivant, string ...$arguments): Response;
}
