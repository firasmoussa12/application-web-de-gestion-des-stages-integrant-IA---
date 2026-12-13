<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Échec d'un appel à Gemini (aucun résultat de remplacement n'est produit). */
final class GeminiException extends RuntimeException
{
    /**
     * @param string $cause '' | 'modele' (modèle introuvable) | 'parametres' (requête 400)
     */
    public function __construct(
        string $message,
        public readonly int $statutHttp = 502,
        public readonly bool $temporaire = false,
        public readonly string $cause = ''
    )
    {
        parent::__construct($message);
    }
}
