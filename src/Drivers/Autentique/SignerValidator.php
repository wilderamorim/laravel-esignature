<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Enums\DeliveryChannel;

/**
 * What Autentique would refuse in one signer.
 *
 * @internal
 */
final class SignerValidator
{
    /**
     * @return array<string, string> a message by field
     */
    public function errors(Signer $signer): array
    {
        $email = trim((string) $signer->email);
        // Without a channel, an email is invited by email and a name alone gets a link.
        $channel = $signer->channel ?? ($email !== '' ? DeliveryChannel::Email : DeliveryChannel::Link);

        // A later message of a field replaces the earlier one.
        return array_merge(
            $this->emailErrors($email, $channel),
            $this->channelErrors($signer, $channel),
            $this->dataErrors($signer),
        );
    }

    /**
     * @return array<string, string>
     */
    private function emailErrors(string $email, DeliveryChannel $channel): array
    {
        $errors = [];

        if ($email !== '' && str_contains((string) strstr($email, '@', true), '+')) {
            $errors['email'] = 'Autentique refuses an address with a "+".';
        }

        if ($channel === DeliveryChannel::Email && $email === '') {
            $errors['email'] = 'Delivery by email needs an email.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function channelErrors(Signer $signer, DeliveryChannel $channel): array
    {
        $name = trim((string) $signer->name);
        $email = trim((string) $signer->email);
        $phone = trim((string) $signer->phone);

        return match (true) {
            $signer->channel === null && $email === '' && $phone !== '' => [
                'channel' => 'A phone without an email needs DeliveryChannel::WhatsApp or DeliveryChannel::Sms.',
            ],
            $channel === DeliveryChannel::Link => $this->linkErrors($name, $email.$phone),
            $channel === DeliveryChannel::WhatsApp || $channel === DeliveryChannel::Sms => $this->phoneErrors($email, $phone),
            default => [],
        };
    }

    /**
     * @param  string  $contact  the email and the phone together
     * @return array<string, string>
     */
    private function linkErrors(string $name, string $contact): array
    {
        $errors = [];

        if ($name === '') {
            $errors['name'] = 'A signer by link needs a name.';
        }

        if ($contact !== '') {
            $errors['channel'] = 'A signer by link takes no email or phone.';
        }

        return $errors;
    }

    /**
     * The provider sends the message to this number, so nothing is guessed or cleaned up beyond the spaces around it.
     *
     * @return array<string, string>
     */
    private function phoneErrors(string $email, string $phone): array
    {
        $errors = [];

        if (preg_match('/^\+[1-9]\d{7,14}$/D', $phone) !== 1) {
            $errors['phone'] = 'Delivery by WhatsApp or SMS needs a phone in E.164 format, such as +5511900000000.';
        }

        if ($email !== '') {
            $errors['channel'] = 'A signer by WhatsApp or SMS takes no email.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function dataErrors(Signer $signer): array
    {
        $errors = [];

        // A CPF without digits would be dropped, and with it what the application asked for.
        if (trim((string) $signer->cpf) !== '' && preg_match('/\d/', (string) $signer->cpf) !== 1) {
            $errors['cpf'] = 'The CPF has no digits.';
        }

        if ($signer->order !== null && $signer->order < 1) {
            $errors['order'] = 'The order starts at 1.';
        }

        return $errors;
    }
}
