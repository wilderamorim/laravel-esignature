<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use Illuminate\Support\Str;

/**
 * Says which listed documents may be the one of a submission without answer. It never says that one is: Autentique
 * rewrites the PDF, and the same title and signers do not prove that the file is the same.
 *
 * @internal
 */
final class Reconciler
{
    /**
     * @param  list<RemoteRequest>  $documents
     * @param  int  $skew  seconds of difference tolerated between the clock of the application and of the provider
     * @return list<RequestReference>
     */
    public function candidates(array $documents, Submission $submission, SignatureRequest $request, int $skew): array
    {
        $earliest = $submission->startedAt->getTimestamp() - $skew;
        $signers = $this->identities(array_map($this->sent(...), $request->signers));
        $candidates = [];

        foreach ($documents as $document) {
            if ($document->reference->id !== ''
                // The list matches a part of the name, so the whole of it is compared here.
                && $document->title === $submission->title
                && $document->createdAt !== null
                && $document->createdAt->getTimestamp() >= $earliest
                && $this->identities(array_map($this->listed(...), $document->signers)) === $signers) {
                $candidates[] = $document->reference;
            }
        }

        return $candidates;
    }

    /** A signer by link is known by its name, and any other by its email. */
    private function sent(Signer $signer): string
    {
        $email = trim((string) $signer->email);
        $byLink = $signer->channel === DeliveryChannel::Link || ($signer->channel === null && $email === '');

        return $byLink ? $this->byLink($signer->name) : $this->byEmail($email);
    }

    private function listed(SignerState $signer): string
    {
        return $signer->signingUrl !== null || $signer->email === null
            ? $this->byLink($signer->name)
            : $this->byEmail($signer->email);
    }

    private function byLink(?string $name): string
    {
        return 'link:'.trim((string) $name);
    }

    private function byEmail(string $email): string
    {
        return 'email:'.Str::lower($email);
    }

    /**
     * @param  array<string>  $identities
     * @return list<string> in one order, repeated ones kept, so that the count is compared too
     */
    private function identities(array $identities): array
    {
        sort($identities);

        return $identities;
    }
}
