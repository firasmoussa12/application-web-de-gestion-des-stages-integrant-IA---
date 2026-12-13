<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Encadreur;
use App\Models\Evaluation;
use App\Models\Stagiaire;
use App\Models\Sujet;
use App\Support\PdfDocument;

/** Calcul de la note globale et export PDF de la fiche d'évaluation. */
final class EvaluationService
{
    /** Note globale /20 = moyenne des 8 critères, arrondie au centième. */
    public static function noteGlobale(array $notesParColonne): float
    {
        $valeurs = array_map('floatval', array_intersect_key($notesParColonne, Evaluation::CRITERES));
        if (count($valeurs) !== count(Evaluation::CRITERES)) {
            throw new \InvalidArgumentException('Tous les critères doivent être notés.');
        }
        return round(array_sum($valeurs) / count($valeurs), 2);
    }

    public static function mention(float $note): string
    {
        return match (true) {
            $note >= 16 => 'Très bien',
            $note >= 14 => 'Bien',
            $note >= 12 => 'Assez bien',
            $note >= 10 => 'Passable',
            default => 'Insuffisant',
        };
    }

    private static function nombre(float $n): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
    }

    private static function dateFr(?string $date): string
    {
        return $date ? date('d/m/Y', strtotime($date)) : '—';
    }

    public function pdf(array $evaluation): string
    {
        $s = Stagiaire::detail($evaluation['stagiaireId']) ?? [];
        $sujets = Sujet::deStagiaire($evaluation['stagiaireId']);
        $sujet = $sujets[0]['titre'] ?? 'Non attribué';
        $encadreur = $evaluation['encadreurId'] ? Encadreur::nomComplet($evaluation['encadreurId']) : 'Administration';

        $pdf = new PdfDocument("Fiche d'évaluation — " . ($evaluation['stagiaireNom'] ?? ''));
        $m = 40;
        $largeur = PdfDocument::LARGEUR - 2 * $m;

        // En-tête
        $pdf->rectangle(0, 0, PdfDocument::LARGEUR, 92, '#0f172a');
        $pdf->texte($m, 38, "FICHE D'ÉVALUATION DE STAGE", 17, true, '#ffffff');
        $pdf->texte($m, 60, 'Plateforme de gestion et de suivi des stages', 10, false, '#a8b3c7');
        $pdf->texteDroite(PdfDocument::LARGEUR - $m, 38, $evaluation['type'] === 'finale' ? 'Évaluation finale' : 'Évaluation intermédiaire', 11, true, '#93b4ff');
        $pdf->texteDroite(PdfDocument::LARGEUR - $m, 60, 'Établie le ' . self::dateFr($evaluation['creeLe']), 9, false, '#a8b3c7');

        // Informations
        $y = 120;
        $infos = [
            ['Stagiaire', ($s['prenom'] ?? '') . ' ' . ($s['nom'] ?? ''), 'Encadreur', $encadreur],
            ['Filière', trim(($s['filiere_nom'] ?? '') . ' — ' . ($s['filiere_niveau'] ?? ''), ' —'), 'Email', $s['email'] ?? ''],
            ['Période', self::dateFr($s['date_debut_stage'] ?? null) . ' au ' . self::dateFr($s['date_fin_stage'] ?? null), 'Statut', $evaluation['publiee'] ? 'Publiée' : 'Brouillon'],
        ];
        $pdf->rectangle($m, $y - 14, $largeur, 86, '#f8fafc', '#e2e8f0');
        foreach ($infos as $i => [$l1, $v1, $l2, $v2]) {
            $ly = $y + 6 + $i * 24;
            $pdf->texte($m + 14, $ly, mb_strtoupper($l1), 7.5, true, '#64748b');
            $pdf->texte($m + 92, $ly, $v1, 10, false, '#0f172a');
            $pdf->texte($m + 290, $ly, mb_strtoupper($l2), 7.5, true, '#64748b');
            $pdf->texte($m + 360, $ly, $v2, 10, false, '#0f172a');
        }
        $y += 92;
        $pdf->texte($m, $y, 'SUJET', 7.5, true, '#64748b');
        $y = $pdf->paragraphe($m + 50, $y, $largeur - 50, $sujet, 10, 1.4, true, '#0f172a') + 10;

        // Tableau des critères
        $pdf->texte($m, $y + 4, 'Évaluation par critère', 12, true);
        $y += 18;
        $pdf->rectangle($m, $y, $largeur, 22, '#eff4ff');
        $pdf->texte($m + 12, $y + 15, 'Critère', 9, true, '#1d4ed8');
        $pdf->texte($m + 300, $y + 15, 'Appréciation', 9, true, '#1d4ed8');
        $pdf->texteDroite($m + $largeur - 12, $y + 15, 'Note / 20', 9, true, '#1d4ed8');
        $y += 22;
        foreach (Evaluation::CRITERES as $col => $libelle) {
            $note = (float)$evaluation['criteres'][Evaluation::cleApi($col)];
            $pdf->texte($m + 12, $y + 17, $libelle, 10);
            $pdf->rectangle($m + 300, $y + 9, 120, 8, '#e2e8f0');
            $couleur = $note >= 14 ? '#079455' : ($note >= 10 ? '#2563eb' : '#d92d20');
            $pdf->rectangle($m + 300, $y + 9, 120 * max(0, min(20, $note)) / 20, 8, $couleur);
            $pdf->texteDroite($m + $largeur - 12, $y + 17, self::nombre($note), 10, true);
            $pdf->ligne($m, $y + 26, $m + $largeur, $y + 26);
            $y += 26;
        }

        // Note globale
        $y += 14;
        $pdf->rectangle($m, $y, $largeur, 54, '#0f172a');
        $pdf->texte($m + 16, $y + 22, 'NOTE GLOBALE', 9, true, '#a8b3c7');
        $pdf->texte($m + 16, $y + 40, 'Moyenne des huit critères — mention : ' . self::mention((float)$evaluation['noteGlobale']), 9, false, '#cbd5e1');
        $pdf->texteDroite($m + $largeur - 16, $y + 37, self::nombre((float)$evaluation['noteGlobale']) . ' / 20', 22, true, '#ffffff');
        $y += 78;

        // Appréciation et recommandations
        foreach ([['Appréciation générale', $evaluation['appreciation']], ['Recommandations', $evaluation['recommandations'] ?: '—']] as [$titre, $texte]) {
            $y = $pdf->sautSiBesoin($y, 50);
            $pdf->texte($m, $y, $titre, 12, true);
            $y = $pdf->paragraphe($m, $y + 18, $largeur, (string)$texte, 10) + 12;
        }

        // Signatures
        $y = $pdf->sautSiBesoin($y, 90);
        $y += 10;
        $pdf->texte($m, $y, "Signature de l'encadreur", 9, true, '#64748b');
        $pdf->texte($m + 290, $y, 'Signature du stagiaire', 9, true, '#64748b');
        $pdf->rectangle($m, $y + 8, 220, 56, null, '#cbd5e1');
        $pdf->rectangle($m + 290, $y + 8, 220, 56, null, '#cbd5e1');

        $pdf->piedDePage('Fiche générée le ' . date('d/m/Y à H:i') . ' — document confidentiel');
        return $pdf->generer();
    }
}
