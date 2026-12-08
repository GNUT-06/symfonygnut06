<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Competence;
use App\Entity\Mission;
use App\Repository\MissionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/missions', name: 'public_mission_')]
final class PublicMissionController extends AbstractController
{
    private const PAGE_SIZE = 12;

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        MissionRepository $missionRepository
    ): Response {
        $query = $request->query->all();
        $search = $this->getString($query, 'q', 100);
        $domains = $this->getValues($query, 'domaines');
        $zones = $this->getValues($query, 'zones');
        $modalities = array_values(array_intersect(
            $this->getValues($query, 'modalites'),
            [Mission::MODALITY_REMOTE, Mission::MODALITY_ONSITE, Mission::MODALITY_HYBRID]
        ));

        $competenceIds = [];
        foreach ($this->getValues($query, 'competences') as $value) {
            if (ctype_digit($value) && (int) $value > 0) {
                $competenceIds[] = (int) $value;
            }
        }
        $competenceIds = array_values(array_unique($competenceIds));

        $rawDate = $this->getString($query, 'dateDebut', 10);
        $startDate = $rawDate !== ''
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate)
            : false;

        if ($startDate === false || $startDate->format('Y-m-d') !== $rawDate) {
            $startDate = null;
        }

        $sort = $this->getString($query, 'tri', 20);
        if (!in_array($sort, ['publication', 'date_limite'], true)) {
            $sort = 'publication';
        }

        $rawPage = $query['page'] ?? 1;
        $page = is_scalar($rawPage)
            ? filter_var((string) $rawPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $page = $page === false ? 1 : $page;

        $result = $missionRepository->paginatePublicMissions(
            $search,
            $domains,
            $zones,
            $modalities,
            $competenceIds,
            $startDate,
            $sort,
            $page,
            self::PAGE_SIZE
        );

        $missions = array_map(
            fn (Mission $mission): array => $this->publicData($mission),
            $result['missions']
        );

        $competences = [];
        foreach ($entityManager->getRepository(Competence::class)->findAll() as $competence) {
            $competences[] = [
                'id' => $competence->getId(),
                'label' => $this->competenceLabel($competence),
            ];
        }
        usort($competences, static fn (array $a, array $b): int => strcmp(
            mb_strtolower($a['label']),
            mb_strtolower($b['label'])
        ));

        $response = $this->render('public_mission/index.html.twig', [
            'missions' => $missions,
            'total' => $result['total'],
            'page' => $result['page'],
            'totalPages' => $result['totalPages'],
            'filters' => [
                'q' => $search,
                'domaines' => $domains,
                'zones' => $zones,
                'modalites' => $modalities,
                'competences' => $competenceIds,
                'dateDebut' => $startDate?->format('Y-m-d') ?? '',
                'tri' => $sort,
            ],
            'availableCompetences' => $competences,
            'availableDomains' => $missionRepository->findAvailablePublicDomains(),
            'availableZones' => $missionRepository->findAvailablePublicZones(),
        ]);
        $response->headers->set('Cache-Control', 'no-store, max-age=0');

        return $response;
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, MissionRepository $missionRepository): Response
    {
        $mission = $missionRepository->findPublicById($id);

        if (!$mission instanceof Mission) {
            throw $this->createNotFoundException('Cette mission est indisponible.');
        }

        $response = $this->render('public_mission/show.html.twig', [
            'mission' => $this->publicData($mission),
        ]);
        $response->headers->set('Cache-Control', 'no-store, max-age=0');

        return $response;
    }

    private function getString(array $query, string $key, int $maxLength): string
    {
        $value = $query[$key] ?? '';
        return is_string($value) ? mb_substr(trim($value), 0, $maxLength) : '';
    }

    private function getValues(array $query, string $key): array
    {
        $values = $query[$key] ?? [];
        if (!is_array($values)) {
            $values = [$values];
        }

        $result = [];
        foreach (array_slice($values, 0, 20) as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value !== '' && mb_strlen($value) <= 120) {
                $result[] = $value;
            }
        }

        return array_values(array_unique($result));
    }

    private function competenceLabel(Competence $competence): string
    {
        foreach (['getName', 'getLibelle', 'getNom'] as $getter) {
            if (method_exists($competence, $getter)) {
                $value = $competence->{$getter}();
                if (is_string($value) && trim($value) !== '') {
                    return $value;
                }
            }
        }

        return 'Compétence #' . $competence->getId();
    }

    private function publicData(Mission $mission): array
    {
        $competences = [];
        foreach ($mission->getCompetences() as $competence) {
            $competences[] = [
                'id' => $competence->getId(),
                'label' => $this->competenceLabel($competence),
            ];
        }

        return [
            'id' => $mission->getId(),
            'titre' => $mission->getTitre(),
            'description' => $mission->getDescription(),
            'raisonSociale' => $mission->getCompteEntreprise()->getRaisonSociale(),
            'competences' => $competences,
            'domaine' => $mission->getDomaine(),
            'zone' => $mission->getZone(),
            'modalite' => $mission->getModalite(),
            'dateDebutSouhaitee' => $mission->getDateDebutSouhaitee(),
            'dureeEstimee' => $mission->getDureeEstimee(),
            'dateLimiteReponse' => $mission->getDateLimiteReponse(),
            'budgetMin' => $mission->getBudgetMin(),
            'budgetMax' => $mission->getBudgetMax(),
            'uniteBudget' => $mission->getUniteBudget(),
            'publishedAt' => $mission->getPublishedAt(),
        ];
    }
}
