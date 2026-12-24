<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CreatableSelect from '../ui/CreatableSelect.vue';
import CategoryColorPicker from './CategoryColorPicker.vue';
import { useCategories } from '../../../composables/useCategories.ts';
import { nextCategoryColor } from '../../../composables/useCategoryColor.ts';

const categoryId = defineModel({ type: String, default: '' });
const { categories, create } = useCategories();
const { t } = useI18n();

const newColor = ref('');

const options = computed(() => categories.value
    .filter((category) => !category.archived || category.id === categoryId.value)
    .map((category) => ({ value: category.id, label: category.archived ? t('products.categories.archivedOption', { name: category.name }) : category.name })));
</script>

<template>
    <CreatableSelect
        v-model="categoryId"
        :options="options"
        :create="(name) => create(name, newColor)"
        :label="t('products.categories.select')"
        :placeholder="t('products.categories.choose')"
        :create-label="t('products.categories.new')"
        :name-label="t('products.categories.newName')"
        :name-placeholder="t('products.categories.nameExample')"
        :name-required="t('products.categories.nameRequired')"
        @creating="newColor = nextCategoryColor(categories)"
    >
        <template #extra><CategoryColorPicker v-model="newColor" /></template>
    </CreatableSelect>
</template>
