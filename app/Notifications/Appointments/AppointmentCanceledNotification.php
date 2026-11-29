<?php

namespace App\Notifications\Appointments;

use App\Models\Appointment;
use App\Models\AssistedPerson;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Attributes\WithoutRelations;

class AppointmentCanceledNotification extends AppointmentNotification
{
    /**
     * Create a new notification instance. The date and type it was canceled with are given when they differ from the
     * appointment's current ones, as when it was handed to someone else and moved in the same edit.
     */
    public function __construct(
        #[WithoutRelations] Appointment $appointment,
        public ?CarbonInterface $canceledScheduledOn = null,
        public ?string $canceledAppointmentTypeName = null,
    ) {
        parent::__construct($appointment);
    }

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
                'type' => $this->canceledAppointmentTypeName ?? $this->appointment->appointmentType->name,
                'date' => static::longDate($this->canceledScheduledOn ?? $this->appointment->scheduled_on),
            ]))
            ->line(__('If you would like to schedule another one, please get in touch with the center.'));
    }
}
