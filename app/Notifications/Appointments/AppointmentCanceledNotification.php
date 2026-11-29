<?php

namespace App\Notifications\Appointments;

use App\Models\AssistedPerson;
use Illuminate\Notifications\Messages\MailMessage;

class AppointmentCanceledNotification extends AppointmentNotification
{
    /**
     * The appointment must no longer be scheduled for the person: canceled, or handed to someone else.
     */
    public function shouldSend(AssistedPerson $notifiable, string $channel): bool
    {
        return ! $this->appointment->isScheduledFor($notifiable);
    }

    protected function subject(): string
    {
        return __('Your appointment at :teamName was canceled', ['teamName' => $this->appointment->team->name]);
    }

    protected function body(MailMessage $message): MailMessage
    {
        return $message
            ->line(__('Your :type appointment on :date was canceled.', [
                'type' => $this->appointment->appointmentType->name,
                'date' => static::longDate($this->appointment->scheduled_on),
            ]))
            ->line(__('If you would like to schedule another one, please get in touch with the center.'));
    }
}
