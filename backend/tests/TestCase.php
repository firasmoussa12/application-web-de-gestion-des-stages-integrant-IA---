<?php

declare(strict_types=1);

namespace Tests;

/** Mini-framework d'assertions (aucune dépendance) avec bilan lisible. */
final class TestCase
{
    private int $ok = 0;
    private array $echecs = [];
    private int $ignores = 0;
    private string $section = '';

    public function section(string $titre): void
    {
        $this->section = $titre;
        echo "\n\033[1m■ $titre\033[0m\n";
    }

    public function verifier(bool $condition, string $libelle, string $detail = ''): bool
    {
        if ($condition) {
            $this->ok++;
            echo "  \033[32m✓\033[0m $libelle\n";
        } else {
            $this->echecs[] = "[{$this->section}] $libelle" . ($detail !== '' ? " — $detail" : '');
            echo "  \033[31m✗ $libelle\033[0m" . ($detail !== '' ? "\n      $detail" : '') . "\n";
        }
        return $condition;
    }

    public function egal(mixed $attendu, mixed $obtenu, string $libelle): bool
    {
        return $this->verifier($attendu === $obtenu, $libelle, 'attendu ' . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE));
    }

    public function ignorer(string $raison): void
    {
        $this->ignores++;
        echo "  \033[33m○ ignoré : $raison\033[0m\n";
    }

    public function bilan(): int
    {
        $total = $this->ok + count($this->echecs);
        echo "\n\033[1m" . str_repeat('─', 60) . "\033[0m\n";
        echo "Résultat : {$this->ok}/$total assertions réussies" . ($this->ignores ? ", {$this->ignores} ignorée(s)" : '') . "\n";
        foreach ($this->echecs as $e) {
            echo "  \033[31m✗\033[0m $e\n";
        }
        return $this->echecs === [] ? 0 : 1;
    }
}
