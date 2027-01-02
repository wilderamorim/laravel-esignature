<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use DateTimeZone;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\Role;
use SensitiveParameter;

/**
 * The bodies of the write calls, and the name that D4Sign gives to a document.
 *
 * @internal
 */
final class PayloadBuilder
{
    /** The "act" of a signer. Only Sign was tested up to the signature. */
    private const ACTS = [
        Role::Sign->value => '1',
        Role::Approve->value => '2',
        Role::Recognize->value => '3',
        Role::Witness->value => '5',
        Role::AcknowledgeReceipt->value => '7',
    ];

    /** D4Sign has no field for a title: the document takes the name of the file. */
    public function fileName(string $title): string
    {
        return "{$title}.pdf";
    }

    /** The "nameDoc" that D4Sign makes of the file name: dots become spaces. */
    public function documentName(string $title): string
    {
        return str_replace('.', ' ', $this->fileName($title));
    }

    public function act(Role $role): string
    {
        return self::ACTS[$role->value];
    }

    /**
     * @param  list<Signer>  $signers  with a valid email
     * @return list<array<string, string>>
     */
    public function signers(#[SensitiveParameter] array $signers, bool $foreign): array
    {
        return array_map(fn (Signer $signer): array => [
            'email' => (string) $signer->email,
            'act' => $this->act($signer->role),
            'foreign' => $foreign ? '1' : '0',
            'certificadoicpbr' => '0',
            'assinatura_presencial' => '0',
        ], $signers);
    }

    /**
     * The invitation by email, to all signers at once.
     *
     * @return array<string, string>
     */
    public function send(SignatureRequest $request, DateTimeZone $timezone): array
    {
        $body = ['skip_email' => '0', 'workflow' => '0'];

        if ($request->message !== null) {
            $body['message'] = $request->message;
        }

        if ($request->expiresAt !== null) {
            $body['sign_limit_date'] = $request->expiresAt->setTimezone($timezone)->format('d-m-Y');
        }

        return $body;
    }
}
