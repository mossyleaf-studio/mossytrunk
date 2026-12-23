<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ChevronRight } from '@lucide/vue';
import { CollapsibleContent, CollapsibleRoot, CollapsibleTrigger } from 'reka-ui';
import AppLayout from '../layouts/AppLayout.vue';
import PageHelp from '../components/layout/PageHelp.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import FormModal from '../components/ui/FormModal.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import DiscountRuleForm from '../components/discounts/DiscountRuleForm.vue';
import DiscountRuleList from '../components/discounts/DiscountRuleList.vue';
import type { DiscountRule } from '../types/discountRule.ts';
import { useDiscountRules } from '../composables/useDiscountRules.ts';
import { useProducts } from '../composables/useProducts.ts';
import { useCategories } from '../composables/useCategories.ts';
import { useFormats } from '../composables/useDesigns.ts';
import { takeQuery } from '../composables/useQueryState.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useToast } from '../composables/useToast.ts';
import { useSaved } from '../composables/useSaved.ts';

const { rules, loadError, currentRules, pastRules, load, create, update, setActive, remove } = useDiscountRules();
const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
const { categories: catalogueCategories, load: loadCategories } = useCategories();
const { formats, load: loadFormats } = useFormats();
const categories = computed(() => catalogueCategories.value.map((category) => ({ ...category, formats: formats.value.filter((format) => format.categoryId === category.id) })));
const toast = useToast();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const modalOpen = ref(false);
const editing = ref<DiscountRule>();

const selectedId = computed(() => (modalOpen.value ? editing.value?.id : undefined));
const modalTitle = computed(() => (editing.value ? t('discounts.page.edit') : t('discounts.page.new')));
const submit = (payload: Record<string, unknown>) => (editing.value ? update(editing.value.id, payload) : create(payload));

function openCreate() {
    editing.value = undefined;
    modalOpen.value = true;
}

function openEdit(rule: DiscountRule) {
    editing.value = rule;
    modalOpen.value = true;
}

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t(editing.value ? 'discounts.page.updated' : 'discounts.page.created', { name }));
}

async function onToggle(rule: DiscountRule, running: boolean) {
    await run(() => setActive(rule.id, running), t(running ? 'discounts.page.started' : 'discounts.page.stopped', { name: rule.name }));
}

async function onRemove(rule: DiscountRule) {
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
    await Promise.all([load(), loadProducts(), loadCategories(), loadFormats()]);
    openRequestedRule();
});
</script>

<template>
    <AppLayout :title="t('discounts.page.title')">
        <template #actions>
            <BaseButton @click="openCreate">{{ t('discounts.page.new') }}</BaseButton>
        </template>
        <template #meta><PageHelp :summary="t('discounts.page.subtitle')">{{ t('discounts.page.intro') }}</PageHelp></template>

        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <div v-else class="discounts-page__sections">
            <BaseCard>
                <DiscountRuleList
                    :rules="currentRules"
                    :products="products"
                    :categories="categories"
                    :title="t('discounts.page.counted', { title: t('discounts.page.current'), count: currentRules.length })"
                    :selected-id="selectedId"
                    @edit="openEdit"
                    @toggle="onToggle"
                    @remove="onRemove"
                />
            </BaseCard>
            <CollapsibleRoot v-if="pastRules.length" class="discounts-page__past">
                <CollapsibleTrigger class="discounts-page__past-trigger">
                    <ChevronRight class="discounts-page__chevron" size="1rem" aria-hidden="true" />
                    {{ t('discounts.page.past') }}
                    <span class="discounts-page__count">{{ pastRules.length }}</span>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <DiscountRuleList
                        :rules="pastRules"
                        :products="products"
                        :categories="categories"
                        :title="t('discounts.page.counted', { title: t('discounts.page.past'), count: pastRules.length })"
                        :selected-id="selectedId"
                        @edit="openEdit"
                        @remove="onRemove"
                    />
                </CollapsibleContent>
            </CollapsibleRoot>
        </div>

        <FormModal v-model:open="modalOpen" size="lg" :context="editing?.name" :title="modalTitle">
            <LoadFailure v-if="productsError" class="discounts-page__form-error" :error="productsError" @retry="loadProducts" />
            <DiscountRuleForm :rule="editing" :products="products" :categories="categories" :submit="submit" @saved="onSaved" @cancel="modalOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.discounts-page__form-error { margin-bottom: var(--space-4); }
.discounts-page__sections { display: flex; flex-direction: column; gap: var(--space-5); }
.discounts-page__past { border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.discounts-page__past-trigger {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-3) var(--space-5);
    border: none;
    background: none;
    color: var(--color-ink);
    font-weight: 600;
    text-align: left;
    cursor: pointer;
}
.discounts-page__chevron { color: var(--color-muted); transition: transform var(--transition); }
.discounts-page__past-trigger[data-state="open"] .discounts-page__chevron { transform: rotate(90deg); }
.discounts-page__count { color: var(--color-muted); font-weight: 400; }
</style>
