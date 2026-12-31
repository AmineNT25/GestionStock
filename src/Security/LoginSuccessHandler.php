<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * After login: go back to the page that required login, otherwise to the user's space.
 */
class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    use TargetPathTrait;

    public function __construct(private UrlGeneratorInterface $urlGenerator)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): RedirectResponse
    {
        $targetPath = $this->getTargetPath($request->getSession(), 'main');
        if ($targetPath) {
            $this->removeTargetPath($request->getSession(), 'main');

            return new RedirectResponse($targetPath);
        }

        $isAdmin = in_array('ROLE_ADMIN', $token->getRoleNames(), true);

        return new RedirectResponse($this->urlGenerator->generate($isAdmin ? 'admin_dashboard' : 'product_index'));
    }
}
