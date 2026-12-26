import { installLeaveGuard } from './vue/application/leaveGuard.ts';
import { t } from './vue/i18n/index.ts';

installLeaveGuard(() => window.confirm(`${t('ui.discard.title')}\n${t('ui.discard.message')}`));
