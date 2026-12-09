<?php

namespace App\Tests\Unit\Component\Git\Constraint;

use App\Component\Git\Constraint\RemoteUrl;
use App\Component\Git\Constraint\RemoteUrlValidator;
use App\Component\Git\RemoteUrlNormalizer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

class RemoteUrlValidatorTest extends TestCase
{
    private ExecutionContextInterface&MockObject $context;
    private RemoteUrlValidator $validator;

    protected function setUp(): void
    {
        $this->context = $this->createMock(ExecutionContextInterface::class);
        $this->validator = new RemoteUrlValidator(new RemoteUrlNormalizer());
        $this->validator->initialize($this->context);
    }

    public function testValidUrlPasses(): void
    {
        $this->context->expects($this->never())->method('buildViolation');

        $this->validator->validate('git@github.com:acme/backend.git', new RemoteUrl());
    }

    public function testNullPasses(): void
    {
        $this->context->expects($this->never())->method('buildViolation');

        $this->validator->validate(null, new RemoteUrl());
    }

    public function testInvalidUrlAddsViolation(): void
    {
        $this->expectViolation();

        $this->validator->validate('backend', new RemoteUrl());
    }

    public function testNonStringAddsViolation(): void
    {
        $this->expectViolation();

        $this->validator->validate(['x'], new RemoteUrl());
    }

    private function expectViolation(): void
    {
        $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
        $builder->method('setParameter')->willReturnSelf();
        $builder->expects($this->once())->method('addViolation');

        $this->context->expects($this->once())->method('buildViolation')->willReturn($builder);
    }
}
