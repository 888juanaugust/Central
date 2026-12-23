<?php

declare(strict_types=1);

namespace App\Client\Portal\Mail;

use App\Client\Models\CustomerUser;
use App\Client\Site\Copy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The invitation to the buyer portal: a link to set the password, valid an hour, used once. */
class PortalInvitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public CustomerUser $buyer, public string $url) {}

    public function envelope(): Envelope
    {
        // Sent as the trading name the customer knows (Javaindo), not the staff system's.
        return new Envelope(
            from: new Address((string) config('mail.from.address'), Copy::shortName()),
            subject: __('Your portal account at :company', ['company' => Copy::shortName()]),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'client.mail.portal-invitation', with: [
            // The text and its signature name the trading name too; the legal name stays on printed documents.
            'company' => Copy::shortName(),
            'customer' => $this->buyer->customer?->name,
        ]);
    }
}
