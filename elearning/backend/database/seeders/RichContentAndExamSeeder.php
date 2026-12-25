<?php

namespace Database\Seeders;

use App\Models\Answer;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\User;
use Illuminate\Database\Seeder;

class RichContentAndExamSeeder extends Seeder
{
    public function run(): void
    {
        $richCourses = $this->courseCurriculum();

        foreach (Course::with('modules.lessons')->get() as $course) {
            if (! isset($richCourses[$course->title])) {
                continue;
            }

            $chapters = $richCourses[$course->title];

            foreach ($chapters as $orderIndex => $chapterData) {
                $order = $orderIndex + 1;

                // Réutiliser le premier module existant (pour préserver les IDs et les inscriptions/quiz liés)
                $module = null;
                if ($order === 1) {
                    $module = $course->modules->sortBy('order')->first();
                }

                if ($module) {
                    if (
                        str_starts_with($module->title, 'Module 1') ||
                        $module->title === $chapterData['title']
                    ) {
                        $module->update(['title' => $chapterData['title'], 'order' => $order]);
                    }
                } else {
                    $module = Module::firstOrCreate(
                        ['course_id' => $course->id, 'title' => $chapterData['title']],
                        ['order' => $order]
                    );
                }

                // Créer ou enrichir les leçons du chapitre
                foreach ($chapterData['lessons'] as $lIdx => $lessonData) {
                    $lOrder = $lIdx + 1;
                    $existingLesson = null;

                    if ($order === 1 && $lOrder === 1) {
                        $existingLesson = $module->lessons()->orderBy('order')->first();
                    }

                    if ($existingLesson) {
                        $isPlaceholder = str_contains((string) $existingLesson->content, 'Le contenu professionnel de la leçon');
                        if ($isPlaceholder || $existingLesson->title === $lessonData['title']) {
                            $existingLesson->update([
                                'title' => $lessonData['title'],
                                'content' => $lessonData['content'],
                                'duration_minutes' => $lessonData['duration'],
                                'order' => $lOrder,
                            ]);
                        }
                    } else {
                        Lesson::firstOrCreate(
                            ['module_id' => $module->id, 'title' => $lessonData['title']],
                            [
                                'content' => $lessonData['content'],
                                'duration_minutes' => $lessonData['duration'],
                                'order' => $lOrder,
                            ]
                        );
                    }
                }
            }
        }

        // Ajouter 2 examens surveillés réels (avec QCM + question ouverte)
        $this->seedProctoredExams();
    }

    private function seedProctoredExams(): void
    {
        $exams = [
            'Programmation Orientée Objet en PHP / Laravel' => [
                'title' => 'Examen surveillé : POO, Architecture MVC & API REST Laravel 11',
                'description' => 'Évaluation finale surveillée (chrono serveur, plein écran, 3 sorties max = envoi auto à vérifier). Comporte 3 QCM (auto-corrigés) et 1 question ouverte (corrigée par l\'enseignant).',
                'passing_score' => 50,
                'time_limit_minutes' => 15,
                'max_tab_switches' => 3,
                'allow_camera_check' => true,
                'questions' => [
                    [
                        'type' => 'mcq',
                        'points' => 4,
                        'text' => 'Dans une API REST Laravel 11, quel élément permet d\'intercepter une requête avant le contrôleur pour vérifier que le compte étudiant est validé ?',
                        'answers' => [
                            ['Un Middleware HTTP personnalisé', true],
                            ['Une migration SQL', false],
                            ['Un fichier Blade PDF', false],
                            ['Une feuille de style Tailwind', false],
                        ],
                    ],
                    [
                        'type' => 'mcq',
                        'points' => 3,
                        'text' => 'Quel principe POO permet à une classe fille de redéfinir le comportement d\'une méthode héritée de sa classe parente ?',
                        'answers' => [
                            ['Le polymorphisme (redéfinition)', true],
                            ['La concaténation', false],
                            ['La normalisation 3FN', false],
                            ['Le routage statique', false],
                        ],
                    ],
                    [
                        'type' => 'mcq',
                        'points' => 3,
                        'text' => 'Quelle méthode Eloquent charge les relations en une seule requête supplémentaire afin d\'éviter le problème N+1 ?',
                        'answers' => [
                            ['with()', true],
                            ['truncate()', false],
                            ['hash()', false],
                            ['redirect()', false],
                        ],
                    ],
                    [
                        'type' => 'open',
                        'points' => 10,
                        'text' => 'Question ouverte : Expliquez brièvement pourquoi il est recommandé de découpler le backend (API REST Laravel) du frontend (SPA Vue.js) dans une plateforme e-learning moderne.',
                        'answers' => [],
                    ],
                ],
            ],
            'Modélisation et Conception de Bases de Données' => [
                'title' => 'Examen surveillé : Modélisation UML, MERISE & Normalisation',
                'description' => 'Évaluation finale surveillée (chrono serveur, plein écran, politique graduée à 3 avertissements). Comporte 3 QCM et 1 question ouverte.',
                'passing_score' => 50,
                'time_limit_minutes' => 15,
                'max_tab_switches' => 3,
                'allow_camera_check' => true,
                'questions' => [
                    [
                        'type' => 'mcq',
                        'points' => 4,
                        'text' => 'Lors du passage du MCD (MERISE) au MLD relationnel, comment traduit-on une association de cardinalité (0,N) — (0,N) ?',
                        'answers' => [
                            ['Par la création d\'une table d\'association contenant les deux clés étrangères', true],
                            ['Par la suppression des deux entités', false],
                            ['Par une colonne texte JSON obligatoire', false],
                            ['Par une contrainte UNIQUE sur le nom', false],
                        ],
                    ],
                    [
                        'type' => 'mcq',
                        'points' => 3,
                        'text' => 'En UML, quel symbole graphique représente une composition ?',
                        'answers' => [
                            ['Un losange plein (noir) du côté du composite', true],
                            ['Un losange vide (blanc)', false],
                            ['Une flèche pointillée sans pointe', false],
                            ['Un cercle barré', false],
                        ],
                    ],
                    [
                        'type' => 'mcq',
                        'points' => 3,
                        'text' => 'Quelle contrainte SQL empêche l\'insertion d\'un identifiant inexistant dans la table référencée ?',
                        'answers' => [
                            ['FOREIGN KEY', true],
                            ['DEFAULT', false],
                            ['ORDER BY', false],
                            ['GROUP BY', false],
                        ],
                    ],
                    [
                        'type' => 'open',
                        'points' => 10,
                        'text' => 'Question ouverte : Pourquoi a-t-on ajouté une table de jointure « enrollment_modules » (inscription_module) pour permettre à un étudiant de choisir certains chapitres d\'un cours ?',
                        'answers' => [],
                    ],
                ],
            ],
        ];

        $sampleQuiz = null;

        foreach ($exams as $courseTitle => $examData) {
            $course = Course::where('title', $courseTitle)->with('modules')->first();
            if (! $course) {
                continue;
            }

            $targetModule = $course->modules->sortByDesc('order')->first();
            if (! $targetModule) {
                continue;
            }

            // Ne pas déclencher de duplication d'événement calendrier si l'examen existe déjà
            $quiz = Quiz::where('module_id', $targetModule->id)
                ->where('title', $examData['title'])
                ->first();

            if (! $quiz) {
                $quiz = Quiz::withoutEvents(fn () => Quiz::create([
                    'module_id' => $targetModule->id,
                    'title' => $examData['title'],
                    'description' => $examData['description'],
                    'passing_score' => $examData['passing_score'],
                    'time_limit_minutes' => $examData['time_limit_minutes'],
                    'is_exam' => true,
                    'max_tab_switches' => $examData['max_tab_switches'],
                    'allow_camera_check' => $examData['allow_camera_check'],
                ]));

                foreach ($examData['questions'] as $idx => $qData) {
                    $question = Question::create([
                        'quiz_id' => $quiz->id,
                        'question_text' => $qData['text'],
                        'type' => $qData['type'],
                        'points' => $qData['points'],
                        'order' => $idx + 1,
                    ]);

                    if ($qData['type'] === 'mcq') {
                        foreach ($qData['answers'] as [$aText, $isCorrect]) {
                            Answer::create([
                                'question_id' => $question->id,
                                'answer_text' => $aText,
                                'is_correct' => $isCorrect,
                            ]);
                        }
                    }
                }
            }

            if ($courseTitle === 'Programmation Orientée Objet en PHP / Laravel') {
                $sampleQuiz = $quiz;
            }
        }

        // Créer 1 copie d'examen "à vérifier" pour le tableau de bord formateur
        if ($sampleQuiz) {
            $fatou = User::where('email', 'fatou.diallo@groupeisi.com')->first();
            if ($fatou && ! QuizAttempt::where('user_id', $fatou->id)->where('quiz_id', $sampleQuiz->id)->exists()) {
                $sampleQuiz->load('questions.answers');

                $attempt = QuizAttempt::create([
                    'user_id' => $fatou->id,
                    'quiz_id' => $sampleQuiz->id,
                    'score' => 7,
                    'total_points' => 20,
                    'score_percent' => 35,
                    'passed' => false,
                    'tab_switch_count' => 3,
                    'camera_consented' => true,
                    'auto_submitted' => true,
                    'review_status' => 'pending_review',
                    'started_at' => now()->subHours(2),
                    'expires_at' => now()->subHours(2)->addMinutes(15),
                    'finished_at' => now()->subHours(2)->addMinutes(9),
                ]);

                foreach ($sampleQuiz->questions as $qIdx => $question) {
                    if ($question->type === 'open') {
                        QuizAttemptAnswer::create([
                            'quiz_attempt_id' => $attempt->id,
                            'question_id' => $question->id,
                            'answer_id' => null,
                            'open_answer' => "Le découplage API REST / SPA permet de séparer la logique métier (Laravel) de l'interface (Vue.js). On peut ainsi héberger le frontend sur un CDN rapide (Vercel), réutiliser l'API pour une future application mobile et mieux sécuriser les échanges avec Sanctum et CORS.",
                            'is_correct' => false,
                            'points_awarded' => null,
                        ]);
                    } else {
                        $wantCorrect = $qIdx < 2;
                        $ans = $question->answers->firstWhere('is_correct', $wantCorrect) ?? $question->answers->first();
                        QuizAttemptAnswer::create([
                            'quiz_attempt_id' => $attempt->id,
                            'question_id' => $question->id,
                            'answer_id' => $ans?->id,
                            'is_correct' => (bool) ($ans?->is_correct),
                            'points_awarded' => $ans?->is_correct ? $question->points : 0,
                        ]);
                    }
                }
            }
        }
    }

    private function courseCurriculum(): array
    {
        return [
            'Programmation Orientée Objet en PHP / Laravel' => [
                [
                    'title' => 'Chapitre 1 : Fondamentaux de la POO en PHP 8',
                    'lessons' => [
                        [
                            'title' => 'Classes, objets, encapsulation et typage strict',
                            'duration' => 35,
                            'content' => "Objectifs pédagogiques :\nÀ la fin de cette leçon, vous saurez modéliser une entité métier en PHP 8 avec encapsulation et typage strict.\n\n1. Qu'est-ce qu'une classe ?\nUne classe est un plan (moule) regroupant des attributs (données) et des méthodes (comportements). Un objet est une instance concrète de cette classe.\n\n2. Encapsulation (public, protected, private)\nL'encapsulation protège l'état interne de l'objet. Par exemple, le solde de points XP d'un étudiant ne doit pas être modifié librement : on passe par une méthode dédiée awardPoints(int \$pts).\n\n3. Exemple concret PHP 8 :\nclass Student {\n    public function __construct(\n        private string \$name,\n        private int \$points = 0\n    ) {}\n\n    public function addPoints(int \$xp): void {\n        if (\$xp > 0) \$this->points += \$xp;\n    }\n}\n\nÀ retenir :\n• Utilisez toujours la promotion de propriétés dans le constructeur.\n• Préférez private / protected pour maîtriser les invariants métier.",
                        ],
                        [
                            'title' => 'Héritage, interfaces et polymorphisme',
                            'duration' => 40,
                            'content' => "Objectifs pédagogiques :\nComprendre comment structurer une hiérarchie maintenable en évitant la duplication de code.\n\n1. L'héritage (extends)\nPermet à une classe enfant de réutiliser les propriétés et méthodes d'une classe parente. Attention à ne pas abuser de l'héritage profond : privilégiez la composition quand il s'agit d'un rôle plutôt que d'une nature.\n\n2. Les interfaces (implements)\nUne interface définit un contrat (signatures de méthodes sans implémentation). Dans Laravel, les contrôleurs et services reposent largement sur les contrats (injection de dépendances).\n\n3. Polymorphisme\nPlusieurs classes implémentant la même interface peuvent être traitées de façon uniforme.\n\nExercice pratique :\nCréez une interface Evaluable contenant computeScore(): int, puis implémentez-la dans QuizAttempt et PracticalWork.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Architecture MVC & ORM Eloquent',
                    'lessons' => [
                        [
                            'title' => 'Le motif MVC dans Laravel 11',
                            'duration' => 30,
                            'content' => "Laravel applique le motif Modèle–Vue–Contrôleur :\n\n• Modèle (app/Models) : représente les tables SQL via Eloquent ORM (relations, casts, scopes).\n• Contrôleur (app/Http/Controllers/Api) : reçoit la requête HTTP, valide les données, appelle la logique métier et retourne une réponse JSON.\n• Vue : dans notre architecture découplée SPA/API, la couche Vue est assurée côté client par Vue.js 3.\n\nBonnes pratiques :\n• Gardez vos contrôleurs légers : placez la logique métier complexe (ex : gamification, calcul de série active) dans des classes de services (app/Services).\n• Utilisez toujours \$request->validate(...) pour bloquer les entrées invalides avant tout traitement.",
                        ],
                        [
                            'title' => 'Relations Eloquent & prévention du problème N+1',
                            'duration' => 45,
                            'content' => "Les relations essentielles d'Eloquent :\n\n1. One-to-Many (hasMany / belongsTo)\nEx : Un Course possède plusieurs Modules (chapitres). Chaque Module appartient à un Course.\n\n2. Many-to-Many (belongsToMany)\nEx : Une Enrollment (inscription) peut sélectionner plusieurs Modules grâce à la table pivot enrollment_modules (inscription_module).\n\n3. Le piège du problème N+1\nSi vous chargez 20 cours puis accédez à \$course->formateur->name dans une boucle, Laravel exécute 1 + 20 = 21 requêtes SQL !\nSolution : le chargement avide (Eager Loading) :\nCourse::with(['formateur:id,name', 'modules.lessons'])->get();\nCela réduit 21 requêtes à seulement 3 requêtes rapides.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 3 : Sécurité API REST, Sanctum & Déploiement',
                    'lessons' => [
                        [
                            'title' => 'Authentification par jetons avec Laravel Sanctum',
                            'duration' => 35,
                            'content' => "Pourquoi utiliser Sanctum pour une SPA ?\n\nSanctum génère des jetons d'accès Bearer stockés hachés en SHA-256 dans la table personal_access_tokens.\n\nFlux complet :\n1. L'étudiant soumet ses identifiants sur POST /api/login.\n2. Laravel vérifie le hash BCrypt avec Hash::check().\n3. Sanctum crée un token unique et le retourne au client Vue.js.\n4. Axios ajoute automatiquement l'en-tête Authorization: Bearer <token>.\n5. Les middlewares auth:sanctum et approved vérifient respectivement l'identité et la validation du compte par l'admin.\n\nRègle de sécurité :\nLorsqu'un administrateur refuse un compte, tous ses tokens sont immédiatement révoqués via \$user->tokens()->delete().",
                        ],
                        [
                            'title' => 'CORS, validation stricte et préparation à l\'examen',
                            'duration' => 25,
                            'content' => "1. Politique CORS (Cross-Origin Resource Sharing)\nComme le frontend (Vercel) et le backend (Alwaysdata) résident sur deux domaines distincts, Laravel doit explicitement autoriser l'origine du frontend dans config/cors.php.\n\n2. Validation des fichiers et entrées\nToujours valider le type MIME et la taille maximale des PDF téléversés.\n\n3. Déploiement continu\n• Frontend : push sur GitHub → build automatique Vite sur Vercel.\n• Backend : git pull + php artisan migrate --force + optimize:clear sur Alwaysdata.\n\nVous êtes prêt à passer l'examen surveillé ci-dessous !",
                        ],
                    ],
                ],
            ],
            'Développement Web Moderne avec Vue.js' => [
                [
                    'title' => 'Chapitre 1 : Composition API & Réactivité Vue 3',
                    'lessons' => [
                        [
                            'title' => 'ref(), reactive(), computed() et cycle de vie',
                            'duration' => 35,
                            'content' => "Dans Vue 3 (<script setup>), la réactivité repose sur les Proxies JavaScript.\n\n• ref(valeur) : idéal pour les primitives (string, number, boolean). On lit/écrit via .value en JavaScript, mais directement sans .value dans le <template>.\n• computed(() => ...) : propriété dérivée mise en cache automatiquement (ex : totalLessons, filteredUsers).\n• onMounted() : exécuté une fois le composant inséré dans le DOM, parfait pour lancer vos appels Axios initiaux.",
                        ],
                        [
                            'title' => 'Directives essentielles et importance de :key',
                            'duration' => 30,
                            'content' => "Directives incontournables :\n• v-if / v-else-if / v-else : rendu conditionnel réel dans le DOM.\n• v-for=\"item in list\" :key=\"item.id\" : la clé unique permet à l'algorithme de réconciliation du DOM virtuel de ne mettre à jour que les éléments modifiés.\n• v-model : liaison bidirectionnelle pour les formulaires.\n• @submit.prevent : intercepte la soumission sans recharger la page.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Routage Vue Router & État global Pinia',
                    'lessons' => [
                        [
                            'title' => 'Navigation sécurisée avec beforeEach',
                            'duration' => 35,
                            'content' => "Vue Router transforme l'application en Single Page Application (SPA) fluide sans rechargement complet.\n\nGardes de navigation (Navigation Guards) :\nDans router/index.js, router.beforeEach() contrôle avant chaque transition :\n• Si la route exige requiresAuth et que l'utilisateur n'est pas connecté → redirection vers /login.\n• Si le compte est pending → redirection forcée vers /en-attente.\n• Si un rôle précis est exigé (admin / formateur) → vérification côté client ET toujours revérifiée côté API Laravel !",
                        ],
                        [
                            'title' => 'Centraliser l\'authentification avec Pinia',
                            'duration' => 30,
                            'content' => "Pinia est le store officiel de Vue 3.\n\nUn store auth.js centralise :\n• state : user, token (synchronisés avec localStorage).\n• getters : isAuthenticated, isAdmin, isFormateur, isPending, isApproved.\n• actions : login(), register(), fetchMe(), logout().\n\nAvantage : tous les composants (NavBar, StudentDashboard, CourseDetail, PendingApproval) réagissent instantanément aux changements d'état.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 3 : Consommation d\'API Axios & Visualisation Chart.js',
                    'lessons' => [
                        [
                            'title' => 'Intercepteurs Axios et résolution dynamique d\'environnement',
                            'duration' => 30,
                            'content' => "Un intercepteur de requête ajoute automatiquement Authorization: Bearer <token> à chaque appel.\nUn intercepteur de réponse détecte les erreurs 401 (session expirée ou révoquée) pour nettoyer le stockage local et rediriger proprement vers /login.\n\nLa détection dynamique d'URL permet d'utiliser localhost:8000/api en développement et l'API HTTPS Alwaysdata en production sans changer le code.",
                        ],
                    ],
                ],
            ],
            'Modélisation et Conception de Bases de Données' => [
                [
                    'title' => 'Chapitre 1 : Méthode MERISE & Diagrammes UML',
                    'lessons' => [
                        [
                            'title' => 'Du besoin métier au MCD (entités, associations, cardinalités)',
                            'duration' => 40,
                            'content' => "La conception rigoureuse d'une base de données commence avant toute ligne de SQL :\n\n1. Recensement des règles de gestion\nEx : « Un cours contient plusieurs chapitres. Un étudiant peut s'inscrire à tout le cours ou uniquement à certains chapitres. »\n\n2. Entités et identifiants\nChaque entité possède un identifiant unique (clé primaire).\n\n3. Cardinalités (0,1 / 1,1 / 0,N / 1,N)\n• (1,N) — (0,N) donne naissance à une table d'association lors du passage au MLD (ex : enrollment_modules / inscription_module).",
                        ],
                        [
                            'title' => 'Diagramme de classes UML : association, agrégation, composition',
                            'duration' => 35,
                            'content' => "Différence clé à maîtriser :\n• Association simple : deux classes collaborent indépendamment.\n• Agrégation (losange vide) : relation tout/partie faible — la partie survit à la destruction du tout.\n• Composition (losange plein) : relation tout/partie forte — la suppression du tout entraîne la suppression en cascade de ses parties (cascadeOnDelete() en Laravel).\n\nExemple dans notre plateforme : la relation Course → Module → Lesson est une composition.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Normalisation & Intégrité Référentielle',
                    'lessons' => [
                        [
                            'title' => 'Les trois premières formes normales (1FN, 2FN, 3FN)',
                            'duration' => 40,
                            'content' => "Pourquoi normaliser ? Pour éliminer les anomalies d'insertion, de mise à jour et de suppression.\n\n• 1FN : chaque colonne contient une valeur atomique (pas de liste séparée par des virgules).\n• 2FN : en 1FN + tout attribut non-clé dépend de la TOTALITÉ de la clé primaire.\n• 3FN : en 2FN + aucune dépendance transitive entre attributs non-clés.",
                        ],
                        [
                            'title' => 'Clés étrangères et stratégies de suppression',
                            'duration' => 30,
                            'content' => "Deux stratégies courantes lors de la suppression d'un enregistrement parent :\n\n• ON DELETE CASCADE : supprime automatiquement les enregistrements enfants (ex : supprimer une inscription supprime ses lignes dans enrollment_modules).\n• ON DELETE SET NULL : conserve la trace historique mais met la clé étrangère à NULL (ex : approved_by si le compte admin est retiré).",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 3 : Validation & Étude de Cas E-Learning',
                    'lessons' => [
                        [
                            'title' => 'Modéliser les inscriptions partielles et la règle RG6',
                            'duration' => 35,
                            'content' => "Étude de cas réelle de notre plateforme :\n\n1. Table enrollments : stocke (user_id, course_id, all_modules, progress_percent, completed_at).\n2. Table enrollment_modules (inscription_module) : stocke (enrollment_id, module_id) avec contrainte UNIQUE.\n3. Calcul de progression : basé sur les leçons des chapitres sélectionnés.\n4. Règle RG6 : le certificat PDF officiel exige impérativement 100 % de TOUS les chapitres du cours, jamais un seul chapitre isolé.",
                        ],
                    ],
                ],
            ],
            'Introduction au Génie Informatique' => [
                [
                    'title' => 'Chapitre 1 : Cycle de Vie Logiciel & Analyse',
                    'lessons' => [
                        [
                            'title' => 'Modèles en cascade, cycle en V et méthodes Agiles',
                            'duration' => 35,
                            'content' => "Le génie logiciel regroupe les méthodes, outils et bonnes pratiques permettant de livrer un logiciel fiable, maintenable et sécurisé.\n\n• Cascade : séquentiel, adapté aux cahiers des charges figés.\n• Cycle en V : associe chaque phase de spécification à une phase de test correspondante.\n• Agile (Scrum) : itératif et incrémental par sprints courts, idéal pour les applications web évolutives.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Algorithmique & Qualité Logicielle',
                    'lessons' => [
                        [
                            'title' => 'De l\'algorithme au programme testable',
                            'duration' => 35,
                            'content' => "Un algorithme est une suite finie d'instructions non ambiguës résolvant un problème indépendant du langage.\nAvant de coder, analysez la complexité temporelle (O(n), O(log n)) et les cas limites (tableau vide, valeur nulle, droits insuffisants).",
                        ],
                    ],
                ],
            ],
            'Architecture des Ordinateurs' => [
                [
                    'title' => 'Chapitre 1 : Processeur & Hiérarchie Mémoire',
                    'lessons' => [
                        [
                            'title' => 'CPU, UAL, registres et architecture Von Neumann',
                            'duration' => 40,
                            'content' => "L'architecture de Von Neumann regroupe programmes et données dans une même mémoire centrale.\nLe CPU enchaîne le cycle Fetch → Decode → Execute grâce à l'Unité de Commande, l'UAL (calculs arithmétiques/logiques) et les registres ultra-rapides.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Mémoires Cache, RAM & Entrées/Sorties',
                    'lessons' => [
                        [
                            'title' => 'Pourquoi la hiérarchie mémoire est indispensable',
                            'duration' => 30,
                            'content' => "Plus une mémoire est rapide, plus elle est chère et petite : Registres < Cache L1/L2/L3 (SRAM) < RAM (DRAM) < SSD NVMe.\nLe cache exploite la localité temporelle et spatiale pour accélérer l'exécution.",
                        ],
                    ],
                ],
            ],
            'Optimisation et requêtes SQL Avancées' => [
                [
                    'title' => 'Chapitre 1 : Jointures Complexes & Sous-Requêtes',
                    'lessons' => [
                        [
                            'title' => 'INNER JOIN, LEFT JOIN, GROUP BY et HAVING',
                            'duration' => 40,
                            'content' => "• INNER JOIN : retourne uniquement les correspondances entre deux tables.\n• LEFT JOIN : conserve toutes les lignes de la table de gauche (utile pour lister les étudiants n'ayant encore aucun quiz).\n• HAVING : filtre les groupes créés par GROUP BY (ex : moyenne aux quiz < 50 % pour repérer les étudiants en difficulté).",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Indexation & Analyse avec EXPLAIN',
                    'lessons' => [
                        [
                            'title' => 'Lire un plan d\'exécution MySQL et choisir les bons index',
                            'duration' => 45,
                            'content' => "La commande EXPLAIN révèle si MySQL effectue un balayage complet (type: ALL) ou exploite un index (type: ref / const).\nAttention : trop d'index ralentit les écritures (INSERT, UPDATE, DELETE) et consomme de la mémoire disque.",
                        ],
                    ],
                ],
            ],
            'Fondations des Réseaux Informatiques' => [
                [
                    'title' => 'Chapitre 1 : Modèles OSI & TCP/IP',
                    'lessons' => [
                        [
                            'title' => 'Les 7 couches du modèle OSI et l\'encapsulation',
                            'duration' => 35,
                            'content' => "Chaque couche ajoute son propre en-tête (encapsulation) :\n7. Application (HTTP, DNS, DHCP)\n6. Présentation (TLS/SSL)\n5. Session\n4. Transport (TCP/UDP)\n3. Réseau (IP, routage)\n2. Liaison de données (Ethernet, adresses MAC)\n1. Physique (câbles, fibre, ondes Wi-Fi).",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Adressage IPv4 & Sous-Réseautage',
                    'lessons' => [
                        [
                            'title' => 'Calculer masque, adresse réseau et hôtes utilisables',
                            'duration' => 40,
                            'content' => "Un réseau /24 (255.255.255.0) laisse 8 bits pour les hôtes : 2^8 − 2 = 254 adresses utilisables (on exclut l'adresse réseau et l'adresse de diffusion broadcast).\nLe serveur DHCP attribue dynamiquement IP, masque, passerelle et DNS aux postes clients.",
                        ],
                    ],
                ],
            ],
            'Routage et Commutation Réseaux' => [
                [
                    'title' => 'Chapitre 1 : Commutation Couche 2 & VLANs',
                    'lessons' => [
                        [
                            'title' => 'Segmenter un réseau campus avec 802.1Q',
                            'duration' => 40,
                            'content' => "Un VLAN isole logiquement des groupes d'équipements (ex : VLAN Étudiants, VLAN Enseignants, VLAN Administration) sur les mêmes switches physiques.\nLes liens Trunk (norme 802.1Q) transportent plusieurs VLANs étiquetés entre commutateurs.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Protocoles de Routage Dynamique',
                    'lessons' => [
                        [
                            'title' => 'RIP, OSPF et sélection du meilleur chemin',
                            'duration' => 45,
                            'content' => "OSPF (Open Shortest Path First) est un protocole à état de liens (Link-State) utilisant l'algorithme de Dijkstra pour calculer l'arbre des plus courts chemins. Contrairement à RIP limité à 15 sauts, OSPF converge rapidement dans les réseaux d'entreprise.",
                        ],
                    ],
                ],
            ],
            'Introduction à la Cybersécurité' => [
                [
                    'title' => 'Chapitre 1 : Triade CIA & Menaces Courantes',
                    'lessons' => [
                        [
                            'title' => 'Confidentialité, Intégrité, Disponibilité & Ingénierie Sociale',
                            'duration' => 35,
                            'content' => "La sécurité repose sur la triade CIA :\n• Confidentialité : seuls les utilisateurs autorisés accèdent aux données.\n• Intégrité : les données ne sont ni altérées ni falsifiées.\n• Disponibilité : le service reste accessible quand on en a besoin.\n\nLes attaques les plus fréquentes restent le phishing, l'exploitation d'injections SQL et les mots de passe faibles.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : Protection des Données & Loi 2008-12',
                    'lessons' => [
                        [
                            'title' => 'Hachage BCrypt, HTTPS et vie privée des étudiants',
                            'duration' => 35,
                            'content' => "Au Sénégal, la loi n° 2008-12 encadre la protection des données à caractère personnel.\nDans notre plateforme :\n• Les mots de passe sont hachés avec BCrypt (jamais en clair).\n• Le mode examen surveillé demande le consentement explicite de l'étudiant et n'enregistre aucune vidéo ni audio.",
                        ],
                    ],
                ],
            ],
            'Sécurisation des Réseaux et Infrastructures' => [
                [
                    'title' => 'Chapitre 1 : Pare-feux & Moindre Privilège',
                    'lessons' => [
                        [
                            'title' => 'Filtrage stateful et segmentation DMZ',
                            'duration' => 40,
                            'content' => "Un pare-feu stateful maintient une table d'état des connexions TCP/UDP actives. Associé à une DMZ (Zone Démilitarisée) et au principe du moindre privilège, il limite considérablement l'impact d'une compromission.",
                        ],
                    ],
                ],
                [
                    'title' => 'Chapitre 2 : VPN & Chiffrement des Flux',
                    'lessons' => [
                        [
                            'title' => 'Sécuriser l\'accès distant avec IPsec et WireGuard',
                            'duration' => 40,
                            'content' => "Un VPN crée un tunnel chiffré de bout en bout à travers Internet. Il garantit confidentialité et authentification mutuelle pour l'administration sécurisée des serveurs de production.",
                        ],
                    ],
                ],
            ],
        ];
    }
}
