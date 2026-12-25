<script setup lang="ts">
import { onMounted, ref } from 'vue';
import LoadFailure from '../ui/LoadFailure.vue';
import CommissionWorkForm from './CommissionWorkForm.vue';
import { useCommissionWork } from '../../../application/useCommissionWork.ts';
import type { CommissionWork } from '../../../domain/commissionWork.ts';

const props = defineProps<{ commissionId: string }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();

const { load: loadWork } = useCommissionWork();
const work = ref<CommissionWork | null>(null);
const loadError = ref<Error | null>(null);
const load = () => loadWork(props.commissionId, work, loadError);

onMounted(load);
</script>

<template>
    <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
    <CommissionWorkForm v-else-if="work" :commission-id="commissionId" :work="work" @saved="emit('saved')" @cancel="emit('cancel')" />
</template>
