<?php

namespace App\EventSubscriber\Flashcard;

use App\Event\Flashcard\FlashcardGenerationEvent;
use App\Message\Flashcard\GenerateFlashcards;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class FlashcardGenerationStartedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private MessageBusInterface $messageBus,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [FlashcardGenerationEvent::Started => '__invoke'];
    }

    /**
     * @throws ExceptionInterface
     */
    public function __invoke(FlashcardGenerationEvent $event): void
    {
        $this->messageBus->dispatch(new GenerateFlashcards($event->generation->id));
    }
}
