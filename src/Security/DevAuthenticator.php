<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Local-only OAuth bypass: authenticates every request as the user from DEV_AUTH_EMAIL.
 * Wired into the firewall only in the dev environment, and inert while DEV_AUTH_EMAIL is empty.
 */
final class DevAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        #[Autowire(env: 'default::DEV_AUTH_EMAIL')]
        private readonly ?string $email = null,
    ) {
    }

    public function supports(Request $request): bool
    {
        return null !== $this->email && '' !== $this->email;
    }

    public function authenticate(Request $request): Passport
    {
        return new SelfValidatingPassport(new UserBadge((string) $this->email));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(
            ['message' => sprintf('Dev auth failed for "%s": create this user with app:user:create.', $this->email)],
            Response::HTTP_UNAUTHORIZED,
        );
    }
}
