<?php

namespace Admin\Controller;

use Admin\Factory\MatchFactory;
use App\Controller\BaseController;
use App\Entity\Group;
use App\Repository\GroupRepository;
use App\Repository\MatchResultRepository;
use App\Repository\PlayerRepository;
use App\Service\SeasonContext;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste des poules de la saison sélectionnée (cartes avec les joueurs), classements des poules
 * Création / modification d'une poule : GroupCrudController
 * Matchs des poules : Planning\GroupController
 */
class GroupController extends BaseController
{
    #[IsGranted('ROLE_EDITOR')]
    #[AdminRoute('/groups', name: 'groups')]
    public function index(GroupRepository $repository, SeasonContext $seasonContext): Response
    {
        $season = $seasonContext->getSelected();

        return $this->render('@admin/group/index.html.twig', [
            'groups' => $repository->findBySeason($season),
            'season' => $season,
        ]);
    }

    /**
     * Classements des poules de la saison sélectionnée : le tableau du site public, plus les sets et jeux
     * gagnés-perdus. Les poules brouillon sont incluses (badge).
     */
    #[IsGranted('ROLE_EDITOR')]
    #[AdminRoute('/groups/standings', name: 'groups_standings')]
    public function standings(
        GroupRepository $repository,
        PlayerRepository $playerRepository,
        MatchResultRepository $resultRepository,
        SeasonContext $seasonContext,
    ): Response {
        $season = $seasonContext->getSelected();
        $groups = $repository->findBySeason($season);

        return $this->render('@admin/group/standings.html.twig', [
            'groups' => $groups,
            'standings' => $playerRepository->groupsStandings($groups),
            'setsAndGames' => $resultRepository->groupsSetsAndGames($groups),
            'season' => $season,
        ]);
    }

    /**
     * Supprime la poule ainsi que ses matchs et leurs réservations
     */
    #[IsGranted('ROLE_EDITOR')]
    #[IsCsrfTokenValid('delete-group', tokenKey: 'token')]
    #[Route('/groups/{id:group}/delete', name: 'admin_groups_delete', methods: ['POST'])]
    public function delete(Group $group, MatchFactory $matchFactory, EntityManagerInterface $entityManager): Response
    {
        $groupId = $group->getId();

        $matchFactory->deleteGroupMatchs($group);

        $entityManager->remove($group);
        $entityManager->flush();

        return $this->render('@admin/group/delete_success.html.twig', [
            'feedback' => 'Suppression réussie',
            'deletedGroupId' => $groupId,
        ]);
    }
}
