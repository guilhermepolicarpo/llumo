<?php

namespace App\Actions\AssistedPeople;

use App\Models\Appointment;
use App\Models\AssistedPerson;
use App\Models\BookLoan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MergeAssistedPeople
{
    /**
     * The personal details copied from the duplicate when the kept registration has none.
     *
     * @var list<string>
     */
    private const array PERSONAL_FIELDS = ['birth_date', 'phone', 'email'];

    /**
     * The address fields, copied together from the duplicate only when the kept registration has no address,
     * so two addresses are never mixed.
     *
     * @var list<string>
     */
    private const array ADDRESS_FIELDS = ['postal_code', 'street', 'number', 'complement', 'district', 'city', 'state'];

    /**
     * Merge a duplicate registration into the one kept: its appointments, with their records, and its book
     * loans move over, the kept registration takes the details it lacks, and the duplicate is deleted, so it
     * can still be restored, now empty. The rows move without model events, so the person is not notified.
     *
     * @throws ValidationException when they are the same person or another team's, or when both have an
     *                             appointment of the same type on the same day.
     */
    public function handle(AssistedPerson $kept, AssistedPerson $duplicate): void
    {
        if ($kept->is($duplicate) || $kept->team_id !== $duplicate->team_id) {
            throw ValidationException::withMessages([
                'assistedPersonId' => __('Choose another registration of the same Spiritist Center.'),
            ]);
        }

        DB::transaction(function () use ($kept, $duplicate): void {
            $this->ensureNoSameDayAppointments($kept, $duplicate);

            Appointment::query()->where('assisted_person_id', $duplicate->id)->update(['assisted_person_id' => $kept->id]);
            BookLoan::query()->where('assisted_person_id', $duplicate->id)->update(['assisted_person_id' => $kept->id]);

            foreach (self::PERSONAL_FIELDS as $field) {
                if ($kept->getAttribute($field) === null) {
                    $kept->setAttribute($field, $duplicate->getAttribute($field));
                }
            }

            if (collect(self::ADDRESS_FIELDS)->every(fn (string $field): bool => $kept->getAttribute($field) === null)) {
                foreach (self::ADDRESS_FIELDS as $field) {
                    $kept->setAttribute($field, $duplicate->getAttribute($field));
                }
            }

            $kept->save();
            $duplicate->delete();
        });
    }

    /**
     * Refuse the merge when both registrations have an appointment of the same type on the same day, as a
     * person may have only one of them: the user cancels one first.
     *
     * @throws ValidationException
     */
    private function ensureNoSameDayAppointments(AssistedPerson $kept, AssistedPerson $duplicate): void
    {
        $sameDays = Appointment::query()
            ->where('assisted_person_id', $duplicate->id)
            ->takingPlace()
            ->orderBy('scheduled_on')
            ->get()
            ->filter(fn (Appointment $appointment): bool => Appointment::query()
                ->sameDayAs($kept->id, $appointment->appointment_type_id, $appointment->scheduled_on)
                ->exists())
            ->map(fn (Appointment $appointment): string => $appointment->scheduled_on->format('d/m/Y'))
            ->unique();

        if ($sameDays->isNotEmpty()) {
            throw ValidationException::withMessages([
                'assistedPersonId' => __('Both registrations have an appointment of the same type on :dates. Cancel one of them before merging.', [
                    'dates' => $sameDays->implode(', '),
                ]),
            ]);
        }
    }
}
