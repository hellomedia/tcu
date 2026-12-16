<?php

namespace App\Service;

use App\Entity\Availability;
use App\Entity\Date;
use App\Entity\Registration;
use App\Entity\Season;
use App\Repository\AvailabilityRepository;
use App\Repository\DateRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Grille des disponibilités d'une inscription : dates à venir de la saison x heures de début des créneaux.
 *
 * Trois états par (date, heure) :
 *  - 'yes'     : disponible
 *  - 'no'      : pas disponible
 *  - 'unknown' : pas renseigné (pas de ligne Availability)
 *
 * Une date est "renseignée" quand toutes ses heures ont une réponse, "partielle" si certaines seulement
 * (créneau ajouté après la réponse du joueur), "non renseignée" sinon.
 * Les heures sans réponse d'une date partielle sont des "nouveaux créneaux" : le joueur a déjà répondu pour
 * cette date sans les voir, ils restent "pas renseigné" (jamais "pas disponible" par défaut).
 */
class AvailabilityGrid
{
    public const YES = 'yes';
    public const NO = 'no';
    public const UNKNOWN = 'unknown';

    /** dates non renseignées à moins de 2 mois : rappel insistant (dashboard) */
    public const SOON = '+2 months';

    /** dates non renseignées dans les 4 semaines à partir du début de la saison (ou d'aujourd'hui) : empêchent de planifier les matchs (dashboard) */
    public const PLANNING = '+4 weeks';

    /** dates à plus de 3 mois : regroupées sous "Plus tard" sur la page du joueur */
    public const LATER = '+3 months';

    /** @var array<int, Date[]> dates à venir par saison */
    private array $upcomingDates = [];

    /** @var array<int, DateTimeImmutable> début de la fenêtre PLANNING par saison */
    private array $planningStarts = [];

    /** @var array<int, array<string, bool>> réponses par inscription : [registrationId][dateId-H:i] => available */
    private array $answers = [];

    /** @var array<int, true> saisons dont toutes les réponses sont chargées */
    private array $seasonsLoaded = [];

    public function __construct(
        private DateRepository $dateRepository,
        private AvailabilityRepository $availabilityRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return Date[]
     */
    public function getUpcomingDates(Season $season): array
    {
        return $this->upcomingDates[$season->getId()] ??= $this->dateRepository->findUpcomingDates($season);
    }

    /**
     * Aujourd'hui, ou la première date de la saison si elle n'a pas encore commencé
     */
    private function getPlanningStart(Season $season): DateTimeImmutable
    {
        if (!isset($this->planningStarts[$season->getId()])) {
            $today = new DateTimeImmutable('today');
            $firstDate = $this->dateRepository->findFirstDate($season)?->getDate();
            $this->planningStarts[$season->getId()] = $firstDate !== null && $firstDate > $today ? DateTimeImmutable::createFromInterface($firstDate) : $today;
        }

        return $this->planningStarts[$season->getId()];
    }

    /**
     * Heures de début distinctes des créneaux d'une date (le terrain est indifférent)
     *
     * @return array<string, array{startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, label: string}> indexé par H:i
     */
    public function getTimes(Date $date): array
    {
        $times = [];

        foreach ($date->getSlots() as $slot) {
            $key = $slot->getStartsAt()->format('H:i');
            $times[$key] ??= [
                'startsAt' => $slot->getStartsAt(),
                'endsAt' => $slot->getEndsAt(),
                'label' => $slot->getTimeRange(),
            ];
        }

        ksort($times);

        return $times;
    }

    /**
     * Grille complète d'une inscription, pour l'affichage / l'édition
     *
     * sections : résumés séparés des dates proches et des dates à plus de LATER (regroupées sous "Plus tard" sur la page du joueur),
     * null quand il n'y a pas de quoi faire deux groupes
     *
     * @return array{
     *     dates: list<array{date: Date, status: string, times: list<array{key: string, label: string, startsAt: DateTimeImmutable, status: string, new: bool}>, available: int, answered: int, new: int, later: bool}>,
     *     summary: array{status: string, answered: int, partial: int, total: int, missingNear: int, missingSoon: int, missingPlanning: int, partialNear: int},
     *     sections: array{near: array{status: string, answered: int, partial: int, total: int}, later: array{status: string, answered: int, partial: int, total: int}}|null,
     *     news: array{dates: int, labels: list<string>, first: ?Date}
     * }
     */
    public function build(Registration $registration): array
    {
        $answers = $this->getAnswers($registration);
        $dates = [];
        $missingNear = 0;
        $missingSoon = 0;
        $missingPlanning = 0;
        $partialNear = 0;
        $today = new DateTimeImmutable('today');
        $soonLimit = $today->modify(self::SOON);
        $planningLimit = $this->getPlanningStart($registration->getSeason())->modify(self::PLANNING);
        $laterLimit = $today->modify(self::LATER);

        foreach ($this->getUpcomingDates($registration->getSeason()) as $date) {
            $times = [];
            $available = 0;
            $answered = 0;

            foreach ($this->getTimes($date) as $hm => $time) {
                $status = $this->statusFromAnswers($answers, $date, $hm);
                $available += $status === self::YES ? 1 : 0;
                $answered += $status !== self::UNKNOWN ? 1 : 0;
                $times[] = [
                    'key' => $hm,
                    'label' => $time['label'],
                    'startsAt' => $time['startsAt'],
                    'status' => $status,
                ];
            }

            $dateStatus = match (true) {
                $times === [] => 'none',
                $answered === \count($times) => 'answered',
                $answered > 0 => 'partial',
                default => 'none',
            };

            // nouveaux créneaux : heures sans réponse d'une date déjà renseignée en partie
            $new = 0;
            foreach ($times as $i => $time) {
                $times[$i]['new'] = $dateStatus === 'partial' && $time['status'] === self::UNKNOWN;
                $new += $times[$i]['new'] ? 1 : 0;
            }

            $missing = $times !== [] && $dateStatus !== 'answered';
            $partialNear += $dateStatus === 'partial' && $date->getDate() <= $laterLimit ? 1 : 0;
            $missingNear += $missing && $date->getDate() <= $laterLimit ? 1 : 0;
            $missingSoon += $missing && $date->getDate() <= $soonLimit ? 1 : 0;
            $missingPlanning += $missing && $date->getDate() < $planningLimit ? 1 : 0;

            $dates[] = [
                'date' => $date,
                'status' => $dateStatus,
                'times' => $times,
                'available' => $available,
                'answered' => $answered,
                'new' => $new,
                'later' => $date->getDate() > $laterLimit,
            ];
        }

        $near = array_values(array_filter($dates, fn (array $item) => !$item['later']));
        $later = array_values(array_filter($dates, fn (array $item) => $item['later']));
        $news = array_values(array_filter($dates, fn (array $item) => $item['new'] > 0));
        $newLabels = [];
        foreach ($news as $item) {
            foreach ($item['times'] as $time) {
                if ($time['new']) {
                    $newLabels[$time['key']] = $time['label'];
                }
            }
        }
        ksort($newLabels);

        return [
            'dates' => $dates,
            'summary' => $this->summarize($dates) + ['missingNear' => $missingNear, 'missingSoon' => $missingSoon, 'missingPlanning' => $missingPlanning, 'partialNear' => $partialNear],
            'sections' => $near !== [] && $later !== [] ? [
                'near' => $this->summarize($near),
                'later' => $this->summarize($later),
            ] : null,
            'news' => [
                'dates' => \count($news),
                'labels' => array_values($newLabels),
                'first' => $news[0]['date'] ?? null,
            ],
        ];
    }

    /**
     * @param list<array{status: string}> $dates
     *
     * @return array{status: string, answered: int, partial: int, total: int}
     */
    private function summarize(array $dates): array
    {
        $total = \count($dates);
        $answered = \count(array_filter($dates, fn (array $item) => $item['status'] === 'answered'));
        $partial = \count(array_filter($dates, fn (array $item) => $item['status'] === 'partial'));

        return [
            'status' => match (true) {
                $total === 0 => 'none',
                $answered === $total => 'complete',
                $answered > 0 || $partial > 0 => 'partial',
                default => 'none',
            },
            'answered' => $answered,
            'partial' => $partial,
            'total' => $total,
        ];
    }

    /**
     * Résumé seul (liste des inscriptions, dashboard)
     *
     * @return array{status: string, answered: int, partial: int, total: int, missingNear: int, missingSoon: int, missingPlanning: int, partialNear: int}
     */
    public function summary(Registration $registration): array
    {
        return $this->build($registration)['summary'];
    }

    /**
     * Disponibilité d'une inscription pour une date et une heure : 'yes' | 'no' | 'unknown'
     */
    public function status(?Registration $registration, Date $date, DateTimeInterface $startsAt): string
    {
        if ($registration === null) {
            return self::UNKNOWN;
        }

        return $this->statusFromAnswers($this->getAnswers($registration), $date, $startsAt->format('H:i'));
    }

    /**
     * Enregistre les réponses soumises.
     *
     * @param array<int, array<string, bool>> $submitted [dateId => [H:i => available]] pour les créneaux renseignés
     *                                                   (un créneau absent du tableau n'est pas modifié)
     */
    public function save(Registration $registration, array $submitted): void
    {
        $existing = [];
        foreach ($this->availabilityRepository->findByRegistration($registration) as $availability) {
            $existing[$availability->getKey()] = $availability;
        }

        foreach ($this->getUpcomingDates($registration->getSeason()) as $date) {
            if (!\array_key_exists($date->getId(), $submitted)) {
                continue;
            }

            foreach ($this->getTimes($date) as $hm => $time) {
                if (!\array_key_exists($hm, $submitted[$date->getId()])) {
                    continue;
                }

                $available = $submitted[$date->getId()][$hm];
                $key = Availability::key($date, $time['startsAt']);

                if (isset($existing[$key])) {
                    $existing[$key]->setAvailable($available);
                } else {
                    $availability = (new Availability())
                        ->setRegistration($registration)
                        ->setDate($date)
                        ->setStartsAt($time['startsAt'])
                        ->setAvailable($available);
                    $this->entityManager->persist($availability);
                }
            }
        }

        $this->entityManager->flush();

        unset($this->answers[$registration->getId()]);
    }

    /**
     * Réponses soumises par le formulaire (templates/availability/_grid.html.twig)
     *
     * @param array<int|string, mixed> $answered  answered[dateId][H:i] = 1 pour les créneaux renseignés
     *                                            (answered[dateId] = 1 : toute la date, formulaire d'avant les réponses par créneau)
     * @param array<int|string, mixed> $available avail[dateId][H:i] = 1 pour les créneaux cochés
     *
     * @return array<int, array<string, bool>> [dateId => [H:i => available]], voir save()
     */
    public function parseSubmission(Registration $registration, array $answered, array $available): array
    {
        $submitted = [];

        foreach ($this->getUpcomingDates($registration->getSeason()) as $date) {
            $id = $date->getId();
            $marker = $answered[$id] ?? null;

            foreach ($this->getTimes($date) as $hm => $time) {
                $checked = (bool) ($available[$id][$hm] ?? false);
                $slotAnswered = (string) (\is_array($marker) ? $marker[$hm] ?? '' : $marker) === '1';

                // un créneau coché vaut réponse, même sans le marqueur "answered" (sans JS)
                if ($checked || $slotAnswered) {
                    $submitted[$id][$hm] = $checked;
                }
            }
        }

        return $submitted;
    }

    /**
     * Charge d'un coup les réponses de tous les inscrits de la saison (modales de planning)
     */
    public function preloadSeason(Season $season): void
    {
        if (isset($this->seasonsLoaded[$season->getId()])) {
            return;
        }

        foreach ($this->availabilityRepository->findUpcomingBySeason($season) as $availability) {
            $this->answers[$availability->getRegistration()->getId()][$availability->getKey()] = $availability->isAvailable();
        }

        $this->seasonsLoaded[$season->getId()] = true;
    }

    /**
     * @return array<string, bool> [dateId-H:i => available]
     */
    private function getAnswers(Registration $registration): array
    {
        $id = $registration->getId();

        if (isset($this->seasonsLoaded[$registration->getSeason()->getId()])) {
            return $this->answers[$id] ?? [];
        }

        if (!isset($this->answers[$id])) {
            $this->answers[$id] = [];
            foreach ($this->availabilityRepository->findByRegistration($registration) as $availability) {
                $this->answers[$id][$availability->getKey()] = $availability->isAvailable();
            }
        }

        return $this->answers[$id];
    }

    /**
     * @param array<string, bool> $answers
     */
    private function statusFromAnswers(array $answers, Date $date, string $hm): string
    {
        $key = $date->getId() . '-' . $hm;

        if (!\array_key_exists($key, $answers)) {
            return self::UNKNOWN;
        }

        return $answers[$key] ? self::YES : self::NO;
    }
}
