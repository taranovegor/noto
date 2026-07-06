<?php

namespace App\Service\Flashcard\ContentProvider;

use App\Enum\RefType;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class FlashcardContentProviderRegistry
{
    /**
     * @param iterable<FlashcardContentProvider> $providers
     */
    public function __construct(
        #[AutowireIterator('app.flashcard.content_provider')]
        private iterable $providers,
    ) {
    }

    public function supports(RefType $type): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($type)) {
                return true;
            }
        }

        return false;
    }

    public function get(RefType $type): FlashcardContentProvider
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($type)) {
                return $provider;
            }
        }

        throw new \InvalidArgumentException(sprintf('No flashcard content provider for RefType "%s".', $type->value));
    }
}
