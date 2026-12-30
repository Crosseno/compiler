<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Audit;

use Crosseno\Compiler\Artifact\ArtifactValidator;
use Crosseno\Compiler\Exception\ArtifactFailure;

final readonly class PackDiffer
{
    public function __construct(private ArtifactValidator $validator = new ArtifactValidator()) {}

    public function diff(string $oldPackRoot, string $newPackRoot): PackDiffReport
    {
        $oldManifest = $this->validator->validate($oldPackRoot);
        $newManifest = $this->validator->validate($newPackRoot);

        $oldPdo = $this->openReadOnly($oldPackRoot);
        $newPdo = $this->openReadOnly($newPackRoot);

        $oldAnswers = $this->answerLengths($oldPdo);
        $newAnswers = $this->answerLengths($newPdo);

        $addedAnswers = array_values(array_diff(array_keys($newAnswers), array_keys($oldAnswers)));
        $removedAnswers = array_values(array_diff(array_keys($oldAnswers), array_keys($newAnswers)));
        sort($addedAnswers, SORT_STRING);
        sort($removedAnswers, SORT_STRING);

        $lengthDelta = [];
        foreach ($oldAnswers as $length) {
            $lengthDelta[$length] = ($lengthDelta[$length] ?? 0) - 1;
        }
        foreach ($newAnswers as $length) {
            $lengthDelta[$length] = ($lengthDelta[$length] ?? 0) + 1;
        }
        $lengthDelta = array_filter($lengthDelta, static fn(int $delta): bool => $delta !== 0);
        ksort($lengthDelta, SORT_NUMERIC);

        $oldClues = $this->clues($oldPdo);
        $newClues = $this->clues($newPdo);

        $addedClues = 0;
        $removedClues = 0;
        $changedClues = 0;
        foreach ($newClues as $id => $text) {
            if (!isset($oldClues[$id])) {
                ++$addedClues;
            } elseif ($oldClues[$id] !== $text) {
                ++$changedClues;
            }
        }
        foreach ($oldClues as $id => $_text) {
            if (!isset($newClues[$id])) {
                ++$removedClues;
            }
        }

        return new PackDiffReport(
            $oldManifest->metadata->packId,
            $oldManifest->metadata->dataVersion,
            $newManifest->metadata->packId,
            $newManifest->metadata->dataVersion,
            $addedAnswers,
            $removedAnswers,
            $addedClues,
            $removedClues,
            $changedClues,
            $lengthDelta,
        );
    }

    private function openReadOnly(string $packRoot): \PDO
    {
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

        return $pdo;
    }

    /** @return array<string, int> */
    private function answerLengths(\PDO $pdo): array
    {
        $statement = $pdo->query('SELECT answer_key, COUNT(*) AS len FROM answer_cell GROUP BY answer_key ORDER BY answer_key ASC');
        if (!$statement instanceof \PDOStatement) {
            throw new ArtifactFailure('Could not read answer lengths.');
        }
        $lengths = [];
        foreach ($statement->fetchAll() as $row) {
            if (\is_array($row) && \is_string($row['answer_key'] ?? null) && \is_int($row['len'] ?? null)) {
                $lengths[$row['answer_key']] = $row['len'];
            }
        }

        return $lengths;
    }

    /** @return array<string, string> */
    private function clues(\PDO $pdo): array
    {
        $statement = $pdo->query('SELECT id, text FROM clue ORDER BY id ASC');
        if (!$statement instanceof \PDOStatement) {
            throw new ArtifactFailure('Could not read clues.');
        }
        $clues = [];
        foreach ($statement->fetchAll() as $row) {
            if (\is_array($row) && \is_string($row['id'] ?? null) && \is_string($row['text'] ?? null)) {
                $clues[$row['id']] = $row['text'];
            }
        }

        return $clues;
    }
}
