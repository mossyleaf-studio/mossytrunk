<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BackButton from '../ui/BackButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import ServiceForm from './ServiceForm.vue';
import ServicePicker from './ServicePicker.vue';
import type { Service, ServiceAccess } from '../../../domain/service.ts';
import { present } from '../../../domain/present.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    services: Service[];
    editing?: Service | null | undefined;
    add: (key: string, access: ServiceAccess) => Promise<unknown>;
    update: (key: string, access: ServiceAccess) => Promise<unknown>;
}>(), { editing: null });
const emit = defineEmits<{ saved: [service: Service, added: boolean] }>();
const open = defineModel<boolean>('open', { required: true });

const service = ref<Service | null>(null);

watch(open, (isOpen) => {
    if (isOpen) {
        service.value = props.editing;
    }
});

const title = computed(() => {
    return t(props.editing ? 'settings.modal.edit' : 'settings.modal.addService');
});

function submit(payload: ServiceAccess) {
    const { key } = present(service.value ?? undefined);
    return props.editing ? props.update(key, payload) : props.add(key, payload);
}

function onSaved() {
    emit('saved', present(service.value ?? undefined), !props.editing);
    open.value = false;
}
</script>

<template>
    <BaseModal v-model:open="open" :context="(editing ?? service)?.label" :title="title">
        <Transition name="step" mode="out-in">
            <ServicePicker v-if="!service" key="picker" :services="services" @choose="service = $event" />
            <div v-else :key="service.key" class="service-modal__step">
                <BackButton v-if="!editing" @click="service = null">{{ t('settings.modal.otherService') }}</BackButton>
                <ServiceForm :service="service" :submit="submit" @saved="onSaved" @cancel="open = false" />
            </div>
        </Transition>
    </BaseModal>
</template>

<style scoped>
.service-modal__step { display: flex; flex-direction: column; gap: var(--space-4); }

</style>
