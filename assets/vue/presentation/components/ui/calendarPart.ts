export type CalendarPart<Part extends abstract new () => unknown> = new () => InstanceType<Part> & {
    $props: { calendarLabel?: string; 'onUpdate:modelValue'?: () => void };
};
