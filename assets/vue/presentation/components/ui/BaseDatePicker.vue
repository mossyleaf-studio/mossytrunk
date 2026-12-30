<script setup lang="ts">
import type { CalendarPart } from './calendarPart.ts';
import { computed, ref } from 'vue';
import { parseDate, parseDateTime, type DateValue } from '@internationalized/date';
import { CalendarDays, ChevronLeft, ChevronRight, X } from '@lucide/vue';
import {
    DatePickerCalendar,
    DatePickerCell,
    DatePickerCellTrigger,
    DatePickerContent,
    DatePickerField,
    DatePickerGrid,
    DatePickerGridBody,
    DatePickerGridHead,
    DatePickerGridRow,
    DatePickerHeadCell,
    DatePickerHeader,
    DatePickerHeading,
    DatePickerInput,
    DatePickerNext,
    DatePickerPrev,
    DatePickerRoot,
    DatePickerTrigger,
    DatePickerArrow,
} from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { useDateSegmentAria } from '../../composables/useDateSegmentAria.ts';

const { t } = useI18n();
const LabelledDatePickerCalendar: CalendarPart<typeof DatePickerCalendar> = DatePickerCalendar;
const segmentAria = useDateSegmentAria();

const props = withDefaults(defineProps<{ withTime?: boolean; required?: boolean; disabled?: boolean }>(), { withTime: false, required: false, disabled: false });
const model = defineModel<string>({ default: '' });
const open = ref(false);

const date = computed<DateValue | undefined>({
    get: () => {
        if (!model.value) {
            return undefined;
        }
        return props.withTime ? parseDateTime(model.value) : parseDate(model.value);
    },
    set: (value) => {
        model.value = value ? value.toString().slice(0, props.withTime ? 16 : 10) : '';
    },
});

function clear({ currentTarget }: MouseEvent) {
    const field = currentTarget instanceof Element ? currentTarget.closest('.date-picker__field') : null;
    model.value = '';
    field?.querySelector<HTMLElement>('.date-picker__segment')?.focus();
}
</script>

<template>
    <DatePickerRoot
        v-bind="date === undefined ? {} : { modelValue: date }"
        @update:model-value="date = $event"
        v-model:open="open"
        prevent-deselect
        :disabled="disabled"
        :granularity="withTime ? 'minute' : 'day'"
        :hour-cycle="24"
        :week-starts-on="1"
        fixed-weeks
    >
        <DatePickerField v-slot="{ segments }" class="control date-picker__field">
            <template v-for="item in segments" :key="item.part">
                <DatePickerInput v-if="item.part === 'literal'" :part="item.part" class="date-picker__literal">{{ item.value }}</DatePickerInput>
                <DatePickerInput v-else v-bind="segmentAria(item)" :part="item.part" class="date-picker__segment">{{ item.value }}</DatePickerInput>
            </template>
            <button v-if="!required && model" type="button" class="date-picker__trigger date-picker__clear" :disabled="disabled" :aria-label="t('ui.datePicker.clear')" @click="clear">
                <X size="1rem" aria-hidden="true" />
            </button>
            <DatePickerTrigger class="date-picker__trigger" :aria-label="t('ui.datePicker.open')">
                <CalendarDays size="1rem" aria-hidden="true" />
            </DatePickerTrigger>
        </DatePickerField>

        <DatePickerContent class="popover date-picker__content" :side-offset="4" align="start">
            <LabelledDatePickerCalendar v-slot="{ weekDays, grid }" :calendar-label="t('ui.datePicker.calendar')" @update:model-value="open = false">
                <DatePickerHeader class="date-picker__header">
                    <DatePickerPrev class="date-picker__nav" :aria-label="t('ui.datePicker.previousMonth')"><ChevronLeft size="1rem" aria-hidden="true" /></DatePickerPrev>
                    <DatePickerHeading class="date-picker__heading" />
                    <DatePickerNext class="date-picker__nav" :aria-label="t('ui.datePicker.nextMonth')"><ChevronRight size="1rem" aria-hidden="true" /></DatePickerNext>
                </DatePickerHeader>
                <DatePickerGrid v-for="month in grid" :key="month.value.toString()" class="date-picker__grid">
                    <DatePickerGridHead>
                        <DatePickerGridRow>
                            <DatePickerHeadCell v-for="day in weekDays" :key="day" class="date-picker__head-cell">{{ day }}</DatePickerHeadCell>
                        </DatePickerGridRow>
                    </DatePickerGridHead>
                    <DatePickerGridBody>
                        <DatePickerGridRow v-for="(week, index) in month.rows" :key="`week-${index}`">
                            <DatePickerCell v-for="day in week" :key="day.toString()" :date="day" class="date-picker__cell">
                                <DatePickerCellTrigger :day="day" :month="month.value" class="date-picker__day date-picker__day--single" />
                            </DatePickerCell>
                        </DatePickerGridRow>
                    </DatePickerGridBody>
                </DatePickerGrid>
            </LabelledDatePickerCalendar>
            <DatePickerArrow :width="0" :height="0" />
        </DatePickerContent>
    </DatePickerRoot>
</template>

<style src="../../../../styles/date-picker.css"></style>
