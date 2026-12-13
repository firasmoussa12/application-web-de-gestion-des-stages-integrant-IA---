<?php

// ============================================================
//  CompatibiliteService — calcul des 3 critères d'entrée du MLP.
//
//  Calcul 100 % déterministe en PHP, à partir des informations
//  extraites par Gemini (profil du CV et exigences des sujets) :
//
//   skills_match     : pour chaque compétence exigée par le sujet,
//                      0 si absente du profil, sinon 0,5 + 0,5 × niveau/100 ;
//                      moyenne sur les compétences exigées.
//   experience_match : 0,8 × part des compétences et expériences attendues
//                      retrouvées dans les expériences/projets du CV
//                      + 0,2 × min(1, nombre d'expériences / 2).
//   education_match  : 0,6 × part des domaines de formation attendus retrouvés
//                      dans les formations, le domaine et la filière du stagiaire
//                      + 0,4 × filière (1 si le sujet est réservé à sa filière,
//                      0,5 s'il est ouvert à toutes les filières).
//
//  Toutes les valeurs sont normalisées entre 0 et 1 : ce sont les
//  entrées du réseau de neurones (mlservice). Gemini ne produit
//  aucun de ces nombres.
// ============================================================

declare(strict_types=1);

namespace App\Services;

final class CompatibiliteService
{
    /**
     * @param array $profil  profil validé (competences, experiences, formations, domaine_principal)
     * @param array $sujet   ['competences' => string[], 'experiences_attendues' => string[], 'formations_attendues' => string[]]
     * @param string $filiere nom de la filière du stagiaire
     * @param bool $sujetDeLaFiliere true si le sujet est réservé à la filière du stagiaire
     * @return array{skills_match: float, experience_match: float, education_match: float, communes: string[], manquantes: string[]}
     */
    public static function criteres(array $profil, array $sujet, string $filiere, bool $sujetDeLaFiliere): array
    {
        // ---------- 1. Compétences ----------
        $exigences = array_values(array_unique(array_filter(array_map('strval', $sujet['competences'] ?? []))));
        $communes = [];
        $manquantes = [];
        $total = 0.0;
        foreach ($exigences as $exigence) {
            $niveau = self::niveauDans($profil['competences'] ?? [], $exigence);
            if ($niveau === null) {
                $manquantes[] = $exigence;
            } else {
                $communes[] = $exigence;
                $total += 0.5 + 0.5 * $niveau / 100;
            }
        }
        $skills = $exigences === [] ? 0.0 : $total / count($exigences);

        // ---------- 2. Expériences ----------
        $texteExp = self::normaliser(implode(' ', array_map(
            fn($e) => ($e['intitule'] ?? '') . ' ' . ($e['organisation'] ?? '') . ' ' . ($e['description'] ?? ''),
            $profil['experiences'] ?? []
        )));
        $termesExp = self::uniques(array_merge($exigences, $sujet['experiences_attendues'] ?? []));
        $pertinence = $termesExp === [] ? 0.0 : count(array_filter($termesExp, fn($t) => self::contient($texteExp, $t))) / count($termesExp);
        $volume = min(1.0, count($profil['experiences'] ?? []) / 2);
        $experience = 0.8 * $pertinence + 0.2 * $volume;

        // ---------- 3. Formation ----------
        $texteForm = self::normaliser(implode(' ', array_map(
            fn($f) => ($f['diplome'] ?? '') . ' ' . ($f['etablissement'] ?? ''),
            $profil['formations'] ?? []
        )) . ' ' . ($profil['domaine_principal'] ?? '') . ' ' . $filiere);
        $termesForm = self::uniques($sujet['formations_attendues'] ?? []);
        $scoreFiliere = $sujetDeLaFiliere ? 1.0 : 0.5;
        if ($termesForm === []) {
            $formation = $scoreFiliere;
        } else {
            $part = count(array_filter($termesForm, fn($t) => self::contient($texteForm, $t))) / count($termesForm);
            $formation = 0.6 * $part + 0.4 * $scoreFiliere;
        }

        return [
            'skills_match' => self::arrondir($skills),
            'experience_match' => self::arrondir($experience),
            'education_match' => self::arrondir($formation),
            'communes' => $communes,
            'manquantes' => $manquantes,
        ];
    }

    /** Niveau (0-100) de la compétence du profil correspondant à $exigence, ou null si absente. */
    public static function niveauDans(array $competences, string $exigence): ?int
    {
        $k = RecommandationService::cle($exigence);
        if ($k === '') {
            return null;
        }
        $meilleur = null;
        foreach ($competences as $c) {
            $pk = RecommandationService::cle((string)($c['nom'] ?? ''));
            if ($pk === '') {
                continue;
            }
            // Égalité, ou inclusion pour les noms assez longs (« Angular » ⊂ « Angular 17 »)
            if ($pk === $k || (mb_strlen($k) >= 4 && mb_strlen($pk) >= 4 && (str_contains($pk, $k) || str_contains($k, $pk)))) {
                $meilleur = max($meilleur ?? 0, (int)($c['niveau'] ?? 0));
            }
        }
        return $meilleur;
    }

    /** Le terme figure-t-il dans le texte normalisé (mot entier, ou sous-chaîne pour les termes de 4 caractères et plus) ? */
    private static function contient(string $texte, string $terme): bool
    {
        $t = RecommandationService::cle($terme, true);
        if ($t === '' || $texte === '') {
            return false;
        }
        return str_contains(' ' . $texte . ' ', ' ' . $t . ' ') || (mb_strlen($t) >= 4 && str_contains($texte, $t));
    }

    private static function normaliser(string $texte): string
    {
        return RecommandationService::cle($texte, true);
    }

    private static function uniques(array $termes): array
    {
        $res = [];
        foreach ($termes as $t) {
            $t = trim((string)$t);
            $k = RecommandationService::cle($t);
            if ($k !== '' && !isset($res[$k])) {
                $res[$k] = $t;
            }
        }
        return array_values($res);
    }

    private static function arrondir(float $v): float
    {
        return round(max(0.0, min(1.0, $v)), 4);
    }
}
