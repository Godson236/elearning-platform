<?php

return [
    /*
     * Nombre maximum de cours recommandé / autorisé par enseignant.
     * Modifiable via la variable d'environnement MAX_COURSES_PER_INSTRUCTOR.
     */
    'max_courses_per_instructor' => (int) env('MAX_COURSES_PER_INSTRUCTOR', 2),

    /*
     * Nombre maximum de cours recommandé par filière / catégorie.
     * Modifiable via la variable d'environnement MAX_COURSES_PER_FILIERE.
     */
    'max_courses_per_filiere' => (int) env('MAX_COURSES_PER_FILIERE', 2),

    /*
     * Si true, l'API bloque en 422 au-delà de la limite.
     * Si false (par défaut), l'API autorise la création/réattribution mais renvoie un avertissement.
     */
    'enforce_hard_course_limit' => (bool) env('ENFORCE_HARD_COURSE_LIMIT', false),
];
