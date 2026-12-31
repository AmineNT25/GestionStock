<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Form\EmployeeType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/admin/employes")
 */
class EmployeeController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
    ) {
    }

    /**
     * @Route("", name="admin_employee_index", methods={"GET"})
     */
    public function index(): Response
    {
        return $this->render('admin/employee/index.html.twig', [
            'employees' => $this->users->findBy([], ['fullName' => 'ASC']),
        ]);
    }

    /**
     * @Route("/nouveau", name="admin_employee_new", methods={"GET", "POST"})
     */
    public function new(Request $request): Response
    {
        $employee = new User();
        $form = $this->createForm(EmployeeType::class, $employee, ['require_password' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPassword($employee, $form);
            $this->em->persist($employee);
            $this->em->flush();
            $this->addFlash('success', 'Employé ajouté avec succès.');

            return $this->redirectToRoute('admin_employee_index');
        }

        return $this->renderForm('admin/employee/new.html.twig', ['form' => $form]);
    }

    /**
     * @Route("/{id}/modifier", name="admin_employee_edit", requirements={"id"="\d+"}, methods={"GET", "POST"})
     */
    public function edit(Request $request, int $id): Response
    {
        $employee = $this->findEmployee($id);
        $form = $this->createForm(EmployeeType::class, $employee, ['require_password' => false]);
        $form->handleRequest($request);
        // The signed-in admin's User object is also the one in the security token:
        // an unsaved change left on it is written to the session and logs them out.
        $isSelf = $employee === $this->getUser();

        if ($form->isSubmitted() && $form->isValid()) {
            if ($isSelf && !$employee->isAdmin()) {
                $this->em->refresh($employee);
                $this->addFlash('danger', 'Vous ne pouvez pas retirer votre propre rôle administrateur.');

                return $this->redirectToRoute('admin_employee_index');
            }

            $this->applyPassword($employee, $form);
            $this->em->flush();
            $this->addFlash('success', 'Employé modifié avec succès.');

            return $this->redirectToRoute('admin_employee_index');
        }

        if ($form->isSubmitted() && $isSelf) {
            $this->em->refresh($employee);
        }

        return $this->renderForm('admin/employee/edit.html.twig', [
            'form' => $form,
            'employee' => $employee,
        ]);
    }

    /**
     * @Route("/{id}/supprimer", name="admin_employee_delete", requirements={"id"="\d+"}, methods={"POST"})
     */
    public function delete(Request $request, int $id): Response
    {
        $employee = $this->findEmployee($id);

        if (!$this->isCsrfTokenValid('delete_employee'.$employee->getId(), $request->request->get('token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirectToRoute('admin_employee_index');
        }

        if ($employee === $this->getUser()) {
            $this->addFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte.');

            return $this->redirectToRoute('admin_employee_index');
        }

        $this->em->remove($employee);
        $this->em->flush();
        $this->addFlash('success', 'Employé supprimé avec succès.');

        return $this->redirectToRoute('admin_employee_index');
    }

    private function findEmployee(int $id): User
    {
        $employee = $this->users->find($id);
        if (!$employee) {
            throw new NotFoundHttpException('Employé introuvable.');
        }

        return $employee;
    }

    /**
     * Hashes the typed password, if any; a blank field keeps the current one.
     */
    private function applyPassword(User $employee, FormInterface $form): void
    {
        $plain = $form->get('plainPassword')->getData();
        if ($plain !== null && $plain !== '') {
            $employee->setPassword($this->hasher->hashPassword($employee, $plain));
        }
    }
}
