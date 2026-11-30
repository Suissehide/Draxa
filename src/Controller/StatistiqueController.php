<?php

namespace App\Controller;

use App\Constant\ThematiqueConstants;
use App\Entity\Patient;
use App\Statistique\Indicateurs;
use App\Statistique\XlsxWriter;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class StatistiqueController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[Route(path: '/statistiques', name: 'statistiques', methods: 'GET|POST')]
    public function index(Request $request): Response
    {
        $thematiques = $this->thematiques();

        if ($request->isXmlHttpRequest()) {
            // « ! » : minuit, sinon l'heure courante exclut les rendez-vous du premier jour.
            $dateStart = DateTime::createFromFormat('!d/m/Y', (string) $request->get('dateStart'));
            $dateEnd = DateTime::createFromFormat('!d/m/Y', (string) $request->get('dateEnd'));
            if (!$dateStart || !$dateEnd) {
                return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse($this->computeStatistics($dateStart, $dateEnd, $thematiques), Response::HTTP_OK);
        }

        return $this->render('statistique/index.html.twig', [
            'controller_name' => 'StatistiqueController',
            'title' => 'Statistiques',
            'thematiques' => $thematiques,
            'sections' => Indicateurs::SECTIONS,
            'categories' => Indicateurs::CATEGORIES,
            'presence' => Indicateurs::PRESENCE,
        ]);
    }

    #[Route(path: '/statistiques/export', name: 'statistiques_export', methods: 'GET')]
    public function export(Request $request): Response
    {
        $dateStart = DateTime::createFromFormat('!d/m/Y', (string) $request->query->get('dateStart'));
        $dateEnd = DateTime::createFromFormat('!d/m/Y', (string) $request->query->get('dateEnd'));
        if (!$dateStart || !$dateEnd) {
            throw $this->createNotFoundException('Période invalide.');
        }
        $thematiques = $this->thematiques();
        $data = $this->computeStatistics($dateStart, $dateEnd, $thematiques);
        $periode = 'Du ' . $dateStart->format('d/m/Y') . ' au ' . $dateEnd->format('d/m/Y');
        $H = fn ($v) => ['v' => $v, 's' => XlsxWriter::STYLE_HEADER];
        $B = fn ($v) => ['v' => $v, 's' => XlsxWriter::STYLE_BOLD];
        $W = fn ($v) => ['v' => $v, 's' => XlsxWriter::STYLE_WRAP];
        $title = fn (string $t) => [['v' => $t, 's' => XlsxWriter::STYLE_TITLE]];
        $sub = [['v' => $periode . ' · généré le ' . (new DateTime())->format('d/m/Y à H:i'), 's' => XlsxWriter::STYLE_MUTED]];
        $num = fn ($v) => is_numeric($v) ? $v + 0 : $v;

        $xlsx = new XlsxWriter();

        // Rapport ETP
        $rows = [$title("Rapport d'activité ETP"), $sub, []];
        foreach (Indicateurs::SECTIONS as $id => $section) {
            if (!$section['visible']) {
                continue;
            }
            $rows[] = [['v' => $section['numero'] . '. ' . $section['titre'], 's' => XlsxWriter::STYLE_SECTION], ['v' => null, 's' => XlsxWriter::STYLE_SECTION], ['v' => null, 's' => XlsxWriter::STYLE_SECTION]];
            foreach ($section['indicateurs'] as $key => [$code, $libelle]) {
                $rows[] = [$B($code), $W($libelle), $num($data['statistiques'][$id][$key] ?? '')];
            }
            $rows[] = [];
        }
        $xlsx->addSheet('Rapport ETP', $rows, [9, 95, 12]);

        // Synthèse
        $resume = $data['resume'];
        $rows = [$title('Synthèse'), $sub, [], [$H('Indicateur'), $H('Valeur')],
            ['Patients entrés (diagnostic éducatif)', $num($data['statistiques']['entree']['1'])],
            ['Séances réalisées (a eu lieu)', $resume['seances']],
            ["Rendez-vous n'ayant pas eu lieu", $resume['absences']],
            ['Taux de présence (%)', $resume['tauxPresence'] ?? '—'],
            ['Séances collectives', $num($data['statistiques']['seance']['8'])],
            ['Moyenne de patients par séance collective', $num($data['statistiques']['seance']['10'])],
            [], [$H('Séances réalisées par catégorie'), $H('Nombre')]];
        foreach (Indicateurs::CATEGORIES as $key => $label) {
            $rows[] = [$label, $resume['parCategorie'][$key] ?? 0];
        }
        $rows[] = [];
        $rows[] = [$H('Mode de prise en charge'), $H('Séances')];
        foreach ($resume['parType'] as $type => $count) {
            $rows[] = [$type, $count];
        }
        $xlsx->addSheet('Synthèse', $rows, [48, 14]);

        // Activité par soignant
        $cats = ['Consultation', 'Entretien', 'Coaching'];
        $rows = [$title('Activité par soignant'), $sub, [],
            [$H('Soignant'), $H('Consultation — a eu lieu'), $H("Consultation — n'a pas eu lieu"), $H('Entretien — a eu lieu'), $H("Entretien — n'a pas eu lieu"), $H('Coaching — a eu lieu'), $H("Coaching — n'a pas eu lieu")]];
        $tot = array_fill(0, 6, 0);
        foreach ($data['soignants'] as $nom => $parCat) {
            $row = [$nom];
            foreach ($cats as $i => $c) {
                $row[] = $parCat[$c]['oui'];
                $row[] = $parCat[$c]['non'];
                $tot[$i * 2] += $parCat[$c]['oui'];
                $tot[$i * 2 + 1] += $parCat[$c]['non'];
            }
            $rows[] = $row;
        }
        $rows[] = array_merge([$B('Total')], array_map($B, $tot));
        $xlsx->addSheet('Soignants', $rows, [28, 14, 14, 14, 14, 14, 14]);

        // Moyenne patients par atelier
        $rows = [$title('Moyenne de patients par atelier'), $sub, [], [$H('Thématique'), $H('Nb ateliers'), $H('Oui'), $H('Non'), $H('Moy. Oui')]];
        $ts = $to = $tn = 0;
        foreach ($data['moyAteliers'] as $them => $d) {
            $rows[] = [$them, $d['slots'], $d['oui'], $d['non'], $d['moyOui']];
            $ts += $d['slots'];
            $to += $d['oui'];
            $tn += $d['non'];
        }
        $rows[] = [$B('Total'), $B($ts), $B($to), $B($tn), $B($ts > 0 ? round($to / $ts, 1) : 0)];
        $xlsx->addSheet('Ateliers', $rows, [40, 13, 10, 10, 11]);

        // Présence par thématique
        $rows = [$title('Présence par thématique'), $sub, [], [$H('Catégorie'), $H('Thématique'), $H('Oui'), $H('Non'), $H('Non renseigné')]];
        foreach (Indicateurs::PRESENCE as $key => $label) {
            foreach ($data['slots'][$key] as $themKey => $c) {
                $rows[] = [$label, $thematiques[$key][$themKey] ?? $themKey, $c['oui'], $c['non'], $c['null']];
            }
        }
        $xlsx->addSheet('Présence par thématique', $rows, [24, 40, 10, 10, 15]);

        // Fiches à compléter
        $manquants = $data['patientsManquants'];
        $rows = [$title('Fiches à compléter'), $sub, [], [$H('Motif'), $H('Nom'), $H('Prénom'), $H('Date de naissance'), $H('Date du RDV'), $H('Catégorie'), $H('Thématique')]];
        $motifs = ['orientation' => 'Sans orientation', 'dedate' => "Sans date d'entrée", 'mode' => 'Sans mode de PEC', 'spontane' => 'Orientation : venue spontanée / NS'];
        foreach ($motifs as $key => $motif) {
            foreach ($manquants[$key] as $p) {
                $rows[] = [$motif, $p['nom'], $p['prenom'], $p['ddn'], null, null, null];
            }
        }
        foreach ($manquants['nonAssigne'] as $p) {
            $rows[] = ['RDV sans soignant', $p['nom'], $p['prenom'], null, $p['date'], $p['categorie'], $p['thematique']];
        }
        $xlsx->addSheet('Fiches à compléter', $rows, [32, 20, 18, 16, 13, 14, 30]);

        $filename = sprintf('statistiques_%s_%s.xlsx', $dateStart->format('Y-m-d'), $dateEnd->format('Y-m-d'));
        $response = new Response($xlsx->toString());
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function thematiques(): array
    {
        return [
            'entretiens' => ThematiqueConstants::ENTRETIEN + ['' => 'Autre'],
            'ateliers' => ThematiqueConstants::ATELIER + ['' => 'Autre'],
            'coachings' => ThematiqueConstants::COACHING + ['' => 'Autre'],
            'educatives' => ['' => 'Total'],
        ];
    }

    private function computeStatistics(DateTime $dateStart, DateTime $dateEnd, array $thematiques): array
    {
        $rendezVous = $this->em->createQuery(
            'SELECT r, s, so, p FROM App\Entity\RendezVous r LEFT JOIN r.slot s LEFT JOIN s.soignant so JOIN r.patient p'
            . ' WHERE r.date >= :start AND r.date <= :end ORDER BY r.date ASC'
        )->setParameter('start', $dateStart)->setParameter('end', $dateEnd)->getResult();
        $patients = $this->em->createQuery(
            'SELECT p, r, s FROM App\Entity\Patient p LEFT JOIN p.rendezVous r LEFT JOIN r.slot s ORDER BY r.date ASC'
        )->getResult();

        $statistiques = [
            'entree' => [
                1 => 0,
                2 => 0,
                3 => 0,
                4 => 0,
                5 => 0
            ],
            'seance' => [
                1 => 0,
                2 => 0,
                3 => 0,
                4 => 0,
                5 => 0,
                6 => 0,
                7 => 0,
                8 => 0,
                9 => 0,
                10 => 0,
                11 => 0,
                12 => 0,
                13 => 0
            ],
            'sortie' => [
                1 => 0,
                2 => 0,
                3 => 0,
                4 => 0,
                5 => 0,
                6 => 0
            ],
            'modalite' => [
                1 => 0,
                '1bis' => 0,
                2 => 0,
                3 => 0,
                '3bis' => 0,
                4 => 0
            ]
        ];

        $statistiques['seance']['6'] += $this->statistique26($rendezVous);
        $statistiques['seance']['7'] += $this->statistique26bis($rendezVous);
        $stat27 = $this->statistique27($rendezVous);
        $statistiques['seance']['8'] += $stat27;
        $statistiques['seance']['9'] += $this->statistique27bis();
        $statistiques['seance']['10'] += $this->statistique28($rendezVous);

        $patientsManquants = ['orientation' => [], 'dedate' => [], 'mode' => [], 'spontane' => [], 'nonAssigne' => []];

        foreach ($patients as $patient) {
            $rdv = $patient->getRendezVous();

            $hasRdvInPeriod = false;
            foreach ($rdv as $r) {
                if ($r->getEtat() === "Oui" && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())) {
                    $hasRdvInPeriod = true;
                    break;
                }
            }
            if ($hasRdvInPeriod) {
                $info = [
                    'id' => $patient->getId(),
                    'nom' => $patient->getNom() ?? '',
                    'prenom' => $patient->getPrenom() ?? '',
                    'ddn' => $patient->getDate() ? $patient->getDate()->format('d/m/Y') : ''
                ];
                if (!$patient->getOrientation()) {
                    $patientsManquants['orientation'][] = $info;
                }
                if (!$patient->getDedate()) {
                    $patientsManquants['dedate'][] = $info;
                }
                if (!$patient->getMode()) {
                    $patientsManquants['mode'][] = $info;
                }
                if (in_array($patient->getOrientation(), ['NS', 'Venue spontanée'])) {
                    $patientsManquants['spontane'][] = $info;
                }
            }
        }

        foreach ($rendezVous as $r) {
            $slot = $r->getSlot();
            $soignant = $slot ? $slot->getSoignant() : null;
            if (!$soignant) {
                $patient = $r->getPatient();
                $patientsManquants['nonAssigne'][] = [
                    'id' => $patient->getId(),
                    'nom' => $patient->getNom() ?? '',
                    'prenom' => $patient->getPrenom() ?? '',
                    'date' => $r->getDate() ? $r->getDate()->format('d/m/Y') : '',
                    'categorie' => $r->getCategorie() ?? '',
                    'thematique' => $r->getThematique() ?? '',
                ];
            }
        }
        usort($patientsManquants['nonAssigne'], fn($a, $b) => strcmp($a['categorie'], $b['categorie']));

        foreach ($patients as $patient) {
            $rdv = $patient->getRendezVous();

            $statistiques['entree']['1'] += $this->statistique11($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['entree']['2'] += $this->statistique11bis($rdv, $dateStart, $dateEnd);
            $statistiques['entree']['3'] += $this->statistique12($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['entree']['4'] += $this->statistique13($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['entree']['5'] += $this->statistique14($patient, $rdv, $dateStart, $dateEnd);

            $statistiques['seance']['1'] += $this->statistique21($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['seance']['2'] += $this->statistique22($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['seance']['3'] += $this->statistique23($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['seance']['4'] += $this->statistique24($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['seance']['5'] += $this->statistique25($patient, $rdv, $dateStart, $dateEnd);


            $statistiques['seance']['11'] += $this->statistique29($rdv, $dateStart, $dateEnd);
            $statistiques['seance']['12'] += $this->statistique210($rdv, $dateStart, $dateEnd);
            $statistiques['seance']['13'] += $this->statistique211($rdv, $dateStart, $dateEnd);

            $statistiques['sortie']['1'] += $this->statistique31($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['sortie']['2'] += $this->statistique32($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['sortie']['3'] += $this->statistique33($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['sortie']['4'] += $this->statistique34($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['sortie']['5'] += $this->statistique35($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['sortie']['6'] += $this->statistique36($patient, $rdv, $dateStart, $dateEnd);

            $statistiques['modalite']['1'] += $this->statistique41($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['modalite']['1bis'] += $this->statistique41bis($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['modalite']['2'] = "Oui";
            $statistiques['modalite']['3'] += $this->statistique43($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['modalite']['3bis'] += $this->statistique43bis($patient, $rdv, $dateStart, $dateEnd);
            $statistiques['modalite']['4'] += $this->statistique44($patient, $rdv, $dateStart, $dateEnd);
        }

        $s = [];
        $s['entretiens'] = $this->createSlotCategorie($rendezVous, $thematiques["entretiens"], 'Entretien');
        $s['ateliers'] = $this->createSlotCategorie($rendezVous, $thematiques["ateliers"], 'Atelier');
        $s['coachings'] = $this->createSlotCategorie($rendezVous, $thematiques["coachings"], 'Coaching');
        $s['educatives'] = $this->createSlotCategorie($rendezVous, $thematiques["educatives"], 'Educative');

        $response['slots'] = $s;
        $response['statistiques'] = $statistiques;
        $response['patientsManquants'] = $patientsManquants;

        $categories = ['Consultation', 'Entretien', 'Coaching'];
        $soignants = [];
        foreach ($rendezVous as $r) {
            $cat = $r->getCategorie();
            if (!in_array($cat, $categories)) continue;
            $slot = $r->getSlot();
            $soignant = $slot ? $slot->getSoignant() : null;
            $nom = $soignant ? (string) $soignant : 'Non assigné';
            if (!isset($soignants[$nom])) {
                $soignants[$nom] = [];
                foreach ($categories as $c) {
                    $soignants[$nom][$c] = ['oui' => 0, 'non' => 0];
                }
            }
            if ($r->getEtat() === "Oui") {
                $soignants[$nom][$cat]['oui']++;
            } elseif ($r->getEtat() === "Non") {
                $soignants[$nom][$cat]['non']++;
            }
        }
        $response['soignants'] = $soignants;

        $ateliersStats = [];
        $slotsCounted = [];
        foreach ($rendezVous as $r) {
            if ($r->getCategorie() !== 'Atelier') continue;
            $slot = $r->getSlot();
            $them = $slot ? ($slot->getThematique() ?: 'Autre') : 'Autre';
            if (!isset($ateliersStats[$them])) {
                $ateliersStats[$them] = ['slots' => 0, 'oui' => 0, 'non' => 0];
            }
            if ($slot) {
                $slotKey = $slot->getId() . '_' . $them;
                if (!isset($slotsCounted[$slotKey])) {
                    $ateliersStats[$them]['slots']++;
                    $slotsCounted[$slotKey] = true;
                }
            }
            if ($r->getEtat() === "Oui") {
                $ateliersStats[$them]['oui']++;
            } elseif ($r->getEtat() === "Non") {
                $ateliersStats[$them]['non']++;
            }
        }
        $moyAteliers = [];
        foreach ($ateliersStats as $them => $data) {
            $nb = $data['slots'];
            $moyAteliers[$them] = [
                'slots' => $nb,
                'oui' => $data['oui'],
                'non' => $data['non'],
                'moyOui' => $nb > 0 ? round($data['oui'] / $nb, 1) : 0,
            ];
        }
        $response['moyAteliers'] = $moyAteliers;

        // Synthèse : séances réalisées par catégorie et par mode de prise en charge, taux de présence.
        $parCategorie = ['Consultation' => 0, 'Entretien' => 0, 'Coaching' => 0, 'Atelier' => 0, 'Educative' => 0];
        $parType = [];
        $oui = 0;
        $non = 0;
        foreach ($rendezVous as $r) {
            $etat = $r->getEtat();
            if ($etat === 'Non') {
                $non++;
                continue;
            }
            if ($etat !== 'Oui') {
                continue;
            }
            $oui++;
            $cat = (string) $r->getCategorie();
            $parCategorie[$cat] = ($parCategorie[$cat] ?? 0) + 1;
            $type = $r->getType() ?: 'Non renseigné';
            $parType[$type] = ($parType[$type] ?? 0) + 1;
        }
        arsort($parType);
        $response['resume'] = [
            'seances' => $oui,
            'absences' => $non,
            'tauxPresence' => ($oui + $non) > 0 ? round($oui / ($oui + $non) * 100) : null,
            'parCategorie' => $parCategorie,
            'parType' => $parType,
        ];

        return $response;
    }

    private function createSlotCategorie(array $rendezVous, $thematiques, string $category)
    {
        $jsonContent = array_reduce(array_keys($thematiques), function ($carry, $key) {
            $carry[$key] = ['oui' => 0, 'non' => 0, 'null' => 0];
            return $carry;
        }, []);

        foreach ($rendezVous as $r) {
            if ($r->getCategorie() !== $category) continue;
            $thematique = array_search($r->getThematique(), $thematiques);
            if (!$thematique) $thematique = "";
            $etat = strtolower((string) $r->getEtat());
            if ($etat === "oui") $jsonContent[$thematique]["oui"] += 1;
            elseif ($etat === "non") $jsonContent[$thematique]["non"] += 1;
            else $jsonContent[$thematique]["null"] += 1;
        }
        return $jsonContent;
    }

    /**
     * Avoir une Dedate dans la range équivaut à un Entretien de thématique "Diagnostic éducatif".
     */
    private function getDiagnosticEducatifDate(Patient $patient, $rendezVous, $dateStart, $dateEnd): ?DateTime
    {
        if ($this->isInDateRange($dateStart, $dateEnd, $patient->getDedate())) {
            return $patient->getDedate();
        }
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())
                && $r->getCategorie() === "Entretien"
                && $r->getThematique() === "Diagnostic éducatif"
            ) {
                return $r->getDate();
            }
        }
        return null;
    }

    /**
     * 1 - Entrée dans le programme
     */
    private function statistique11(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd) !== null ? 1 : 0;
    }

    private function statistique11bis($rendezVous, $dateStart, $dateEnd): int
    {
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())
                && $r->getCategorie() === "Entretien"
                && $r->getThematique() === "Diagnostic éducatif"
                && $r->getType() === "Tel"
            ) {
                return 1;
            }
        }
        return 0;
    }

    private function statistique12(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        if (
            $patient->getDedate() != null
            && $this->isInDateRange($dateStart, $dateEnd, $patient->getDedate())
            && $patient->getOrientation() === "Orientation pro santé ext hôpital"
        ) {
            return 1;
        }
        return 0;
    }

    private function statistique13(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        if (
            $patient->getDedate()
            && $this->isInDateRange($dateStart, $dateEnd, $patient->getDedate())
            && $patient->getOrientation() === "Orientation pro santé au cours hospit"
        ) {
            return 1;
        }
        return 0;
    }

    private function statistique14(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        if (
            $patient->getDedate()
            && $this->isInDateRange($dateStart, $dateEnd, $patient->getDedate())
            && $patient->getOrientation() === "Orientation pro santé en Cs"
        ) {
            return 1;
        }
        return 0;
    }

    /**
     * 2 - Séances d'ETP et mode de prise en charge
     */
    private function statistique21(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $hasHospit = false;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if ($r->getType() === "Hospit") {
                    $hasHospit = true;
                } else {
                    return 0;
                }
            }
        }
        return $hasHospit ? 1 : 0;
    }

    private function statistique22(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $hasExtern = false;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if ($r->getType() === "Ambu" || $r->getType() === "Tel") {
                    $hasExtern = true;
                } else {
                    return 0;
                }
            }
        }
        return $hasExtern ? 1 : 0;
    }

    private function statistique23(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return 0;
    }

    private function statistique24(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        // Complément de 2.1 et 2.2 : tout ce qui n'est ni purement Hospit ni purement externe
        $allHospit = true;
        $hasHospit = false;
        $allExtern = true;
        $hasExtern = false;

        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if ($r->getType() === "Hospit") {
                    $hasHospit = true;
                } else {
                    $allHospit = false;
                }
                if ($r->getType() === "Ambu" || $r->getType() === "Tel") {
                    $hasExtern = true;
                } else {
                    $allExtern = false;
                }
            }
        }

        if ($hasHospit && $allHospit) return 0; // compté en 2.1
        if ($hasExtern && $allExtern) return 0; // compté en 2.2
        return 1;
    }

    private function statistique25(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return 0;
    }

    /* */

    private function statistique26(array $rendezVous): int
    {
        $ret = 0;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && ($r->getCategorie() === "Entretien" || $r->getCategorie() === "Consultation" || $r->getCategorie() === "Coaching")
            ) {
                $ret++;
            }
        }
        return $ret;
    }

    private function statistique26bis(array $rendezVous): int
    {
        $ret = 0;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && ($r->getCategorie() === "Entretien" || $r->getCategorie() === "Consultation" || $r->getCategorie() === "Coaching")
                && $r->getType() === "Tel"
            ) {
                $ret++;
            }
        }
        return $ret;
    }

    private function statistique27(array $rendezVous): int
    {
        $slots = [];
        foreach ($rendezVous as $r) {
            if ($r->getCategorie() === "Atelier" && $r->getSlot()) {
                $slots[$r->getSlot()->getId()] = true;
            }
        }
        return count($slots);
    }

    private function statistique27bis(): int
    {
        return 0;
    }

    private function statistique28(array $rendezVous): float
    {
        $atelierSlots = [];
        $totalOui = 0;
        foreach ($rendezVous as $r) {
            $slot = $r->getSlot();
            if (!$slot || $r->getCategorie() !== 'Atelier') continue;
            $atelierSlots[$slot->getId()] = true;
            if ($r->getEtat() === 'Oui') $totalOui++;
        }
        $total = count($atelierSlots);
        return $total > 0 ? round($totalOui / $total, 1) : 0;
    }

    private function statistique29($rendezVous, $dateStart, $dateEnd): int
    {
        $ret = 0;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())
                && $r->getAccompagnant() !== null
                && $r->getAccompagnant() !== ""
            ) {
                $ret++;
            }
        }
        return $ret;
    }

    private function statistique210($rendezVous, $dateStart, $dateEnd): int
    {
        $ret = 0;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())
                && $r->getAccompagnant() !== null
                && $r->getAccompagnant() !== ""
            ) {
                $ret += 1;
            }
        }
        return $ret;
    }

    private function statistique211($rendezVous, $dateStart, $dateEnd): int
    {
        return 0;
    }

    /**
     * 3 - Sortie du programme
     */
    private function statistique31(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $seance = false;
        $reactu = false;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if (
                    $r->getCategorie() === "Entretien"
                    && str_starts_with((string) $r->getThematique(), 'Réactu')
                ) {
                    $reactu = true;
                } else {
                    $seance = true;
                }
            }
        }
        return $seance && $reactu ? 1 : 0;
    }

    private function statistique32(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $seance = false;
        $reactu = false;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if ($r->getType() !== "Hospit") {
                    return 0;
                }
                if (
                    $r->getCategorie() === "Entretien"
                    && str_starts_with((string) $r->getThematique(), 'Réactu')
                ) {
                    $reactu = true;
                } else {
                    $seance = true;
                }
            }
        }
        return $seance && $reactu ? 1 : 0;
    }

    private function statistique33(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $seance = false;
        $reactu = false;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                if ($r->getType() !== "Ambu") {
                    return 0;
                }
                if (
                    $r->getCategorie() === "Entretien"
                    && str_starts_with((string) $r->getThematique(), 'Réactu')
                ) {
                    $reactu = true;
                } else {
                    $seance = true;
                }
            }
        }
        return $seance && $reactu ? 1 : 0;
    }

    private function statistique34(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return $this->statistique31($patient, $rendezVous, $dateStart, $dateEnd);
    }

    private function statistique35(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return 0;
    }

    private function statistique36(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($dateStart, $dateEnd, $r->getDate())
                && $r->getCategorie() === "Entretien"
                && str_starts_with((string) $r->getThematique(), 'Réactu')
            ) {
                return 1;
            }
        }
        return 0;
    }

    /**
     * 4 - Modalités de suivi - Coordination du parcours de soins
     */
    private function isReactu($r): bool
    {
        return $r->getCategorie() === "Entretien"
            && in_array($r->getThematique(), ["Réactu 1", "Réactu 2", "Réactu 3", "Réactu 4", "Réactu 5"]);
    }

    private function statistique41(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) {
            return 0;
        }

        $seance = 0;
        foreach ($rendezVous as $r) {
            if (
                $r->getEtat() === "Oui"
                && $this->isInDateRange($deDate, $dateEnd, $r->getDate())
            ) {
                $seance++;
            }
        }
        return $seance >= 3 ? 1 : 0;
    }

    /**
     * "Finir par une Réactu" : il existe une Réactu avec au moins un rdv Oui avant elle.
     */
    private function hasReactuPrecededByRdv($rendezVous, $deDate, $dateEnd): bool
    {
        $earliestTs = null;
        $reactuTimestamps = [];
        foreach ($rendezVous as $r) {
            if ($r->getEtat() !== "Oui" || !$this->isInDateRange($deDate, $dateEnd, $r->getDate())) continue;
            $ts = $r->getDate()->getTimestamp();
            if ($earliestTs === null || $ts < $earliestTs) $earliestTs = $ts;
            if ($this->isReactu($r)) $reactuTimestamps[] = $ts;
        }
        if (!$reactuTimestamps || $earliestTs === null) return false;
        foreach ($reactuTimestamps as $rts) {
            if ($rts > $earliestTs) return true;
        }
        return false;
    }

    /**
     * "Commencer par une Réactu" : il existe une Réactu avec au moins un rdv Oui après elle.
     */
    private function hasReactuFollowedByRdv($rendezVous, $deDate, $dateEnd): bool
    {
        $latestTs = null;
        $reactuTimestamps = [];
        foreach ($rendezVous as $r) {
            if ($r->getEtat() !== "Oui" || !$this->isInDateRange($deDate, $dateEnd, $r->getDate())) continue;
            $ts = $r->getDate()->getTimestamp();
            if ($latestTs === null || $ts > $latestTs) $latestTs = $ts;
            if ($this->isReactu($r)) $reactuTimestamps[] = $ts;
        }
        if (!$reactuTimestamps || $latestTs === null) return false;
        foreach ($reactuTimestamps as $rts) {
            if ($rts < $latestTs) return true;
        }
        return false;
    }

    private function statistique41bis(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) return 0;

        $reactuTs = [];
        $allTs = [];
        foreach ($rendezVous as $r) {
            if ($r->getEtat() !== "Oui" || !$this->isInDateRange($deDate, $dateEnd, $r->getDate())) continue;
            $ts = $r->getDate()->getTimestamp();
            $allTs[] = $ts;
            if ($this->isReactu($r)) $reactuTs[] = $ts;
        }
        if (empty($reactuTs)) return 0;

        // Au moins 3 rdvs Oui avant une Réactu
        $lastReactu = max($reactuTs);
        $before = 0;
        foreach ($allTs as $ts) {
            if ($ts < $lastReactu) $before++;
        }
        return $before >= 3 ? 1 : 0;
    }

    private function statistique43(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) return 0;

        $reactuTs = [];
        $allTs = [];
        foreach ($rendezVous as $r) {
            if ($r->getEtat() !== "Oui" || !$this->isInDateRange($deDate, $dateEnd, $r->getDate())) continue;
            $ts = $r->getDate()->getTimestamp();
            $allTs[] = $ts;
            if ($this->isReactu($r)) $reactuTs[] = $ts;
        }
        if (empty($reactuTs)) return 0;

        // Au moins 3 rdvs Oui après une Réactu
        $firstReactu = min($reactuTs);
        $after = 0;
        foreach ($allTs as $ts) {
            if ($ts > $firstReactu) $after++;
        }
        return $after >= 3 ? 1 : 0;
    }

    private function statistique43bis(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        $deDate = $this->getDiagnosticEducatifDate($patient, $rendezVous, $dateStart, $dateEnd);
        if ($deDate === null) return 0;

        $reactuTs = [];
        $allTs = [];
        foreach ($rendezVous as $r) {
            if ($r->getEtat() !== "Oui" || !$this->isInDateRange($deDate, $dateEnd, $r->getDate())) continue;
            $ts = $r->getDate()->getTimestamp();
            $allTs[] = $ts;
            if ($this->isReactu($r)) $reactuTs[] = $ts;
        }
        if (count($reactuTs) < 2) return 0;

        $firstReactu = min($reactuTs);
        $lastReactu = max($reactuTs);
        if ($firstReactu >= $lastReactu) return 0;

        $between = 0;
        foreach ($allTs as $ts) {
            if ($ts > $firstReactu && $ts < $lastReactu) $between++;
        }
        return $between >= 3 ? 1 : 0;
    }

    private function statistique44(Patient $patient, $rendezVous, $dateStart, $dateEnd): int
    {
        return 0;
    }

    /**
     *
     */
    private function isInDateRange($dateStart, $dateEnd, $date): bool
    {
        if (!$date) {
            return false;
        }
        $start_ts = $dateStart->getTimestamp();
        $end_ts = $dateEnd->getTimestamp();
        $user_ts = $date->getTimestamp();
        return (($user_ts >= $start_ts) && ($user_ts <= $end_ts));
    }
}
