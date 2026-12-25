<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import CollectionForm from './CollectionForm.vue';
import DesignForm from './DesignForm.vue';
import ReleaseEditor from '../planning/ReleaseEditor.vue';
import { leaveAfterSave } from '../../../application/useNavigation.ts';
import { useSaved } from '../../../application/useSaved.ts';

const props = defineProps({
    collections: { type: Array, required: true },
    categories: { type: Array, required: true },
    collection: { type: Object, default: null },
    release: { type: Object, default: null },
    actions: { type: Object, required: true },
    releases: { type: Object, required: true },
});

const { t } = useI18n();
const done = useSaved({ reload: () => props.actions.load() });
const announced = useSaved();

const designOpen = ref(false);
const designCollectionId = ref('');
const collectionOpen = ref(false);
const editingCollection = ref(null);
const releaseOpen = ref(false);

function newDesign(collectionId = '') {
    designCollectionId.value = collectionId;
    designOpen.value = true;
}

function openCollection(target) {
    editingCollection.value = target;
    collectionOpen.value = true;
}

function onDesignSaved({ name, id }) {
    designOpen.value = false;
    announced(t('designs.page.started', { name }));
    leaveAfterSave(`/designs/${id}`);
}

async function createCollection(name) {
    const created = await props.actions.saveCollection(null, { name });
    await props.actions.load();
    return created;
}

async function onCollectionSaved(name) {
    collectionOpen.value = false;
    await done(t(editingCollection.value ? 'designs.page.collectionUpdated' : 'designs.page.collectionCreated', { name }));
}

async function onReleaseSaved() {
    const planned = !props.release;
    releaseOpen.value = false;
    await props.releases.saved(props.collection.name, planned);
}

defineExpose({ newDesign, openCollection, openRelease: () => { releaseOpen.value = true; } });
</script>

<template>
    <BaseModal v-model:open="designOpen" :title="t('designs.page.newDesign')">
        <DesignForm :collections="collections" :categories="categories" :collection-id="designCollectionId" :submit="actions.createDesign" :create-collection="createCollection" @saved="onDesignSaved" @cancel="designOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="collectionOpen" size="sm" :context="editingCollection?.name" :title="editingCollection ? t('designs.page.editCollection') : t('designs.page.newCollection')">
        <CollectionForm :collection="editingCollection" :submit="(payload) => actions.saveCollection(editingCollection?.id, payload)" @saved="onCollectionSaved" @cancel="collectionOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="releaseOpen" :context="collection?.name" :title="release ? t('planning.form.editTitle') : t('planning.form.planTitle')">
        <ReleaseEditor
            v-if="collection"
            :owner="{ kind: 'collection', id: collection.id }"
            :release="release"
            @saved="onReleaseSaved"
            @cancel="releaseOpen = false"
        />
    </BaseModal>
</template>
