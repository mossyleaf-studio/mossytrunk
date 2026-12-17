<script setup>
import { LogOut } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import LanguageSelect from '../ui/LanguageSelect.vue';
import { useSession } from '../../composables/useSession.js';

const { t } = useI18n();
const session = useSession();
</script>

<template>
    <div v-if="session" class="account-menu">
        <p class="account-menu__workspace" :title="session.workspace">{{ session.workspace }}</p>
        <p class="account-menu__email" :title="session.email">{{ session.email }}</p>
        <form method="post" action="/logout" data-turbo="false">
            <input type="hidden" name="_csrf_token" :value="session.logoutToken">
            <button type="submit" class="account-menu__logout">
                <LogOut size="1rem" :stroke-width="1.75" aria-hidden="true" />
                <span class="account-menu__logout-label">{{ t('layout.signOut') }}</span>
            </button>
        </form>
        <LanguageSelect class="account-menu__language" />
    </div>
</template>

<style scoped>
.account-menu {
    padding: var(--space-4) var(--space-3) 0;
    border-top: 0.0625rem solid var(--color-border);
    font-size: var(--font-size-sm);
}

.account-menu__workspace,
.account-menu__email { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.account-menu__workspace { margin: 0; font-weight: 600; color: var(--color-ink); }
.account-menu__email { margin: 0 0 var(--space-2); color: var(--color-subtle); }

.account-menu__logout {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    padding: 0;
    border: none;
    background: none;
    color: var(--color-muted);
    cursor: pointer;
    transition: color var(--transition);
}

.account-menu__logout:hover { color: var(--color-ink); }
.account-menu__language { margin-top: var(--space-2); }

@media (max-width: 53.75rem) {
    .account-menu { grid-column: 2; grid-row: 1; display: flex; align-items: center; gap: var(--space-3); margin-top: 0; padding: 0; border-top: none; }
    .account-menu__workspace,
    .account-menu__email { display: none; }
}

@media (max-width: 30rem) {
    .account-menu__logout-label {
        position: absolute;
        width: 0.0625rem;
        height: 0.0625rem;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }
}
</style>
