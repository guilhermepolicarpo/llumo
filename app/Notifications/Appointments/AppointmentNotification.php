<?php

namespace App\Notifications\Appointments;

use App\Enums\AppointmentMode;
use App\Models\Appointment;
use App\Models\AssistedPerson;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\WithoutRelations;
use Symfony\Component\Mime\Email;

/**
 * A message to an assisted person about one of their appointments.
 *
 * It goes out through whichever channels the person has contact details for, and never for an appointment whose date
 * has passed: members schedule past appointments to enter records handed in on paper. Its content leaves out the
 * reason for seeking care and the notes, which are not meant to leave the center.
 */
abstract class AppointmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Discard the notification when the appointment or the person is gone by the time it is sent.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new notification instance.
     */
    public function __construct(#[WithoutRelations] public Appointment $appointment) {}

    /**
     * Get the notification's delivery channels, none when the date it tells about has passed.
     *
     * @return list<string>
     */
    public function via(AssistedPerson $notifiable): array
    {
        return $this->notifiedDate()->isBefore(today()) ? [] : $notifiable->notificationChannels();
    }

    /**
     * Get the date of the appointment the notification tells about.
     */
    protected function notifiedDate(): CarbonInterface
    {
        return $this->appointment->scheduled_on;
    }

    /**
     * Determine whether what the notification tells still holds once a worker picks it up: by default, that the
     * appointment is still scheduled for the person.
     */
    public function shouldSend(AssistedPerson $notifiable, string $channel): bool
    {
        return $this->appointment->isScheduledFor($notifiable);
    }

    /**
     * Get the subject of the mail.
     */
    abstract protected function subject(): string;

    /**
     * Add the lines that tell what happened to the appointment.
     */
    abstract protected function body(MailMessage $message): MailMessage;

    /**
     * Get the mail representation of the notification: the greeting, the body, how to reach the center, and the way
     * to stop receiving messages, both as a link and as the one-click unsubscribe headers mail clients offer.
     */
    public function toMail(AssistedPerson $notifiable): MailMessage
    {
        $team = $this->appointment->team;
        $unsubscribeUrl = $notifiable->notificationsUnsubscribeUrl();

        $message = $this->body((new MailMessage)
            ->subject($this->subject())
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name])));

        if ($team->formatted_phone !== null) {
            $message->line(__('If you have any questions, call the center at :phone.', ['phone' => $team->formatted_phone]));
        }

        return $message
            ->line(__('You receive these messages because you are registered at :teamName. [Stop receiving them](:url).', [
                'teamName' => $team->name,
                'url' => $unsubscribeUrl,
            ]))
            ->salutation(__('Regards, :teamName', ['teamName' => $team->name]))
            ->withSymfonyMessage(function (Email $email) use ($unsubscribeUrl): void {
                $email->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>");
                $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /**
     * Add the lines describing the appointment: its type, date, time, and where it takes place.
     */
    protected function withAppointmentDetails(MailMessage $message): MailMessage
    {
        $appointment = $this->appointment;
        $expectsArrival = $appointment->mode->expectsArrival();
        $startTime = $appointment->appointmentType->startTimeOn($appointment->scheduled_on);

        $message
            ->line(__('**Appointment:** :type', ['type' => $appointment->appointmentType->name]))
            ->line(__('**Date:** :date', ['date' => static::longDate($appointment->scheduled_on)]));

        if ($startTime !== null) {
            $message->line($expectsArrival
                ? __('**Be at the center by:** :time', ['time' => $startTime])
                : __('**Time:** :time', ['time' => $startTime]));
        }

        if (! $expectsArrival) {
            return $message->line(__('This is a remote appointment: you do not need to come to the center.'));
        }

        if ($appointment->team->formatted_address !== null) {
            $message->line(__('**Address:** :address', ['address' => $appointment->team->formatted_address]));
        }

        return $message;
    }

    /**
     * Format a date in full, as in "Friday, December 4, 2026".
     */
    protected static function longDate(CarbonInterface $date): string
    {
        return $date->isoFormat('dddd, LL');
    }

    /**
     * Get how an appointment in the given mode is described in a sentence, as in "in person".
     */
    protected static function modeDescription(AppointmentMode $mode): string
    {
        return mb_strtolower($mode->label());
    }
}
