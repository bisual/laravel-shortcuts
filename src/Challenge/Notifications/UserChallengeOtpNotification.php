<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mail-only on purpose: the code must not end up in the `notifications` table.
 * Sent synchronously so the code arrives while the dialog is open.
 */
final class UserChallengeOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly int $expires_in_minutes = 10,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('shortcuts::challenge.otp_mail.subject', ['code' => $this->code]))
            ->line(__('shortcuts::challenge.otp_mail.intro'))
            ->line('**'.$this->code.'**')
            ->line(__('shortcuts::challenge.otp_mail.expires', ['minutes' => $this->expires_in_minutes]))
            ->line(__('shortcuts::challenge.otp_mail.ignore'));
    }
}
