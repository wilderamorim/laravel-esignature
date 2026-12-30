<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Events;

/** A verified webhook of a type the package does not know, or without the expected structure. */
final readonly class UnknownWebhookReceived extends BaseProviderEvent {}
