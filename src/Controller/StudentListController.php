<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\DemoData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StudentListController extends AbstractController
{
    #[Route('/eleves', name: 'app_student_list_index', methods: ['GET'])]
    public function index(DemoData $demo): Response
    {
        return $this->render('student_list/index.html.twig', [
            'lists' => $demo->studentLists(),
        ]);
    }
}
