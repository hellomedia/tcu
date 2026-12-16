<?php

namespace App\Repository;

use App\Entity\Group;
use App\Entity\MatchResult;
use App\Enum\Side;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MatchResult>
 */
class MatchResultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchResult::class);
    }

    /**
     * Sets and games won and lost by each player in the matchs of the poules, results entered only
     * (admin Classements page, next to PlayerRepository::groupsStandings())
     *
     * @param Group[] $groups
     *
     * @return array<int, array<int, array{setsWon: int, setsLost: int, gamesWon: int, gamesLost: int}>> by poule id, then player id
     */
    public function groupsSetsAndGames(array $groups): array
    {
        if (!$groups) {
            return [];
        }

        // results with their match and its participants (all of them: the collection is not filtered)
        $results = $this->createQueryBuilder('r')
            ->join('r.match', 'm')->addSelect('m')
            ->join('m.participants', 'mp')->addSelect('mp')
            ->andWhere('m.group IN (:groups)')
            ->setParameter('groups', $groups)
            ->getQuery()
            ->getResult();

        $totals = [];
        foreach ($results as $result) {
            $match = $result->getMatch();
            $groupId = (int) $match->getGroup()?->getId();
            foreach ($match->getParticipants() as $participant) {
                $side = $participant->getSide();
                $other = $side === Side::A ? Side::B : Side::A;
                $playerId = (int) $participant->getPlayer()?->getId();
                $totals[$groupId][$playerId] ??= ['setsWon' => 0, 'setsLost' => 0, 'gamesWon' => 0, 'gamesLost' => 0];
                $totals[$groupId][$playerId]['setsWon'] += $result->getSetsWon($side);
                $totals[$groupId][$playerId]['setsLost'] += $result->getSetsWon($other);
                $totals[$groupId][$playerId]['gamesWon'] += $result->getGamesWon($side);
                $totals[$groupId][$playerId]['gamesLost'] += $result->getGamesWon($other);
            }
        }

        return $totals;
    }

    //    /**
    //     * @return MatchResult[] Returns an array of MatchResult objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('m')
    //            ->andWhere('m.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('m.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?MatchResult
    //    {
    //        return $this->createQueryBuilder('m')
    //            ->andWhere('m.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
