<?php

namespace App\Mail;

use App\Models\Affiliate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AffiliateMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(public string $subjectLine, public string $name, public array $lines, public ?string $highlight = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.affiliate');
    }

    /**
     * Send to the affiliate. A mail failure is logged and reported back, never thrown.
     *
     * @param  list<string>  $lines
     */
    public static function deliver(Affiliate $affiliate, string $subject, array $lines, ?string $highlight = null): bool
    {
        $user = $affiliate->user;
        if (! $user?->email) {
            return false;
        }

        try {
            Mail::to($user->email)->send(new self($subject, (string) $user->name, $lines, $highlight));

            return true;
        } catch (\Throwable $e) {
            Log::error('Affiliate email failed', ['affiliate_id' => $affiliate->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
