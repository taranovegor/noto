<?php

namespace App\Tests\Unit\Service\Flashcard;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\RefType;
use App\Event\Flashcard\FlashcardGenerationEvent;
use App\EventSubscriber\Flashcard\FlashcardGenerationStartedSubscriber;
use App\Message\Flashcard\GenerateFlashcards;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class FlashcardGenerationStartedSubscriberTest extends TestCase
{
    public function testSubscribesToTheStartedEvent(): void
    {
        $this->assertSame(
            [FlashcardGenerationEvent::Started => '__invoke'],
            FlashcardGenerationStartedSubscriber::getSubscribedEvents(),
        );
    }

    public function testDispatchesGenerateFlashcardsMessage(): void
    {
        $generation = new FlashcardGeneration(new Ref(RefType::Note));

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->once())->method('dispatch')->willReturnCallback(
            function (object $message) use ($generation): Envelope {
                $this->assertInstanceOf(GenerateFlashcards::class, $message);
                $this->assertTrue($message->generationId->equals($generation->id));

                return new Envelope($message);
            },
        );

        (new FlashcardGenerationStartedSubscriber($messageBus))(
            new FlashcardGenerationEvent($generation),
        );
    }
}
