<?php

namespace App\Dto\Memo;

use App\Component\TextEdit\Attribute\EditableText;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateMemoDto
{
    public function __construct(
        #[Assert\Length(max: 65535)]
        #[EditableText]
        public ?string $content = null,
    ) {
    }
}
