<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Audit;

final readonly class PackDiffReport
{
    /**
     * @param list<string> $addedAnswers
     * @param list<string> $removedAnswers
     * @param array<int, int> $lengthDelta
     */
    public function __construct(
        public string $oldPackId,
        public string $oldVersion,
        public string $newPackId,
        public string $newVersion,
        public array $addedAnswers,
        public array $removedAnswers,
        public int $addedClues,
        public int $removedClues,
        public int $changedClues,
        public array $lengthDelta,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'old' => ['pack_id' => $this->oldPackId, 'data_version' => $this->oldVersion],
            'new' => ['pack_id' => $this->newPackId, 'data_version' => $this->newVersion],
            'answers' => [
                'added_count' => \count($this->addedAnswers),
                'removed_count' => \count($this->removedAnswers),
                'added_sample' => \array_slice($this->addedAnswers, 0, 20),
                'removed_sample' => \array_slice($this->removedAnswers, 0, 20),
            ],
            'clues' => [
                'added' => $this->addedClues,
                'removed' => $this->removedClues,
                'changed' => $this->changedClues,
            ],
            'length_delta' => $this->lengthDelta,
        ];
    }
}
