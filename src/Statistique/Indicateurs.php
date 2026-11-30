<?php

namespace App\Statistique;

/**
 * Libellés des indicateurs du rapport d'activité ETP.
 * Les clés correspondent à celles de StatistiqueController::computeStatistics()['statistiques'].
 * Source unique pour la page Statistiques et l'export Excel.
 */
final class Indicateurs
{
    public const SECTIONS = [
        'entree' => [
            'numero' => '1',
            'titre' => 'Entrée dans le programme',
            'visible' => true,
            'indicateurs' => [
                '1' => ['1.1', "Nombre de patients ayant bénéficié d'un diagnostic éducatif"],
                '2' => ['1.1bis', "Dont nombre de patients ayant bénéficié d'un diagnostic éducatif en distanciel"],
                '3' => ['1.2', "Nombre de patients orientés par un professionnel de santé en dehors d'un hôpital (dont médecin traitant)"],
                '4' => ['1.3', "Nombre de patients orientés par un professionnel de santé au cours d'une hospitalisation"],
                '5' => ['1.4', "Nombre de patients orientés par un professionnel de santé à l'hôpital en consultation externe"],
            ],
        ],
        'seance' => [
            'numero' => '2',
            'titre' => "Séances d'ETP et mode de prise en charge",
            'visible' => true,
            'indicateurs' => [
                '1' => ['2.1', "Nombre de patients pris en charge au cours d'une hospitalisation (de jour, de semaine, complète) en établissement de santé uniquement"],
                '2' => ['2.2', "Nombre de patients pris en charge en soins externes d'un établissement de santé uniquement (le patient vient à l'hôpital pour une séance d'ETP)"],
                '3' => ['2.3', "Nombre de patients pris en charge en soins de ville uniquement (MSP, association, ex-réseau de PS libéraux…)"],
                '4' => ['2.4', "Nombre de patients pris en charge en programme mixte (hospitalisation + soins externes) si la majorité des séances a eu lieu en soins externes"],
                '5' => ['2.5', "Autre type de prise en charge à chiffrer et à expliquer"],
                '6' => ['2.6', "Nombre total de séances individuelles d'ETP réalisées"],
                '7' => ['2.6bis', "Dont nombre de séances individuelles d'ETP réalisées en distanciel"],
                '8' => ['2.7', "Nombre total de séances collectives d'ETP réalisées"],
                '9' => ['2.7bis', "Dont nombre de séances collectives d'ETP réalisées en distanciel"],
                '10' => ['2.8', "Nombre moyen de patients par séance collective"],
                '11' => ['2.9', "Nombre de proches et/ou aidants du patient ayant participé au programme"],
                '12' => ['2.10', "Nombre total de séances d'ETP avec une participation de proches et/ou aidants du patient"],
                '13' => ['2.11', "Nombre total de séances destinées exclusivement aux proches et/ou aidants du patient"],
            ],
        ],
        // Masquée sur la page (comme avant la refonte) : calculs non validés.
        'sortie' => [
            'numero' => '3',
            'titre' => 'Sortie du programme',
            'visible' => false,
            'indicateurs' => [
                '1' => ['3.1', "Nombre de patients ayant suivi un programme personnalisé complet (Quel que soit le mode de prise en charge)"],
                '2' => ['3.2', "Nombre de patients ayant suivi un programme personnalisé complet (Au cours d'une hospitalisation complète ou de jour)"],
                '3' => ['3.3', "Nombre de patients ayant suivi un programme personnalisé complet (Au cours d'une venue en soins externes)"],
                '4' => ['3.4', "Nombre de patients ayant suivi un programme personnalisé complet (Au cours d'une venue mixte : hospitalisation suivi de séances d'ETP pratiquée en soins externes)"],
                '5' => ['3.5', "Nombre de patients ayant suivi un programme personnalisé complet (Au cours de séances d'ETP pratiquées en soins de ville)"],
                '6' => ['3.6', "Nombre de patients ayant bénéficié d'une évaluation individuelle des compétences acquises de l'ETP"],
            ],
        ],
        'modalite' => [
            'numero' => '4',
            'titre' => 'Modalités de suivi — coordination du parcours de soins',
            'visible' => true,
            'indicateurs' => [
                '1' => ['4.1', "Nombre de patients ayant bénéficié d'un programme personnalisé lors d'une offre initiale d'ETP contenant les étapes suivantes : diagnostic éducatif + au moins 3 séances collectives/individuelles + évaluation lors d'une séance individuelle des compétences acquises + proposition d'une modalité de suivi éducatif"],
                '1bis' => ['4.1bis', "Dont nombre de patients ayant terminé par une Réactualisation (Réactu 1 à 5)"],
                '2' => ['4.2', "Une offre de suivi ou de renforcement dans un nouveau programme est-elle proposée au sein de la structure ?"],
                '3' => ['4.3', "Nombre de patients ayant bénéficié d'un programme personnalisé lors d'une offre de suivi ou de renforcement d'ETP commençant par une Réactualisation (Réactu 1 à 5) + au moins 3 séances collectives/individuelles + évaluation des compétences acquises + proposition d'une modalité de suivi éducatif"],
                '3bis' => ['4.3bis', "Dont nombre de patients ayant également terminé par une Réactualisation (Réactu 1 à 5)"],
                '4' => ['4.4', "Nombre de patients ayant bénéficié d'un programme personnalisé d'ETP pour lesquels la synthèse de l'évaluation des compétences acquises accompagnée d'une proposition de modalité de suivi éducatif a été transmise au moins à leur médecin traitant"],
            ],
        ],
    ];

    public const CATEGORIES = [
        'Consultation' => 'Consultations',
        'Entretien' => 'Entretiens',
        'Coaching' => 'Coachings PRM',
        'Atelier' => 'Ateliers',
        'Educative' => 'Semaines éducatives',
    ];

    public const PRESENCE = [
        'entretiens' => 'Entretiens individuels',
        'coachings' => 'Coachings PRM',
        'ateliers' => 'Ateliers',
        'educatives' => 'Semaines éducatives',
    ];
}
