// ============================================================
//  URL du backend PHP (XAMPP), SANS barre oblique finale.
//
//  Structure attendue sur le serveur :
//     C:\xampp\htdocs\stage\stage-gemini\backend\   →   http://localhost/stage/stage-gemini/backend
//  Le fichier backend/.htaccess redirige /api/... vers le Front Controller
//  backend/public/index.php.
//
//  Si vous placez le dossier ailleurs, modifiez uniquement API_PATH
//  puis relancez « npm start ».
//  Serveur PHP intégré (sans Apache) : API_PATH = '' et port 8000 :
//     php -S 127.0.0.1:8000 -t public public/index.php
// ============================================================
const API_PATH = '/stage/backend';
const API_PORT = '';

const enNavigateur = typeof window !== 'undefined' && !!window.location;
// Même nom d'hôte que la page (localhost ou 127.0.0.1) pour que le cookie de session suive.
const HOTE = enNavigateur && window.location.hostname ? window.location.hostname : 'localhost';
// En production (HTTPS), l'API est appelée en HTTPS ; en local, Apache écoute en HTTP (port 80).
const PROTOCOLE = enNavigateur && window.location.protocol === 'https:' ? 'https:' : 'http:';

export const API_BASE_URL = `${PROTOCOLE}//${HOTE}${API_PORT ? ':' + API_PORT : ''}${API_PATH}`;
/** Préfixe de toutes les routes REST (Front Controller). */
export const API_URL = `${API_BASE_URL}/api`;
