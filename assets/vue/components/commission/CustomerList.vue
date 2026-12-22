<script setup lang="ts">
import { Pencil, Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import IconButton from '../ui/IconButton.vue';
import type { Customer } from '../../types/customer.ts';

const { t } = useI18n();

defineProps<{ customers: Customer[]; error?: Error }>();
const emit = defineEmits<{ edit: [customer: Customer]; remove: [customer: Customer]; retry: [] }>();

const rowsOf = (slot: object) => (slot as { rows: Customer[] }).rows;
</script>

<template>
    <DataTable :items="customers" :error="error" @retry="emit('retry')">
        <template #head>
            <tr>
                <th>{{ t('commissions.name') }}</th>
                <th>{{ t('commissions.kind') }}</th>
                <th>{{ t('commissions.email') }}</th>
                <th>{{ t('commissions.phone') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('commissions.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="slot">
            <tr v-for="customer in rowsOf(slot)" :key="customer.id">
                <td class="data-table__cell--truncate customer-list__name" :title="customer.name">
                    <span class="data-table__name">{{ customer.name }}</span>
                    <span v-if="customer.business.contactName" class="data-table__code">{{ customer.business.contactName }}</span>
                </td>
                <td>{{ t(`commissions.kinds.${customer.kind}`) }}</td>
                <td class="data-table__cell--truncate customer-list__email" :title="customer.contact.email ?? undefined">{{ customer.contact.email }}</td>
                <td class="data-table__cell--truncate" :title="customer.contact.phone ?? undefined">{{ customer.contact.phone }}</td>
                <td class="data-table__cell--actions">
                    <IconButton :icon="Pencil" :label="t('commissions.edit', { name: customer.name })" @click="emit('edit', customer)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('commissions.remove', { name: customer.name })"
                        :confirm-label="t('commissions.removeConfirm')"
                        :message="t('commissions.removeMessage')"
                        @confirm="emit('remove', customer)"
                    />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.customer-list__name { --column-max: clamp(10rem, 12vw, 16rem); }
.customer-list__email { --column-max: clamp(14rem, 14vw, 18rem); }
</style>
