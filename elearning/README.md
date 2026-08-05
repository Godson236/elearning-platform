# Plateforme E-learning avec suivi intelligent des apprenants

Mémoire — Backend **Laravel 11 (API)** + Frontend **Vue.js 3** + **MySQL (XAMPP)**.

Fonctionnalités : cours/modules/leçons, quiz avec correction automatique, points, badges,
certificats PDF, et tableau de bord formateur (scores moyens, questions les plus difficiles,
apprenants inactifs).

---

## 0. Prérequis à installer sur votre machine

- **XAMPP** (Apache + MySQL) — déjà installé chez vous ✅
- **PHP 8.2+** avec les extensions `pdo_mysql`, `mbstring`, `openssl`, `dom` (incluses dans XAMPP)
- **Composer** : https://getcomposer.org/download/
- **Node.js 18+** (inclut npm) : https://nodejs.org/

Vérifiez avec :
```bash
php -v
composer -V
node -v
npm -v
```

---

## 1. Créer la base de données

1. Démarrez **Apache** et **MySQL** dans le panneau de contrôle XAMPP.
2. Ouvrez http://localhost/phpmyadmin
3. Cliquez sur **"Nouvelle base de données"**, nommez-la `elearning`,
   interclassement `utf8mb4_unicode_ci`, puis **Créer**.

---

## 2. Installer le backend Laravel

```bash
cd backend
composer install
copy .env.example .env        # sous Windows (ou: cp .env.example .env sous Mac/Linux)
php artisan key:generate
```

Le fichier `.env` est déjà préconfiguré pour XAMPP (`root`, sans mot de passe, base `elearning`).
Si votre MySQL XAMPP utilise un autre port ou mot de passe, ajustez `DB_PORT` / `DB_PASSWORD` dans `.env`.

Puis créez les tables et les données de démonstration :

```bash
php artisan migrate --seed
php artisan storage:link
```

Lancez le serveur backend :

```bash
php artisan serve
```

➡️ L'API est accessible sur **http://localhost:8000/api**

### Comptes de démonstration créés par le seeder

| Rôle       | Email                       | Mot de passe |
|------------|------------------------------|--------------|
| Admin      | admin@elearning.local        | password     |
| Formateur  | formateur@elearning.local    | password     |
| Apprenant  | apprenant@elearning.local    | password     |

Un cours d'exemple ("Introduction à la Comptabilité Générale") avec modules, leçons et un quiz
est déjà créé et publié.

---

## 3. Installer le frontend Vue.js

Dans un **second terminal** :

```bash
cd frontend
npm install
copy .env.example .env        # ou cp .env.example .env
npm run dev
```

➡️ L'application est accessible sur **http://localhost:5173**

Le fichier `.env` du frontend pointe déjà vers `http://localhost:8000/api` (le backend Laravel).

---

## 4. Utilisation

- Connectez-vous avec un compte **apprenant** pour suivre le cours de démo, passer le quiz,
  gagner des points/badges et télécharger un certificat une fois le cours à 100%.
- Connectez-vous avec un compte **formateur** pour créer vos propres cours (modules, leçons, quiz)
  et consulter le tableau de bord intelligent (scores moyens, difficultés, inactivité).

---

## 5. Build de production (optionnel, pour le jour de la soutenance)

```bash
cd frontend
npm run build
```

Le dossier `frontend/dist` contient les fichiers statiques prêts à être déployés
(vous pouvez les copier dans `htdocs` d'XAMPP si besoin, en gardant l'API Laravel
tournant séparément, ou héberger sur un service comme Netlify/Vercel).

---

## Structure du projet

```
elearning/
├── backend/              # API Laravel
│   ├── app/
│   │   ├── Http/Controllers/Api/     # Contrôleurs REST
│   │   ├── Models/                   # Modèles Eloquent
│   │   └── Services/GamificationService.php  # Logique points/badges/certificats
│   ├── database/migrations/          # Schéma de la base
│   ├── database/seeders/             # Données de démonstration
│   └── routes/api.php                # Toutes les routes API
└── frontend/              # Application Vue.js 3
    └── src/
        ├── views/                     # Pages (catalogue, cours, quiz, dashboards...)
        ├── views/instructor/          # Espace formateur
        ├── stores/auth.js             # Authentification (Pinia)
        └── services/api.js            # Client HTTP (Axios + token Sanctum)
```

## Notes techniques importantes pour votre mémoire

- **Authentification** : Laravel Sanctum (tokens API), rôles `admin` / `formateur` / `apprenant`.
- **Scoring automatique** : `QuizController::submit()` corrige chaque réponse côté serveur
  (jamais côté client, pour éviter la triche) et calcule un pourcentage.
- **Gamification** : `GamificationService` centralise l'attribution des points, la vérification
  des badges (seuils configurables en base via la table `badges`), et la génération des certificats.
- **Suivi d'inactivité** : chaque connexion/action met à jour `users.last_activity_at` ;
  le dashboard formateur calcule le nombre de jours d'inactivité par apprenant.
- **Certificat PDF** : généré à la volée avec `barryvdh/laravel-dompdf` à partir d'un template
  Blade (`resources/views/certificates/template.blade.php`), stocké dans `storage/app/public`.

## Dépannage

- **Erreur CORS** : vérifiez que `FRONTEND_URL` dans `backend/.env` correspond bien à
  `http://localhost:5173`, puis relancez `php artisan serve`.
- **"could not find driver" MySQL** : activez l'extension `pdo_mysql` dans `php.ini` (XAMPP l'a
  normalement déjà activée).
- **Le PDF ne se génère pas** : vérifiez que `php artisan storage:link` a bien été exécuté et que
  le dossier `storage/app/public` est accessible en écriture.
