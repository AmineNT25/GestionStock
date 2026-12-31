<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    /**
     * Sends a signed-in user to their space (login is required by access_control).
     *
     * @Route("/", name="home")
     */
    public function index(): Response
    {
        return $this->redirectToRoute($this->isGranted('ROLE_ADMIN') ? 'admin_dashboard' : 'product_index');
    }

    /**
     * @Route("/espace", name="employee_space")
     */
    public function employeeSpace(): Response
    {
        return $this->redirectToRoute('product_index');
    }
}
