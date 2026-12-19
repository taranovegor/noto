<?php

namespace App\Component\TextEdit;

use App\Component\TextEdit\Attribute\EditableText;
use App\Component\TextEdit\Dto\FieldEdit;
use App\Component\TextEdit\Exception\TextEditException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Turns fragment edits of a target's text fields into whole values in a change DTO.
 */
final readonly class TextEditsApplier
{
    public function __construct(
        private FragmentReplacer $replacer,
        private PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /**
     * Returns a copy of the change DTO where each edited field holds the target's
     * current text with the edits applied.
     *
     * The DTO must take every property as a constructor parameter of the same name.
     *
     * @template T of object
     *
     * @param object          $target  the record whose current text the edits apply to
     * @param T               $changes the change DTO
     * @param list<FieldEdit> $edits   applied in order within each field
     *
     * @return T
     *
     * @throws TextEditException if a field is not editable, is also replaced in the DTO,
     *                           or an edit does not apply
     */
    public function apply(object $target, object $changes, array $edits): object
    {
        if ([] === $edits) {
            return $changes;
        }

        $editable = $this->editableFields($changes::class);

        $replacements = [];
        foreach ($edits as $edit) {
            if (!in_array($edit->field, $editable, true)) {
                throw TextEditException::notEditable($edit->field, $editable);
            }
            $replacements[$edit->field][] = [$edit->oldText, $edit->newText];
        }

        $values = get_object_vars($changes);
        foreach ($replacements as $field => $pairs) {
            if (null !== $values[$field]) {
                throw TextEditException::replacedAndEdited($field);
            }

            $current = (string) $this->propertyAccessor->getValue($target, $field);
            $text = $this->replacer->replace($current, $pairs, $field);
            if ('' === trim($text)) {
                throw TextEditException::emptyResult($field);
            }

            $values[$field] = $text;
        }

        return new ($changes::class)(...$values);
    }

    /**
     * @return list<string> names of the editable text fields that the change DTO replaces whole
     */
    public function replacedFields(object $changes): array
    {
        $values = get_object_vars($changes);

        return array_values(array_filter(
            $this->editableFields($changes::class),
            static fn (string $field): bool => null !== $values[$field],
        ));
    }

    /**
     * @param class-string $class
     *
     * @return list<string> names of the properties marked with EditableText
     */
    public function editableFields(string $class): array
    {
        $fields = [];
        foreach (new \ReflectionClass($class)->getProperties() as $property) {
            if ([] !== $property->getAttributes(EditableText::class)) {
                $fields[] = $property->getName();
            }
        }

        return $fields;
    }
}
