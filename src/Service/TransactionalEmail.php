<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class TransactionalEmail
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire('%env(CONCIERWAY_MAIL_FROM)%')] private string $sender,
        #[Autowire('%env(CONCIERWAY_CONTACT_TO)%')] private string $contact,
    ) {}

    public function notifyAccessRequest(): void
    {
        if ($this->contact !== '') {
            $this->send($this->contact, 'Une demande d’accès Concierway', 'Une demande est disponible dans le panel administrateur.');
        }
    }

    public function send(string $address, string $subject, string $text): void
    {
        if ($this->sender === '') return;
        try {
            $this->mailer->send((new Email())->from($this->sender)->to($address)->subject($subject)->text($text));
        } catch (TransportExceptionInterface) {
            // Records and action tickets are committed before sending.
        }
    }
}
