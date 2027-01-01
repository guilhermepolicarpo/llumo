/**
 * The month calendar on which a center reserves dates, each for one appointment type: a type is chosen and every day
 * clicked becomes one of its dates, or stops being one. Days of another type are named and cannot be taken over.
 *
 * The value maps 'Y-m-d' days to type ids, bound to Livewire through x-modelable, so the dates of every type are marked
 * in one go and saved together. Dates are handled as in the shared month calendar (resources/js/calendar.js).
 */
import { addMonths, capitalize, dayReachedBy, daysOfWeeksIn, makeFormatter, narrowWeekdays } from './calendar';

export default function registerReservedDates(Alpine) {
    Alpine.data('reservedDates', ({ today, locale, names }) => {
        const format = makeFormatter(locale);

        return {
            /** @type {Record<string, string>} */
            value: {},

            /** The type whose dates are being marked. */
            typeId: Object.keys(names)[0] ?? '',

            /** The day the keyboard focus is on, which also sets the month shown. */
            focused: today,

            weekdays: narrowWeekdays(format),

            get month() {
                return this.focused.slice(0, 7);
            },

            get monthLabel() {
                return capitalize(format(this.focused, { month: 'long', year: 'numeric' }));
            },

            get canShowPrevious() {
                return this.month > today.slice(0, 7);
            },

            /** The dates marked for the chosen type, in order. */
            get chosenDates() {
                return Object.keys(this.value).filter((iso) => String(this.value[iso]) === this.typeId).sort();
            },

            get days() {
                return daysOfWeeksIn(this.month).map((iso) => {
                    const reservedFor = String(this.value[iso] ?? '');
                    const chosen = reservedFor !== '' && reservedFor === this.typeId;
                    const label = format(iso, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

                    return {
                        iso,
                        number: Number(iso.slice(8)),
                        inMonth: iso.startsWith(this.month),
                        isToday: iso === today,
                        chosen,
                        takenBy: chosen ? '' : (names[reservedFor] ?? ''),
                        disabled: iso < today || (reservedFor !== '' && ! chosen),
                        label: names[reservedFor] ? `${label}, ${names[reservedFor]}` : label,
                    };
                });
            },

            /** @param {string} iso */
            shortLabel(iso) {
                return `${capitalize(format(iso, { weekday: 'short' }).replace(/\.$/, ''))}, ${format(iso, { day: '2-digit', month: '2-digit' })}`;
            },

            /** @param {number} months */
            showMonth(months) {
                const first = `${addMonths(this.focused, months).slice(0, 7)}-01`;

                this.focused = first < today ? today : first;
            },

            /** Marks or unmarks a day. The map is replaced, as an empty one comes from Livewire as a list. @param {{iso: string, disabled: boolean, chosen: boolean}} day */
            toggle(day) {
                if (day.disabled || ! this.typeId) {
                    return;
                }

                const value = { ...this.value };

                if (day.chosen) {
                    delete value[day.iso];
                } else {
                    value[day.iso] = this.typeId;
                }

                this.value = value;
                this.focused = day.iso;
            },

            /** @param {string} iso */
            unmark(iso) {
                const value = { ...this.value };
                delete value[iso];
                this.value = value;
            },

            /** @param {KeyboardEvent} event */
            navigate(event) {
                const day = dayReachedBy(event.key, this.focused);

                if (! day) {
                    return;
                }

                event.preventDefault();
                this.focused = day < today ? today : day;
                this.$nextTick(() => this.$root.querySelector(`[data-day="${this.focused}"]`)?.focus());
            },
        };
    });
}
