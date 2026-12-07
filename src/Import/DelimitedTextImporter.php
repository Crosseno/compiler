<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Import;

use Crosseno\Compiler\Exception\InvalidConfiguration;
use Crosseno\Compiler\Exception\InvalidSourceRecord;

final readonly class DelimitedTextImporter extends AbstractFileImporter
{
    public function __construct(private string $delimiter, private RecordMapper $mapper = new RecordMapper())
    {
        if (!\in_array($delimiter, [',', "\t"], true)) {
            throw new InvalidConfiguration('Delimited importer supports comma and tab delimiters only.');
        }
    }

    public static function csv(): self
    {
        return new self(',');
    }

    public static function tsv(): self
    {
        return new self("\t");
    }

    public function import(SourceInput $source, ImportLimits $limits): iterable
    {
        $this->assertSize($source, $limits);
        $handle = fopen($source->path, 'rb');
        if (!\is_resource($handle)) {
            throw new InvalidSourceRecord('Could not open delimited source.');
        }

        try {
            $maximumRecordBytes = $this->maximumRecordBytes($limits);
            $header = $this->readRecord($handle, $maximumRecordBytes);
            if (!\is_array($header) || \count($header) > $limits->maximumFields) {
                throw new InvalidSourceRecord('Delimited source requires a bounded header row.');
            }
            /** @var list<string> $headerNames */
            $headerNames = [];
            foreach ($header as $name) {
                if (!\is_string($name)) {
                    throw new InvalidSourceRecord('Delimited source header names must be strings.');
                }
                $headerNames[] = $name;
            }
            $firstHeader = $headerNames[0] ?? throw new InvalidSourceRecord('Delimited source requires a header row.');
            $headerNames[0] = preg_replace('/^\xEF\xBB\xBF/', '', $firstHeader) ?? $firstHeader;
            if (\count(array_unique($headerNames)) !== \count($headerNames)) {
                throw new InvalidSourceRecord('Delimited source header names must be unique.');
            }
            foreach ($headerNames as $name) {
                if (!\is_string($name) || preg_match('/^[a-z][a-z0-9_]*$/D', $name) !== 1) {
                    throw new InvalidSourceRecord('Delimited source contains an invalid header name.');
                }
            }

            $number = 0;
            while (($row = $this->readRecord($handle, $maximumRecordBytes)) !== null) {
                ++$number;
                $this->assertRecord($number, $limits);
                if (\count($row) !== \count($headerNames)) {
                    throw new InvalidSourceRecord(\sprintf('%s record %d has the wrong field count.', $source->sourceId, $number));
                }
                // Formula prefixes are lexical data: preserve them exactly, never evaluate them.
                /** @var array<string, mixed> $data */
                $data = array_combine($headerNames, $row);
                yield $this->mapper->map($data, $source->sourceId, $number, $limits);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read one logical record, which may span lines inside quoted fields,
     * without buffering more than $maximumBytes, then parse it.
     *
     * @param resource $handle
     * @return list<string|null>|null
     */
    private function readRecord($handle, int $maximumBytes): ?array
    {
        $record = '';
        $inQuotes = false;
        $atFieldStart = true;
        while (($line = $this->readBoundedLine($handle, $maximumBytes - \strlen($record))) !== null) {
            $record .= $line;
            if ($inQuotes || str_contains($line, '"')) {
                [$inQuotes, $atFieldStart] = $this->scanQuotes($line, $inQuotes, $atFieldStart);
            }
            if (!$inQuotes) {
                break;
            }
            $atFieldStart = false;
        }
        if ($record === '') {
            return null;
        }
        if ($inQuotes) {
            throw new InvalidSourceRecord('Delimited source ends inside a quoted field.');
        }
        $record = preg_replace('/\r?\n\z/', '', $record) ?? $record;

        /** @var list<string|null> */
        return str_getcsv($record, $this->delimiter, '"', '');
    }

    /**
     * Track quoting state the way PHP's CSV parser does: an enclosure opens a
     * field only at its start (after optional spaces), and a doubled enclosure
     * inside a quoted field is an escaped quote.
     *
     * @return array{bool, bool}
     */
    private function scanQuotes(string $line, bool $inQuotes, bool $atFieldStart): array
    {
        $length = \strlen($line);
        for ($i = 0; $i < $length; ++$i) {
            $char = $line[$i];
            if ($inQuotes) {
                if ($char === '"') {
                    if ($i + 1 < $length && $line[$i + 1] === '"') {
                        ++$i;
                    } else {
                        $inQuotes = false;
                    }
                }
                continue;
            }
            if ($char === $this->delimiter || $char === "\n") {
                $atFieldStart = true;
            } elseif ($atFieldStart && $char === '"') {
                $inQuotes = true;
                $atFieldStart = false;
            } elseif (!$atFieldStart || ($char !== ' ' && $char !== "\t" && $char !== "\r")) {
                $atFieldStart = false;
            }
        }

        return [$inQuotes, $atFieldStart];
    }
}
