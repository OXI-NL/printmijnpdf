<?php

namespace App\Mail;

use App\Models\BackupRun;
use App\Services\Backup\BackupSettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Interne melding aan de beheerder: de back-up naar Dropbox is mislukt. Gaat direct de deur uit, niet via een
 * wachtrij.
 */
class BackupFailed extends Mailable
{
    public function __construct(public BackupRun $run) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Back-up mislukt: '.BackupSettings::site());
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.backup-failed',
            with: [
                'run' => $this->run,
                'site' => BackupSettings::site(),
                'lastSucceeded' => BackupRun::lastSucceeded(),
                'url' => route('admin.backup'),
            ],
        );
    }
}
