<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Response;

/**
 * Dépôt et lecture sécurisés des fichiers privés (CV, livrables, pièces jointes).
 *
 * Contrôles au dépôt : erreur d'upload, taille, extension autorisée, type MIME
 * réel (finfo), signature binaire (magic bytes), structure DOCX/ZIP (bombe de
 * décompression), nom de stockage aléatoire (jamais le nom fourni).
 * Lecture : nom strictement filtré + realpath dans le dossier privé
 * (protection contre les traversées de répertoires).
 */
final class FileService
{
    public const TYPES = [
        'pdf'  => ['mimes' => ['application/pdf'], 'signature' => '%PDF-', 'content_type' => 'application/pdf'],
        'docx' => ['mimes' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'], 'signature' => "PK\x03\x04", 'content_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'doc'  => ['mimes' => ['application/msword', 'application/x-ole-storage', 'application/vnd.ms-office', 'application/CDFV2', 'application/octet-stream'], 'signature' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 'content_type' => 'application/msword'],
        'zip'  => ['mimes' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'], 'signature' => "PK\x03\x04", 'content_type' => 'application/zip'],
        'png'  => ['mimes' => ['image/png'], 'signature' => "\x89PNG\r\n\x1A\n", 'content_type' => 'image/png'],
        'jpg'  => ['mimes' => ['image/jpeg'], 'signature' => "\xFF\xD8\xFF", 'content_type' => 'image/jpeg'],
        'jpeg' => ['mimes' => ['image/jpeg'], 'signature' => "\xFF\xD8\xFF", 'content_type' => 'image/jpeg'],
    ];

    /** Préfixe conservé en base pour la compatibilité (« uploads/<fichier> »). */
    public const PREFIXE = 'uploads';

    private string $dossier;
    /** @var string[] anciens emplacements lus en repli (backend/uploads) */
    private array $dossiersHistoriques;

    public function __construct()
    {
        $this->dossier = rtrim((string)Config::get('app.upload_dir'), '/');
        $this->dossiersHistoriques = array_filter((array)Config::get('app.legacy_upload_dirs', []), 'is_dir');
        if (!is_dir($this->dossier)) {
            @mkdir($this->dossier, 0750, true);
        }
    }

    /** Message lisible si la requête dépasse post_max_size (PHP vide alors $_POST et $_FILES). */
    public static function verifierTailleRequete(): void
    {
        $multipart = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') !== false;
        if ($multipart && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new HttpException(413, 'Le fichier dépasse la taille maximale autorisée par le serveur (post_max_size dans php.ini).');
        }
    }

    /**
     * Valide puis enregistre un fichier téléversé.
     * @return array{chemin: string, nomOriginal: string, taille: int, extension: string}
     */
    public function enregistrer(?array $fichier, string $prefixe, int $proprietaireId, array $extensions, int $maxMo): array
    {
        if ($fichier === null || !isset($fichier['error'])) {
            throw HttpException::badRequest("Aucun fichier valide n'a été reçu.");
        }
        if (is_array($fichier['error'])) {
            throw HttpException::badRequest('Un seul fichier est accepté.');
        }
        if (in_array($fichier['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new HttpException(413, "Le fichier dépasse la taille maximale autorisée ($maxMo Mo).");
        }
        if ($fichier['error'] !== UPLOAD_ERR_OK || !$this->estTeleverse((string)$fichier['tmp_name'])) {
            throw HttpException::badRequest("Aucun fichier valide n'a été reçu.");
        }
        $taille = (int)$fichier['size'];
        if ($taille <= 0) {
            throw HttpException::badRequest('Le fichier est vide.');
        }
        if ($taille > $maxMo * 1024 * 1024) {
            throw new HttpException(413, "Le fichier dépasse la taille maximale autorisée ($maxMo Mo).");
        }

        $nomOriginal = self::nomPropre((string)$fichier['name']);
        $extension = strtolower(pathinfo($nomOriginal, PATHINFO_EXTENSION));
        if (!in_array($extension, $extensions, true) || !isset(self::TYPES[$extension])) {
            throw HttpException::unprocessable('Format non accepté. Formats autorisés : ' . strtoupper(implode(', ', $extensions)) . '.');
        }

        $tmp = (string)$fichier['tmp_name'];
        if (!function_exists('finfo_open')) {
            throw new HttpException(500, 'Vérification des fichiers indisponible sur le serveur (extension fileinfo).');
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string)finfo_file($finfo, $tmp);
        finfo_close($finfo);
        if (!in_array($mime, self::TYPES[$extension]['mimes'], true)) {
            throw HttpException::unprocessable("Le contenu du fichier ne correspond pas à son extension (.$extension).");
        }
        $signature = self::TYPES[$extension]['signature'];
        $debut = (string)file_get_contents($tmp, false, null, 0, 16);
        if (strncmp($debut, $signature, strlen($signature)) !== 0) {
            throw HttpException::unprocessable("Le fichier .$extension est invalide ou corrompu.");
        }
        if ($extension === 'docx' || $extension === 'zip') {
            $this->verifierArchive($tmp, $extension);
        }

        $nom = $prefixe . '_' . $proprietaireId . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $this->dossier . '/' . $nom;
        if (!$this->deplacer($tmp, $destination)) {
            throw new HttpException(500, "L'enregistrement du fichier a échoué.");
        }
        @chmod($destination, 0640);

        return ['chemin' => self::PREFIXE . '/' . $nom, 'nomOriginal' => $nomOriginal, 'taille' => $taille, 'extension' => $extension];
    }

    /** En mode test (CLI), les fichiers ne proviennent pas d'un vrai upload HTTP. */
    private function estTeleverse(string $tmp): bool
    {
        return is_uploaded_file($tmp) || (PHP_SAPI === 'cli' && Config::get('app.env') === 'test' && is_file($tmp));
    }

    private function deplacer(string $source, string $destination): bool
    {
        if (is_uploaded_file($source)) {
            return move_uploaded_file($source, $destination);
        }
        return PHP_SAPI === 'cli' && Config::get('app.env') === 'test' && copy($source, $destination);
    }

    private function verifierArchive(string $chemin, string $extension): void
    {
        if (!class_exists('ZipArchive')) {
            return; // la signature a déjà été vérifiée
        }
        $zip = new \ZipArchive();
        if ($zip->open($chemin, \ZipArchive::RDONLY) !== true) {
            throw HttpException::unprocessable("L'archive est invalide ou corrompue.");
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int)($zip->statIndex($i)['size'] ?? 0);
        }
        $limite = $extension === 'docx' ? 60 * 1024 * 1024 : 500 * 1024 * 1024;
        $docxInvalide = $extension === 'docx' && $zip->locateName('word/document.xml') === false;
        $zip->close();
        if ($total > $limite) {
            throw HttpException::unprocessable("L'archive est trop volumineuse une fois décompressée.");
        }
        if ($docxInvalide) {
            throw HttpException::unprocessable("Le fichier n'est pas un document Word (.docx) valide.");
        }
    }

    /** Chemin absolu sûr d'un fichier enregistré, ou null. */
    public function resoudre(?string $cheminRelatif): ?string
    {
        if ($cheminRelatif === null || $cheminRelatif === '') {
            return null;
        }
        $nom = basename($cheminRelatif);
        if (!preg_match('/^[A-Za-z0-9_\-]+\.(pdf|docx|doc|zip|png|jpe?g)$/', $nom)) {
            return null;
        }
        foreach ([$this->dossier, ...$this->dossiersHistoriques] as $dossier) {
            $reel = realpath($dossier . '/' . $nom);
            $base = realpath($dossier);
            if ($reel !== false && $base !== false && str_starts_with($reel, $base . DIRECTORY_SEPARATOR) && is_file($reel)) {
                return $reel;
            }
        }
        return null;
    }

    public function supprimer(?string $cheminRelatif): void
    {
        $chemin = $this->resoudre($cheminRelatif);
        if ($chemin !== null) {
            @unlink($chemin);
        }
    }

    /** Réponse de téléchargement (le contrôle d'accès est fait AVANT par le contrôleur). */
    public function reponse(?string $cheminRelatif, string $nomSouhaite, bool $inlineSiPdf = true): Response
    {
        $chemin = $this->resoudre($cheminRelatif);
        if ($chemin === null) {
            throw HttpException::notFound('Fichier introuvable.');
        }
        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        $base = preg_replace('/[^A-Za-z0-9_\-]+/', '_', pathinfo($nomSouhaite, PATHINFO_FILENAME)) ?: 'fichier';
        $type = self::TYPES[$extension]['content_type'] ?? 'application/octet-stream';
        return Response::fichier($chemin, trim($base, '_') . '.' . $extension, $type, $inlineSiPdf && $extension === 'pdf');
    }

    /** Nom d'origine nettoyé (affichage uniquement, jamais utilisé comme chemin). */
    public static function nomPropre(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', $nom) ?? 'fichier';
        return mb_substr($nom, 0, 200) ?: 'fichier';
    }
}
