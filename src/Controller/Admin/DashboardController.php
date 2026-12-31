<?php

namespace App\Controller\Admin;

use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class DashboardController extends AbstractController
{
    /**
     * @Route("/admin", name="admin_dashboard", methods={"GET"})
     */
    public function index(ProductRepository $products, UserRepository $users): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'productCount' => $products->count([]),
            'employeeCount' => $users->count([]),
        ]);
    }
}
