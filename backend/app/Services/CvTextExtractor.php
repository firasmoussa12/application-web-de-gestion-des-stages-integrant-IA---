<?php
// ============================================================
//  lib/CvTextExtractor.php — extraction du texte d'un CV
//  - PDF  : bibliothèque smalot/pdfparser (dossier vendor/)
//  - DOCX : lecture directe de word/document.xml (ZipArchive)
//  - DOC  : ancien format binaire Word, non pris en charge
//  Le texte est normalisé ; masquerCoordonnees() retire emails et
//  téléphones.
//  Utilisée par RecommandationService avant l'envoi à Gemini :
//  seul le texte ANONYMISÉ du CV (anonymiser()) quitte le serveur.
// ============================================================

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use RuntimeException;
use ZipArchive;


final class CvTextExtractor
{
    public const LONGUEUR_MAX = 30000;   // caractères conservés au maximum
    public const LONGUEUR_MIN = 150;     // en dessous : texte jugé inexploitable

    /**
     * @return array{texte: string, format: string}
     * @throws CvIllisibleException
     */
    public static function extraire(string $chemin): array
    {
        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));

        switch ($extension) {
            case 'pdf':
                $texte = self::extrairePdf($chemin);
                break;
            case 'docx':
                $texte = self::extraireDocx($chemin);
                break;
            case 'doc':
                throw new CvIllisibleException(
                    "Le format Word 97-2003 (.doc) ne peut pas être lu automatiquement. Déposez votre CV en PDF ou en DOCX pour lancer l'analyse."
                );
            default:
                throw new CvIllisibleException('Format de CV non pris en charge (PDF ou DOCX uniquement).');
        }

        return ['texte' => self::normaliser($texte), 'format' => $extension];
    }

    private static function extrairePdf(string $chemin): string
    {
        if (!class_exists(\Smalot\PdfParser\Parser::class)) {
            throw new RuntimeException('Bibliothèque smalot/pdfparser absente (composer install).');
        }

        try {
            $config = new \Smalot\PdfParser\Config();
            $config->setRetainImageContent(false);       // on ignore les images (mémoire)
            $config->setDecodeMemoryLimit(32 * 1024 * 1024);
            $parser = new \Smalot\PdfParser\Parser([], $config);
            $pdf = $parser->parseFile($chemin);

            $pages = $pdf->getPages();
            $morceaux = [];
            foreach (array_slice($pages, 0, 10) as $page) { // un CV dépasse rarement 10 pages
                $morceaux[] = $page->getText();
            }
            return implode("\n", $morceaux);
        } catch (\Throwable $e) {
            // PDF chiffré, corrompu ou atypique : texte vide (le CV sera jugé illisible)
            Logger::erreur('Extraction PDF impossible : ' . $e->getMessage());
            return '';
        }
    }

    private static function extraireDocx(string $chemin): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException("L'extension PHP zip est requise pour lire les fichiers DOCX.");
        }
        $zip = new ZipArchive();
        if ($zip->open($chemin, ZipArchive::RDONLY) !== true) {
            throw new CvIllisibleException('Le fichier DOCX est illisible ou corrompu.');
        }
        $stat = $zip->statName('word/document.xml');
        if ($stat === false || $stat['size'] > 20 * 1024 * 1024) {
            $zip->close();
            throw new CvIllisibleException('Le fichier DOCX ne contient pas de texte exploitable.');
        }
        $xml = (string)$zip->getFromName('word/document.xml');
        $zip->close();

        // Fins de paragraphes, tabulations et sauts de ligne Word → texte brut.
        // Traitement par expressions régulières : aucun parseur XML, donc pas de risque XXE.
        $xml = preg_replace('#</w:p>#', "\n", $xml) ?? '';
        $xml = preg_replace('#<w:(tab|br|cr)\b[^>]*/>#', ' ', $xml) ?? '';
        $texte = strip_tags($xml);
        return html_entity_decode($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function normaliser(string $texte): string
    {
        if (!mb_check_encoding($texte, 'UTF-8')) {
            $texte = mb_convert_encoding($texte, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }
        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $texte) ?? '';
        $texte = preg_replace('/[ \t\x{00A0}]+/u', ' ', $texte) ?? '';
        $texte = preg_replace('/\s*\n\s*/u', "\n", $texte) ?? '';
        $texte = preg_replace('/\n{3,}/', "\n\n", $texte) ?? '';
        $texte = trim($texte);
        if (mb_strlen($texte) > self::LONGUEUR_MAX) {
            $texte = mb_substr($texte, 0, self::LONGUEUR_MAX);
        }
        return $texte;
    }

    /** Masque les emails et numéros de téléphone (inutiles pour l'analyse des compétences). */
    public static function masquerCoordonnees(string $texte): string
    {
        $texte = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email masqué]', $texte) ?? $texte;

        return preg_replace_callback('/\+?\(?\d[\d\s.\-()\/]{6,}\d/', function (array $m): string {
            $chiffres = preg_replace('/\D/', '', $m[0]) ?? '';
            $brut = trim($m[0], " ()\t\n");
            // Plages d'années (« 2019 - 2023 ») et dates : conservées
            if (preg_match('/^(19|20)\d{2}\s*[-–\/]\s*(19|20)\d{2}$/u', $brut)
                || preg_match('/^\d{1,2}[\/.\-]\d{1,2}[\/.\-](19|20)\d{2}$/', $brut)
                || preg_match('/^((19|20)\d{2}[\s\-\/]*){2,}$/', $brut)) {
                return $m[0];
            }
            return strlen($chiffres) >= 8 ? '[téléphone masqué]' : $m[0];
        }, $texte) ?? $texte;
    }

    /**
     * Protection des données personnelles avant transmission à Gemini :
     * emails, téléphones, adresses web/profils, nom et prénom du stagiaire,
     * dates de naissance, numéros d'identité et adresses postales repérables
     * sont remplacés par des marqueurs. Les compétences, expériences et
     * formations restent lisibles.
     */
    public static function anonymiser(string $texte, string $prenom = '', string $nom = ''): string
    {
        $t = self::masquerCoordonnees($texte);
        $t = preg_replace('#\b(?:https?://|www\.)\S+#iu', '[lien masqué]', $t) ?? $t;
        $t = preg_replace('#\b(?:linkedin|github|gitlab|facebook|instagram|twitter|x)\.com/\S*#iu', '[lien masqué]', $t) ?? $t;
        // Date / lieu de naissance, état civil
        $t = preg_replace('/\b(n[ée]e?\s+le|date\s+de\s+naissance|birth\s*date|lieu\s+de\s+naissance)\b[^\n]{0,40}/iu', '[naissance masquée]', $t) ?? $t;
        $t = preg_replace('/\b(situation\s+familiale|nationalit[ée]|c\.?i\.?n\.?|passeport)\b[^\n]{0,40}/iu', '[information personnelle masquée]', $t) ?? $t;
        // Adresse postale (« 12 rue …, Sfax 3000 »)
        $t = preg_replace('/\b\d{1,4}\s*,?\s*(rue|avenue|av\.|bd|boulevard|route|impasse|cité|lot)\b[^\n]{0,60}/iu', '[adresse masquée]', $t) ?? $t;
        $t = preg_replace('/\badresse\s*:?[^\n]{0,80}/iu', '[adresse masquée]', $t) ?? $t;
        // Nom et prénom du stagiaire
        foreach ([$prenom, $nom] as $mot) {
            foreach (preg_split('/[\s\-]+/u', trim($mot)) ?: [] as $partie) {
                if (mb_strlen($partie) >= 3) {
                    $t = preg_replace('/\b' . preg_quote($partie, '/') . '\b/iu', '[nom masqué]', $t) ?? $t;
                }
            }
        }
        return $t;
    }
}
