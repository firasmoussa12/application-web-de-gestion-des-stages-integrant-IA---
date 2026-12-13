<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\HttpException;
use DateTimeImmutable;

/**
 * Validation côté serveur des données reçues.
 *
 *   Validator::valider($data, [
 *       'titre'      => 'required|string|max:200',
 *       'dateLimite' => 'nullable|date',
 *       'priorite'   => 'required|in:basse,moyenne,haute,critique',
 *       'note'       => 'required|numeric|between:0,20',
 *   ], ['titre' => 'Titre']);
 *
 * Renvoie uniquement les champs déclarés, nettoyés et typés.
 * En cas d'erreur : HttpException 422 avec le détail par champ.
 */
final class Validator
{
    public static function valider(array $donnees, array $regles, array $libelles = []): array
    {
        $propres = [];
        $erreurs = [];

        foreach ($regles as $champ => $definition) {
            $liste = is_array($definition) ? $definition : explode('|', $definition);
            $libelle = $libelles[$champ] ?? $champ;
            $present = array_key_exists($champ, $donnees);
            $valeur = $present ? $donnees[$champ] : null;
            $nullable = in_array('nullable', $liste, true);
            $requis = in_array('required', $liste, true);

            if (is_string($valeur)) {
                $valeur = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $valeur) ?? '');
            }
            $vide = $valeur === null || $valeur === '' || $valeur === [];

            if ($vide) {
                if ($requis) {
                    $erreurs[$champ] = "Le champ « $libelle » est obligatoire.";
                } elseif ($present || $nullable) {
                    $propres[$champ] = in_array('string', $liste, true) && !$nullable ? '' : null;
                }
                continue;
            }

            try {
                $propres[$champ] = self::appliquer($valeur, $liste, $libelle);
            } catch (\InvalidArgumentException $e) {
                $erreurs[$champ] = $e->getMessage();
            }
        }

        if ($erreurs !== []) {
            throw HttpException::unprocessable(reset($erreurs), $erreurs);
        }
        return $propres;
    }

    private static function appliquer(mixed $valeur, array $regles, string $libelle): mixed
    {
        foreach ($regles as $regle) {
            [$nom, $arg] = array_pad(explode(':', $regle, 2), 2, null);
            switch ($nom) {
                case 'required':
                case 'nullable':
                    break;
                case 'string':
                    if (!is_string($valeur) && !is_int($valeur) && !is_float($valeur)) {
                        throw new \InvalidArgumentException("Le champ « $libelle » est invalide.");
                    }
                    $valeur = (string)$valeur;
                    break;
                case 'max':
                    if (is_string($valeur) && mb_strlen($valeur) > (int)$arg) {
                        throw new \InvalidArgumentException("Le champ « $libelle » ne doit pas dépasser $arg caractères.");
                    }
                    if ((is_int($valeur) || is_float($valeur)) && $valeur > (float)$arg) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être inférieur ou égal à $arg.");
                    }
                    break;
                case 'min':
                    if (is_string($valeur) && mb_strlen($valeur) < (int)$arg) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit contenir au moins $arg caractères.");
                    }
                    if ((is_int($valeur) || is_float($valeur)) && $valeur < (float)$arg) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être supérieur ou égal à $arg.");
                    }
                    break;
                case 'between':
                    [$a, $b] = array_map('floatval', explode(',', (string)$arg));
                    if ((float)$valeur < $a || (float)$valeur > $b) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être compris entre " . self::nombre($a) . ' et ' . self::nombre($b) . '.');
                    }
                    break;
                case 'int':
                    if (is_bool($valeur) || filter_var($valeur, FILTER_VALIDATE_INT) === false) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être un nombre entier.");
                    }
                    $valeur = (int)$valeur;
                    break;
                case 'id':
                    if (is_bool($valeur) || filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                        throw new \InvalidArgumentException("Le champ « $libelle » est invalide.");
                    }
                    $valeur = (int)$valeur;
                    break;
                case 'numeric':
                    if (is_bool($valeur) || !is_numeric(is_string($valeur) ? str_replace(',', '.', $valeur) : $valeur)) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être un nombre.");
                    }
                    $valeur = round((float)(is_string($valeur) ? str_replace(',', '.', $valeur) : $valeur), 2);
                    break;
                case 'bool':
                    $b = filter_var($valeur, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($b === null) {
                        throw new \InvalidArgumentException("Le champ « $libelle » est invalide.");
                    }
                    $valeur = $b;
                    break;
                case 'email':
                    $valeur = mb_strtolower((string)$valeur);
                    if (filter_var($valeur, FILTER_VALIDATE_EMAIL) === false) {
                        throw new \InvalidArgumentException("L'adresse email est invalide.");
                    }
                    break;
                case 'telephone':
                    if (!preg_match('/^[0-9 +().\-]{6,30}$/', (string)$valeur)) {
                        throw new \InvalidArgumentException('Le numéro de téléphone est invalide.');
                    }
                    break;
                case 'url':
                    $ok = filter_var($valeur, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', (string)$valeur);
                    if (!$ok) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être une adresse web (https://…).");
                    }
                    break;
                case 'in':
                    $permis = explode(',', (string)$arg);
                    if (!in_array((string)$valeur, $permis, true)) {
                        throw new \InvalidArgumentException("La valeur du champ « $libelle » n'est pas autorisée.");
                    }
                    $valeur = (string)$valeur;
                    break;
                case 'date':
                    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$valeur);
                    if ($d === false || $d->format('Y-m-d') !== (string)$valeur) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être une date valide (AAAA-MM-JJ).");
                    }
                    break;
                case 'datetime':
                    $v = str_replace('T', ' ', (string)$valeur);
                    $v = preg_replace('/(\.\d+)?(Z|[+\-]\d{2}:?\d{2})$/', '', $v) ?? $v;
                    $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($v, 0, 16));
                    if ($d === false) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être une date et une heure valides.");
                    }
                    $valeur = $d->format('Y-m-d H:i:00');
                    break;
                case 'array':
                    if (!is_array($valeur)) {
                        throw new \InvalidArgumentException("Le champ « $libelle » doit être une liste.");
                    }
                    break;
                default:
                    throw new \LogicException("Règle de validation inconnue : $nom");
            }
        }
        return $valeur;
    }

    private static function nombre(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }

    /** Politique de mot de passe (identique côté Angular). */
    public static function erreurMotDePasse(mixed $mdp): ?string
    {
        if (!is_string($mdp) || strlen($mdp) < 8) {
            return 'Le mot de passe doit contenir au moins 8 caractères.';
        }
        if (strlen($mdp) > 128) {
            return 'Le mot de passe est trop long (128 caractères maximum).';
        }
        if (!preg_match('/[A-Za-z]/', $mdp) || !preg_match('/\d/', $mdp)) {
            return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
        }
        return null;
    }

    public static function exigerMotDePasse(mixed $mdp, mixed $confirmation = null, bool $verifierConfirmation = true): string
    {
        if ($verifierConfirmation && (!is_string($mdp) || !is_string($confirmation) || !hash_equals($mdp, $confirmation))) {
            throw HttpException::unprocessable('Les deux mots de passe ne correspondent pas.', ['confirmation' => 'Les deux mots de passe ne correspondent pas.']);
        }
        if ($err = self::erreurMotDePasse($mdp)) {
            throw HttpException::unprocessable($err, ['password' => $err]);
        }
        return $mdp;
    }
}
