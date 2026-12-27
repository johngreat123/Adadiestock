<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One branded email for everything ShopStock sends: a heading, a few
 * paragraphs, optionally a big code, a button, a small table and files.
 */
class ShopMail extends Mailable
{
    use Queueable;

    /** @var list<array{data: string, name: string, mime: string}> */
    public array $files = [];

    /** Sent to many people (news): carries a List-Unsubscribe header. */
    public bool $bulk = false;

    /** The List-Unsubscribe value, set when sending (it needs the sender). */
    public ?string $unsubscribe = null;

    /** Sent by the app itself; false for a message the developer wrote. */
    public bool $automatic = true;

    /**
     * @param  list<string>  $lines
     * @param  array{label: string, url: string}|null  $button
     * @param  list<array{0: string, 1: string}>  $rows  label → value
     * @param  list<string>  $after
     */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public array $lines = [],
        public ?string $code = null,
        public ?array $button = null,
        public array $rows = [],
        public array $after = [],
        public string $shop = 'ShopStock',
    ) {}

    public function addFile(string $data, string $name, string $mime): static
    {
        $this->files[] = ['data' => $data, 'name' => $name, 'mime' => $mime];

        return $this;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function headers(): Headers
    {
        return new Headers(text: array_filter([
            'List-Unsubscribe' => $this->unsubscribe,
            // Automatic mail: out-of-office robots should not answer it.
            'Auto-Submitted' => $this->automatic ? 'auto-generated' : null,
            'X-Auto-Response-Suppress' => $this->automatic ? 'OOF, AutoReply' : null,
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.shop', text: 'emails.shop-text');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(
            fn (array $f) => Attachment::fromData(fn () => $f['data'], $f['name'])->withMime($f['mime']),
            $this->files,
        );
    }
}
