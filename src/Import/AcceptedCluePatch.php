<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Import;

final readonly class AcceptedCluePatch
{
    public function __construct(
        public string $packId,
        public string $dataVersion,
        public string $answerKey,
        public string $answerText,
        public string $clueId,
        public string $senseKey,
        public string $clueLanguage,
        public string $originalClue,
        public string $proposedClue,
        public string $batchId,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'pack_id' => $this->packId,
            'data_version' => $this->dataVersion,
            'answer_key' => $this->answerKey,
            'answer_text' => $this->answerText,
            'clue_id' => $this->clueId,
            'sense_key' => $this->senseKey,
            'clue_language' => $this->clueLanguage,
            'original_clue' => $this->originalClue,
            'proposed_clue' => $this->proposedClue,
            'batch_id' => $this->batchId,
        ];
    }
}
