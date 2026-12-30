<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Import;

use Crosseno\Compiler\Exception\InvalidSourceRecord;
use Crosseno\Compiler\Exception\ResourceLimitExceeded;

/**
 * Reads `crosseno-clue-suggestions-export-v1` JSON batches produced by
 * `drupal-clue-suggestions` and emits deterministic accepted clue patches.
 */
final readonly class ClueSuggestionImporter
{
    public const SCHEMA = 'crosseno-clue-suggestions-export-v1';

    /** @return list<AcceptedCluePatch> */
    public function importFile(string $path, ImportLimits $limits = new ImportLimits()): array
    {
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            throw new InvalidSourceRecord('Clue suggestion export must be a readable local regular file.');
        }

        $handle = fopen($path, 'rb');
        if (!\is_resource($handle)) {
            throw new InvalidSourceRecord('Clue suggestion export could not be opened.');
        }
        try {
            $readLimit = max(1, $limits->maximumSourceBytes + 1);
            $raw = fread($handle, $readLimit);
        } finally {
            fclose($handle);
        }

        if (!\is_string($raw)) {
            throw new InvalidSourceRecord('Clue suggestion export could not be read.');
        }
        if (\strlen($raw) > $limits->maximumSourceBytes) {
            throw new ResourceLimitExceeded('Clue suggestion export exceeds maximumSourceBytes.');
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidSourceRecord('Clue suggestion export is not valid JSON.', previous: $exception);
        }

        if (!\is_array($decoded) || ($decoded['schema'] ?? null) !== self::SCHEMA) {
            throw new InvalidSourceRecord('Unsupported clue suggestion export schema.');
        }
        $batch = \is_string($decoded['batch'] ?? null) ? $decoded['batch'] : '';
        $items = $decoded['items'] ?? null;
        if (!\is_array($items) || !array_is_list($items)) {
            throw new InvalidSourceRecord('Clue suggestion export items must be a list.');
        }

        $patches = [];
        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw new InvalidSourceRecord('Clue suggestion item must be an object.');
            }
            if (($item['status'] ?? null) !== 'accepted') {
                continue;
            }
            $proposed = trim(self::requireString($item, 'proposed_clue'));
            if ($proposed === '') {
                throw new InvalidSourceRecord('Accepted clue suggestion must have a non-empty proposed_clue.');
            }
            $patches[] = new AcceptedCluePatch(
                self::requireString($item, 'pack_id'),
                self::requireString($item, 'data_version'),
                self::requireString($item, 'answer_key'),
                self::requireString($item, 'answer_text'),
                self::requireString($item, 'clue_id'),
                self::requireString($item, 'sense_key'),
                self::requireString($item, 'clue_language'),
                self::requireString($item, 'original_clue'),
                $proposed,
                $batch,
            );
        }

        usort(
            $patches,
            static fn(AcceptedCluePatch $left, AcceptedCluePatch $right): int => strcmp($left->answerKey, $right->answerKey)
                ?: strcmp($left->clueId, $right->clueId)
                ?: strcmp($left->proposedClue, $right->proposedClue),
        );

        return $patches;
    }

    /** @param array<mixed, mixed> $item */
    private static function requireString(array $item, string $field): string
    {
        $value = $item[$field] ?? null;
        if (!\is_string($value)) {
            throw new InvalidSourceRecord(\sprintf('Clue suggestion field "%s" must be a string.', $field));
        }

        return $value;
    }
}
