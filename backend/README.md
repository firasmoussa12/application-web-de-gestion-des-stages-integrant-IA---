# Backend — API REST PHP (MVC)

Documentation complète : voir le `README.md` à la racine du projet.

```
composer install                 # (vendor/ est déjà fourni)
cp .env.example .env             # puis renseigner DB_* et GEMINI_API_KEY
php bin/migrate.php              # migrations non destructives
php bin/creer-admin.php admin    # compte administrateur
php -S 127.0.0.1:8000 -t public public/index.php   # serveur de développement
php tests/run.php                # tests (base dédiée gestion_stages_test)
```

Sous XAMPP, `backend/.htaccess` redirige `…/backend/api/*` vers `public/index.php` ;
seul `public/` est exposé. Routes : `routes/api.php`.
