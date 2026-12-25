import { useI18n } from 'vue-i18n';
import { daysBetween } from '../domain/days.ts';

export function useRelativeDay() {
    const { t } = useI18n();

    return (today: string, day: string): string => {
        const days = daysBetween(today, day);
        if (days === 0) return t('planning.relative.today');
        if (days === 1) return t('planning.relative.tomorrow');
        return days > 0 ? t('planning.relative.in', { n: days }) : t('planning.relative.ago', { n: -days });
    };
}
