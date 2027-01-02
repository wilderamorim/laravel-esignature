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
            if ($this->matches($document, $submission->title, $earliest, $signers)) {
                $candidates[] = $document->reference;
            }
        }

        return $candidates;
    }

    /**
     * @param  list<string>  $signers
     */
    private function matches(RemoteRequest $document, string $title, int $earliest, array $signers): bool
    {
        return $document->reference->id !== ''
            // The list matches a part of the name, so the whole of it is compared here.
            && $document->title === $title
            && $document->createdAt !== null
            && $document->createdAt->getTimestamp() >= $earliest
            && $this->identities($this->listed($document->raw)) === $signers;
    }

    /**
     * A signer by WhatsApp or SMS is known by its channel and name, one by link by its name, and any other by its email.
     * The provider gives no email to the first two, and no phone back.
     */
    private function sent(Signer $signer): string
    {
        if ($signer->channel === DeliveryChannel::WhatsApp || $signer->channel === DeliveryChannel::Sms) {
            return $this->byPhone($signer->channel, (string) $signer->name);
        }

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
                $identities[] = $this->identity($signature);
            }
        }

        return $identities;
    }

    /**
     * The delivery method is read before the email, which a signer by phone may get from a user account. So does the
     * name: only the one of the signature is what was sent.
     *
     * @param  array<mixed>  $signature
     */
    private function identity(array $signature): string
    {
        $channel = match ($signature['delivery_method'] ?? null) {
            'DELIVERY_METHOD_WHATSAPP' => DeliveryChannel::WhatsApp,
            'DELIVERY_METHOD_SMS' => DeliveryChannel::Sms,
            default => null,
        };
        $name = $this->text($signature['name'] ?? null);

        if ($channel !== null) {
            return $this->byPhone($channel, $name);
        }

        $email = $this->text($signature['email'] ?? null);
        $user = is_array($signature['user'] ?? null) ? $signature['user'] : [];

        return $email !== '' ? $this->byEmail($email) : $this->byLink($name ?: $this->text($user['name'] ?? null));
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function byPhone(DeliveryChannel $channel, string $name): string
    {
        return $channel->value.':'.trim($name);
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
