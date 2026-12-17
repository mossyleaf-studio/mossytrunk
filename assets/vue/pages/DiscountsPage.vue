<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import DiscountRuleForm from '../components/discounts/DiscountRuleForm.vue';
import DiscountRuleList from '../components/discounts/DiscountRuleList.vue';
import { useDiscountRules } from '../composables/useDiscountRules.js';
import { useProducts } from '../composables/useProducts.js';
import { useProductTypes } from '../composables/useProductTypes.js';
import { takeQuery } from '../composables/useQueryState.js';
import { useMutation } from '../composables/useMutation.js';
import { useToast } from '../composables/useToast.js';
import { useSaved } from '../composables/useSaved.js';

const dirty = reactive({});

const { rules, loadError, currentRules, pastRules, load, create, update, setActive, remove } = useDiscountRules();
const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
const { types, load: loadTypes } = useProductTypes();
const toast = useToast();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const modalOpen = ref(false);
const editing = ref(null);

const modalTitle = computed(() => (editing.value ? t('discounts.page.edit') : t('discounts.page.new')));
const submit = (payload) => (editing.value ? update(editing.value.id, payload) : create(payload));

function openCreate() {
    editing.value = null;
    modalOpen.value = true;
}

function openEdit(rule) {
    editing.value = rule;
    modalOpen.value = true;
}

async function onSaved(name) {
    modalOpen.value = false;
    await done(t(editing.value ? 'discounts.page.updated' : 'discounts.page.created', { name }));
}

async function onToggle(rule, running) {
    await run(() => setActive(rule.id, running), t(running ? 'discounts.page.started' : 'discounts.page.stopped', { name: rule.name }));
}

async function onRemove(rule) {
    await run(() => remove(rule.id), t('discounts.page.removed', { name: rule.name }));
}

const requestedRuleId = takeQuery('rule');

function openRequestedRule() {
    if (!requestedRuleId) {
        return;
    }
    const rule = rules.value.find((candidate) => candidate.id === requestedRuleId);
    if (rule) {
        openEdit(rule);
    } else {
        toast.error(t('discounts.page.notFound'));
    }
}

onMounted(async () => {
    await Promise.all([load(), loadProducts(), loadTypes()]);
    openRequestedRule();
});
</script>

<template>
    <AppLayout :title="t('discounts.page.title')">
        <template #actions>
            <BaseButton @click="openCreate">{{ t('discounts.page.new') }}</BaseButton>
        </template>

        <p class="discounts-page__intro">
            {{ t('discounts.page.intro') }}
        </p>
        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <div v-else class="discounts-page__sections">
            <BaseCard :title="t('discounts.page.current')">
                <DiscountRuleList
                    :rules="currentRules"
                    :products="products"
                    :types="types"
                    :selected-id="modalOpen ? editing?.id ?? null : null"
                    @edit="openEdit"
                    @toggle="onToggle"
                    @remove="onRemove"
                />
            </BaseCard>
            <BaseCard v-if="pastRules.length" :title="t('discounts.page.past')">
                <DiscountRuleList
                    :rules="pastRules"
                    :products="products"
                    :types="types"
                    :selected-id="modalOpen ? editing?.id ?? null : null"
                    @edit="openEdit"
                    @remove="onRemove"
                />
            </BaseCard>
        </div>

        <BaseModal v-model:open="modalOpen" :dirty="dirty.modalOpen" :title="modalTitle">
            <LoadFailure v-if="productsError" class="discounts-page__form-error" :error="productsError" @retry="loadProducts" />
            <DiscountRuleForm v-model:dirty="dirty.modalOpen" :rule="editing" :products="products" :types="types" :submit="submit" @saved="onSaved" @cancel="modalOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.discounts-page__form-error { margin-bottom: var(--space-4); }
.discounts-page__sections { display: flex; flex-direction: column; gap: var(--space-5); }
.discounts-page__intro { margin: 0 0 var(--space-4); color: var(--color-muted); max-width: 70ch; }
</style>
