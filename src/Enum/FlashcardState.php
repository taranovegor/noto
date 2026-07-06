<?php

namespace App\Enum;

enum FlashcardState: int
{
    case New = 0;
    case Learning = 1;
    case Review = 2;
    case Relearning = 3;

    public static function fromName(string $name): self
    {
        foreach (self::cases() as $case) {
            if (0 === strcasecmp($case->name, $name)) {
                return $case;
            }
        }

        throw new \ValueError(sprintf('"%s" is not a valid case name for enum %s', $name, self::class));
    }
}
