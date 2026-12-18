<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AuthLayout from '../layouts/AuthLayout.vue';
import AuthMessage from '../components/auth/AuthMessage.vue';
import BaseButton from '../components/ui/BaseButton.vue';

defineProps<{ error: string }>();

const { t } = useI18n();
</script>

<template>
    <AuthLayout :title="t('auth.login.title')">
        <AuthMessage>{{ error }}</AuthMessage>
        <p class="login__intro">{{ t('auth.login.intro') }}</p>
        <BaseButton href="/login" data-turbo="false">{{ t('auth.login.retry') }}</BaseButton>
    </AuthLayout>
</template>

<style scoped>
.login__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
