<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Audit;

final readonly class PackAuditReport
{
    /**
     * @param array<int, int> $lengthDistribution Map of cell count => answer count (sorted by length).
     * @param list<int> $thinLengths Lengths whose answer count is below the configured threshold.
     * @param array<string, int> $themeCoverage Map of theme => answer count (sorted by theme).
     * @param list<string> $duplicateClueSamples Sample normalized clue texts shared across multiple answers.
     */
    public function __construct(
        public string $packId,
        public string $dataVersion,
        public int $answers,
        public int $lexemes,
        public int $senses,
        public int $clues,
        public int $answersWithoutClues,
        public int $duplicateClueGroups,
        public int $overlongClues,
        public array $lengthDistribution,
        public array $thinLengths,
        public array $themeCoverage,
        public array $duplicateClueSamples,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'pack_id' => $this->packId,
            'data_version' => $this->dataVersion,
            'counts' => [
                'answers' => $this->answers,
                'lexemes' => $this->lexemes,
                'senses' => $this->senses,
                'clues' => $this->clues,
            ],
            'issues' => [
                'answers_without_clues' => $this->answersWithoutClues,
                'duplicate_clue_groups' => $this->duplicateClueGroups,
                'overlong_clues' => $this->overlongClues,
                'thin_lengths' => $this->thinLengths,
                'duplicate_clue_samples' => $this->duplicateClueSamples,
            ],
            'length_distribution' => $this->lengthDistribution,
            'theme_coverage' => $this->themeCoverage,
        ];
    }
}
