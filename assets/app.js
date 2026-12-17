import { registerVueControllerComponents } from '@symfony/ux-vue';
import '@hotwired/turbo';
import './stimulus_bootstrap.js';
import './progress-bar.js';
import { installLeaveGuard } from './vue/composables/leaveGuard.ts';
import { t } from './vue/i18n/index.js';
import { ApiError } from './vue/composables/http.ts';
import { useToast } from './vue/composables/useToast.js';
import '@fontsource/patua-one/400.css';
import '@fontsource-variable/inter/wght.css';
import './styles/tokens.css';
import './styles/base.css';
import './styles/modal.css';

const pages = import.meta.webpackContext('./vue/pages', { recursive: true, regExp: /\.vue$/, mode: 'lazy', prefetch: true });
registerVueControllerComponents(pages);

installLeaveGuard(() => window.confirm(`${t('ui.discard.title')}\n${t('ui.discard.message')}`));


const report = (error) => {
    console.error(error);
    if (error instanceof ApiError) {
        useToast().error(error.message, error.link);
        return;
    }
    useToast().error(t('common.error'));
};

document.addEventListener('vue:before-mount', (event) => {
    event.detail.app.config.errorHandler = report;
});
window.addEventListener('unhandledrejection', (event) => report(event.reason));
