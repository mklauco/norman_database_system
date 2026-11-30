<?php

declare(strict_types=1);

namespace App\Mail\Ecotox;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LowestPnecCsvReady extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $messageContent
     */
    public function __construct(public array $messageContent) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Lowest PNEC CSV Export Ready');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ecotox.lowestPnecCsvReady',
            with: ['messageContent' => $this->messageContent]
        );
    }
}
