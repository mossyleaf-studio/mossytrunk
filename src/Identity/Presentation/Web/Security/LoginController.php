<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Web\Security;

use App\Shared\Presentation\Web\VuePage;
use Mossyleaf\SignIn\Application\SingleSignOn;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/login', name: 'login', methods: ['GET'])]
final class LoginController extends AbstractController
{
    public function __construct(
        private readonly SingleSignOn $singleSignOn,
        private readonly VuePage $page,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, AuthenticationUtils $authentication): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        $failed = $request->query->has('failed');
        $error = $authentication->getLastAuthenticationError(!$failed);
        if (!$failed || null === $error) {
            return new RedirectResponse($this->singleSignOn->signInUrl());
        }

        return $this->page->render('LoginPage', 'login', ['error' => $this->message($error)]);
    }

    private function message(AuthenticationException $error): string
    {
        if ($error instanceof CustomUserMessageAuthenticationException) {
            $key = $error->getMessageKey();

            return $this->translator->trans($key, $error->getMessageData(), str_starts_with($key, 'login.') ? null : 'exceptions');
        }

        return $this->translator->trans('login.failed');
    }
}
