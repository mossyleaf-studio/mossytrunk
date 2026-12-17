import { installLeaveGuard } from './vue/composables/leaveGuard.ts';
import { t } from './vue/i18n/index.js';

installLeaveGuard(() => window.confirm(`${t('ui.discard.title')}\n${t('ui.discard.message')}`));
