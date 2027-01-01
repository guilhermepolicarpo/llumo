/**
 * The month calendar on which a center sets the dates of its appointment types: a type is chosen and every day clicked
 * becomes one of its dates, or stops being one. Types share a day unless one of them is exclusive and the other requires
 * a record (AppointmentType::clashesWith on the server).
 *
 * The value maps 'Y-m-d' days to lists of type ids, bound to Livewire through x-modelable, so the dates of every type are
 * set in one go and saved together. Dates are handled as in the shared month calendar (resources/js/calendar.js).
 */
import { addMonths, capitalize, dayReachedBy, daysOfWeeksIn, makeFormatter, narrowWeekdays, shortWeekday } from './calendar';

export default function registerCalendarDates(Alpine) {
    Alpine.data('calendarDates', ({ today, locale, types, clashHint }) => {
        const format = makeFormatter(locale);

        return {
            /** @type {Record<string, string[]>} */
            value: {},

            /** The type whose dates are being marked. */
            typeId: Object.keys(types)[0] ?? '',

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
                return Object.keys(this.value).filter((iso) => this.value[iso].includes(this.typeId)).sort();
            },

            get days() {
                return daysOfWeeksIn(this.month).map((iso) => {
                    const typeIds = this.value[iso] ?? [];
                    const chosen = typeIds.includes(this.typeId);
                    const others = typeIds.filter((id) => id !== this.typeId && types[id]);
                    const names = others.map((id) => types[id].name).join(', ');
                    const clashes = ! chosen && others.some((id) => this.clash(types[id], types[this.typeId]));

                    return {
                        iso,
                        number: Number(iso.slice(8)),
                        inMonth: iso.startsWith(this.month),
                        isToday: iso === today,
                        chosen,
                        names,
                        clashes,
                        disabled: iso < today || clashes,
                        title: clashes ? `${names}. ${clashHint}` : names,
                        label: [format(iso, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }), names].filter(Boolean).join(', '),
                    };
                });
            },

            /** Whether two types cannot share a day. @param {{exclusive: boolean, requiresRecord: boolean}} type @param {{exclusive: boolean, requiresRecord: boolean}} other */
            clash(type, other) {
                return (type.exclusive && other.requiresRecord) || (other.exclusive && type.requiresRecord);
            },

            /** @param {string} iso */
            shortLabel(iso) {
                return `${shortWeekday(format, iso)}, ${format(iso, { day: '2-digit', month: '2-digit' })}`;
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

                if (day.chosen) {
                    this.unmark(day.iso);
                } else {
                    this.value = { ...this.value, [day.iso]: [...(this.value[day.iso] ?? []), this.typeId] };
                }

                this.focused = day.iso;
            },

            /** Takes the day from the chosen type only. @param {string} iso */
            unmark(iso) {
                const value = { ...this.value, [iso]: this.value[iso].filter((id) => id !== this.typeId) };

                if (value[iso].length === 0) {
                    delete value[iso];
                }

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
