<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Tests\Unit;

use Crosseno\Compiler\Import\ClueSuggestionImporter;
use PHPUnit\Framework\TestCase;

final class ClueSuggestionImporterTest extends TestCase
{
    public function testImportsOnlyAcceptedSuggestionsDeterministically(): void
    {
        $path = sys_get_temp_dir() . '/crosseno-suggestions-' . bin2hex(random_bytes(6)) . '.json';
        $payload = [
            'schema' => ClueSuggestionImporter::SCHEMA,
            'batch' => 'batch-1',
            'exported_at' => 1700000000,
            'count' => 2,
            'items' => [
                [
                    'id' => 2,
                    'pack_id' => 'crosseno.language-en.dev',
                    'data_version' => '2026.07.3',
                    'answer_key' => 'en:DOG',
                    'answer_text' => 'DOG',
                    'clue_id' => 'c2',
                    'sense_key' => 's2',
                    'clue_language' => 'en',
                    'original_clue' => 'Old dog clue',
                    'proposed_clue' => 'Loyal pet',
                    'status' => 'rejected',
                ],
                [
                    'id' => 1,
                    'pack_id' => 'crosseno.language-en.dev',
                    'data_version' => '2026.07.3',
                    'answer_key' => 'en:CAT',
                    'answer_text' => 'CAT',
                    'clue_id' => 'c1',
                    'sense_key' => 's1',
                    'clue_language' => 'en',
                    'original_clue' => 'Old cat clue',
                    'proposed_clue' => 'Purring household pet',
                    'status' => 'accepted',
                ],
            ],
        ];
        file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));

        try {
            $patches = (new ClueSuggestionImporter())->importFile($path);
            self::assertCount(1, $patches);
            self::assertSame('en:CAT', $patches[0]->answerKey);
            self::assertSame('Purring household pet', $patches[0]->proposedClue);
            self::assertSame('batch-1', $patches[0]->batchId);
        } finally {
            @unlink($path);
        }
    }
}
