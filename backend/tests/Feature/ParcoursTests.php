<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\PdfDocument;
use PDO;
use Tests\HttpClient;
use Tests\TestCase;

/**
 * Parcours de bout en bout sur l'API réelle (serveur PHP + MySQL de test).
 * Chaque utilisateur a sa propre session (cookie) et son jeton CSRF.
 */
final class ParcoursTests
{
    private string $pdf;
    private string $zip;
    private string $fauxPdf;

    private string $cv;

    public function __construct(private TestCase $t, private string $api, private PDO $pdo, private string $uploads,
                                private string $modeGemini = '', private string $logGemini = '',
                                private string $modeMl = '', private string $logMl = '')
    {
        $dir = sys_get_temp_dir();
        $doc = new PdfDocument('CV de test');
        $doc->texte(40, 60, 'Rapport de stage — test automatisé', 14, true);
        $this->pdf = $dir . '/gs_test.pdf';
        file_put_contents($this->pdf, $doc->generer());
        $this->zip = $dir . '/gs_test.zip';
        $z = new \ZipArchive();
        $z->open($this->zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $z->addFromString('src/index.php', '<?php echo "projet";');
        $z->close();
        // CV réaliste contenant des données personnelles (pour vérifier l'anonymisation)
        $cv = new PdfDocument('CV');
        $y = 60;
        foreach ([
            'Rania Haddad', 'Email : rania.haddad@exemple.tn - Tel : +216 22 333 444', 'Adresse : 12 rue de la Liberte, Sfax 3000',
            'Nee le 14/05/2003 a Sfax', 'Profil : etudiante en intelligence artificielle', 'Competences : Python, TensorFlow, SQL, PHP, Angular, Git',
            'Experience : stage data scientist, detection d anomalies avec TensorFlow', 'Projet : application web Angular et PHP avec base MySQL',
            'Formation : Master 2 intelligence artificielle, Faculte des sciences', 'Langues : anglais B2, francais C1', 'LinkedIn : linkedin.com/in/rania-haddad',
        ] as $ligne) {
            $cv->texte(40, $y, $ligne, 11);
            $y += 22;
        }
        $this->cv = $dir . '/gs_cv.pdf';
        file_put_contents($this->cv, $cv->generer());
        $this->fauxPdf = $dir . '/gs_faux.pdf';
        file_put_contents($this->fauxPdf, "Ceci n'est pas un PDF\n");
    }

    private function client(): HttpClient
    {
        return new HttpClient($this->api);
    }

    private function d(array $r): mixed
    {
        return $r['json']['data'] ?? null;
    }

    public function executer(): void
    {
        $t = $this->t;

        // ============================================================ Compatibilité
        $t->section('Compatibilité avec les données existantes');
        $t->egal(1, (int)$this->pdo->query('SELECT COUNT(*) FROM affectations WHERE stagiaire_id = 1 AND encadreur_id = 1 AND date_fin IS NULL')->fetchColumn(), 'ancienne affectation encadreurs.stagiaire_id reprise dans affectations');
        $t->egal('1', (string)$this->pdo->query('SELECT stagiaire_id FROM encadreurs WHERE id = 1')->fetchColumn(), 'ancienne colonne conservée (aucune suppression)');
        $t->egal(4, (int)$this->pdo->query('SELECT COUNT(*) FROM filieres')->fetchColumn(), 'filières conservées');
        $t->egal(2, (int)$this->pdo->query('SELECT COUNT(*) FROM stagiaires')->fetchColumn(), 'stagiaires conservés');
        $anon = $this->client();
        $t->egal(4, count($this->d($anon->get('/filieres')) ?? []), 'GET /api/filieres public');
        $sami = $this->client();
        $r = $sami->connecter('sami.benali@example.com', 'sami123');
        $t->verifier(in_array($this->d($r)['resultat'] ?? '', ['ok', 'invalide'], true), 'connexion d\'un stagiaire existant (compte importé)');

        // ============================================================ Authentification
        $t->section('Authentification et sécurité de base');
        $t->egal(401, $anon->get('/stagiaires')['statut'], 'accès sans session : 401');
        $admin = $this->client();
        $r = $admin->connecter('admin', 'mauvais');
        $t->egal('invalide', $this->d($r)['resultat'] ?? null, 'mauvais mot de passe refusé');
        $r = $admin->connecter('admin', 'Admin2026x');
        $t->egal('admin', $this->d($r)['role'] ?? null, 'connexion administrateur');
        $t->egal('/tableau-de-bord', $this->d($r)['redirection'] ?? null, 'redirection vers le dashboard administrateur');
        $t->verifier(str_contains($r['entetes'], 'HttpOnly') && str_contains($r['entetes'], 'SameSite=Lax'), 'cookie de session HttpOnly + SameSite');
        $me = $this->d($admin->get('/auth/me'));
        $t->verifier(($me['connecte'] ?? false) === true, 'GET /api/auth/me restaure la session');
        $sansCsrf = $admin->requete('POST', '/filieres', ['nom' => 'X', 'niveau' => 'Y'], [], [], false);
        $t->egal(403, $sansCsrf['statut'], 'écriture sans jeton CSRF refusée (403)');
        $mal = new HttpClient($this->api, 'https://site-malveillant.example');
        $t->egal(403, $mal->post('/auth/login', ['username' => 'admin', 'password' => 'x'])['statut'], 'origine non autorisée refusée (CORS restrictif)');
        $brute = $this->client();
        for ($i = 0; $i < 5; $i++) {
            $brute->connecter('inconnu@test.tn', 'mauvais' . $i);
        }
        $t->egal(429, $brute->connecter('inconnu@test.tn', 'encore')['statut'], 'limitation des tentatives de connexion (429)');
        $r = $admin->get('/stagiaires/abc');
        $t->egal(404, $r['statut'], 'identifiant non numérique : 404 JSON');
        $t->egal(false, $r['json']['succes'] ?? null, 'format d\'erreur standard { succes: false, erreur }');

        // ============================================================ Comptes encadreurs
        $t->section('Administrateur : comptes encadreurs (création, activation)');
        $r = $admin->post('/encadreurs', ['nom' => 'Mansour', 'prenom' => 'Leila', 'fonction' => 'Architecte logiciel', 'email' => 'leila.mansour@test.tn', 'telephone' => '+216 20 000 001', 'capaciteMax' => 3]);
        $t->egal(201, $r['statut'], 'création du compte encadreur (201)');
        $e1 = $this->d($r)['encadreur']['id'] ?? 0;
        $lien = $this->d($r)['activation']['lien'] ?? '';
        $token = basename($lien);
        $t->verifier(preg_match('#/activer-compte/[a-f0-9]{64}$#', $lien) === 1, "lien d'activation à usage unique généré");
        $t->egal('en_attente_activation', $this->d($r)['encadreur']['etatCompte'] ?? null, 'compte en attente d\'activation');
        $t->egal(409, $admin->post('/encadreurs', ['nom' => 'A', 'prenom' => 'B', 'fonction' => 'C', 'email' => 'sami.benali@example.com'])['statut'], 'email déjà utilisé par un stagiaire : 409');
        $t->egal(422, $admin->post('/encadreurs', ['nom' => '', 'prenom' => 'B', 'fonction' => 'C', 'email' => 'x'])['statut'], 'validation serveur : 422');

        $leila = $this->client();
        $t->egal('invalide', $this->d($leila->connecter('leila.mansour@test.tn', 'Encadrant2026'))['resultat'] ?? null, 'connexion impossible avant activation');
        $t->egal(200, $anon->get('/auth/activation/' . $token)['statut'], 'lien d\'activation valide');
        $t->egal(422, $anon->post('/auth/activation', ['token' => $token, 'password' => 'faible', 'passwordConfirmation' => 'faible', 'question' => 'Quel est votre plat préféré ?', 'reponse' => 'Couscous'])['statut'], 'mot de passe initial faible refusé');
        $r = $anon->post('/auth/activation', ['token' => $token, 'password' => 'Encadrant2026', 'passwordConfirmation' => 'Encadrant2026', 'question' => 'Quel est votre plat préféré ?', 'reponse' => 'Couscous']);
        $t->egal(200, $r['statut'], "activation : l'encadreur définit son mot de passe initial");
        $t->egal(422, $anon->post('/auth/activation', ['token' => $token, 'password' => 'Encadrant2027', 'passwordConfirmation' => 'Encadrant2027', 'question' => 'Quel est votre plat préféré ?', 'reponse' => 'x1'])['statut'], 'lien d\'activation non réutilisable');
        $hash = (string)$this->pdo->query("SELECT password FROM encadreurs WHERE id = $e1")->fetchColumn();
        $t->verifier(password_get_info($hash)['algo'] !== null && !str_contains($hash, 'Encadrant'), 'mot de passe encadreur haché (password_hash)');
        $r = $leila->connecter('leila.mansour@test.tn', 'Encadrant2026');
        $t->egal('encadreur', $this->d($r)['role'] ?? null, 'connexion encadreur (email + mot de passe)');
        $t->egal('/encadreur/dashboard', $this->d($r)['redirection'] ?? null, 'redirection vers /encadreur/dashboard');

        $r = $admin->post('/encadreurs', ['nom' => 'Trabelsi', 'prenom' => 'Karim', 'fonction' => 'Chef de projet', 'email' => 'karim.trabelsi@test.tn']);
        $e2 = $this->d($r)['encadreur']['id'];
        $anon->post('/auth/activation', ['token' => basename($this->d($r)['activation']['lien']), 'password' => 'Karim2026x', 'passwordConfirmation' => 'Karim2026x', 'question' => 'Dans quelle ville êtes-vous né(e) ?', 'reponse' => 'Sfax']);
        $karim = $this->client();
        $t->egal('encadreur', $this->d($karim->connecter('karim.trabelsi@test.tn', 'Karim2026x'))['role'] ?? null, 'second encadreur activé et connecté');

        // ============================================================ Stagiaires
        $t->section('Stagiaires : création, inscription publique, validation');
        $ids = [];
        foreach ([['Ben Salah', 'Ines', 'ines@test.tn'], ['Gharbi', 'Youssef', 'youssef@test.tn']] as [$nom, $prenom, $email]) {
            $r = $admin->post('/stagiaires', ['nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'filiereId' => 1, 'password' => 'Stage2026x']);
            $ids[] = $this->d($r)['id'] ?? 0;
        }
        [$s2, $s3] = $ids;
        $t->verifier($s2 > 0 && $s3 > 0, 'création de deux stagiaires par l\'administrateur');
        $r = $anon->post('/inscription', ['nom' => 'Haddad', 'prenom' => 'Rania', 'email' => 'rania@test.tn', 'filiereId' => '3', 'password' => 'Rania2026x', 'question' => 'Quel est votre plat préféré ?', 'reponse' => 'Lablabi'], ['cv' => [$this->pdf, 'application/pdf', 'cv.pdf']]);
        $t->egal(201, $r['statut'], 'inscription publique avec CV (multipart)');
        $s4 = $this->d($r)['id'] ?? 0;
        $rania = $this->client();
        $t->egal('en_attente', $this->d($rania->connecter('rania@test.tn', 'Rania2026x'))['resultat'] ?? null, 'connexion refusée tant que l\'inscription est en attente');
        $t->egal(200, $admin->patch("/stagiaires/$s4/statut", ['statut' => 'accepte'])['statut'], 'validation de l\'inscription par l\'administrateur');
        $t->egal('stagiaire', $this->d($rania->connecter('rania@test.tn', 'Rania2026x'))['role'] ?? null, 'connexion stagiaire après validation');
        $t->egal(200, $admin->patch("/stagiaires/$s2/stage", ['dateDebutStage' => date('Y-m-d', strtotime('-10 days')), 'dateFinStage' => date('Y-m-d', strtotime('+80 days')), 'statutStage' => 'en_cours'])['statut'], 'dates et statut du stage');
        $t->egal(422, $admin->patch("/stagiaires/$s2/stage", ['dateDebutStage' => '2026-12-31', 'dateFinStage' => '2026-01-01', 'statutStage' => 'en_cours'])['statut'], 'dates incohérentes refusées');

        $ines = $this->client();
        $ines->connecter('ines@test.tn', 'Stage2026x');
        $youssef = $this->client();
        $youssef->connecter('youssef@test.tn', 'Stage2026x');

        // ============================================================ Affectations
        $t->section('Affectation de plusieurs stagiaires à un encadreur');
        $r = $admin->post('/affectations', ['encadreurId' => $e1, 'stagiaireIds' => [$s2, $s3]]);
        $t->egal(201, $r['statut'], 'affectation multiple (2 stagiaires)');
        $t->egal(409, $admin->post('/affectations', ['encadreurId' => $e1, 'stagiaireIds' => [$s4, 1]])['statut'], 'capacité maximale de l\'encadreur contrôlée (409)');
        $t->egal(201, $admin->post('/affectations', ['encadreurId' => $e1, 'stagiaireIds' => [$s4], 'forcer' => false])['statut'], 'affectation dans la limite de capacité');
        $t->egal(404, $admin->post('/affectations', ['encadreurId' => $e1, 'stagiaireIds' => [999999]])['statut'], 'stagiaire inexistant rejeté (404)');
        $liste = $this->d($leila->get('/encadreur/stagiaires')) ?? [];
        $t->egal([$s2, $s3, $s4], $this->idsTries($liste), "l'encadreur voit uniquement ses 3 stagiaires");
        $t->egal(0, count($this->d($karim->get('/encadreur/stagiaires')) ?? [1]), 'un autre encadreur ne les voit pas');
        $t->egal(403, $karim->get("/encadreur/stagiaires/$s2")['statut'], 'IDOR : fiche d\'un stagiaire non affecté refusée (403)');
        $t->egal(403, $karim->get("/stagiaires/$s2/taches")['statut'], 'IDOR : tâches d\'un stagiaire non affecté refusées');
        $t->egal(403, $karim->get("/stagiaires/$s4/fichiers/cv")['statut'], 'IDOR : CV d\'un stagiaire non affecté refusé');
        $t->egal(403, $karim->get('/stagiaires/1')['statut'], 'IDOR : ancien stagiaire (affecté à un autre encadreur) refusé');
        $t->egal(403, $ines->get("/stagiaires/$s3")['statut'], 'un stagiaire ne voit pas un autre stagiaire');
        $cv = $leila->get("/stagiaires/$s4/fichiers/cv");
        $t->verifier($cv['statut'] === 200 && str_starts_with($cv['corps'], '%PDF'), "l'encadreur affecté télécharge le CV");
        $fiche = $this->d($leila->get("/encadreur/stagiaires/$s2"));
        $t->verifier(isset($fiche['stagiaire'], $fiche['taches'], $fiche['livrables'], $fiche['evaluations'], $fiche['reunions']), 'fiche détaillée du stagiaire (encadreur)');
        $enc = $this->d($ines->get('/encadreurs'));
        $t->verifier(count($enc) === 1 && ($enc[0]['email'] ?? '') === 'leila.mansour@test.tn' && !isset($enc[0]['permissions']), 'le stagiaire voit les coordonnées professionnelles de son encadreur (sans données internes)');

        // ============================================================ RBAC
        $t->section('Contrôle d\'accès par rôle (RBAC)');
        $t->egal(403, $ines->get('/admin/dashboard')['statut'], 'stagiaire -> dashboard admin : 403');
        $t->egal(403, $leila->post('/stagiaires', ['nom' => 'x'])['statut'], 'encadreur -> création de stagiaire : 403');
        $t->egal(200, $leila->get('/encadreur/dashboard')['statut'], 'encadreur -> son dashboard : 200');
        $t->egal(403, $ines->get('/encadreur/dashboard')['statut'], 'stagiaire -> dashboard encadreur : 403');
        $t->egal(403, $leila->delete("/stagiaires/$s2")['statut'], 'encadreur -> suppression de stagiaire : 403');

        // ============================================================ Sujets
        $t->section('Sujets : attribution (admin), propositions et pédagogie (encadreur)');
        $t->egal(200, $admin->patch("/sujets/2/attribution", ['stagiaireId' => $s2])['statut'], 'attribution définitive par l\'administrateur');
        $r = $leila->post('/sujets', ['titre' => 'Tableau de bord IoT', 'description' => 'Supervision temps réel de capteurs.', 'competencesRequises' => ['Angular', 'MQTT', 'Python'], 'filiereId' => 1]);
        $t->egal(201, $r['statut'], 'proposition de sujet par l\'encadreur');
        $propose = $this->d($r)['id'];
        $t->egal('propose', $this->d($r)['statutValidation'] ?? null, 'sujet en attente d\'approbation');
        $titres = array_column($this->d($youssef->get('/sujets')) ?? [], 'titre');
        $t->verifier(!in_array('Tableau de bord IoT', $titres, true), 'un sujet proposé n\'est pas visible des stagiaires');
        $t->egal(409, $admin->patch("/sujets/$propose/attribution", ['stagiaireId' => $s3])['statut'], 'un sujet non approuvé ne peut pas être attribué');
        $t->egal(422, $admin->patch("/sujets/$propose/validation", ['decision' => 'refuse'])['statut'], 'refus sans motif impossible');
        $t->egal(200, $admin->patch("/sujets/$propose/validation", ['decision' => 'approuve'])['statut'], 'approbation par l\'administrateur');
        $t->egal(200, $admin->patch("/sujets/$propose/attribution", ['stagiaireId' => $s3])['statut'], 'attribution du sujet approuvé');
        $r = $leila->put('/sujets/2/etapes', ['etapes' => [['titre' => 'Analyse'], ['titre' => 'Conception', 'description' => 'UML'], ['titre' => 'Réalisation']]]);
        $t->egal(3, count($this->d($r) ?? []), 'définition des étapes de réalisation');
        $etapes = $this->d($r);
        $t->egal(200, $leila->patch('/sujets/2/pedagogie', ['objectifs' => 'Sécuriser le réseau', 'competencesRequises' => "Réseaux\nLinux", 'recommandations' => 'Lire la RFC 4301'])['statut'], 'objectifs et recommandations pédagogiques');
        $t->egal(403, $karim->patch('/sujets/2/pedagogie', ['objectifs' => 'x'])['statut'], 'un encadreur non affecté ne modifie pas le sujet');
        $sujetsEnc = $this->d($leila->get('/encadreur/sujets'));
        $t->verifier(count($sujetsEnc) >= 2 && array_key_exists('progression', $sujetsEnc[0]), 'GET /api/encadreur/sujets avec avancement');

        // ============================================================ Tâches et progression
        $t->section('Tâches, validation et calcul automatique de la progression');
        $r1 = $leila->post("/stagiaires/$s2/taches", ['titre' => 'Cahier des charges', 'priorite' => 'haute', 'dateLimite' => date('Y-m-d', strtotime('+7 days')), 'etapeId' => $etapes[0]['id']]);
        $t->egal(201, $r1['statut'], 'création d\'une tâche liée à une étape');
        $t1 = $this->d($r1)['id'];
        $t2 = $this->d($leila->post("/stagiaires/$s2/taches", ['titre' => 'Maquettes', 'priorite' => 'moyenne', 'dateLimite' => date('Y-m-d', strtotime('-2 days'))]))['id'];
        $t->egal(422, $leila->post("/stagiaires/$s2/taches", ['titre' => 'x', 'priorite' => 'urgente'])['statut'], 'priorité invalide refusée');
        $t->egal(422, $leila->post("/stagiaires/$s3/taches", ['titre' => 'x', 'priorite' => 'basse', 'etapeId' => $etapes[0]['id']])['statut'], 'étape d\'un autre sujet refusée');
        $t->egal(403, $karim->post("/stagiaires/$s2/taches", ['titre' => 'x', 'priorite' => 'basse'])['statut'], 'encadreur non affecté : création refusée');
        $taches = $this->d($ines->get("/stagiaires/$s2/taches"));
        $t->egal(2, count($taches), 'le stagiaire consulte ses tâches');
        $t->verifier((bool)array_values(array_filter($taches, fn($x) => $x['id'] === $t2))[0]['enRetard'], 'tâche échue détectée en retard');
        $t->egal(200, $ines->patch("/taches/$t1", ['statut' => 'en_cours'])['statut'], 'le stagiaire passe la tâche « en cours »');
        $t->egal(422, $ines->patch("/taches/$t1", ['statut' => 'terminee'])['statut'], 'le stagiaire ne peut pas valider lui-même');
        $t->egal(403, $youssef->patch("/taches/$t1", ['statut' => 'en_cours'])['statut'], 'IDOR : un autre stagiaire ne modifie pas la tâche');
        $t->egal(403, $ines->delete("/taches/$t1")['statut'], 'le stagiaire ne supprime pas une tâche');
        $t->egal('en_attente_validation', $this->d($ines->post("/taches/$t1/soumission", ['commentaire' => 'Voir le document partagé']))['statut'] ?? null, 'soumission pour validation');
        $t->egal(409, $ines->post("/taches/$t1/soumission")['statut'], 'double soumission refusée');
        $r = $leila->post("/taches/$t1/validation", ['decision' => 'valider', 'commentaire' => 'Très bon travail']);
        $t->egal('terminee', $this->d($r)['statut'] ?? null, 'validation par l\'encadreur');
        $t->egal(50, $this->d($r)['progression']['pourcentage'] ?? null, 'progression recalculée : 1 tâche validée sur 2 = 50 %');
        $ines->post("/taches/$t2/soumission");
        $t->egal(422, $leila->post("/taches/$t2/validation", ['decision' => 'corriger'])['statut'], 'demande de correction sans commentaire refusée');
        $t->egal('a_corriger', $this->d($leila->post("/taches/$t2/validation", ['decision' => 'corriger', 'commentaire' => 'Ajouter la version mobile']))['statut'] ?? null, 'demande de correction');
        $t->egal(201, $ines->post("/taches/$t2/commentaires", ['contenu' => 'C\'est noté'])['statut'], 'commentaire du stagiaire');
        $t->egal(3, count($this->d($leila->get("/taches/$t2/commentaires")) ?? []), 'historique des commentaires (soumission, correction, réponse)');
        $prog = $this->d($ines->get("/stagiaires/$s2/progression"));
        $t->egal(50, $prog['globale']['pourcentage'] ?? null, 'GET progression : 50 %');
        $t->egal(100, $prog['parEtape'][$etapes[0]['id']]['pourcentage'] ?? null, 'avancement par étape du sujet');
        $t3 = $this->d($leila->post("/stagiaires/$s2/taches", ['titre' => 'À supprimer', 'priorite' => 'basse']))['id'];
        $t->egal(200, $leila->delete("/taches/$t3")['statut'], 'suppression d\'une tâche par l\'encadreur');
        $t->egal(200, $leila->patch("/taches/$t2", ['titre' => 'Maquettes v2', 'priorite' => 'critique', 'dateLimite' => date('Y-m-d', strtotime('+3 days'))])['statut'], 'modification d\'une tâche par l\'encadreur');

        // ============================================================ Livrables
        $t->section('Livrables : dépôt de versions, validation, téléchargements sécurisés');
        $r = $ines->post('/livrables', ['type' => 'rapport', 'commentaire' => 'Première version'], ['fichier' => [$this->pdf, 'application/pdf', 'rapport.pdf']]);
        $t->egal(201, $r['statut'], 'dépôt du rapport (version 1)');
        $r = $ines->post('/livrables', ['type' => 'rapport'], ['fichier' => [$this->pdf, 'application/pdf', 'rapport-v2.pdf']]);
        $t->egal(2, $this->d($r)['version'] ?? null, 'nouvelle version (v2) — l\'historique est conservé');
        $lv2 = $this->d($r)['id'];
        $t->egal(201, $ines->post('/livrables', ['type' => 'projet'], ['fichier' => [$this->zip, 'application/zip', 'projet.zip']])['statut'], 'dépôt du projet ZIP');
        $t->egal(422, $ines->post('/livrables', ['type' => 'rapport'], ['fichier' => [$this->fauxPdf, 'application/pdf', 'faux.pdf']])['statut'], 'faux PDF refusé (type MIME / signature)');
        $t->egal(422, $ines->post('/livrables', ['type' => 'projet'], ['fichier' => [$this->pdf, 'application/pdf', 'projet.zip']])['statut'], 'extension falsifiée refusée');
        $t->egal(403, $leila->post('/livrables', ['type' => 'rapport'], ['fichier' => [$this->pdf, 'application/pdf', 'r.pdf']])['statut'], 'un encadreur ne dépose pas de livrable');
        $t->egal(3, count($this->d($leila->get("/stagiaires/$s2/livrables")) ?? []), 'historique des versions consultable par l\'encadreur');
        $dl = $leila->get("/livrables/$lv2/fichier?telecharger=1");
        $t->verifier($dl['statut'] === 200 && str_contains($dl['type'], 'application/pdf') && str_contains($dl['entetes'], 'attachment'), 'téléchargement du rapport PDF par l\'encadreur');
        $t->egal(403, $karim->get("/livrables/$lv2/fichier")['statut'], 'téléchargement refusé à un encadreur non affecté');
        $t->egal(403, $youssef->get("/livrables/$lv2/fichier")['statut'], 'téléchargement refusé à un autre stagiaire');
        $t->egal(404, $anon->get('/storage/uploads/' . basename((string)$this->pdo->query("SELECT fichier FROM livrables WHERE id = $lv2")->fetchColumn()))['statut'], 'aucun accès direct au stockage privé (hors API contrôlée)');
        $t->egal(422, $leila->patch("/livrables/$lv2/validation", ['decision' => 'refuse'])['statut'], 'refus sans justification impossible');
        $t->egal(200, $leila->patch("/livrables/$lv2/validation", ['decision' => 'modifications_demandees', 'justification' => 'Compléter la bibliographie', 'observations' => 'Bonne structure'])['statut'], 'demande de modifications avec justification');
        $lv = array_values(array_filter($this->d($ines->get("/stagiaires/$s2/livrables")), fn($l) => $l['id'] === $lv2))[0];
        $t->egal('modifications_demandees', $lv['statut'], 'le stagiaire voit l\'état de validation de son livrable');
        $t->egal(403, $karim->patch("/livrables/$lv2/validation", ['decision' => 'valide'])['statut'], 'validation refusée à un encadreur non affecté');
        $col = (string)$this->pdo->query("SELECT rapport FROM stagiaires WHERE id = $s2")->fetchColumn();
        $t->verifier($col !== '' && is_file($this->uploads . '/' . basename($col)), 'stagiaires.rapport pointe vers la dernière version, fichier stocké en privé');

        // ============================================================ Évaluations
        $t->section('Évaluations (8 critères, note /20, publication, PDF)');
        $criteres = ['qualiteTechnique' => 15, 'respectDelais' => 13, 'autonomie' => 14, 'communication' => 16, 'assiduite' => 18, 'qualiteRapport' => 12, 'qualiteProjet' => 15, 'atteinteObjectifs' => 13];
        $incomplet = $criteres;
        unset($incomplet['autonomie']);
        $t->egal(422, $leila->post("/stagiaires/$s2/evaluations", ['type' => 'intermediaire', 'criteres' => $incomplet, 'appreciation' => 'Bon travail général'])['statut'], 'critère manquant refusé');
        $t->egal(422, $leila->post("/stagiaires/$s2/evaluations", ['type' => 'intermediaire', 'criteres' => ['qualiteTechnique' => 25] + $criteres, 'appreciation' => 'Bon travail général'])['statut'], 'note hors barème refusée');
        $r = $leila->post("/stagiaires/$s2/evaluations", ['type' => 'intermediaire', 'criteres' => $criteres, 'appreciation' => 'Stagiaire sérieuse et impliquée.', 'recommandations' => 'Renforcer les tests.']);
        $t->egal(201, $r['statut'], 'évaluation enregistrée (brouillon)');
        $ev = $this->d($r);
        $t->egal(14.5, $ev['noteGlobale'] ?? null, 'note globale calculée par le serveur (moyenne = 14,5/20)');
        $t->egal(0, count($this->d($ines->get("/stagiaires/$s2/evaluations")) ?? [1]), 'brouillon invisible pour le stagiaire');
        $t->egal(404, $ines->get("/evaluations/{$ev['id']}/pdf")['statut'], 'PDF d\'un brouillon inaccessible au stagiaire');
        $t->egal(200, $leila->patch("/evaluations/{$ev['id']}/publication", ['publiee' => true])['statut'], 'publication de l\'évaluation');
        $t->egal(1, count($this->d($ines->get("/stagiaires/$s2/evaluations")) ?? []), 'évaluation publiée visible par le stagiaire');
        $pdf = $ines->get("/evaluations/{$ev['id']}/pdf");
        $t->verifier($pdf['statut'] === 200 && str_starts_with($pdf['corps'], '%PDF-1.4') && str_contains($pdf['type'], 'application/pdf'), 'export PDF de la fiche d\'évaluation');
        $t->egal(403, $youssef->get("/evaluations/{$ev['id']}/pdf")['statut'], 'fiche PDF refusée à un autre stagiaire');
        $t->egal(409, $leila->delete("/evaluations/{$ev['id']}")['statut'], 'une évaluation publiée ne peut pas être supprimée');
        $t->egal(1, count($this->d($admin->get('/evaluations')) ?? []), 'l\'administrateur consulte les évaluations');

        // ============================================================ Messagerie
        $t->section('Messagerie interne');
        $t->egal(201, $ines->post('/messages', ['destinataireRole' => 'encadreur', 'destinataireId' => $e1, 'contenu' => 'Bonjour, une question sur la tâche 2.'])['statut'], 'message stagiaire -> encadreur');
        $t->egal(201, $ines->post('/messages', ['destinataireRole' => 'encadreur', 'destinataireId' => (string)$e1, 'contenu' => 'Voici le schéma'], ['pieceJointe' => [$this->pdf, 'application/pdf', 'schema.pdf']])['statut'], 'message avec pièce jointe sécurisée');
        $t->egal(403, $ines->post('/messages', ['destinataireRole' => 'encadreur', 'destinataireId' => $e2, 'contenu' => 'Bonjour'])['statut'], 'message vers un encadreur non affecté refusé');
        $t->egal(403, $karim->get("/messages?role=stagiaire&id=$s2")['statut'], 'conversation non autorisée refusée');
        $t->egal(2, $this->d($leila->get('/messages/non-lus'))['nonLus'] ?? null, 'messages non lus comptés');
        $conv = $this->d($leila->get("/messages?role=stagiaire&id=$s2"));
        $t->egal(2, count($conv ?? []), 'historique de la conversation');
        $t->egal(0, $this->d($leila->get('/messages/non-lus'))['nonLus'] ?? null, 'messages marqués comme lus à l\'ouverture');
        $mid = $conv[1]['id'];
        $t->egal(200, $leila->get("/messages/$mid/piece-jointe")['statut'], 'pièce jointe téléchargeable par le destinataire');
        $t->egal(404, $youssef->get("/messages/$mid/piece-jointe")['statut'], 'pièce jointe inaccessible aux tiers');
        $contacts = array_map(fn($c) => $c['role'], $this->d($ines->get('/messages/contacts')) ?? []);
        $t->verifier(in_array('encadreur', $contacts, true) && in_array('admin', $contacts, true), 'contacts autorisés (encadreur + administration)');

        // ============================================================ Réunions
        $t->section('Réunions et notifications');
        $debut = date('Y-m-d\TH:i', strtotime('+3 days 10:00'));
        $r = $leila->post('/reunions', ['stagiaireId' => $s2, 'titre' => 'Point d\'avancement', 'ordreDuJour' => 'Revue des maquettes', 'debut' => $debut, 'dureeMinutes' => 45, 'lienVisio' => 'https://meet.example.com/abc']);
        $t->egal(201, $r['statut'], 'planification d\'une réunion avec lien de visioconférence');
        $reu = $this->d($r)['id'];
        $t->egal(422, $leila->post('/reunions', ['stagiaireId' => $s2, 'titre' => 'x', 'debut' => '2020-01-01T10:00', 'dureeMinutes' => 30])['statut'], 'réunion dans le passé refusée');
        $t->egal(422, $leila->post('/reunions', ['stagiaireId' => $s2, 'titre' => 'x', 'debut' => $debut, 'dureeMinutes' => 30, 'lienVisio' => 'javascript:alert(1)'])['statut'], 'lien de visioconférence dangereux refusé');
        $t->egal(403, $karim->post('/reunions', ['stagiaireId' => $s2, 'titre' => 'x', 'debut' => $debut, 'dureeMinutes' => 30])['statut'], 'réunion avec un stagiaire non affecté refusée');
        $t->egal(200, $leila->put("/reunions/$reu", ['titre' => 'Point d\'avancement n°1', 'debut' => date('Y-m-d\TH:i', strtotime('+4 days 14:00')), 'dureeMinutes' => 60])['statut'], 'modification de la réunion');
        $t->egal(404, $karim->put("/reunions/$reu", ['titre' => 'x', 'debut' => $debut, 'dureeMinutes' => 30])['statut'], 'réunion d\'un autre encadreur introuvable');
        $t->egal(1, count($this->d($ines->get('/reunions')) ?? []), 'le stagiaire voit ses réunions');
        $t->egal(200, $leila->patch("/reunions/$reu/annulation", ['motif' => 'Indisponibilité'])['statut'], 'annulation');
        $t->egal(409, $leila->patch("/reunions/$reu/compte-rendu", ['compteRendu' => 'x'])['statut'], 'compte rendu impossible sur une réunion annulée');
        $reu2 = $this->d($leila->post('/reunions', ['stagiaireId' => $s2, 'titre' => 'Revue finale', 'debut' => $debut, 'dureeMinutes' => 30]))['id'];
        $t->egal('terminee', $this->d($leila->patch("/reunions/$reu2/compte-rendu", ['compteRendu' => 'Validation du plan du rapport.']))['statut'] ?? null, 'ajout du compte rendu');
        $notifs = $this->d($ines->get('/notifications'));
        $types = array_count_values(array_column($notifs['notifications'], 'type'));
        $t->verifier(($types['reunion'] ?? 0) >= 4, 'le stagiaire est notifié à chaque changement de réunion (' . ($types['reunion'] ?? 0) . ')');
        $t->verifier(isset($types['tache'], $types['livrable'], $types['evaluation'], $types['sujet'], $types['affectation']), 'notifications : tâches, livrables, évaluations, sujets, affectation');
        $nid = $notifs['notifications'][0]['id'];
        $t->egal(404, $youssef->patch("/notifications/$nid/lecture")['statut'], 'IDOR : notification d\'un autre utilisateur');
        $t->egal(200, $ines->patch("/notifications/$nid/lecture")['statut'], 'notification marquée comme lue');
        $t->egal(0, $this->d($ines->patch('/notifications/lecture'))['nonLues'] ?? null, 'tout marquer comme lu');

        // ============================================================ Tableaux de bord
        $t->section('Tableaux de bord (données réelles)');
        $db = $this->d($leila->get('/encadreur/dashboard'));
        $t->egal(3, $db['indicateurs']['stagiaires'] ?? null, 'encadreur : nombre de stagiaires encadrés');
        $t->egal(3, $db['indicateurs']['livrablesRecus'] ?? null, 'encadreur : livrables reçus');
        $t->egal(1, $db['indicateurs']['tachesTerminees'] ?? null, 'encadreur : tâches terminées');
        $t->verifier(array_key_exists('progressionMoyenne', $db['indicateurs']) && count($db['activiteHebdo']) === 8, 'encadreur : progression moyenne et activité sur 8 semaines');
        $ds = $this->d($ines->get('/stagiaire/dashboard'));
        $t->verifier(count($ds['encadreurs']) === 1 && count($ds['sujets']) === 1 && count($ds['sujets'][0]['etapes']) === 3, 'stagiaire : encadreur, sujet et étapes');
        $t->verifier($ds['evaluations']['nombre'] === 1 && count($ds['commentaires']) > 0 && count($ds['livrables']) === 2, 'stagiaire : évaluations publiées, commentaires, état des livrables');
        $da = $this->d($admin->get('/admin/dashboard'));
        $t->verifier(($da['encadreurs']['actifs'] ?? 0) === 2 && ($da['evaluations']['moyenne'] ?? 0) == 14.5 && count($da['chargeEncadreurs']) === 4, 'administrateur : statistiques encadreurs, évaluations, charge');

        // ============================================================ Réaffectation / désactivation
        $t->section('Réaffectation, désactivation, journalisation');
        $r = $admin->post('/affectations/reaffectation', ['stagiaireId' => $s3, 'ancienEncadreurId' => $e1, 'nouveauEncadreurId' => $e2, 'motif' => 'Équilibrage de la charge']);
        $t->egal(200, $r['statut'], 'réaffectation d\'un stagiaire');
        $t->egal(403, $leila->get("/encadreur/stagiaires/$s3")['statut'], 'l\'ancien encadreur perd l\'accès');
        $t->egal(200, $karim->get("/encadreur/stagiaires/$s3")['statut'], 'le nouvel encadreur obtient l\'accès');
        $hist = $this->d($admin->get("/affectations?stagiaireId=$s3"));
        $t->verifier(count($hist) === 2 && count(array_filter($hist, fn($a) => !$a['active'])) === 1, 'historique des affectations conservé');
        $t->egal(200, $admin->patch("/encadreurs/$e2/activation", ['actif' => false])['statut'], 'désactivation du compte encadreur');
        $t->egal(401, $karim->get('/encadreur/stagiaires')['statut'], 'session d\'un compte désactivé immédiatement invalidée');
        $t->egal('desactive', $this->d($karim->connecter('karim.trabelsi@test.tn', 'Karim2026x'))['resultat'] ?? null, 'connexion refusée (compte désactivé)');
        $t->egal(200, $admin->patch("/encadreurs/$e1/permissions", ['voirAnalyses' => false, 'proposerSujets' => false, 'capaciteMax' => 5])['statut'], 'gestion des permissions');
        $t->egal(403, $leila->post('/sujets', ['titre' => 'x', 'description' => 'y'])['statut'], 'permission « proposer des sujets » retirée appliquée');
        $t->egal(403, $leila->get("/stagiaires/$s2/competences")['statut'], 'permission « consulter les analyses » retirée appliquée');
        $journal = $this->d($admin->get('/admin/journal?sensibles=1'));
        $t->verifier(in_array('acces_refuse', array_column($journal['entrees'], 'action'), true), 'tentatives IDOR journalisées (opérations sensibles)');
        $t->verifier(in_array('encadreur_desactive', array_column($journal['entrees'], 'action'), true), 'actions administrateur journalisées');
        $t->verifier(count($this->d($ines->get("/stagiaires/$s2/activites")) ?? []) >= 5, 'historique des activités du stagiaire');

        // ============================================================ Analyse Gemini
        $this->testsGemini($admin, $leila, $rania, $ines, $karim, $s2, $s4);

        // ============================================================ Mot de passe
        $t->section('Mots de passe : modification et récupération');
        $q = $this->d($anon->post('/auth/recuperation/question', ['email' => 'rania@test.tn']));
        $t->egal('Quel est votre plat préféré ?', $q['question'] ?? null, 'question de sécurité du compte');
        $q2 = $this->d($anon->post('/auth/recuperation/question', ['email' => 'inexistant@test.tn']));
        $t->verifier(in_array($q2['question'] ?? '', \App\Services\QuestionSecuriteService::QUESTIONS, true), 'email inconnu : question leurre (pas d\'énumération)');
        $t->egal(422, $anon->post('/auth/recuperation/verifier', ['email' => 'rania@test.tn', 'reponse' => 'pizza'])['statut'], 'mauvaise réponse refusée');
        $tok = $this->d($anon->post('/auth/recuperation/verifier', ['email' => 'rania@test.tn', 'reponse' => '  LABLABI ']))['token'] ?? '';
        $t->egal(64, strlen($tok), 'bonne réponse (casse/espaces ignorés) : jeton à usage unique');
        $t->egal(200, $anon->post('/auth/reinitialisation', ['token' => $tok, 'password' => 'Nouveau2026', 'passwordConfirmation' => 'Nouveau2026'])['statut'], 'réinitialisation du mot de passe');
        $t->egal(422, $anon->post('/auth/reinitialisation', ['token' => $tok, 'password' => 'Nouveau2027', 'passwordConfirmation' => 'Nouveau2027'])['statut'], 'jeton de réinitialisation non réutilisable');
        $t->egal('ok', $this->d($this->client()->connecter('rania@test.tn', 'Nouveau2026'))['resultat'] ?? null, 'connexion avec le nouveau mot de passe');
        $tokE = $this->d($anon->post('/auth/recuperation/verifier', ['email' => 'leila.mansour@test.tn', 'reponse' => 'couscous']))['token'] ?? '';
        $t->egal(200, $anon->post('/auth/reinitialisation', ['token' => $tokE, 'password' => 'Leila2027x', 'passwordConfirmation' => 'Leila2027x'])['statut'], 'mot de passe oublié : encadreur');
        $leila2 = $this->client();
        $t->egal('encadreur', $this->d($leila2->connecter('leila.mansour@test.tn', 'Leila2027x'))['role'] ?? null, 'connexion encadreur avec le nouveau mot de passe');
        $t->egal(422, $leila2->put('/compte/mot-de-passe', ['actuel' => 'mauvais', 'nouveau' => 'Leila2028x', 'confirmation' => 'Leila2028x'])['statut'], 'modification : mot de passe actuel vérifié');
        $t->egal(200, $leila2->put('/compte/mot-de-passe', ['actuel' => 'Leila2027x', 'nouveau' => 'Leila2028x', 'confirmation' => 'Leila2028x'])['statut'], 'modification du mot de passe');
        $t->egal(200, $leila2->put('/compte/profil', ['fonction' => 'Architecte logiciel', 'telephone' => '+216 20 111 222', 'specialite' => 'Cloud', 'bureau' => 'B12'])['statut'], 'gestion du profil encadreur');
        $t->egal(200, $leila2->post('/auth/logout')['statut'], 'déconnexion sécurisée');
        $t->egal(401, $leila2->get('/encadreur/dashboard')['statut'], 'session détruite côté serveur');

        // ============================================================ Suppression
        $t->section('Suppression et nettoyage');
        $fichiersAvant = count(glob($this->uploads . '/*') ?: []);
        $t->egal(200, $admin->delete("/stagiaires/$s2")['statut'], 'suppression d\'un stagiaire (cascade)');
        $t->verifier(count(glob($this->uploads . '/*') ?: []) < $fichiersAvant, 'ses fichiers privés sont supprimés du disque');
        $t->egal(0, (int)$this->pdo->query("SELECT COUNT(*) FROM messages WHERE expediteur_id = $s2 AND expediteur_role = 'stagiaire'")->fetchColumn(), 'ses messages sont supprimés');
    }

    private function mode(string $m): void
    {
        file_put_contents($this->modeGemini, $m);
    }

    private function modeMl(string $m): void
    {
        file_put_contents($this->modeMl, $m);
    }

    /** @return array<int, array{uri: string, corps: string}> requêtes reçues par le service de Deep Learning */
    private function requetesMl(): array
    {
        return array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($this->logMl))));
    }

    /** @return array<int, array{uri: string, cle: string, corps: string}> */
    private function requetesGemini(): array
    {
        return array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)file_get_contents($this->logGemini))));
    }

    private function testsGemini(HttpClient $admin, HttpClient $leila, HttpClient $rania, HttpClient $ines, HttpClient $karim, int $s2, int $s4): void
    {
        $t = $this->t;
        $t->section('Analyse des CV et recommandation : Gemini + réseau de neurones (TensorFlow / Keras)');
        $admin->patch("/encadreurs/" . $this->d($leila->get('/auth/me'))['id'] . "/permissions", ['voirAnalyses' => true, 'proposerSujets' => true, 'capaciteMax' => 5]);

        // Sujets : 2 disponibles pour la filière IA (3) ou toutes filières, 1 attribué ailleurs, 1 proposé non validé, 1 autre filière
        $fraude = $this->d($admin->post('/sujets', ['titre' => 'Détection de fraude bancaire', 'description' => 'Deep learning sur des transactions.', 'competencesRequises' => ['Python', 'TensorFlow', 'SQL'], 'filiereId' => 3]))['id'];
        $web = $this->d($admin->post('/sujets', ['titre' => 'Portail web des stages', 'description' => 'Application Angular / PHP.', 'competencesRequises' => ['Angular', 'PHP', 'MySQL', 'Docker'], 'filiereId' => null]))['id'];
        $pris = $this->d($admin->post('/sujets', ['titre' => 'Chatbot RH', 'description' => 'NLP.', 'competencesRequises' => ['Python'], 'filiereId' => 3]))['id'];
        $admin->patch("/sujets/$pris/attribution", ['stagiaireId' => $s2]);
        $propose = $this->d($leila->post('/sujets', ['titre' => 'Sujet proposé non validé', 'description' => 'x', 'competencesRequises' => ['Python'], 'filiereId' => 3]))['id'];
        $autre = $this->d($admin->post('/sujets', ['titre' => 'Réseau industriel', 'description' => 'x', 'competencesRequises' => ['Linux'], 'filiereId' => 2]))['id'];

        $t->egal(200, $rania->post("/stagiaires/$s4/cv", [], ['cv' => [$this->cv, 'application/pdf', 'cv.pdf']])['statut'], 'dépôt du CV');
        $this->mode('ok');
        $this->modeMl('ok');
        file_put_contents($this->logGemini, '');
        file_put_contents($this->logMl, '');
        $avant = (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn();
        $r = $rania->post("/stagiaires/$s4/analyse", ['forcer' => false]);
        $res = $this->d($r);
        $t->egal(200, $r['statut'], 'analyse du CV par Gemini');
        $t->egal('gemini', $res['moteur'] ?? null, 'moteur « gemini » renvoyé à Angular');
        $ids = array_map(fn($x) => $x['sujetId'], $res['recommandations'] ?? []);
        sort($ids);
        $attendus = [$fraude, $web];
        sort($attendus);
        $t->egal($attendus, $ids, 'seuls les sujets réellement disponibles (approuvés, libres, de la filière) sont recommandés');
        $t->verifier(!in_array($pris, $ids, true) && !in_array($propose, $ids, true) && !in_array($autre, $ids, true), 'sujets attribués, non validés ou d\'une autre filière exclus');
        $premier = $res['recommandations'][0] ?? [];
        $d = $premier['detailsScore'] ?? [];
        $t->verifier(($d['moteur'] ?? '') === 'hybride' && is_array($d['criteres'] ?? null) && isset($d['scoreModele']), 'détail du score : moteur hybride, 3 critères et sortie du réseau de neurones');
        $t->egal((int)round(($d['scoreModele'] ?? -1) * 100), $premier['score'] ?? null, 'score affiché = sortie du réseau de neurones (Gemini ne fixe pas le score)');
        $t->egal(85, $d['criteres']['competences'] ?? null, 'critère compétences calculé par le serveur : 3/3 compétences au niveau 70 → 0,5 + 0,5 × 0,7 = 85 %');
        $e = $d['entrees'] ?? [];
        $t->verifier(isset($e['skills_match'], $e['experience_match'], $e['education_match']) && min($e) >= 0 && max($e) <= 1, 'entrées du modèle normalisées entre 0 et 1');
        $reqMl = array_values(array_filter($this->requetesMl(), fn($x) => $x['uri'] === '/predict'));
        $corpsMl = json_decode($reqMl[0]['corps'] ?? '{}', true);
        $t->verifier(count($reqMl) === 1 && count($corpsMl['criteres'] ?? []) === 2 && array_keys($corpsMl['criteres'][0]) === ['skills_match', 'experience_match', 'education_match'], 'le service de Deep Learning reçoit uniquement les 3 critères de chaque sujet');
        $t->verifier(!preg_match('/Rania|Haddad|Python|Portail|fraude/i', (string)($reqMl[0]['corps'] ?? '')), 'aucune donnée du CV ni du sujet transmise au service Python');
        $t->verifier(($res['recommandations'][0]['score'] ?? 0) >= ($res['recommandations'][1]['score'] ?? 0), 'sujets classés par score décroissant');
        $t->egal($fraude, $premier['sujetId'] ?? null, 'le sujet le plus adapté (Python, TensorFlow, SQL) arrive en tête');
        $t->verifier(($premier['raison'] ?? '') !== '' && $premier['competencesCommunes'] === ['Python', 'TensorFlow', 'SQL'], 'justification et compétences communes fournies');
        $webReco = array_values(array_filter($res['recommandations'], fn($x) => $x['sujetId'] === $web))[0] ?? [];
        $t->egal(['Docker'], $webReco['competencesManquantes'] ?? null, 'compétences manquantes calculées à partir des exigences du sujet');
        $t->verifier(count($res['profilDetaille']['competences'] ?? []) >= 5 && ($res['profilDetaille']['experiences'][0]['intitule'] ?? '') !== '', 'compétences et expériences extraites du CV');
        $t->egal($avant + 1, (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn(), 'analyse enregistrée dans cv_analyses');
        $t->egal(2, (int)$this->pdo->query("SELECT COUNT(*) FROM recommandations_sujets WHERE analyse_id = {$res['analyseId']}")->fetchColumn(), 'recommandations enregistrées dans recommandations_sujets');
        $t->egal('gemini:gemini-test', (string)$this->pdo->query("SELECT modele FROM cv_analyses WHERE id = {$res['analyseId']}")->fetchColumn(), 'modèle Gemini tracé');

        $req = $this->requetesGemini();
        $t->egal(3, count($req), 'trois appels Gemini : profil du CV, exigences des sujets, explications');
        $t->verifier(!str_contains($req[1]['corps'], 'score') || str_contains($req[1]['corps'], 'aucun score'), 'Gemini n\'est pas sollicité pour noter les sujets');
        $t->verifier(str_contains($req[2]['corps'], 'ni modifier ni recalculer') || str_contains($req[2]['corps'], 'NI modifier NI recalculer'), 'Gemini explique sans modifier les scores du modèle');
        $tout = implode(' ', array_map(fn($x) => $x['corps'], $req));
        $t->verifier(!str_contains($tout, 'rania.haddad@exemple.tn') && !str_contains($tout, '333 444') && !preg_match('/Haddad|Rania/i', $tout) && !str_contains($tout, 'rue de la Liberte') && !str_contains($tout, '14/05/2003') && !str_contains($tout, 'linkedin.com'), 'données personnelles masquées avant l\'envoi (email, téléphone, nom, adresse, naissance, lien)');
        $t->verifier(str_contains($req[0]['corps'], 'TensorFlow') && str_contains($req[0]['corps'], '[email masqué]'), 'les compétences restent transmises, les coordonnées sont remplacées par des marqueurs');
        $t->verifier(!str_contains($req[1]['corps'], 'masqué') && !str_contains($req[1]['corps'], 'Faculte') && !str_contains($req[2]['corps'], 'masqué') && !str_contains($req[2]['corps'], 'Faculte'), 'les étapes sujets et explications ne reçoivent pas le texte du CV');
        $t->verifier($req[0]['cle'] === 'cle-de-test' && !str_contains($req[0]['uri'], 'cle-de-test') && !str_contains($req[0]['uri'], 'key='), 'clé API envoyée dans l\'en-tête x-goog-api-key (jamais dans l\'URL)');
        $t->verifier(!str_contains(json_encode($res), 'cle-de-test') && !str_contains((string)$rania->get('/auth/me')['corps'], 'cle-de-test'), 'la clé API n\'est jamais renvoyée à Angular');

        file_put_contents($this->logGemini, '');
        $r = $this->d($rania->post("/stagiaires/$s4/analyse", ['forcer' => false]));
        $t->verifier(($r['source'] ?? '') === 'cache' && count($this->requetesGemini()) === 1, 'profil et exigences des sujets réutilisés depuis le cache : un seul appel (explications)');

        // Explications de Gemini indisponibles : scores du modèle conservés, résumé factuel affiché
        $this->mode('quota');
        file_put_contents($this->logGemini, '');
        $r = $rania->post("/stagiaires/$s4/analyse", ['forcer' => false]);
        $res = $this->d($r);
        $t->verifier($r['statut'] === 200 && str_contains((string)($res['message'] ?? ''), 'explications') && str_contains((string)($res['recommandations'][0]['raison'] ?? ''), 'réseau de neurones'), 'explications indisponibles : scores conservés et résumé factuel des critères');
        $this->mode('ok');

        // Service de Deep Learning indisponible ou incohérent : aucune analyse fictive
        foreach (['panne' => [503, 'Deep Learning'], 'incoherent' => [502, 'incohérente'], 'hors_bornes' => [502, 'incohérente']] as $m => [$code, $mot]) {
            $this->modeMl($m);
            file_put_contents($this->logGemini, '');
            $n = (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn();
            $r = $rania->post("/stagiaires/$s4/analyse", ['forcer' => false]);
            $t->verifier($r['statut'] === $code && str_contains((string)($r['json']['erreur'] ?? ''), $mot), "service ML « $m » : HTTP $code et message clair");
            $t->egal($n, (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn(), "service ML « $m » : aucun résultat fictif enregistré");
            if ($m === 'panne') {
                $t->egal(0, count($this->requetesGemini()), 'service ML injoignable : vérifié avant tout appel à Gemini (aucun quota consommé)');
            }
        }
        $this->modeMl('ok');

        // Réponses invalides ou inventées
        $this->mode('hallucination');
        $r = $rania->post("/stagiaires/$s4/analyse", ['forcer' => true]);
        $res = $this->d($r);
        $ids = array_map(fn($x) => $x['sujetId'], $res['recommandations'] ?? []);
        $t->verifier($r['statut'] === 200 && !in_array(999999, $ids, true) && count($ids) === count(array_unique($ids)), 'sujet inventé et doublons rejetés');
        $t->verifier(array_reduce($res['recommandations'], fn($ok, $x) => $ok && $x['score'] === (int)round($x['detailsScore']['scoreModele'] * 100), true), 'explications fantaisistes de Gemini sans effet sur les scores');
        $t->verifier(max(array_map(fn($x) => $x['score'], $res['recommandations'])) <= 100 && min(array_map(fn($x) => $x['score'], $res['recommandations'])) >= 0, 'scores bornés entre 0 et 100');
        $profil = json_decode((string)$this->pdo->query("SELECT profil_json FROM cv_analyses WHERE id = {$res['analyseId']}")->fetchColumn(), true);
        $kube = array_values(array_filter($profil['competences'], fn($c) => $c['nom'] === 'Kubernetes'))[0] ?? null;
        $t->verifier($kube !== null && $kube['trouvee_dans_cv'] === false, 'compétence absente du CV signalée (trouvee_dans_cv = false)');
        $t->egal('', $profil['niveau'], 'valeur hors liste (niveau) rejetée');
        $erl = array_values(array_filter($profil['competences'], fn($c) => $c['nom'] === 'Erlang'))[0] ?? [];
        $t->verifier(($erl['categorie'] ?? '') === 'autre' && ($erl['niveau'] ?? -1) === 100, 'catégorie inconnue et niveau hors bornes corrigés');
        $t->verifier(array_reduce($res['recommandations'], fn($ok, $x) => $ok && array_diff($x['competencesCommunes'], $x['exigences']) === [], true), 'compétences communes toujours incluses dans les exigences du sujet');

        // Indisponibilité : aucune analyse fictive
        foreach (['quota' => [429, 'Quota'], 'panne' => [503, 'indisponible'], 'json_invalide' => [502, 'JSON'], 'bloque' => [422, 'sécurité']] as $m => [$code, $mot]) {
            $this->mode($m);
            file_put_contents($this->logGemini, '');
            $n = (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn();
            $r = $rania->post("/stagiaires/$s4/analyse", ['forcer' => true]);
            $t->verifier($r['statut'] === $code && str_contains((string)($r['json']['erreur'] ?? ''), $mot), "Gemini « $m » : HTTP $code et message clair");
            $t->egal($n, (int)$this->pdo->query('SELECT COUNT(*) FROM cv_analyses')->fetchColumn(), "Gemini « $m » : aucun résultat fictif enregistré");
            if ($m === 'panne') {
                $t->egal(2, count($this->requetesGemini()), 'erreur temporaire : une seule nouvelle tentative');
            }
        }
        $this->mode('ok');
        $r = $this->d($rania->get("/stagiaires/$s4/analyse"));
        $t->egal('gemini', $r['moteur'] ?? null, 'après un échec, la dernière analyse valide reste affichée');

        // CV illisible : pas d'appel à Gemini
        file_put_contents($this->logGemini, '');
        $ines->post("/stagiaires/$s2/cv", [], ['cv' => [$this->pdf, 'application/pdf', 'cv.pdf']]);
        $r = $ines->post("/stagiaires/$s2/analyse", ['forcer' => true]);
        $t->verifier($r['statut'] === 422 && count($this->requetesGemini()) === 0, 'CV sans texte exploitable : refus clair, rien n\'est envoyé à Gemini');

        // Historique : les anciennes analyses (ancien moteur, CNN) restent lisibles
        $this->pdo->exec("INSERT INTO cv_analyses (stagiaire_id, cv_fichier, cv_hash, modele, source, profil_json, synthese, nb_sujets_analyses, demandee_par, created_at)
            VALUES ($s2, 'uploads/ancien.pdf', REPEAT('a', 64), 'cnn-cv:non-entraine', 'texte', '{\"type\":\"cnn\",\"statut\":\"ok\",\"cnn\":{\"entraine\":false},\"competences\":[{\"nom\":\"Java\",\"domaines\":[],\"occurrences\":1}],\"resume\":\"Analyse CNN\"}', '', 0, 'admin', NOW())");
        $h = $this->d($ines->get("/stagiaires/$s2/analyse"));
        $t->verifier(($h['moteur'] ?? '') === 'cnn' && ($h['competencesExtraites'][0]['nom'] ?? '') === 'Java', 'ancienne analyse CNN conservée et consultable');
        $this->pdo->exec("INSERT INTO cv_analyses (stagiaire_id, cv_fichier, cv_hash, modele, source, profil_json, synthese, nb_sujets_analyses, demandee_par, created_at)
            VALUES ($s2, 'uploads/ancien.pdf', REPEAT('b', 64), 'ancien-moteur', 'texte', '{\"domaine_principal\":\"Web\",\"niveau\":\"Junior\",\"competences_techniques\":[{\"nom\":\"PHP\",\"niveau\":60,\"categorie\":\"langage\",\"preuve\":\"x\"}]}', '', 0, 'admin', NOW())");
        $h = $this->d($ines->get("/stagiaires/$s2/analyse"));
        $t->verifier(($h['moteur'] ?? '') === 'historique' && ($h['profilDetaille']['domainePrincipal'] ?? '') === 'Web', 'analyse historique (ancien moteur) conservée et consultable');

        // Encadreur et administrateur
        $cmp = $this->d($leila->get("/stagiaires/$s4/competences"));
        $t->verifier(($cmp['analyseDisponible'] ?? false) === true && count($cmp['analyse']['competencesHistoriques'] ?? []) > 0, 'l\'encadreur consulte les compétences issues de Gemini');
        $tab = $this->d($admin->get('/analyses'));
        $t->verifier(($tab['configuration']['moteur'] ?? '') === 'gemini' && $tab['configuration']['serviceDisponible'] === true && !str_contains(json_encode($tab), 'cle-de-test'), 'tableau des analyses : Gemini configuré, clé jamais exposée');
        $t->verifier(in_array('gemini', array_column($tab['analyses'], 'moteur'), true), 'liste des analyses avec le moteur Gemini');
        $t->egal(403, $ines->post("/stagiaires/$s4/analyse")['statut'], 'un stagiaire ne lance pas l\'analyse d\'un autre');
        $t->egal(403, $leila->post("/stagiaires/$s4/analyse")['statut'], 'l\'encadreur ne lance pas d\'analyse (consultation seulement)');
    }

    private function idsTries(array $liste): array
    {
        $ids = array_map(fn($s) => (int)$s['id'], $liste);
        sort($ids);
        return $ids;
    }
}
