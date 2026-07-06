<?php

namespace App\Tests\Integration\Controller\Api;

use App\Entity\Flashcard;
use App\Entity\FlashcardGeneration;
use App\Entity\Link;
use App\Entity\Memo;
use App\Entity\Note;
use App\Entity\Notebook;
use App\Enum\FlashcardState;
use App\Enum\LinkKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

class FlashcardControllerTest extends AuthenticatedApiTestCase
{
    private EntityManagerInterface $em;

    private function boot(): KernelBrowser
    {
        $client = $this->getAuthenticatedClient();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');

        return $client;
    }

    private function flashcard(bool $approved = true, FlashcardState $state = FlashcardState::New): Flashcard
    {
        $flashcard = new Flashcard('front', 'back');
        $flashcard->approved = $approved;
        $flashcard->state = $state;
        $flashcard->due = new \DateTimeImmutable('now');
        $this->em->persist($flashcard);

        return $flashcard;
    }

    private function note(): Note
    {
        $notebook = new Notebook('Notebook', 'description');
        $note = new Note($notebook, 'Note', 'content');
        $this->em->persist($notebook);
        $this->em->persist($note);

        return $note;
    }

    private function linkOwnership(Note $note, Flashcard $flashcard): void
    {
        $this->em->persist(new Link($note->getRef(), $flashcard->getRef(), LinkKind::Ownership));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(KernelBrowser $client): array
    {
        return json_decode($client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    public function testCreateFlashcard(): void
    {
        $client = $this->boot();

        $client->request('POST', '/api/flashcards', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'front' => 'What is 2+2?',
            'back' => '4',
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $response = $this->decode($client);

        $this->assertSame('What is 2+2?', $response['front']);
        $this->assertSame('4', $response['back']);
        $this->assertTrue($response['approved']);
        $this->assertNotEmpty($response['id']);
    }

    public function testCreateFlashcardValidationError(): void
    {
        $client = $this->boot();

        $client->request('POST', '/api/flashcards', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'front' => '',
            'back' => '4',
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testListFiltersByApproved(): void
    {
        $client = $this->boot();

        $approved = $this->flashcard(true);
        $this->flashcard(false);
        $this->em->flush();

        $client->request('GET', '/api/flashcards?filter[approved]=true');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = $this->decode($client);

        $this->assertCount(1, $response['data']);
        $this->assertSame($approved->id->toRfc4122(), $response['data'][0]['id']);
        $this->assertSame(1, $response['pagination']['total']);
    }

    public function testListFiltersByApprovedFalseUsingZero(): void
    {
        $client = $this->boot();

        $this->flashcard(true);
        $unapproved = $this->flashcard(false);
        $this->em->flush();

        $client->request('GET', '/api/flashcards?filter[approved]=0');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = $this->decode($client);

        $this->assertCount(1, $response['data']);
        $this->assertSame($unapproved->id->toRfc4122(), $response['data'][0]['id']);
        $this->assertSame(1, $response['pagination']['total']);
    }

    public function testListCountOnlyReturnsTotalWithoutRows(): void
    {
        $client = $this->boot();

        $this->flashcard(true);
        $this->flashcard(true);
        $this->flashcard(false);
        $this->em->flush();

        $client->request('GET', '/api/flashcards?limit=0');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = $this->decode($client);

        $this->assertSame([], $response['data']);
        $this->assertSame(3, $response['pagination']['total']);
        $this->assertSame(0, $response['pagination']['limit']);
    }

    public function testReadFlashcardAndNotFound(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard();
        $this->em->flush();

        $client->request('GET', '/api/flashcards/'.$flashcard->id->toRfc4122());
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSame('front', $this->decode($client)['front']);

        $client->request('GET', '/api/flashcards/'.Uuid::v7()->toRfc4122());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUpdateFlashcard(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard();
        $this->em->flush();

        $client->request('PATCH', '/api/flashcards/'.$flashcard->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'front' => 'new front',
            'back' => 'new back',
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = $this->decode($client);
        $this->assertSame('new front', $response['front']);
        $this->assertSame('new back', $response['back']);
    }

    public function testUpdateWithApprovedTrueApprovesCard(): void
    {
        $client = $this->boot();

        $note = $this->note();
        $flashcard = $this->flashcard(false);
        $this->linkOwnership($note, $flashcard);
        $this->em->flush();

        $client->request('PATCH', '/api/flashcards/'.$flashcard->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'approved' => true,
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertTrue($this->decode($client)['approved']);
    }

    public function testDeleteFlashcard(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard();
        $this->em->flush();
        $id = $flashcard->id->toRfc4122();

        $client->request('DELETE', '/api/flashcards/'.$id);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->request('GET', '/api/flashcards/'.$id);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testReviewFlashcardWritesLogAndReschedules(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard();
        $this->em->flush();

        $client->request('POST', '/api/flashcards/'.$flashcard->id->toRfc4122().'/review', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'rating' => 3,
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = $this->decode($client);
        $this->assertSame(FlashcardState::Learning->value, $response['state']);
        $this->assertSame(1, $response['reps']);

        $logs = $this->em->createQuery('SELECT COUNT(l.id) FROM App\Entity\FlashcardReviewLog l')
            ->getSingleScalarResult();
        $this->assertSame(1, (int) $logs);
    }

    public function testReviewUnapprovedFlashcardReturnsUnprocessable(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard(false);
        $this->em->flush();

        $client->request('POST', '/api/flashcards/'.$flashcard->id->toRfc4122().'/review', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'rating' => 3,
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testApproveFlashcard(): void
    {
        $client = $this->boot();

        $note = $this->note();
        $flashcard = $this->flashcard(false);
        $this->linkOwnership($note, $flashcard);
        $this->em->flush();

        $client->request('POST', '/api/flashcards/'.$flashcard->id->toRfc4122().'/approve');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertTrue($this->decode($client)['approved']);
    }

    public function testRejectFlashcard(): void
    {
        $client = $this->boot();

        $flashcard = $this->flashcard(false);
        $this->em->flush();

        $client->request('POST', '/api/flashcards/'.$flashcard->id->toRfc4122().'/reject');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertNull($this->em->getRepository(Flashcard::class)->find($flashcard->id));
    }

    public function testDueQueueOrdersLearningBeforeNew(): void
    {
        $client = $this->boot();

        $new = $this->flashcard(true, FlashcardState::New);
        $learning = $this->flashcard(true, FlashcardState::Learning);
        $this->em->flush();

        $client->request('GET', '/api/flashcards/due');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = $this->decode($client);

        $this->assertCount(2, $data);
        $this->assertSame($learning->id->toRfc4122(), $data[0]['id']);
        $this->assertNotSame($new->id->toRfc4122(), $data[0]['id']);
    }

    public function testDueQueueIsScopedBySource(): void
    {
        $client = $this->boot();

        $note = $this->note();
        $linked = $this->flashcard(true, FlashcardState::New);
        $this->em->persist(new Link($note->getRef(), $linked->getRef(), LinkKind::Derivation));
        $this->flashcard(true, FlashcardState::New);
        $this->em->flush();

        $client->request('GET', '/api/flashcards/due?filter[source]='.$note->getRef()->id->toRfc4122());

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = $this->decode($client);

        $this->assertCount(1, $data);
        $this->assertSame($linked->id->toRfc4122(), $data[0]['id']);
    }

    public function testGenerateReturnsUnprocessableForInvalidUuid(): void
    {
        $client = $this->boot();

        $client->request('POST', '/api/flashcards/generate', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'sourceId' => 'not-a-uuid',
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testGenerateQueuesGeneration(): void
    {
        $client = $this->boot();

        $note = $this->note();
        $this->em->flush();

        $client->request('POST', '/api/flashcards/generate', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'sourceId' => $note->getRef()->id->toRfc4122(),
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $response = $this->decode($client);
        $this->assertSame('pending', $response['status']);
        $this->assertNotEmpty($response['id']);
    }

    public function testGenerateReturnsConflictWhenActive(): void
    {
        $client = $this->boot();

        $note = $this->note();
        $this->em->persist(new FlashcardGeneration($note->getRef()));
        $this->em->flush();

        $client->request('POST', '/api/flashcards/generate', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'sourceId' => $note->getRef()->id->toRfc4122(),
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testGenerateReturnsUnprocessableForUnsupportedSource(): void
    {
        $client = $this->boot();

        $memo = new Memo('# content');
        $this->em->persist($memo);
        $this->em->flush();

        $client->request('POST', '/api/flashcards/generate', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'sourceId' => $memo->getRef()->id->toRfc4122(),
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testGenerateReturnsNotFoundForUnknownSource(): void
    {
        $client = $this->boot();

        $client->request('POST', '/api/flashcards/generate', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'sourceId' => Uuid::v7()->toRfc4122(),
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
