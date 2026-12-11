<?php
namespace App\Service;

use App\Entity\AssoRecommander;
use Doctrine\ORM\EntityManagerInterface;
use Exception;

class AssoRecommanderService
{
    private HelloAssoApiService $helloAssoApiService;
    private EntityManagerInterface $entityManager;

    public function __construct(HelloAssoApiService $helloAssoApiService, EntityManagerInterface $entityManager)
    {
        $this->helloAssoApiService = $helloAssoApiService;
        $this->entityManager = $entityManager;
    }

    public function createdAssoRecommanderFromApi(string $organizationSlug) :?AssoRecommander
    {
        $url = "/v5/organizations/{$organizationSlug}";
        $data = $this->helloAssoApiService->makeApiCall($url);

        if ($data) {
            $assoRecommander = new AssoRecommander();
            $assoRecommander->setCreatedAt(new \DateTimeImmutable());
            $assoRecommander->setUpdatedAt(new \DateTime());
            // Définir organizationSlug
            $assoRecommander->setOrganizationSlug($organizationSlug);
            $assoRecommander->fillFromApiData($data);
            // Ici, vous pouvez persister $assoRecommander avec EntityManager si nécessaire
            $this->entityManager->persist($assoRecommander);
            $this->entityManager->flush();

            return $assoRecommander;
        }

        return null;
    }

    public function updateAssoRecommanderFromApi(AssoRecommander $assoRecommander) :AssoRecommander|string    {
        $url = "/v5/organizations/{$assoRecommander->getOrganizationSlug()}";
        $data = $this->helloAssoApiService->makeApiCall($url);

        if (!is_array($data) || $data === []) {
            return 'Impossible de récupérer les données HelloAsso pour le moment.';
        }

        if ($this->isDataChanged($assoRecommander, $data) === true) {
            $assoRecommander->fillFromApiData($data);
        }
        $assoRecommander->setUpdatedAt(new \DateTime());
        $this->entityManager->persist($assoRecommander);
        $this->entityManager->flush();

        return $assoRecommander;
    }
    
    /**
     * @param AssoRecommander $assoRecommander
     * @param array<mixed> $data
     * @return bool|string
     */

    public function isDataChanged(AssoRecommander $assoRecommander, array $data) :bool|string
    {
        try{
            if(count($data) > 0 ){
                if($assoRecommander->getName() !== $data["name"] || $assoRecommander->getDescription() !== $data["description"] || $assoRecommander->getBanner() !== $data["banner"] || $assoRecommander->getUrl() !== $data["url"] || $assoRecommander->getLogo() !== $data["logo"] || $assoRecommander->isFiscalReceiptEligibility() !== $data["fiscalReceiptEligibility"] || $assoRecommander->isFiscalReceiptIssuanceEnabled() !== $data["fiscalReceiptIssuanceEnabled"] || $assoRecommander->getType() !== $data["type"] || $assoRecommander->getCategory() !== $data["category"]) {
                    return true;
                } else {
                    return false;
                }

            } else {
                return "Pas de données dans le tableau";
            }
        } catch(Exception $e) {
            return $e;
        }
            
    }
    
}
