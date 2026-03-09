<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class RecordIdExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('record_id', $this->extractRecordId(...)),
        ];
    }

    /**
     * Extract the ID portion from a SurrealDB record ID.
     *
     * Handles:
     *   - Iterable (RecordId object): joins parts with ":"
     *   - String "table:id": returns "id"
     *   - Anything else: casts to string
     */
    public function extractRecordId(mixed $recordId): string
    {
        if (is_iterable($recordId)) {
            $parts = [];
            foreach ($recordId as $part) {
                $parts[] = (string) $part;
            }

            return implode(':', $parts);
        }

        if (\is_string($recordId)) {
            $parts = explode(':', $recordId);

            return end($parts);
        }

        return (string) $recordId;
    }
}
