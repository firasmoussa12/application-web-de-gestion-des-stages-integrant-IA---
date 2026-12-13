<?php

declare(strict_types=1);

namespace App\Support;

/** Découpe un script SQL en requêtes (respecte chaînes, identifiants et commentaires « -- »). */
final class SqlSplitter
{
    public static function decouper(string $sql): array
    {
        $requetes = [];
        $courante = '';
        $guillemet = null;
        $n = strlen($sql);
        for ($i = 0; $i < $n; $i++) {
            $ch = $sql[$i];
            if ($guillemet === null && $ch === '-' && ($sql[$i + 1] ?? '') === '-') {
                $fin = strpos($sql, "\n", $i);
                $i = $fin === false ? $n : $fin;
                $courante .= "\n";
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                if ($guillemet === null) {
                    $guillemet = $ch;
                } elseif ($guillemet === $ch) {
                    if (($sql[$i + 1] ?? '') === $ch) {
                        $courante .= $ch . $ch;
                        $i++;
                        continue;
                    }
                    $guillemet = null;
                }
            }
            if ($ch === ';' && $guillemet === null) {
                if (trim($courante) !== '') {
                    $requetes[] = trim($courante);
                }
                $courante = '';
                continue;
            }
            $courante .= $ch;
        }
        if (trim($courante) !== '') {
            $requetes[] = trim($courante);
        }
        return $requetes;
    }
}
