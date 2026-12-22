<?php

namespace Pack\Status\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Check OOM monitoring
 *
 * Usage:
 *  - uncomment the loop below, deploy, visit /_check/oom to trigger the OOM error
 *  - check that monitoring catches it
 *  - comment it out again: a public URL must not be able to exhaust php-fpm's memory
 */
class OomCheckController extends AbstractController
{
    #[Route('/_check/oom', name: 'oom_check')]
    public function checkOomMonitoring(): Response
    {
        // $data = 'oom';
        //
        // while (true) {
        //     $data .= $data; // Doubling the size each iteration
        // }

        return $this->render('@PackStatus/ok.html.twig', ['check' => 'OOM monitoring']);
    }
}
