import { useI18n } from 'vue-i18n';

export function useDateSegmentAria() {
    const { t } = useI18n();

    return ({ part, value }: { part: string; value: string }) => ({
        'aria-label': t(`ui.datePicker.part.${part}`),
        ...(/\d/.test(value) ? {} : { 'aria-valuetext': t('ui.datePicker.empty') }),
    });
}
