<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use ElePHPant\ESignature\Data\RequestReference;

/**
 * Says which documents of a safe may be the one of a submission without answer. The list has no date and no signer,
 * so only the name is compared, and cancelled or completed documents stay candidates.
 *
 * @internal
 */
final class Reconciler
{
    /**
     * @param  list<array<mixed>>  $documents
     * @return list<RequestReference>
     */
    public function candidates(array $documents, string $name, string $connection): array
    {
        $candidates = [];

        foreach ($documents as $document) {
            $id = $document['uuidDoc'] ?? null;

            if (is_string($id) && $id !== '' && ($document['nameDoc'] ?? null) === $name) {
                $candidates[] = new RequestReference($connection, $id);
            }
        }

        return $candidates;
    }
}
