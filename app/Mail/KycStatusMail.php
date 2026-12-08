<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class KycStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $user;
    public string $status;
    public string $reason;

    /**
     * Create a new message instance.
     */
    public function __construct(User $user, string $status, string $reason = '')
    {
        $this->user = $user;
        $this->status = strtolower(trim($status));
        $this->reason = trim($reason);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $appName = config('app.name', 'PayZenter');

        $subject = $this->status === 'approved'
            ? "{$appName} — Your KYC Verification Has Been Approved"
            : "{$appName} — Action Required: Your KYC Verification Was Rejected";

        return new Envelope(
            subject: $subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.kyc-status',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}

