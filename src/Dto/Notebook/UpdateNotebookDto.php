<?php

namespace App\Dto\Notebook;

use App\Component\TextEdit\Attribute\EditableText;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateNotebookDto
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $title = null,
        #[Assert\Length(max: 65535)]
        #[EditableText]
        public ?string $description = null,
        #[Assert\Length(max: 65535)]
        #[EditableText]
        public ?string $extractionInstructions = null,
    ) {
    }
}
