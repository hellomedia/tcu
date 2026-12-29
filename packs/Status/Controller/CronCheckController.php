<?php

namespace Pack\Status\Controller;

use Pack\Status\Cron\CronHealthChecker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * /_check/crons: 200 when every watched cron job succeeded at its last run, recently enough; 500
 * listing the jobs in trouble otherwise; 404 in a project without `cron_jobs`.
 *
 * An issue that appears at night is held until 08:00 (200, listed on the page):
 * /_check/crons?hold=0 reports it right away.
 *
 * Not a CheckInterface: it renders its 500 instead of throwing, because a job can stay in trouble
 * for a day and each ping would send an event to Sentry. The page is public, so it shows no error
 * message: those are in the controlroom, Status > Crons.
 */
class CronCheckController extends AbstractController
{
    public function __construct(
        private ?CronHealthChecker $checker = null, // not registered without cron_jobs
    ) {
    }

    #[Route('/_check/crons', name: 'cron_check')]
    public function crons(Request $request): Response
    {
        if ($this->checker === null) {
            throw $this->createNotFoundException('No cron_jobs in pack_status.yaml');
        }

        $hold = $request->query->getString('hold', '1') !== '0';
        $reported = [];
        $held = [];

        foreach ($this->checker->findIssues() as $issue) {
            if ($hold && $this->checker->isHeldUntilMorning($issue['since'])) {
                $held[] = $issue;
            } else {
                $reported[] = $issue;
            }
        }

        $response = $this->render($reported !== [] ? '@PackStatus/crons_failing.html.twig' : '@PackStatus/crons_ok.html.twig', [
            'check' => 'Crons',
            'reported' => $reported,
            'held' => $held,
        ]);

        return $response->setStatusCode($reported !== [] ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_OK);
    }
}
