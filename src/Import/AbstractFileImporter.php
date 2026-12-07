<?php

declare(strict_types=1);

namespace Crosseno\Compiler\Import;

use Crosseno\Compiler\Exception\ResourceLimitExceeded;

abstract readonly class AbstractFileImporter implements ImporterInterface
{
    final protected function assertSize(SourceInput $source, ImportLimits $limits): void
    {
        $size = filesize($source->path);
        if (!\is_int($size) || $size > $limits->maximumSourceBytes) {
            throw new ResourceLimitExceeded('Source exceeds the configured byte limit.');
        }
    }

    final protected function assertRecord(int $number, ImportLimits $limits): void
    {
        if ($number > $limits->maximumRecords) {
            throw new ResourceLimitExceeded('Source exceeds the configured record limit.');
        }
    }

    /** @return positive-int */
    final protected function maximumRecordBytes(ImportLimits $limits): int
    {
        return $limits->maximumFieldBytes > intdiv(PHP_INT_MAX, $limits->maximumFields)
            ? PHP_INT_MAX
            : max(1, $limits->maximumFieldBytes * $limits->maximumFields);
    }

    /**
     * Read one physical line, including its newline, without ever buffering
     * more than $maximumBytes. Returns null at end of input.
     *
     * @param resource $handle
     */
    final protected function readBoundedLine($handle, int $maximumBytes): ?string
    {
        $line = '';
        while (true) {
            $remaining = $maximumBytes - \strlen($line);
            if ($remaining < 1) {
                throw new ResourceLimitExceeded('Source line exceeds the configured bound.');
            }
            $chunk = fgets($handle, min($remaining, 65_536) + 1);
            if ($chunk === false) {
                return $line === '' ? null : $line;
            }
            $line .= $chunk;
            if (str_ends_with($chunk, "\n") || feof($handle)) {
                return $line;
            }
        }
    }
}
