<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ManifestationInteret;
use App\Entity\ManifestationInteretEvent;
use App\Entity\Mission;
use App\Entity\Tih;
use App\Entity\User;
use App\Form\ManifestationInteretType;
use App\Service\MissionExpirationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_TIH')]
final class MissionInterestController extends AbstractController
{
    private readonly int $maxPerDay;

    public function __construct(
        #[Autowire(env: 'GNUT_INTEREST_MAX_PER_DAY')]
        string $dailyLimit
    ) {
        $limit = filter_var(
            trim($dailyLimit),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 100,
                ],
            ]
        );

        if ($limit === false) {
            throw new \InvalidArgumentException(
                'GNUT_INTEREST_MAX_PER_DAY doit être un entier compris entre 1 et 100.'
            );
        }

        $this->maxPerDay = $limit;
    }

    #[Route(
        '/missions/{id}/interet',
        name: 'mission_interest_new',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function new(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getCurrentUser();

        $tih = $this->getTih($entityManager, $user);

        $mission = $entityManager
            ->getRepository(Mission::class)
            ->find($id);

        if (
            !$mission instanceof Mission
            || !$mission->isPubliclyVisible()
        ) {
            throw $this->createNotFoundException(
                'Cette mission n’est plus disponible.'
            );
        }

        $existing = $entityManager
            ->getRepository(ManifestationInteret::class)
            ->findOneBy([
                'mission' => $mission,
                'tih' => $tih,
            ]);

        if (
            $existing instanceof ManifestationInteret
            && $existing->isActive()
        ) {
            $this->addFlash(
                'info',
                'Vous avez déjà manifesté votre intérêt pour cette mission.'
            );

            return $this->redirectToRoute(
                'mission_interest_index'
            );
        }

        $firstName = trim((string) ($tih->getFirstName() ?? ''));

        $lastName = trim((string) ($tih->getLastName() ?? ''));

        $professionalName = trim($firstName . ' ' . $lastName);

        $professionalEmail = trim(
            (string) ($tih->getProfessionalEmail() ?? '')
        );

        if ($professionalEmail === '') {
            $professionalEmail = (string) $user->getEmail();
        }

        $professionalPhone = trim(
            (string) ($tih->getPhone() ?? '')
        );

        $form = $this->createForm(
            ManifestationInteretType::class,
            [
                'message' => '',
                'sharePhone' => false,
                'agreeToTransmit' => false,
            ]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $message = trim(
                (string) ($data['message'] ?? '')
            );

            $sharePhone = ($data['sharePhone'] ?? false) === true;

            $agreed = ($data['agreeToTransmit'] ?? false) === true;

            if (
                $professionalName === ''
                || mb_strlen($professionalName) > 160
            ) {
                $form->addError(
                    new FormError(
                        'Complétez votre nom et votre prénom dans votre profil TIH avant de transmettre votre intérêt.'
                    )
                );
            }

            if (
                !filter_var($professionalEmail, FILTER_VALIDATE_EMAIL)
                || mb_strlen($professionalEmail) > 180
            ) {
                $form->addError(
                    new FormError(
                        'Votre courriel professionnel doit être renseigné et valide.'
                    )
                );
            }

            if (
                $sharePhone
                && (
                    $professionalPhone === ''
                    || mb_strlen($professionalPhone) > 30
                )
            ) {
                $form->addError(
                    new FormError(
                        'Votre téléphone professionnel n’est pas disponible dans votre profil TIH.'
                    )
                );
            }

            if (!$agreed) {
                $form->addError(
                    new FormError(
                        'La confirmation de transmission est obligatoire.'
                    )
                );
            }

            if ($form->isValid()) {
                try {
                    $entityManager->getConnection()->transactional(
                        function () use (
                            $entityManager,
                            $user,
                            $tih,
                            $mission,
                            $message,
                            $professionalName,
                            $professionalEmail,
                            $professionalPhone,
                            $sharePhone
                        ): void {
                            $entityManager->lock(
                                $user,
                                LockMode::PESSIMISTIC_WRITE
                            );

                            $entityManager->refresh($mission);

                            $entityManager->refresh(
                                $mission->getCompteEntreprise()
                            );

                            if (!$mission->isPubliclyVisible()) {
                                throw new \DomainException(
                                    'Cette mission n’est plus disponible.'
                                );
                            }

                            $currentExisting = $entityManager
                                ->getRepository(ManifestationInteret::class)
                                ->findOneBy([
                                    'mission' => $mission,
                                    'tih' => $tih,
                                ]);

                            if (
                                $currentExisting instanceof ManifestationInteret
                            ) {
                                $entityManager->refresh($currentExisting);

                                if ($currentExisting->isActive()) {
                                    throw new \DomainException(
                                        'Vous avez déjà manifesté votre intérêt pour cette mission.'
                                    );
                                }

                                $secondsSincePrevious = time()
                                    - $currentExisting
                                        ->getSubmittedAt()
                                        ->getTimestamp();

                                if ($secondsSincePrevious < 3600) {
                                    throw new \DomainException(
                                        'Patientez au moins une heure avant de transmettre à nouveau un intérêt retiré.'
                                    );
                                }
                            }

                            $since = new \DateTimeImmutable('-24 hours');

                            $sentRecently = (int) $entityManager
                                ->getRepository(ManifestationInteretEvent::class)
                                ->createQueryBuilder('e')
                                ->select('COUNT(e.id)')
                                ->where('e.actor = :actor')
                                ->andWhere('e.action IN (:actions)')
                                ->andWhere('e.occurredAt >= :since')
                                ->setParameter('actor', $user)
                                ->setParameter('actions', [
                                    ManifestationInteretEvent::ACTION_SENT,
                                    ManifestationInteretEvent::ACTION_RESENT,
                                ])
                                ->setParameter('since', $since)
                                ->getQuery()
                                ->getSingleScalarResult();

                            if ($sentRecently >= $this->maxPerDay) {
                                throw new \DomainException(
                                    'Limite d’envois atteinte. Réessayez dans 24 heures.'
                                );
                            }

                            $phoneToShare = $sharePhone
                                ? $professionalPhone
                                : null;

                            if (
                                $currentExisting instanceof ManifestationInteret
                            ) {
                                $currentExisting->resend(
                                    $message,
                                    $professionalName,
                                    $professionalEmail,
                                    $phoneToShare
                                );

                                $interest = $currentExisting;

                                $action = ManifestationInteretEvent::ACTION_RESENT;
                            } else {
                                $interest = new ManifestationInteret(
                                    $mission,
                                    $tih,
                                    $message,
                                    $professionalName,
                                    $professionalEmail,
                                    $phoneToShare
                                );

                                $entityManager->persist($interest);

                                $action = ManifestationInteretEvent::ACTION_SENT;
                            }

                            $event = new ManifestationInteretEvent(
                                $interest,
                                $user,
                                $action
                            );

                            $entityManager->persist($event);

                            $entityManager->flush();
                        }
                    );

                    $this->addFlash(
                        'success',
                        'Votre manifestation d’intérêt a bien été transmise à l’entreprise.'
                    );

                    return $this->redirectToRoute(
                        'mission_interest_index'
                    );

                } catch (\DomainException $exception) {
                    $form->addError(
                        new FormError(
                            $exception->getMessage()
                        )
                    );

                } catch (UniqueConstraintViolationException $exception) {
                    $this->addFlash(
                        'warning',
                        'Une manifestation d’intérêt existe déjà pour cette mission.'
                    );

                    return $this->redirectToRoute(
                        'mission_interest_index'
                    );
                }
            }
        }

        return $this->privateResponse(
            $this->render(
                'mission_interest/new.html.twig',
                [
                    'mission' => $mission,
                    'form' => $form->createView(),
                    'professionalName' => $professionalName,
                    'professionalEmail' => $professionalEmail,
                    'professionalPhone' => $professionalPhone,
                    'isResubmission' => $existing instanceof ManifestationInteret,
                ]
            )
        );
    }

    #[Route(
        '/mes-interets',
        name: 'mission_interest_index',
        methods: ['GET']
    )]
    public function index(
        EntityManagerInterface $entityManager,
        MissionExpirationService $missionExpirationService
    ): Response {
        $missionExpirationService->expireOutdatedMissions();

        $tih = $this->getTih(
            $entityManager,
            $this->getCurrentUser()
        );

        $interests = $entityManager
            ->getRepository(ManifestationInteret::class)
            ->findBy(
                ['tih' => $tih],
                [
                    'submittedAt' => 'DESC',
                    'id' => 'DESC',
                ]
            );

        return $this->privateResponse(
            $this->render(
                'mission_interest/index.html.twig',
                [
                    'interests' => $interests,
                ]
            )
        );
    }

    #[Route(
        '/mes-interets/{id}/retirer',
        name: 'mission_interest_withdraw',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function withdraw(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getCurrentUser();

        $tih = $this->getTih(
            $entityManager,
            $user
        );

        $interest = $entityManager
            ->getRepository(ManifestationInteret::class)
            ->findOneBy([
                'id' => $id,
                'tih' => $tih,
            ]);

        if (!$interest instanceof ManifestationInteret) {
            throw $this->createNotFoundException(
                'Manifestation introuvable.'
            );
        }

        if (
            !$this->isCsrfTokenValid(
                'interest_withdraw_' . $id,
                $request->request->getString('_token')
            )
        ) {
            throw $this->createAccessDeniedException(
                'Jeton de sécurité invalide.'
            );
        }

        if (!$interest->isActive()) {
            $this->addFlash(
                'info',
                'Cette manifestation a déjà été retirée.'
            );

            return $this->redirectToRoute(
                'mission_interest_index'
            );
        }

        $interest->withdraw();

        $entityManager->persist(
            new ManifestationInteretEvent(
                $interest,
                $user,
                ManifestationInteretEvent::ACTION_WITHDRAWN
            )
        );

        $entityManager->flush();

        $this->addFlash(
            'success',
            'Votre manifestation a été retirée. L’entreprise ne peut plus accéder à son contenu depuis la plateforme.'
        );

        return $this->redirectToRoute(
            'mission_interest_index'
        );
    }

    private function getCurrentUser(): User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Connexion requise.'
            );
        }

        return $user;
    }

    private function getTih(
        EntityManagerInterface $entityManager,
        User $user
    ): Tih {
        $tih = $entityManager
            ->getRepository(Tih::class)
            ->findOneBy([
                'user' => $user,
            ]);

        if (!$tih instanceof Tih) {
            throw $this->createAccessDeniedException(
                'Un profil TIH lié à votre compte est nécessaire.'
            );
        }

        return $tih;
    }

    private function privateResponse(Response $response): Response
    {
        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        $response->headers->set(
            'X-Robots-Tag',
            'noindex, nofollow'
        );

        return $response;
    }
}