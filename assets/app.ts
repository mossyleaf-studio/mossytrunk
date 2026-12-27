import './leave-guard.ts';
import { installCommitBeforeClick } from './vue/presentation/composables/commitBeforeClick.ts';
import { watchMotion } from './vue/presentation/composables/sharedMotion.ts';
import { registerVueControllerComponents } from '@symfony/ux-vue';
import '@hotwired/turbo';
import './stimulus_bootstrap.ts';
import './progress-bar.ts';
import { t } from './vue/i18n/index.ts';
import { ApiError } from './vue/infrastructure/http.ts';
import { useToast } from './vue/application/useToast.ts';
import { describeError } from './vue/application/describeError.ts';
import { installSignInRedirect } from './vue/application/signInRedirect.ts';
import { capture, startMonitoring } from './vue/monitoring/index.ts';
import '@fontsource/patua-one/400.css';
import '@fontsource-variable/inter/wght.css';
import './styles/tokens.css';
import './styles/base.css';
import './styles/modal.css';

installCommitBeforeClick();
watchMotion();
installSignInRedirect();

const pages = import.meta.webpackContext('./vue/presentation/pages', { recursive: true, regExp: /\.vue$/, mode: 'lazy', prefetch: true });
registerVueControllerComponents(pages);

async function loadPageBeforeRender(event: DocumentEventMap['turbo:before-render']) {
    const page = event.detail.newBody.querySelector('[data-symfony--ux-vue--vue-component-value]');
    if (!page) return;
    event.preventDefault();
    await Promise.allSettled([pages(`./${page.getAttribute('data-symfony--ux-vue--vue-component-value')}.vue`)]);
    event.detail.resume();
}

document.addEventListener('turbo:before-render', (event) => void loadPageBeforeRender(event));

const report = (error: unknown) => {
    console.error(error);
    if (error instanceof ApiError) {
        const { message, link } = describeError(error);
        useToast().error(message, link);
        return;
    }
    useToast().error(t('common.error'));
};

void startMonitoring(document.documentElement.dataset);

document.addEventListener('vue:before-mount', (event) => {
    event.detail.app.config.errorHandler = (error) => {
        capture(error);
        report(error);
    };
});
window.addEventListener('unhandledrejection', (event) => report(event.reason));
