<?php

namespace App\Notifications\Appointments;

use App\Enums\AppointmentMode;
use App\Models\Appointment;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Attributes\WithoutRelations;

class AppointmentRescheduledNotification extends AppointmentNotification
{
    /**
     * Create a new notification instance, with what the appointment was before it changed.
     */
    public function __construct(
        #[WithoutRelations] Appointment $appointment,
        public CarbonInterface $previousScheduledOn,
        public string $previousAppointmentTypeName,
        public AppointmentMode $previousMode,
    ) {
        parent::__construct($appointment);
    }

    protected function subject(): string
    {
        return __('Your appointment at :teamName has changed', ['teamName' => $this->appointment->team->name]);
    }

    protected function body(MailMessage $message): MailMessage
    {
        return $this->withAppointmentDetails($message->line(__('Your appointment was :type, :mode, on :date. Here is how it is now:', [
            'type' => $this->previousAppointmentTypeName,
            'mode' => static::modeDescription($this->previousMode),
            'date' => static::longDate($this->previousScheduledOn),
        ])));
    }
}
