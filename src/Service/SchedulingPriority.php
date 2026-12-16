<?php

namespace App\Service;

use App\Entity\Date;
use App\Entity\Group;
use App\Entity\InterfacMatch;
use App\Entity\Player;
use App\Entity\Season;
use DateTimeImmutable;

/**
 * What to schedule first to finish the poules (admin "Planning par poules").
 *
 * A date is "possible" for a match still to schedule when one of its free slots (no booking, not started)
 * suits all the players: each one answered "available" for that time, and none already plays at that time.
 * A date is "maybe" when it only works if an unanswered time turns out to be available (no player said no).
 * A player can play two matchs on the same date.
 *
 * The poules' matchs must be loaded with their bookings and players (GroupRepository::loadMatchs()).
 */
class SchedulingPriority
{
    /** matchs a player can play on the same date */
    public const MATCHS_PER_DATE = 2;

    public function __construct(
        private AvailabilityGrid $availabilityGrid,
    ) {
    }

    /**
     * @param Group[] $groups poules of the season
     *
     * @return array{
     *     matchs: array<int, array{possible: int, maybe: int}>,
     *     sections: array<int, array{toSchedule: list<InterfacMatch>, scheduled: list<InterfacMatch>, played: list<InterfacMatch>, cancelled: list<InterfacMatch>}>,
     *     overloaded: array<int, list<array{player: Player, toSchedule: int, capacity: int, missingAnswers: bool}>>
     * } matchs: by match id (matchs to schedule only); sections, overloaded: by poule id.
     *   sections: matchs to schedule, fewest possible dates first; scheduled and played matchs by date
     *   overloaded: players with more matchs to schedule than their "yes" times allow; missingAnswers: their
     *   unanswered times would be enough, capacity then counts them (else: "yes" times only)
     */
    public function forGroups(Season $season, array $groups): array
    {
        $this->availabilityGrid->preloadSeason($season);
        $freeTimes = $this->freeTimes($this->availabilityGrid->getUpcomingDates($season));
        $busy = $this->busyTimes($groups);

        $result = ['matchs' => [], 'sections' => [], 'overloaded' => []];

        foreach ($groups as $group) {
            $toSchedule = $scheduled = $played = $cancelled = [];
            $playerLoads = [];

            foreach ($group->getMatchs() as $match) {
                if ($match->getResult() !== null) {
                    $played[] = $match;
                } elseif ($match->isCancelled()) {
                    $cancelled[] = $match;
                } elseif ($match->getBooking() !== null) {
                    $scheduled[] = $match;
                } else {
                    $toSchedule[] = $match;
                    $result['matchs'][$match->getId()] = $this->countDates($season, $match->getPlayers()->toArray(), $freeTimes, $busy);
                    foreach ($match->getPlayers() as $player) {
                        $playerLoads[$player->getId()] ??= ['player' => $player, 'toSchedule' => 0];
                        ++$playerLoads[$player->getId()]['toSchedule'];
                    }
                }
            }

            // fewest possible dates first, then fewest "maybe" dates
            usort($toSchedule, fn (InterfacMatch $a, InterfacMatch $b) => [$result['matchs'][$a->getId()]['possible'], $result['matchs'][$a->getId()]['maybe']]
                <=> [$result['matchs'][$b->getId()]['possible'], $result['matchs'][$b->getId()]['maybe']]);

            usort($scheduled, self::byDate(...));
            usort($played, self::byDate(...));

            $result['sections'][(int) $group->getId()] = ['toSchedule' => $toSchedule, 'scheduled' => $scheduled, 'played' => $played, 'cancelled' => $cancelled];

            $overloaded = [];
            foreach ($playerLoads as $load) {
                $capacity = $this->capacity($season, $load['player'], $freeTimes, $busy);
                $withUnknown = $this->capacity($season, $load['player'], $freeTimes, $busy, withUnknown: true);
                if ($load['toSchedule'] > $capacity) {
                    $missingAnswers = $load['toSchedule'] <= $withUnknown;
                    $overloaded[] = $load + ['capacity' => $missingAnswers ? $withUnknown : $capacity, 'missingAnswers' => $missingAnswers];
                }
            }
            $result['overloaded'][(int) $group->getId()] = $overloaded;
        }

        return $result;
    }

    /**
     * By date and start time of the booking; matchs without booking (played but never scheduled) last
     */
    private static function byDate(InterfacMatch $a, InterfacMatch $b): int
    {
        $key = function (InterfacMatch $match): string {
            $slot = $match->getBooking()?->getSlot();

            return $slot === null ? 'z' : $slot->getDate()->getDate()->format('Y-m-d') . ' ' . $slot->getStartsAt()->format('H:i');
        };

        return $key($a) <=> $key($b);
    }

    /**
     * Dates where all the players can play at the same free time ("possible"), or could if unanswered times
     * turn out to be available ("maybe": counted only when not already possible)
     *
     * @param Player[]                                                         $players
     * @param list<array{date: Date, times: array<string, DateTimeImmutable>}> $freeTimes
     * @param array<int, array<string, true>>                                  $busy
     *
     * @return array{possible: int, maybe: int}
     */
    private function countDates(Season $season, array $players, array $freeTimes, array $busy): array
    {
        $possible = $maybe = 0;

        foreach ($freeTimes as ['date' => $date, 'times' => $times]) {
            $dateStatus = null;

            foreach ($times as $hm => $startsAt) {
                $statuses = [];
                foreach ($players as $player) {
                    $statuses[] = isset($busy[$player->getId()][$date->getId() . '-' . $hm])
                        ? AvailabilityGrid::NO
                        : $this->availabilityGrid->status($player->getRegistration($season), $date, $startsAt);
                }

                if (!\in_array(AvailabilityGrid::NO, $statuses, true)) {
                    $dateStatus = \in_array(AvailabilityGrid::UNKNOWN, $statuses, true) ? 'maybe' : 'possible';
                    if ($dateStatus === 'possible') {
                        break;
                    }
                }
            }

            $possible += (int) ($dateStatus === 'possible');
            $maybe += (int) ($dateStatus === 'maybe');
        }

        return ['possible' => $possible, 'maybe' => $maybe];
    }

    /**
     * Matchs a player could still play: free times where they are available (or did not answer, withUnknown)
     * and not playing, at most MATCHS_PER_DATE per date
     *
     * @param list<array{date: Date, times: array<string, DateTimeImmutable>}> $freeTimes
     * @param array<int, array<string, true>>                                  $busy
     */
    private function capacity(Season $season, Player $player, array $freeTimes, array $busy, bool $withUnknown = false): int
    {
        $registration = $player->getRegistration($season);
        $accepted = $withUnknown ? [AvailabilityGrid::YES, AvailabilityGrid::UNKNOWN] : [AvailabilityGrid::YES];
        $capacity = 0;

        foreach ($freeTimes as ['date' => $date, 'times' => $times]) {
            $available = 0;
            foreach ($times as $hm => $startsAt) {
                if (!isset($busy[$player->getId()][$date->getId() . '-' . $hm])
                    && \in_array($this->availabilityGrid->status($registration, $date, $startsAt), $accepted, true)) {
                    ++$available;
                }
            }
            $capacity += min($available, self::MATCHS_PER_DATE);
        }

        return $capacity;
    }

    /**
     * Start times of the free slots (no booking, not started yet) of each upcoming date
     *
     * @param Date[] $dates with their slots and bookings (AvailabilityGrid::getUpcomingDates())
     *
     * @return list<array{date: Date, times: array<string, DateTimeImmutable>}> times by H:i
     */
    private function freeTimes(array $dates): array
    {
        $now = new DateTimeImmutable();
        $freeTimes = [];

        foreach ($dates as $date) {
            $times = [];
            foreach ($date->getSlots() as $slot) {
                $startsAt = $slot->getStartsAt();
                $start = $date->getDate()->setTime((int) $startsAt->format('H'), (int) $startsAt->format('i'));
                if ($slot->getBooking() === null && $start > $now) {
                    $times[$startsAt->format('H:i')] ??= $startsAt;
                }
            }

            if ($times) {
                $freeTimes[] = ['date' => $date, 'times' => $times];
            }
        }

        return $freeTimes;
    }

    /**
     * Times when each player already plays a match of the poules
     *
     * @param Group[] $groups
     *
     * @return array<int, array<string, true>> [playerId][dateId-H:i]
     */
    private function busyTimes(array $groups): array
    {
        $busy = [];

        foreach ($groups as $group) {
            foreach ($group->getMatchs() as $match) {
                $slot = $match->getBooking()?->getSlot();
                if ($slot === null) {
                    continue;
                }
                foreach ($match->getPlayers() as $player) {
                    $busy[$player->getId()][$slot->getDate()->getId() . '-' . $slot->getStartsAt()->format('H:i')] = true;
                }
            }
        }

        return $busy;
    }
}
