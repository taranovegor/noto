<?php

namespace App\Service;

use App\Component\TextEdit\Dto\FieldEdit;
use App\Component\TextEdit\Exception\TextEditException;
use App\Component\TextEdit\TextEditsApplier;
use App\Contract\VersionableInterface;
use App\Exception\IfMatchRequiredException;
use App\Exception\VersionConflictException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs an update under a row lock, so the version check and fragment edits
 * see the same state that is written.
 */
readonly class VersionedUpdater
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TextEditsApplier $textEditsApplier,
    ) {
    }

    /**
     * Requires the version an API client read when the change DTO replaces a whole editable text field.
     *
     * @param ?int $version the version from the If-Match header, or null if the request has none
     *
     * @throws IfMatchRequiredException if an editable text field is replaced without a version
     */
    public function assertIfMatchGiven(object $changes, ?int $version): void
    {
        if (null !== $version) {
            return;
        }

        $replaced = $this->textEditsApplier->replacedFields($changes);
        if ([] !== $replaced) {
            throw new IfMatchRequiredException($replaced[0]);
        }
    }

    /**
     * Locks and reloads the entity, checks the version, turns the edits into whole
     * values in the change DTO and passes it to the update. The update must flush.
     *
     * On a version conflict the entity keeps the reloaded current state.
     *
     * @template T of object
     *
     * @param ?int              $expectedVersion the version the caller read, or null to skip the check
     * @param T                 $changes         the change DTO
     * @param list<FieldEdit>   $edits           fragment edits of the DTO's editable text fields
     * @param callable(T): void $update          applies the change DTO to the entity
     *
     * @throws VersionConflictException if the entity changed since the expected version
     * @throws TextEditException        if an edit does not apply
     */
    public function update(VersionableInterface $entity, ?int $expectedVersion, object $changes, array $edits, callable $update): void
    {
        // Not wrapInTransaction(): it closes the entity manager on any exception,
        // including a version conflict or an edit that does not apply.
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $this->entityManager->refresh($entity, LockMode::PESSIMISTIC_WRITE);

            if (null !== $expectedVersion && $entity->getVersion() !== $expectedVersion) {
                throw new VersionConflictException($expectedVersion, $entity->getVersion());
            }

            $update($this->textEditsApplier->apply($entity, $changes, $edits));
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
