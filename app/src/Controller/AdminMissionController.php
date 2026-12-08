<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DecisionModeration;
use App\Entity\Mission;
use App\Entity\User;
use App\Repository\MissionRepository;
use App\Service\MissionExpirationService;
use App\Service\MissionModerationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/missions', name: 'admin_mission_')]
#[IsGranted('ROLE_ADMIN')]
final class AdminMissionController extends AbstractController
{
    private const PAGE_SIZE = 12;

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        MissionRepository $missionRepository,
        MissionExpirationService $missionExpirationService
    ): Response {
        $missionExpirationService->expireOutdatedMissions();

        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        $statusFilter = $request->query->getString('statut', 'all');
        $allowedFilters = [
            'all',
            'other',
            Mission::STATUS_DRAFT,
            Mission::STATUS_PENDING,
            Mission::STATUS_CORRECTION,
            Mission::STATUS_PUBLISHED,
            Mission::STATUS_CLOSED,
            Mission::STATUS_EXPIRED,
            Mission::STATUS_WITHDRAWN,
        ];
        if (!in_array($statusFilter, $allowedFilters, true)) {
            $statusFilter = 'all';
        }

        $rawPage = $request->query->all()['page'] ?? 1;
        $page = is_scalar($rawPage)
            ? filter_var((string) $rawPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $page = $page === false ? 1 : $page;

        $result = $missionRepository->paginateAdminMissions(
            $statusFilter,
            $search,
            $page,
            self::PAGE_SIZE
        );

        return $this->render('admin_mission/index.html.twig', [
            'missions' => $result['missions'],
            'total' => $result['total'],
            'totalMissions' => $missionRepository->count([]),
            'page' => $result['page'],
            'totalPages' => $result['totalPages'],
            'search' => $search,
            'statusFilter' => $statusFilter,
            'pendingCount' => $missionRepository->count(['statut' => Mission::STATUS_PENDING]),
            'publishedCount' => $missionRepository->count(['statut' => Mission::STATUS_PUBLISHED]),
            'correctionCount' => $missionRepository->count(['statut' => Mission::STATUS_CORRECTION]),
            'statusLabels' => $this->getStatusLabels(),
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        EntityManagerInterface $entityManager,
        MissionModerationService $moderationService
    ): Response {
        $mission = $this->getMission($entityManager, $id);
        $decisions = $entityManager->getRepository(DecisionModeration::class)
            ->findBy(
                ['mission' => $mission],
                ['createdAt' => 'DESC', 'id' => 'DESC']
            );

        return $this->render('admin_mission/show.html.twig', [
            'mission' => $mission,
            'decisions' => $decisions,
            'canPublish' => $moderationService->canPublish($mission),
            'statusLabels' => $this->getStatusLabels(),
        ]);
    }

    #[Route('/{id}/publier', name: 'publish', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function publish(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        MissionModerationService $moderationService
    ): Response {
        $this->checkCsrfToken($request, 'publish', $id);
        $mission = $this->getMission($entityManager, $id);
        $moderator = $this->getModerator();

        try {
            $moderationService->publish($mission, $moderator);
            $this->addFlash('success', 'La mission a été publiée.');
        } catch (\DomainException $exception) {
            $this->addFlash('warning', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_mission_show', ['id' => $id]);
    }

    #[Route('/{id}/correction', name: 'correction', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function correction(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        MissionModerationService $moderationService
    ): Response {
        $this->checkCsrfToken($request, 'correction', $id);
        $mission = $this->getMission($entityManager, $id);
        $moderator = $this->getModerator();
        $reason = $request->request->getString('reason');

        try {
            $moderationService->requestCorrection($mission, $moderator, $reason);
            $this->addFlash('success', 'La mission a été renvoyée pour correction.');
        } catch (\DomainException $exception) {
            $this->addFlash('warning', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_mission_show', ['id' => $id]);
    }

    #[Route('/{id}/retirer', name: 'withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function withdraw(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        MissionModerationService $moderationService
    ): Response {
        $this->checkCsrfToken($request, 'withdraw', $id);
        $mission = $this->getMission($entityManager, $id);
        $moderator = $this->getModerator();
        $reason = $request->request->getString('reason');

        try {
            $moderationService->withdraw($mission, $moderator, $reason);
            $this->addFlash('success', 'La mission a été retirée.');
        } catch (\DomainException $exception) {
            $this->addFlash('warning', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_mission_show', ['id' => $id]);
    }

    private function getMission(EntityManagerInterface $entityManager, int $id): Mission
    {
        $mission = $entityManager->getRepository(Mission::class)->find($id);
        if (!$mission instanceof Mission) {
            throw $this->createNotFoundException('Mission introuvable.');
        }

        return $mission;
    }

    private function getModerator(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Connexion requise.');
        }

        return $user;
    }

    private function checkCsrfToken(Request $request, string $action, int $id): void
    {
        if (!$this->isCsrfTokenValid(
            'admin_mission_' . $action . '_' . $id,
            $request->request->getString('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    private function getStatusLabels(): array
    {
        return [
            Mission::STATUS_DRAFT => 'Brouillon',
            Mission::STATUS_PENDING => 'En attente de validation',
            Mission::STATUS_CORRECTION => 'À corriger',
            Mission::STATUS_PUBLISHED => 'Publiée',
            Mission::STATUS_CLOSED => 'Clôturée',
            Mission::STATUS_EXPIRED => 'Expirée',
            Mission::STATUS_WITHDRAWN => 'Retirée',
        ];
    }
}