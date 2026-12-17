<?php

namespace App\Csv;

use App\Entity\FirstNameStat;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Logger;
use Symfony\Bridge\Monolog\Processor\DebugProcessor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ServicesResetter;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Twig\Environment;

final readonly class CsvImporter
{
    public function __construct(
        private EntityManagerInterface $em,
        private HubInterface $mercurePublisher,
        private Environment $twig,
        #[Autowire(service: 'services_resetter')]
        private ServicesResetter $resetter,
        #[Autowire(service: 'monolog.logger.request')]
        private Logger $logger,
        #[Autowire(service: 'debug.log_processor')]
        private ?DebugProcessor $processor = null,
    ) {
    }

    public function importCsv(string $content, string $importId, bool $sendNotification): void
    {
        $sqlConnection = $this->em->getConnection();

        try {
            $sqlConnection->beginTransaction();

            $sqlConnection->executeQuery('TRUNCATE first_name_stat');

            $this->doHandle($content, $importId, $sendNotification);

            $sqlConnection->commit();
        } catch (\Throwable $e) {
            $sqlConnection->rollback();

            throw $e;
        }
    }

    private function doHandle(string $content, string $importId, bool $sendNotification): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), "async-csv-{$importId}-");
        file_put_contents($tmpFile, $content);

        $csv = new \SplFileObject($tmpFile);
        // Not READ_CSV: the CSV methods of SplFileObject are deprecated since PHP 8.6
        $csv->setFlags(\SplFileObject::READ_AHEAD | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);

        $batchSize = 100;
        $lineCount = $this->countLines($tmpFile);

        if ($sendNotification) {
            $this->publishProgress($importId, 0, $lineCount);
        }

        foreach ($csv as $lineNumber => $line) {
            if (0 === $lineNumber || !\is_string($line) || '' === $line) {
                continue;
            }

            $data = str_getcsv($line, ';', '"', '\\');

            if (4 !== \count($data)) {
                throw new \RuntimeException(\sprintf('Invalid CSV format on line %d.', $lineNumber));
            }

            [$gender, $firstName, $yearOfBirth, $count] = $data;
            $gender = filter_var($gender, FILTER_VALIDATE_INT);
            $count = filter_var($count, FILTER_VALIDATE_INT);

            if (false === $gender || null === $firstName || '' === $firstName || false === $count) {
                throw new \RuntimeException(\sprintf('Invalid CSV format on line %d.', $lineNumber));
            }

            if ('XXXX' === $yearOfBirth) {
                $yearOfBirth = null;
            }

            $firstNameStat = new FirstNameStat($gender, $firstName, $yearOfBirth, $count);

            $this->em->persist($firstNameStat);

            if (0 === $lineNumber % $batchSize) {
                $this->em->flush();

                if ($sendNotification) {
                    $this->publishProgress($importId, $lineNumber, $lineCount);
                }

                $this->reset();
            }
        }

        $this->em->flush();
        $this->reset();

        if ($sendNotification) {
            $this->publishProgress($importId, $lineCount, $lineCount);
        }
    }

    private function publishProgress(string $importId, int $current, int $total): void
    {
        if ($total <= 0) {
            return;
        }

        // There is a header line
        $current = max(0, $current - 1);
        --$total;

        $percent = $current / $total * 100;

        if ($percent < 5) {
            $catchPhrase = 'Just getting started...';
        } elseif ($percent < 25) {
            $catchPhrase = 'We are on our way...';
        } elseif ($percent < 50) {
            $catchPhrase = 'Halfway there...';
        } elseif ($percent < 75) {
            $catchPhrase = 'Almost done...';
        } elseif ($percent < 100) {
            $catchPhrase = 'Just a few more...';
        } else {
            $catchPhrase = 'Done!';
        }

        if (100 !== $percent) {
            $catchPhrase = "{$catchPhrase} ({$current} / {$total})";
        }

        $content = $this->twig->load('csv/async.html.twig')->renderBlock('status', [
            'percent' => $percent,
            'catch_phrase' => $catchPhrase,
        ]);

        $this->mercurePublisher->publish(new Update("csv:{$importId}", $content));
    }

    private function countLines(string $filePath): int
    {
        $count = 0;
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new \RuntimeException('Could not open file for reading.');
        }
        while (!feof($handle)) {
            fgets($handle);
            ++$count;
        }
        fclose($handle);

        return $count;
    }

    // Avoid memory leak in dev
    // Wait for https://github.com/symfony/symfony/pull/60017
    // Wait for https://github.com/symfony/symfony/pull/60019
    private function reset(): void
    {
        $this->logger->reset();
        $this->processor?->reset();
        if (\PHP_SAPI !== 'cli') {
            return;
        }
        $this->resetter->reset();
    }
}
