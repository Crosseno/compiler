<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Audit;

use Crosseno\Compiler\Artifact\ArtifactValidator;
use Crosseno\Compiler\Exception\ArtifactFailure;

final readonly class PackAuditor
{
    public function __construct(
        private ArtifactValidator $validator = new ArtifactValidator(),
        private int $thinLengthThreshold = 20,
        private int $maximumClueCharacters = 120,
        private int $maximumDuplicateSamples = 10,
    ) {}

    public function audit(string $packRoot): PackAuditReport
    {
        $manifest = $this->validator->validate($packRoot);
        $catalogPath = realpath($packRoot . '/catalog.sqlite');
        if (!\is_string($catalogPath)) {
            throw new ArtifactFailure('Catalog SQLite path could not be resolved.');
        }

        $pdo = new \PDO('sqlite:' . $catalogPath, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec('PRAGMA query_only = ON');

        $answers = $this->scalarInt($pdo, 'SELECT COUNT(*) FROM answer');
        $lexemes = $this->scalarInt($pdo, 'SELECT COUNT(*) FROM lexeme');
        $senses = $this->scalarInt($pdo, 'SELECT COUNT(*) FROM sense');
        $clues = $this->scalarInt($pdo, 'SELECT COUNT(*) FROM clue');

        $answersWithoutClues = $this->scalarInt(
            $pdo,
            'SELECT COUNT(*) FROM answer a WHERE NOT EXISTS (SELECT 1 FROM answer_sense s JOIN clue c ON c.sense_key = s.sense_key WHERE s.answer_key = a.key)',
        );

        $lengthDistribution = [];
        $statement = $pdo->query('SELECT len, COUNT(*) AS cnt FROM (SELECT answer_key, COUNT(*) AS len FROM answer_cell GROUP BY answer_key) GROUP BY len ORDER BY len ASC');
        if ($statement instanceof \PDOStatement) {
            foreach ($statement->fetchAll() as $row) {
                if (\is_array($row) && \is_int($row['len'] ?? null) && \is_int($row['cnt'] ?? null)) {
                    $lengthDistribution[$row['len']] = $row['cnt'];
                }
            }
        }

        $thinLengths = [];
        foreach ($lengthDistribution as $length => $count) {
            if ($count < $this->thinLengthThreshold) {
                $thinLengths[] = $length;
            }
        }

        $themeCoverage = [];
        $themeStmt = $pdo->query('SELECT theme, COUNT(*) AS cnt FROM answer_theme GROUP BY theme ORDER BY theme ASC');
        if ($themeStmt instanceof \PDOStatement) {
            foreach ($themeStmt->fetchAll() as $row) {
                if (\is_array($row) && \is_string($row['theme'] ?? null) && \is_int($row['cnt'] ?? null)) {
                    $themeCoverage[$row['theme']] = $row['cnt'];
                }
            }
        }

        $overlongClues = 0;
        /** @var array<string, array<string, true>> $clueAnswers */
        $clueAnswers = [];
        $clueStmt = $pdo->query('SELECT c.language, c.text, s.answer_key FROM clue c JOIN answer_sense s ON s.sense_key = c.sense_key ORDER BY c.id ASC');
        if ($clueStmt instanceof \PDOStatement) {
            foreach ($clueStmt->fetchAll() as $row) {
                if (!\is_array($row) || !\is_string($row['text'] ?? null) || !\is_string($row['language'] ?? null) || !\is_string($row['answer_key'] ?? null)) {
                    continue;
                }
                $text = $row['text'];
                if (mb_strlen($text, 'UTF-8') > $this->maximumClueCharacters) {
                    ++$overlongClues;
                }
                $normalized = $row['language'] . ':' . mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
                $clueAnswers[$normalized][$row['answer_key']] = true;
            }
        }

        $duplicateClueGroups = 0;
        $duplicateSamples = [];
        ksort($clueAnswers, SORT_STRING);
        foreach ($clueAnswers as $normalizedText => $keys) {
            if (\count($keys) > 1) {
                ++$duplicateClueGroups;
                if (\count($duplicateSamples) < $this->maximumDuplicateSamples) {
                    $duplicateSamples[] = $normalizedText;
                }
            }
        }

        return new PackAuditReport(
            $manifest->metadata->packId,
            $manifest->metadata->dataVersion,
            $answers,
            $lexemes,
            $senses,
            $clues,
            $answersWithoutClues,
            $duplicateClueGroups,
            $overlongClues,
            $lengthDistribution,
            $thinLengths,
            $themeCoverage,
            $duplicateSamples,
        );
    }

    private function scalarInt(\PDO $pdo, string $sql): int
    {
        $statement = $pdo->query($sql);
        if (!$statement instanceof \PDOStatement) {
            throw new ArtifactFailure('Audit query failed.');
        }
        $value = $statement->fetchColumn();

        return \is_int($value) ? $value : (int) $value;
    }
}
