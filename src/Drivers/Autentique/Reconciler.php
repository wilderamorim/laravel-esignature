<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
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
                && $this->identities($this->listed($document->raw)) === $signers) {
                $candidates[] = $document->reference;
            }
        }

        return $candidates;
    }

    /** A signer by link is known by its name, and any other by its email. The provider gives a link signer no email. */
    private function sent(Signer $signer): string
    {
        $email = trim((string) $signer->email);
        $byLink = $signer->channel === DeliveryChannel::Link || ($signer->channel === null && $email === '');

        return $byLink ? $this->byLink((string) $signer->name) : $this->byEmail($email);
    }

    /**
     * Read from the raw answer: the mapped signer also takes the email of the user account, which a signer by link may
     * have, and it may have a signing link although it was invited by email.
     *
     * @param  array<mixed>  $document
     * @return list<string>
     */
    private function listed(array $document): array
    {
        $identities = [];

        foreach (is_array($document['signatures'] ?? null) ? $document['signatures'] : [] as $signature) {
            // Without an action it is the owner of the account, which is not a signer.
            if (is_array($signature) && isset($signature['action'])) {
                $email = $this->text($signature['email'] ?? null);
                $user = is_array($signature['user'] ?? null) ? $signature['user'] : [];

                $identities[] = $email !== ''
                    ? $this->byEmail($email)
                    : $this->byLink($this->text($signature['name'] ?? null) ?: $this->text($user['name'] ?? null));
            }
        }

        return $identities;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function byLink(string $name): string
    {
        return 'link:'.trim($name);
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
