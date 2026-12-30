<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use DateTimeImmutable;
use DateTimeZone;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Role;

/**
 * Turns a request that passed the validation into the variables of createDocument.
 *
 * @internal
 */
final class PayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function variables(SignatureRequest $request, bool $sandbox): array
    {
        $options = $request->options instanceof AutentiqueOptions ? $request->options : new AutentiqueOptions;
        $signers = $request->signers;
        $sortable = ($signers[0] ?? null)?->order !== null;

        if ($sortable) {
            usort($signers, static fn (Signer $a, Signer $b): int => $a->order <=> $b->order);
        }

        $variables = [
            // Always sent: the same token and address create real documents without it.
            'sandbox' => $sandbox,
            'document' => $this->filled([
                'name' => $request->title,
                'message' => $request->message,
                'deadline_at' => $this->deadline($request->expiresAt),
                'sortable' => $sortable ? true : null,
                'refusable' => $options->refusable,
                'stop_on_rejected' => $options->stopOnRejected,
            ]),
            'signers' => array_map($this->signer(...), $signers),
            // Filled by the "map" part of the multipart request.
            'file' => null,
        ];

        if ($options->folderId !== null && $options->folderId !== '') {
            $variables['folderId'] = $options->folderId;
        }

        return $variables;
    }

    /**
     * @return array<string, mixed>
     */
    private function signer(Signer $signer): array
    {
        $cpf = preg_replace('/\D/', '', (string) $signer->cpf);

        return $this->filled([
            // As the validation reads them: a blank one is absent.
            'name' => trim((string) $signer->name),
            'email' => trim((string) $signer->email),
            'phone' => trim((string) $signer->phone),
            'delivery_method' => $this->deliveryMethod($signer->channel),
            'action' => $this->action($signer->role),
            'configs' => $cpf === null || $cpf === '' ? null : ['cpf' => $cpf],
        ]);
    }

    /** Email is the default of the provider and a signer by link has none, so neither is sent. */
    private function deliveryMethod(?DeliveryChannel $channel): ?string
    {
        return match ($channel) {
            DeliveryChannel::WhatsApp => 'DELIVERY_METHOD_WHATSAPP',
            DeliveryChannel::Sms => 'DELIVERY_METHOD_SMS',
            default => null,
        };
    }

    private function action(Role $role): string
    {
        return match ($role) {
            Role::Sign => 'SIGN',
            Role::Approve => 'APPROVE',
            Role::Recognize => 'RECOGNIZE',
            Role::Witness => 'SIGN_AS_A_WITNESS',
            Role::AcknowledgeReceipt => 'ACKNOWLEDGE_RECEIPT',
        };
    }

    private function deadline(?DateTimeImmutable $expiresAt): ?string
    {
        return $expiresAt?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed> without the empty ones; false stays
     */
    private function filled(array $fields): array
    {
        return array_filter($fields, static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
