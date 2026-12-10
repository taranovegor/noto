<?php

namespace App\Tests\Unit\Security;

use App\Security\DevAuthenticator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

class DevAuthenticatorTest extends TestCase
{
    public function testIsInertWithoutEmail(): void
    {
        $this->assertFalse(new DevAuthenticator()->supports(new Request()));
        $this->assertFalse(new DevAuthenticator('')->supports(new Request()));
    }

    public function testAuthenticatesConfiguredEmail(): void
    {
        $authenticator = new DevAuthenticator('dev@example.com');

        $this->assertTrue($authenticator->supports(new Request()));
        $passport = $authenticator->authenticate(new Request());
        $this->assertSame('dev@example.com', $passport->getBadge(UserBadge::class)->getUserIdentifier());
    }

    public function testFailureReturnsUnauthorized(): void
    {
        $response = new DevAuthenticator('dev@example.com')->onAuthenticationFailure(new Request(), new AuthenticationException());

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }
}
