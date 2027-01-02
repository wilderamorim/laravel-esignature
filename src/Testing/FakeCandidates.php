<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Data\Submission;
use Illuminate\Support\Str;

/**
 * The documents of the ESignatureFake that may be the one of a submission without answer: same title, made after it
 * started, with the same number of signers, the same emails and, among the ones without an email, the same names by
 * channel.
 *
 * @internal
 */
final class FakeCandidates
{
    /** The seconds of clock difference that resume() tolerates, as in the configuration of Autentique. */
    private const RECONCILE_SKEW = 300;

    public function __construct(
        private readonly ESignatureFake $fake,
        private readonly Submission $submission,
        private readonly SignatureRequest $request,
    ) {}

    /**
     * @param  list<RemoteRequest>  $documents
     * @return list<RequestReference>
     */
    public function among(array $documents): array
    {
        $emails = $this->emailsSent();
        $named = $this->identities($this->request->signers, $this->request->signers);
        $candidates = [];

        foreach ($documents as $document) {
            if ($this->describes($document)
                && $this->emailsOf($document) === $emails
                && $this->identities($document->signers, $this->fake->requestOf($document->reference)->signers) === $named) {
                $candidates[] = $document->reference;
            }
        }

        return $candidates;
    }

    private function describes(RemoteRequest $document): bool
    {
        return $document->title === $this->submission->title
            && $document->createdAt?->getTimestamp() >= $this->submission->startedAt->getTimestamp() - self::RECONCILE_SKEW
            && $document->signerCount === count($this->request->signers);
    }

    /**
     * @return list<string> the ones that a provider would give back
     */
    private function emailsSent(): array
    {
        return $this->normalized(array_map(
            fn (Signer $signer): ?string => $this->fake->signsByPhone($signer) ? null : $signer->email,
            $this->request->signers,
        ));
    }

    /**
     * @return list<string>
     */
    private function emailsOf(RemoteRequest $document): array
    {
        return $this->normalized(array_map(static fn (SignerState $state): ?string => $state->email, $document->signers));
    }

    /**
     * The signers without an email, which are compared by name: the ones by link, and the ones by WhatsApp or SMS
     * together with their channel.
     *
     * @param  list<Signer|SignerState>  $named  whose names are read, in the order of $sent
     * @param  list<Signer>  $sent  which say how each one is reached
     * @return list<string>
     */
    private function identities(array $named, array $sent): array
    {
        $identities = [];

        foreach ($sent as $position => $signer) {
            $by = match (true) {
                $this->fake->signsByPhone($signer) => $signer->channel?->value,
                $this->fake->signsByLink($signer) => 'link',
                default => null,
            };

            if ($by !== null) {
                $identities[] = $by.':'.trim((string) $named[$position]->name);
            }
        }

        sort($identities);

        return $identities;
    }

    /**
     * @param  list<?string>  $emails
     * @return list<string> without the empty ones, in one case and order
     */
    private function normalized(array $emails): array
    {
        $emails = array_map(Str::lower(...), array_values(array_filter($emails)));
        sort($emails);

        return $emails;
    }
}
