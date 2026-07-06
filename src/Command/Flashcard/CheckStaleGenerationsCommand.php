<?php

namespace App\Command\Flashcard;

use App\Repository\FlashcardGenerationRepository;
use App\Service\Flashcard\FlashcardGenerationManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(
    name: 'app:flashcard:check-stale',
    description: 'Mark pending or processing flashcard generations as failed if they have been stuck longer than a given interval',
)]
#[AsCronTask('*/5 * * * *', arguments: 'PT10M')]
final class CheckStaleGenerationsCommand extends Command
{
    public function __construct(
        private readonly FlashcardGenerationRepository $repository,
        private readonly FlashcardGenerationManager $generationManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'staleTimeout',
            InputArgument::REQUIRED,
            'Maximum allowed time in pending/processing state (DateInterval format, e.g. PT10M, PT1H)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $interval = new \DateInterval($input->getArgument('staleTimeout'));
        } catch (\Exception $e) {
            $io->error(sprintf('Invalid DateInterval: %s', $e->getMessage()));

            return Command::FAILURE;
        }

        $since = new \DateTimeImmutable()->sub($interval);
        $stale = $this->repository->findStale($since);

        if (!$stale) {
            $io->info('No stale flashcard generations found.');

            return Command::SUCCESS;
        }

        $marked = 0;

        foreach ($stale as $generation) {
            $errorMessage = sprintf(
                'Generation timed out after %s.',
                $this->formatInterval($interval),
            );

            $this->generationManager->markFailed($generation, new \RuntimeException($errorMessage));

            $io->writeln(sprintf(
                '  <fg=red>FAILED</> <comment>%s</comment> — timeout',
                $generation->id->toRfc4122(),
            ));

            ++$marked;
        }

        $io->success(sprintf('Marked %d stale flashcard generation(s) as failed.', $marked));

        return Command::SUCCESS;
    }

    private function formatInterval(\DateInterval $interval): string
    {
        if ($interval->h > 0) {
            return sprintf('%dh %dm', $interval->h, $interval->i);
        }

        return sprintf('%dm', $interval->i);
    }
}
