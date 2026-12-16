<?php

namespace Admin\Controller\Planning;

use Admin\Factory\MatchFactory;
use App\Controller\BaseController;
use App\Entity\Group;
use App\Entity\InterfacMatch;
use App\Repository\GroupRepository;
use App\Service\SchedulingPriority;
use App\Service\SeasonContext;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

class GroupController extends BaseController
{
    #[AdminRoute('/planning/groups', name: 'planning_groups')]
    public function groups(GroupRepository $repository, SeasonContext $seasonContext, SchedulingPriority $schedulingPriority): Response
    {
        $season = $seasonContext->getSelected();
        $groups = $repository->findBySeason($season);
        $repository->loadMatchs($groups);

        return $this->render('@admin/group/groups.html.twig', [
            'groups' => $groups,
            'season' => $season,
            // matchs to schedule first: SchedulingPriority
            'priority' => $season !== null ? $schedulingPriority->forGroups($season, $groups) : null,
        ]);
    }

    #[IsCsrfTokenValid('generate-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/generate-matchs', name: 'admin_planning_group_generate_matchs', methods: ['POST'])]
    public function generateMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        $matchFactory->generateGroupMatchs($group);

        return $this->redirectToRoute('admin_planning_groups');
    }

    /**
     * Add a series of matchs to a group with existing matchs
     */
    #[IsCsrfTokenValid('add-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/add-matchs', name: 'admin_planning_group_add_matchs', methods: ['POST'])]
    public function addMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        $matchFactory->addGroupMatchs($group);

        $feedback = 'Ajout des matchs réussi';

        return $this->render('@admin/group/add_matchs_success.html.twig', [
            'group' => $group,
            'feedback' => $feedback,
        ]);
    }

    /**
     * Create the missing matchs (player added after the generation), without touching the existing ones
     */
    #[IsCsrfTokenValid('complete-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/complete-matchs', name: 'admin_planning_group_complete_matchs', methods: ['POST'])]
    public function completeMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        $created = $matchFactory->completeGroupMatchs($group);

        return $this->render('@admin/group/updated_success.html.twig', [
            'group' => $group,
            'feedback' => $created > 0 ? sprintf('%d match%s ajouté%s', $created, $created > 1 ? 's' : '', $created > 1 ? 's' : '') : 'Aucun match manquant',
        ]);
    }

    /**
     * Cancel a match still to schedule: it will not be played (no points), and stays so that the round-robin
     * does not recreate it
     */
    #[IsCsrfTokenValid('cancel-match', tokenKey: 'token')]
    #[Route('/planning/match/{id:match}/cancel', name: 'admin_planning_match_cancel', methods: ['POST'])]
    public function cancelMatch(InterfacMatch $match, EntityManagerInterface $entityManager, GroupRepository $repository, SchedulingPriority $schedulingPriority): Response
    {
        if (!$match->isToSchedule() || $match->getResult() !== null) {
            throw new BadRequestHttpException('Seul un match à programmer peut être annulé');
        }

        $match->setCancelled(true);
        $entityManager->flush();

        return $this->renderGroupUpdated($match->getGroup(), 'Match annulé', $repository, $schedulingPriority);
    }

    #[IsCsrfTokenValid('restore-match', tokenKey: 'token')]
    #[Route('/planning/match/{id:match}/restore', name: 'admin_planning_match_restore', methods: ['POST'])]
    public function restoreMatch(InterfacMatch $match, EntityManagerInterface $entityManager, GroupRepository $repository, SchedulingPriority $schedulingPriority): Response
    {
        $match->setCancelled(false);
        $entityManager->flush();

        return $this->renderGroupUpdated($match->getGroup(), 'Match rétabli', $repository, $schedulingPriority);
    }

    /**
     * The poule redrawn with its priorities (computed over the season: players' bookings in other poules count)
     */
    private function renderGroupUpdated(Group $group, string $feedback, GroupRepository $repository, SchedulingPriority $schedulingPriority): Response
    {
        $season = $group->getSeason();
        $groups = $repository->findBySeason($season);
        $repository->loadMatchs($groups);

        return $this->render('@admin/group/updated_success.html.twig', [
            'group' => $group,
            'feedback' => $feedback,
            'priority' => $season !== null ? $schedulingPriority->forGroups($season, $groups) : null,
        ]);
    }

    /**
     * Delete the matchs of players who left the group (played matchs are kept)
     */
    #[IsCsrfTokenValid('delete-orphan-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/delete-orphan-matchs', name: 'admin_planning_group_delete_orphan_matchs', methods: ['POST'])]
    public function deleteOrphanMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        ['deleted' => $deleted, 'kept' => $kept] = $matchFactory->deleteOrphanMatchs($group);

        $feedback = sprintf('%d match%s supprimé%s', $deleted, $deleted > 1 ? 's' : '', $deleted > 1 ? 's' : '');

        if ($kept > 0) {
            $feedback .= sprintf(', %d match%s joué%s conservé%s', $kept, $kept > 1 ? 's' : '', $kept > 1 ? 's' : '', $kept > 1 ? 's' : '');
        }

        return $this->render('@admin/group/updated_success.html.twig', [
            'group' => $group,
            'feedback' => $feedback,
        ]);
    }

    #[IsCsrfTokenValid('regenerate-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/regenerate-matchs', name: 'admin_planning_group_regenerate_matchs', methods: ['POST'])]
    public function regenerateMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        $matchFactory->regenerateGroupMatchs($group);

        $feedback = 'Regénération des matchs réussie';

        return $this->render('@admin/group/regenerate_matchs_success.html.twig', [
            'group' => $group,
            'feedback' => $feedback,
        ]);
    }

    #[IsCsrfTokenValid('delete-matchs', tokenKey: 'token')]
    #[Route('/planning/group/{id:group}/delete-matchs', name: 'admin_planning_group_delete_matchs', methods: ['POST'])]
    public function deleteMatchs(Group $group, MatchFactory $matchFactory): Response
    {
        $matchFactory->deleteGroupMatchs($group);

        $feedback = 'Supression réussie';

        return $this->render('@admin/group/delete_matchs_success.html.twig', [
            'group' => $group,
            'feedback' => $feedback,
        ]);
    }
}
