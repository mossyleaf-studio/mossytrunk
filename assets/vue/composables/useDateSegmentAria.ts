import { useI18n } from 'vue-i18n';

export function useDateSegmentAria() {
    const { t } = useI18n();

    return ({ part, value }: { part: string; value: string }) => {
        const filled = /\d/.test(value);

        return {
            'aria-label': t(`ui.datePicker.part.${part}`),
            ...(filled && part !== 'hour' ? {} : { 'aria-valuetext': filled ? value : t('ui.datePicker.empty') }),
        };
    };
}
