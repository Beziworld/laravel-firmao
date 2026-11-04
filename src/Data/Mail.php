<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * E-mail message stored in Firmao (mails), in the INBOX or another box.
 */
final readonly class Mail
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $box,
        public ?string $subject,
        public ?string $sender,
        public ?string $senderLabel,
        public array $to,
        public array $cc,
        public array $bcc,
        public ?string $status,
        public ?bool $read,
        public ?bool $hasAttachment,
        public ?Reference $customer,
        public ?Reference $contact,
        public ?Reference $mailAccount,
        public ?CarbonImmutable $sentAt,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            box: Cast::string($data['box'] ?? null),
            subject: Cast::string($data['subject'] ?? null),
            sender: Cast::string($data['sender'] ?? null),
            senderLabel: Cast::string($data['senderLabel'] ?? null),
            to: Cast::strings($data['to'] ?? null),
            cc: Cast::strings($data['cc'] ?? null),
            bcc: Cast::strings($data['bcc'] ?? null),
            status: Cast::string($data['status'] ?? null),
            read: Cast::bool($data['read'] ?? null),
            hasAttachment: Cast::bool($data['attachment'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            contact: Cast::reference($data['contact'] ?? null),
            mailAccount: Cast::reference($data['mailAccount'] ?? null),
            sentAt: Cast::dateTime($data['sentDate'] ?? null, $timezone),
            raw: $data,
        );
    }
}
