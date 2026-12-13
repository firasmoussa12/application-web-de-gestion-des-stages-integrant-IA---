<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Générateur PDF minimal (PDF 1.4, polices standard Helvetica / Helvetica-Bold,
 * encodage WinAnsi pour les accents français). Aucune dépendance externe.
 * Coordonnées en points, origine en HAUT à gauche (converties en interne).
 */
final class PdfDocument
{
    public const LARGEUR = 595.28;
    public const HAUTEUR = 841.89;

    private const L_REG = [32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    private const L_GRAS = [32 => 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    /** @var string[] flux de contenu de chaque page */
    private array $pages = [];
    private int $courante = -1;

    public function __construct(private string $titre = 'Document')
    {
        $this->nouvellePage();
    }

    public function nouvellePage(): void
    {
        $this->pages[] = '';
        $this->courante = count($this->pages) - 1;
    }

    private function ajouter(string $op): void
    {
        $this->pages[$this->courante] .= $op . "\n";
    }

    private static function c(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }

    private static function couleur(string $hex): string
    {
        $hex = ltrim($hex, '#');
        return implode(' ', array_map(fn($i) => self::c(hexdec(substr($hex, $i, 2)) / 255), [0, 2, 4]));
    }

    /** Conversion UTF-8 -> WinAnsi + échappement PDF. */
    private static function encoder(string $texte): string
    {
        $t = str_replace(['’', '‘', '“', '”', '–', '—', '…', "\u{00A0}"], ["'", "'", '"', '"', '-', '-', '...', ' '], $texte);
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $t);
        $t = $conv !== false ? $conv : preg_replace('/[^\x20-\x7E]/', '?', $t);
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], (string)$t);
    }

    public static function largeurTexte(string $texte, float $taille, bool $gras = false): float
    {
        $table = $gras ? self::L_GRAS : self::L_REG;
        $base = @iconv('UTF-8', 'ASCII//TRANSLIT', $texte);
        $base = $base !== false ? $base : $texte;
        $total = 0;
        foreach (str_split($base) as $ch) {
            $total += $table[ord($ch)] ?? 556;
        }
        return $total * $taille / 1000;
    }

    public function texte(float $x, float $y, string $texte, float $taille = 10, bool $gras = false, string $couleur = '#0f172a'): void
    {
        $this->ajouter(sprintf(
            'BT %s rg /%s %s Tf %s %s Td (%s) Tj ET',
            self::couleur($couleur),
            $gras ? 'F2' : 'F1',
            self::c($taille),
            self::c($x),
            self::c(self::HAUTEUR - $y),
            self::encoder($texte)
        ));
    }

    public function texteDroite(float $xDroite, float $y, string $texte, float $taille = 10, bool $gras = false, string $couleur = '#0f172a'): void
    {
        $this->texte($xDroite - self::largeurTexte($texte, $taille, $gras), $y, $texte, $taille, $gras, $couleur);
    }

    /** Paragraphe avec retour à la ligne automatique ; renvoie la nouvelle ordonnée. */
    public function paragraphe(float $x, float $y, float $largeur, string $texte, float $taille = 10, float $interligne = 1.45, bool $gras = false, string $couleur = '#334155'): float
    {
        foreach (preg_split('/\R/u', $texte) ?: [] as $ligneSource) {
            $ligne = '';
            foreach (preg_split('/\s+/u', trim($ligneSource)) ?: [] as $mot) {
                $essai = $ligne === '' ? $mot : $ligne . ' ' . $mot;
                if ($ligne !== '' && self::largeurTexte($essai, $taille, $gras) > $largeur) {
                    $y = $this->sautSiBesoin($y, $taille * $interligne);
                    $this->texte($x, $y, $ligne, $taille, $gras, $couleur);
                    $y += $taille * $interligne;
                    $ligne = $mot;
                } else {
                    $ligne = $essai;
                }
            }
            $y = $this->sautSiBesoin($y, $taille * $interligne);
            $this->texte($x, $y, $ligne, $taille, $gras, $couleur);
            $y += $taille * $interligne;
        }
        return $y;
    }

    /** Nouvelle page si le contenu dépasse la marge basse ; renvoie l'ordonnée à utiliser. */
    public function sautSiBesoin(float $y, float $hauteur, float $margeBasse = 60, float $hautPage = 60): float
    {
        if ($y + $hauteur > self::HAUTEUR - $margeBasse) {
            $this->nouvellePage();
            return $hautPage;
        }
        return $y;
    }

    public function rectangle(float $x, float $y, float $l, float $h, ?string $remplissage = null, ?string $contour = null, float $epaisseur = 0.8): void
    {
        $ops = [];
        if ($remplissage) {
            $ops[] = self::couleur($remplissage) . ' rg';
        }
        if ($contour) {
            $ops[] = self::couleur($contour) . ' RG ' . self::c($epaisseur) . ' w';
        }
        $ops[] = sprintf('%s %s %s %s re %s', self::c($x), self::c(self::HAUTEUR - $y - $h), self::c($l), self::c($h), $remplissage && $contour ? 'B' : ($remplissage ? 'f' : 'S'));
        $this->ajouter(implode(' ', $ops));
    }

    public function ligne(float $x1, float $y1, float $x2, float $y2, string $couleur = '#e2e8f0', float $epaisseur = 0.8): void
    {
        $this->ajouter(sprintf('%s RG %s w %s %s m %s %s l S', self::couleur($couleur), self::c($epaisseur), self::c($x1), self::c(self::HAUTEUR - $y1), self::c($x2), self::c(self::HAUTEUR - $y2)));
    }

    public function nbPages(): int
    {
        return count($this->pages);
    }

    /** Pied de page numéroté sur toutes les pages. */
    public function piedDePage(string $texte): void
    {
        $n = count($this->pages);
        foreach (array_keys($this->pages) as $i) {
            $this->courante = $i;
            $this->ligne(40, self::HAUTEUR - 42, self::LARGEUR - 40, self::HAUTEUR - 42);
            $this->texte(40, self::HAUTEUR - 28, $texte, 8, false, '#64748b');
            $this->texteDroite(self::LARGEUR - 40, self::HAUTEUR - 28, 'Page ' . ($i + 1) . ' / ' . $n, 8, false, '#64748b');
        }
    }

    public function generer(): string
    {
        $objets = [];
        $objets[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objets[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objets[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objets[5] = '<< /Title (' . self::encoder($this->titre) . ') /Producer (Gestion des stages) /CreationDate (D:' . date('YmdHis') . ') >>';
        $kids = [];
        $num = 6;
        foreach ($this->pages as $contenu) {
            $flux = gzcompress($contenu);
            $objets[$num] = "<< /Length " . strlen($flux) . " /Filter /FlateDecode >>\nstream\n" . $flux . "\nendstream";
            $objets[$num + 1] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::c(self::LARGEUR), self::c(self::HAUTEUR), $num
            );
            $kids[] = ($num + 1) . ' 0 R';
            $num += 2;
        }
        $objets[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objets);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objets as $n => $corps) {
            $offsets[$n] = strlen($pdf);
            $pdf .= "$n 0 obj\n$corps\nendobj\n";
        }
        $xref = strlen($pdf);
        $total = max(array_keys($objets)) + 1;
        $pdf .= "xref\n0 $total\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $total /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
