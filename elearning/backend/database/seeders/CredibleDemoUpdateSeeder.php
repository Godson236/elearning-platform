<?php

namespace Database\Seeders;

use App\Models\AcademicEvent;
use App\Models\ActivityLog;
use App\Models\Answer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\User;
use App\Services\GamificationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CredibleDemoUpdateSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BadgeSeeder::class);

        $gamification = app(GamificationService::class);
        $formateur = User::where('role', 'formateur')->first() ?? User::where('role', 'admin')->first();

        if (! $formateur) {
            $this->command?->warn('Aucun formateur ou administrateur trouvé. Seeder ignoré.');
            return;
        }

        // 1. Remplacer les questions génériques par de vraies questions techniques
        $this->seedRealQuizQuestions();

        // 2. Ajouter des événements réalistes dans le calendrier académique
        $this->seedAcademicEvents($formateur);

        // 3. Créer 9 étudiants fictifs (dont 2 en difficulté et 2 inactifs)
        $this->seedFictionalStudents($formateur, $gamification);

        // 4. Enrichir le compte démo apprenant@elearning.local (streak 5j + 310 XP -> "Expert en herbe : 310 / 500")
        $this->enrichDemoLearner($gamification);
    }

    private function seedRealQuizQuestions(): void
    {
        $bank = [
            'Introduction au Génie Informatique' => [
                [
                    'question' => 'Quelle phase du cycle de vie logiciel vise à vérifier que le produit répond aux besoins du client ?',
                    'points' => 4,
                    'answers' => [
                        ['La phase de tests et validation', true],
                        ['La phase de compilation uniquement', false],
                        ['La phase de déploiement DNS', false],
                        ['La phase d\'archivage des logs', false],
                    ],
                ],
                [
                    'question' => 'Quel diagramme UML représente principalement les interactions entre les acteurs et le système ?',
                    'points' => 3,
                    'answers' => [
                        ['Le diagramme de cas d\'utilisation', true],
                        ['Le diagramme de déploiement', false],
                        ['Le diagramme de composants', false],
                        ['Le diagramme de paquets', false],
                    ],
                ],
                [
                    'question' => 'Quelle est la différence principale entre un algorithme et un programme ?',
                    'points' => 3,
                    'answers' => [
                        ['Un algorithme décrit la logique indépendamment du langage, un programme est son implémentation', true],
                        ['Un algorithme s\'exécute uniquement sur GPU', false],
                        ['Un programme ne contient jamais de boucles', false],
                        ['Il n\'y a aucune différence entre les deux', false],
                    ],
                ],
            ],
            'Architecture des Ordinateurs' => [
                [
                    'question' => 'Quel composant du processeur effectue les opérations arithmétiques et logiques ?',
                    'points' => 4,
                    'answers' => [
                        ['L\'Unité Arithmétique et Logique (UAL / ALU)', true],
                        ['Le contrôleur Ethernet', false],
                        ['La mémoire ROM BIOS', false],
                        ['Le bus PCI Express', false],
                    ],
                ],
                [
                    'question' => 'Pourquoi la mémoire cache L1/L2 est-elle plus rapide que la RAM ?',
                    'points' => 3,
                    'answers' => [
                        ['Parce qu\'elle est intégrée au plus près du cœur CPU et utilise de la SRAM', true],
                        ['Parce qu\'elle stocke les fichiers sur un disque SSD NVMe', false],
                        ['Parce qu\'elle possède une capacité plus grande que le disque dur', false],
                        ['Parce qu\'elle passe par la carte réseau', false],
                    ],
                ],
                [
                    'question' => 'Dans l\'architecture de Von Neumann, où sont stockés les programmes et les données ?',
                    'points' => 3,
                    'answers' => [
                        ['Dans une même mémoire centrale partagée', true],
                        ['Exclusivement dans le registre d\'état', false],
                        ['Dans deux serveurs physiques séparés', false],
                        ['Directement dans l\'alimentation', false],
                    ],
                ],
            ],
            'Modélisation et Conception de Bases de Données' => [
                [
                    'question' => 'À quoi sert une clé étrangère (Foreign Key) dans une base de données relationnelle ?',
                    'points' => 4,
                    'answers' => [
                        ['À garantir l\'intégrité référentielle entre deux tables', true],
                        ['À chiffrer automatiquement les mots de passe', false],
                        ['À compresser les fichiers images stockés en base', false],
                        ['À remplacer l\'index primaire dans toutes les requêtes', false],
                    ],
                ],
                [
                    'question' => 'En UML, quelle est la particularité d\'une relation de composition par rapport à une agrégation ?',
                    'points' => 3,
                    'answers' => [
                        ['La destruction du tout entraîne la destruction de ses parties', true],
                        ['Les parties peuvent toujours exister sans le tout', false],
                        ['Elle représente obligatoirement un héritage multiple', false],
                        ['Elle s\'applique uniquement aux interfaces graphiques', false],
                    ],
                ],
                [
                    'question' => 'Quel est l\'objectif principal de la troisième forme normale (3FN) ?',
                    'points' => 3,
                    'answers' => [
                        ['Éliminer les dépendances transitives pour éviter les redondances', true],
                        ['Dupliquer toutes les colonnes dans une seule table', false],
                        ['Supprimer toutes les clés primaires', false],
                        ['Remplacer SQL par du XML', false],
                    ],
                ],
            ],
            'Optimisation et requêtes SQL Avancées' => [
                [
                    'question' => 'Quelle commande SQL permet d\'analyser le plan d\'exécution d\'une requête lente ?',
                    'points' => 4,
                    'answers' => [
                        ['EXPLAIN', true],
                        ['DESCRIBE TABLE', false],
                        ['TRUNCATE', false],
                        ['GRANT', false],
                    ],
                ],
                [
                    'question' => 'Quelle est la différence entre un INNER JOIN et un LEFT JOIN ?',
                    'points' => 3,
                    'answers' => [
                        ['LEFT JOIN conserve toutes les lignes de la table de gauche même sans correspondance', true],
                        ['INNER JOIN supprime les lignes de la table de base', false],
                        ['LEFT JOIN fonctionne uniquement sur deux colonnes numériques', false],
                        ['Il n\'existe aucune différence de résultat', false],
                    ],
                ],
                [
                    'question' => 'Quel inconvénient entraîne la création excessive d\'index sur une table ?',
                    'points' => 3,
                    'answers' => [
                        ['Un ralentissement des opérations INSERT, UPDATE et DELETE', true],
                        ['L\'impossibilité d\'utiliser la clause WHERE', false],
                        ['La suppression automatique des clés étrangères', false],
                        ['L\'arrêt du serveur MySQL', false],
                    ],
                ],
            ],
            'Développement Web Moderne avec Vue.js' => [
                [
                    'question' => 'Dans la Composition API de Vue 3, pourquoi ajoute-t-on l\'attribut :key dans une boucle v-for ?',
                    'points' => 4,
                    'answers' => [
                        ['Pour permettre à Vue d\'identifier et mettre à jour efficacement chaque nœud du DOM virtuel', true],
                        ['Pour chiffrer les données affichées dans la liste', false],
                        ['Pour trier automatiquement les éléments par ordre alphabétique', false],
                        ['Pour transformer la liste en formulaire HTML', false],
                    ],
                ],
                [
                    'question' => 'Quel outil est le gestionnaire d\'état officiel recommandé pour Vue.js 3 ?',
                    'points' => 3,
                    'answers' => [
                        ['Pinia', true],
                        ['Eloquent', false],
                        ['Composer', false],
                        ['DomPDF', false],
                    ],
                ],
                [
                    'question' => 'Quelle fonction de Vue 3 permet de déclarer une variable réactive primitive (ex: compteur, booléen) ?',
                    'points' => 3,
                    'answers' => [
                        ['ref()', true],
                        ['fetch()', false],
                        ['querySelector()', false],
                        ['require()', false],
                    ],
                ],
            ],
            'Programmation Orientée Objet en PHP / Laravel' => [
                [
                    'question' => 'Quel rôle joue un Middleware dans une application Laravel ?',
                    'points' => 4,
                    'answers' => [
                        ['Filtrer et contrôler les requêtes HTTP avant qu\'elles n\'atteignent le contrôleur', true],
                        ['Générer automatiquement des graphiques Chart.js', false],
                        ['Compiler les fichiers CSS Tailwind en production', false],
                        ['Remplacer complètement la base de données MySQL', false],
                    ],
                ],
                [
                    'question' => 'Quel ORM est intégré nativement dans Laravel pour manipuler les tables SQL comme des objets PHP ?',
                    'points' => 3,
                    'answers' => [
                        ['Eloquent', true],
                        ['Hibernate', false],
                        ['Mongoose', false],
                        ['Sequelize', false],
                    ],
                ],
                [
                    'question' => 'Quel package officiel de Laravel est utilisé pour sécuriser une API REST par jetons Bearer ?',
                    'points' => 3,
                    'answers' => [
                        ['Laravel Sanctum', true],
                        ['Laravel Pint', false],
                        ['Laravel Tinker', false],
                        ['FakerPHP', false],
                    ],
                ],
            ],
            'Fondations des Réseaux Informatiques' => [
                [
                    'question' => 'Quelle couche du modèle OSI est responsable de l\'adressage logique (IP) et du routage ?',
                    'points' => 4,
                    'answers' => [
                        ['La couche 3 (Réseau)', true],
                        ['La couche 1 (Physique)', false],
                        ['La couche 2 (Liaison de données)', false],
                        ['La couche 7 (Application)', false],
                    ],
                ],
                [
                    'question' => 'Combien d\'adresses hôtes utilisables offre un sous-réseau IPv4 en /24 (masque 255.255.255.0) ?',
                    'points' => 3,
                    'answers' => [
                        ['254 adresses', true],
                        ['256 adresses', false],
                        ['128 adresses', false],
                        ['62 adresses', false],
                    ],
                ],
                [
                    'question' => 'Quel protocole attribue automatiquement une adresse IP aux postes d\'un réseau local ?',
                    'points' => 3,
                    'answers' => [
                        ['DHCP', true],
                        ['SSH', false],
                        ['SMTP', false],
                        ['FTP', false],
                    ],
                ],
            ],
            'Routage et Commutation Réseaux' => [
                [
                    'question' => 'Quel est l\'objectif principal d\'un VLAN sur un commutateur (switch) ?',
                    'points' => 4,
                    'answers' => [
                        ['Segmenter logiquement un réseau local en plusieurs domaines de diffusion', true],
                        ['Augmenter la tension électrique du câble Ethernet', false],
                        ['Remplacer le chiffrement HTTPS des sites web', false],
                        ['Stockage des sauvegardes SQL dans le switch', false],
                    ],
                ],
                [
                    'question' => 'Dans quelle catégorie de protocoles de routage se classe OSPF ?',
                    'points' => 3,
                    'answers' => [
                        ['Protocole à état de liens (Link-State)', true],
                        ['Protocole de transfert de fichiers', false],
                        ['Protocole de messagerie électronique', false],
                        ['Protocole d\'attribution DNS', false],
                    ],
                ],
                [
                    'question' => 'Sur quelles adresses un commutateur de couche 2 s\'appuie-t-il pour acheminer les trames ?',
                    'points' => 3,
                    'answers' => [
                        ['Les adresses MAC', true],
                        ['Les adresses e-mail', false],
                        ['Les URL HTTP', false],
                        ['Les clés API JSON', false],
                    ],
                ],
            ],
            'Introduction à la Cybersécurité' => [
                [
                    'question' => 'Que signifie la triade CIA en sécurité des systèmes d\'information ?',
                    'points' => 4,
                    'answers' => [
                        ['Confidentialité, Intégrité, Disponibilité', true],
                        ['Compilation, Installation, Activation', false],
                        ['Chiffrement, Indexation, Archivage', false],
                        ['Connexion, Interface, Application', false],
                    ],
                ],
                [
                    'question' => 'Pourquoi utilise-t-on un algorithme de hachage lent comme BCrypt pour les mots de passe ?',
                    'points' => 3,
                    'answers' => [
                        ['Pour résister aux attaques par force brute et ne jamais stocker le mot de passe en clair', true],
                        ['Pour pouvoir déchiffrer facilement le mot de passe côté administrateur', false],
                        ['Pour accélérer le chargement des images CSS', false],
                        ['Pour éviter d\'utiliser le protocole HTTPS', false],
                    ],
                ],
                [
                    'question' => 'Qu\'est-ce qu\'une attaque de type phishing (hameçonnage) ?',
                    'points' => 3,
                    'answers' => [
                        ['Une technique d\'ingénierie sociale visant à tromper l\'utilisateur pour voler ses identifiants', true],
                        ['Une mise à jour officielle du système d\'exploitation', false],
                        ['Un outil de compression de base de données', false],
                        ['Une méthode de sauvegarde automatique sur le cloud', false],
                    ],
                ],
            ],
            'Sécurisation des Réseaux et Infrastructures' => [
                [
                    'question' => 'Quel principe consiste à n\'accorder à un utilisateur que les droits strictement nécessaires à sa tâche ?',
                    'points' => 4,
                    'answers' => [
                        ['Le principe du moindre privilège', true],
                        ['Le principe d\'accès administrateur global', false],
                        ['Le principe de diffusion réseau ouverte', false],
                        ['Le principe de réplication SQL', false],
                    ],
                ],
                [
                    'question' => 'Quel est le rôle principal d\'un VPN (Virtual Private Network) ?',
                    'points' => 3,
                    'answers' => [
                        ['Créer un tunnel chiffré et sécurisé entre deux points à travers un réseau non fiable', true],
                        ['Supprimer les fichiers temporaires du navigateur', false],
                        ['Remplacer le processeur de l\'ordinateur client', false],
                        ['Augmenter la taille maximale des tables MySQL', false],
                    ],
                ],
                [
                    'question' => 'Quelle différence distingue un pare-feu à états (stateful) d\'un simple filtrage de paquets ?',
                    'points' => 3,
                    'answers' => [
                        ['Il suit l\'état des connexions actives pour autoriser uniquement les réponses légitimes', true],
                        ['Il bloque obligatoirement tout le trafic HTTPS', false],
                        ['Il fonctionne sans adresse IP ni port TCP/UDP', false],
                        ['Il ne protège que les claviers USB', false],
                    ],
                ],
            ],
        ];

        $placeholders = [
            'Est-ce une question professionnelle fondamentale ?',
            'La sécurité et la structure sont-elles indispensables dans ce domaine ?',
        ];

        foreach (Course::with('modules.quizzes.questions')->get() as $course) {
            if (! isset($bank[$course->title])) {
                continue;
            }

            foreach ($course->modules as $module) {
                foreach ($module->quizzes as $quiz) {
                    $hasPlaceholder = $quiz->questions->contains(fn ($q) => in_array($q->question_text, $placeholders, true));
                    $isEmpty = $quiz->questions->isEmpty();

                    if (! $hasPlaceholder && ! $isEmpty) {
                        continue;
                    }

                    // Supprimer uniquement les anciennes questions fictives
                    Question::where('quiz_id', $quiz->id)
                        ->whereIn('question_text', $placeholders)
                        ->delete();

                    // Insérer les vraies questions si le quiz est désormais vide
                    if ($quiz->questions()->count() === 0) {
                        foreach ($bank[$course->title] as $order => $qData) {
                            $question = Question::create([
                                'quiz_id' => $quiz->id,
                                'question_text' => $qData['question'],
                                'points' => $qData['points'],
                                'order' => $order + 1,
                            ]);

                            foreach ($qData['answers'] as [$text, $isCorrect]) {
                                Answer::create([
                                    'question_id' => $question->id,
                                    'answer_text' => $text,
                                    'is_correct' => $isCorrect,
                                ]);
                            }
                        }
                    }
                }
            }
        }
    }

    private function seedAcademicEvents(User $formateur): void
    {
        $today = Carbon::today();

        $events = [
            [
                'title' => 'Cours Live : Architecture API REST Laravel 11',
                'description' => 'Session interactive sur Sanctum, les middlewares et les bonnes pratiques REST.',
                'type' => 'course',
                'start_date' => $today->copy()->toDateString(),
                'start_time' => '14:00:00',
                'end_time' => '16:00:00',
                'location' => 'Salle A2 / Jitsi Live',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Quiz noté : Modélisation UML & 3FN',
                'description' => 'Évaluation rapide de 15 minutes sur la normalisation et les diagrammes de classes.',
                'type' => 'quiz',
                'start_date' => $today->copy()->addDays(1)->toDateString(),
                'start_time' => '10:00:00',
                'end_time' => '11:00:00',
                'location' => 'En ligne (E-Learning)',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'TP / Devoir : Mini-application Vue.js + Pinia',
                'description' => 'Dépôt du lien GitHub et de la documentation technique avant 23h59.',
                'type' => 'assignment',
                'start_date' => $today->copy()->addDays(3)->toDateString(),
                'start_time' => '23:59:00',
                'end_time' => null,
                'location' => 'Dépôt en ligne',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Atelier de Remédiation : SQL Avancé & Indexation',
                'description' => 'Séance de soutien dédiée aux étudiants souhaitant consolider EXPLAIN et les jointures.',
                'type' => 'meeting',
                'start_date' => $today->copy()->addDays(5)->toDateString(),
                'start_time' => '15:30:00',
                'end_time' => '17:00:00',
                'location' => 'Salle B1 / Jitsi Live',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Cours magistral : Sécurité des Réseaux & VPN',
                'description' => 'Mise en pratique des règles de pare-feu stateful et des tunnels IPsec.',
                'type' => 'course',
                'start_date' => $today->copy()->addDays(7)->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '11:30:00',
                'location' => 'Salle A4',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Examen Semestriel : Bases de Données Relationnelles',
                'description' => 'Épreuve sur table et sur machine (SQL + MERISE/UML). Calculatrice non autorisée.',
                'type' => 'exam',
                'start_date' => $today->copy()->addDays(11)->toDateString(),
                'start_time' => '08:30:00',
                'end_time' => '11:30:00',
                'location' => 'Amphi ISI-SUPTECH',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Soutenance blanche : Projets E-Learning & Web',
                'description' => 'Présentation de 15 minutes devant le jury interne + démonstration live.',
                'type' => 'defense',
                'start_date' => $today->copy()->addDays(16)->toDateString(),
                'start_time' => '10:00:00',
                'end_time' => '16:00:00',
                'location' => 'Salle B4 (Jury)',
                'filiere' => null,
                'niveau' => null,
            ],
            [
                'title' => 'Journée pédagogique ISI-SUPTECH',
                'description' => 'Pause des cours en présentiel pour bilan de mi-semestre.',
                'type' => 'holiday',
                'start_date' => $today->copy()->addDays(21)->toDateString(),
                'start_time' => null,
                'end_time' => null,
                'location' => 'Campus ISI-SUPTECH',
                'filiere' => null,
                'niveau' => null,
            ],
        ];

        foreach ($events as $event) {
            AcademicEvent::firstOrCreate(
                ['title' => $event['title'], 'start_date' => $event['start_date']],
                array_merge($event, ['created_by' => $formateur->id])
            );
        }
    }

    private function seedFictionalStudents(User $formateur, GamificationService $gamification): void
    {
        $courses = Course::where('formateur_id', $formateur->id)->with('modules.lessons', 'modules.quizzes.questions.answers')->get();
        if ($courses->isEmpty()) {
            return;
        }

        // 9 étudiants fictifs réalistes : 3 excellents, 2 réguliers, 2 en difficulté (<50%), 2 inactifs (>3j)
        $studentsSpec = [
            [
                'name' => 'Aminata Diop',
                'email' => 'aminata.diop@groupeisi.com',
                'matricule' => 'ISI-2026-0101',
                'filiere' => 'Génie Informatique',
                'niveau' => 'L3',
                'points' => 620,
                'streak_days' => 8,
                'days_since_active' => 0,
                'scores' => [95, 92, 100],
            ],
            [
                'name' => 'Ibrahima Fall',
                'email' => 'ibrahima.fall@groupeisi.com',
                'matricule' => 'ISI-2026-0102',
                'filiere' => 'Développement',
                'niveau' => 'L3',
                'points' => 510,
                'streak_days' => 6,
                'days_since_active' => 0,
                'scores' => [90, 88],
            ],
            [
                'name' => 'Mariama Ba',
                'email' => 'mariama.ba@groupeisi.com',
                'matricule' => 'ISI-2026-0103',
                'filiere' => 'Bases de Données',
                'niveau' => 'M1',
                'points' => 380,
                'streak_days' => 5,
                'days_since_active' => 0,
                'scores' => [85, 80],
            ],
            [
                'name' => 'Ousmane Ndiaye',
                'email' => 'ousmane.ndiaye@groupeisi.com',
                'matricule' => 'ISI-2026-0104',
                'filiere' => 'Réseaux',
                'niveau' => 'L3',
                'points' => 275,
                'streak_days' => 4,
                'days_since_active' => 1,
                'scores' => [72, 70],
            ],
            [
                'name' => 'Khadija Sarr',
                'email' => 'khadija.sarr@groupeisi.com',
                'matricule' => 'ISI-2026-0105',
                'filiere' => 'Sécurité',
                'niveau' => 'L2',
                'points' => 230,
                'streak_days' => 3,
                'days_since_active' => 0,
                'scores' => [68, 70],
            ],
            // 2 étudiants EN DIFFICULTÉ (score moyen < 50%)
            [
                'name' => 'Moussa Sow',
                'email' => 'moussa.sow@groupeisi.com',
                'matricule' => 'ISI-2026-0106',
                'filiere' => 'Génie Informatique',
                'niveau' => 'L3',
                'points' => 120,
                'streak_days' => 2,
                'days_since_active' => 1,
                'scores' => [30, 40],
            ],
            [
                'name' => 'Fatou Diallo',
                'email' => 'fatou.diallo@groupeisi.com',
                'matricule' => 'ISI-2026-0107',
                'filiere' => 'Développement',
                'niveau' => 'L2',
                'points' => 140,
                'streak_days' => 2,
                'days_since_active' => 0,
                'scores' => [40, 45],
            ],
            // 2 étudiants INACTIFS (inactifs depuis > 3 jours)
            [
                'name' => 'Cheikh Gueye',
                'email' => 'cheikh.gueye@groupeisi.com',
                'matricule' => 'ISI-2026-0108',
                'filiere' => 'Réseaux',
                'niveau' => 'L3',
                'points' => 60,
                'streak_days' => 0,
                'days_since_active' => 9,
                'scores' => [60],
            ],
            [
                'name' => 'Aïssatou Mbaye',
                'email' => 'aissatou.mbaye@groupeisi.com',
                'matricule' => 'ISI-2026-0109',
                'filiere' => 'Sécurité',
                'niveau' => 'M1',
                'points' => 40,
                'streak_days' => 0,
                'days_since_active' => 14,
                'scores' => [55],
            ],
        ];

        $courseList = $courses->values();

        foreach ($studentsSpec as $idx => $spec) {
            $lastActive = now()->subDays($spec['days_since_active']);

            $student = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => Hash::make('password'),
                    'role' => 'apprenant',
                    'status' => 'approved',
                    'approved_at' => now()->subDays(20),
                    'matricule' => $spec['matricule'],
                    'filiere' => $spec['filiere'],
                    'niveau' => $spec['niveau'],
                    'points' => $spec['points'],
                    'last_activity_at' => $lastActive,
                ]
            );

            // Créer des inscriptions et des tentatives de quiz sur les cours du formateur
            foreach ($spec['scores'] as $sIdx => $scorePercent) {
                $course = $courseList[($idx + $sIdx) % $courseList->count()];
                $completed = $scorePercent >= 85;

                Enrollment::firstOrCreate(
                    ['user_id' => $student->id, 'course_id' => $course->id],
                    [
                        'progress_percent' => $completed ? 100 : ($scorePercent >= 50 ? 60 : 30),
                        'last_activity_at' => $lastActive,
                        'completed_at' => $completed ? $lastActive : null,
                    ]
                );

                $firstModule = $course->modules->first();
                if ($completed && $firstModule) {
                    $firstLesson = $firstModule->lessons->first();
                    if ($firstLesson) {
                        LessonCompletion::firstOrCreate(
                            ['user_id' => $student->id, 'lesson_id' => $firstLesson->id],
                            ['completed_at' => $lastActive]
                        );
                    }
                }

                $firstQuiz = $firstModule?->quizzes->first();
                if ($firstQuiz && ! QuizAttempt::where('user_id', $student->id)->where('quiz_id', $firstQuiz->id)->exists()) {
                    $totalPts = max(10, (int) $firstQuiz->questions->sum('points'));
                    $earnedScore = (int) round(($scorePercent / 100) * $totalPts);

                    $attempt = QuizAttempt::create([
                        'user_id' => $student->id,
                        'quiz_id' => $firstQuiz->id,
                        'score' => $earnedScore,
                        'total_points' => $totalPts,
                        'score_percent' => $scorePercent,
                        'passed' => $scorePercent >= $firstQuiz->passing_score,
                        'finished_at' => $lastActive,
                    ]);

                    foreach ($firstQuiz->questions as $qIdx => $question) {
                        $wantCorrect = $scorePercent >= 50 ? ($qIdx < 2) : ($qIdx === 0 && $scorePercent >= 35);
                        $answer = $question->answers->firstWhere('is_correct', $wantCorrect) ?? $question->answers->first();
                        if ($answer) {
                            QuizAttemptAnswer::create([
                                'quiz_attempt_id' => $attempt->id,
                                'question_id' => $question->id,
                                'answer_id' => $answer->id,
                                'is_correct' => (bool) $answer->is_correct,
                            ]);
                        }
                    }
                }
            }

            // Journal d'activité cohérent avec la série ou l'inactivité
            $this->seedActivityStreak($student, $spec['streak_days'], $spec['days_since_active']);

            // Vérifier et attribuer les badges mérités
            $gamification->checkBadges($student->fresh());
        }
    }

    private function enrichDemoLearner(GamificationService $gamification): void
    {
        $learner = User::where('email', 'apprenant@elearning.local')->first();
        if (! $learner) {
            return;
        }

        if ($learner->points < 310) {
            $learner->forceFill(['points' => 310])->save();
        }
        $learner->forceFill(['last_activity_at' => now(), 'status' => 'approved'])->save();

        // Assurer une série active de 5 jours consécutifs ("5 jours d'affilée")
        $this->seedActivityStreak($learner, 5, 0);

        $gamification->checkBadges($learner->fresh());
    }

    private function seedActivityStreak(User $user, int $streakDays, int $daysSinceActive): void
    {
        if ($streakDays > 0) {
            for ($d = 0; $d < $streakDays; $d++) {
                $targetDate = Carbon::today()->subDays($d);
                $exists = ActivityLog::where('user_id', $user->id)
                    ->whereDate('created_at', $targetDate->toDateString())
                    ->exists();

                if (! $exists) {
                    ActivityLog::create([
                        'user_id' => $user->id,
                        'action' => $d === 0 ? 'login' : 'lesson_completed',
                        'description' => $d === 0 ? 'Connexion à la plateforme' : 'Progression dans un cours',
                        'created_at' => $targetDate->copy()->setTime(10, 15),
                    ]);
                }
            }
        } else {
            // Étudiant inactif : s'assurer qu'il n'a aucune activité récente
            $pastDate = Carbon::today()->subDays($daysSinceActive);
            $exists = ActivityLog::where('user_id', $user->id)->exists();
            if (! $exists) {
                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'login',
                    'description' => 'Dernière connexion enregistrée',
                    'created_at' => $pastDate->copy()->setTime(14, 0),
                ]);
            }
        }
    }
}
