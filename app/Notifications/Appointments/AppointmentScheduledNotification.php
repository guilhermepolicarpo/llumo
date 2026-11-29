<?php

namespace App\Notifications\Appointments;

use Illuminate\Notifications\Messages\MailMessage;

class AppointmentScheduledNotification extends AppointmentNotification
{
    protected function subject(): string
    {
        return __('Your appointment at :teamName is scheduled', ['teamName' => $this->appointment->team->name]);
    }

    protected function body(MailMessage $message): MailMessage
    {
        return $this->withAppointmentDetails($message->line(
            __('An appointment has been scheduled for you at the :teamName Spiritist Center.', ['teamName' => $this->appointment->team->name]),
        ));
    }
}
