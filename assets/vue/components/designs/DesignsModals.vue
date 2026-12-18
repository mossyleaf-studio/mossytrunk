<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import FormModal from '../ui/FormModal.vue';
import CollectionForm from './CollectionForm.vue';
import DesignForm from './DesignForm.vue';
import GabaritManager from './GabaritManager.vue';
import ReleaseForm from '../planning/ReleaseForm.vue';
import { leaveAfterSave } from '../../composables/useNavigation.ts';
import { useSaved } from '../../composables/useSaved.ts';

const props = defineProps({
    collections: { type: Array, required: true },
    gabarits: { type: Array, required: true },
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
const gabaritsOpen = ref(false);
const releaseOpen = ref(false);

function newDesign(collectionId = '') {
    designCollectionId.value = collectionId;
    designOpen.value = true;
}

function openCollection(target = null) {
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

async function onGabaritRemoved(name) {
    await done(t('designs.page.gabaritRemoved', { name }), props.actions.loadGabarits);
}

async function onGabaritSaved(name) {
    await done(t('designs.page.gabaritSaved', { name }), () => Promise.all([props.actions.loadGabarits(), props.actions.loadTypes()]));
}

async function onReleaseSaved() {
    const planned = !props.release;
    releaseOpen.value = false;
    await props.releases.saved(props.collection.name, planned);
}

defineExpose({ newDesign, openCollection, openGabarits: () => { gabaritsOpen.value = true; }, openRelease: () => { releaseOpen.value = true; } });
</script>

<template>
    <FormModal v-model:open="designOpen" :title="t('designs.page.newDesign')">
        <DesignForm :collections="collections" :gabarits="gabarits" :collection-id="designCollectionId" :submit="actions.createDesign" :create-collection="createCollection" @saved="onDesignSaved" @cancel="designOpen = false" />
    </FormModal>
    <FormModal v-model:open="collectionOpen" size="sm" :context="editingCollection?.name" :title="editingCollection ? t('designs.page.editCollection') : t('designs.page.newCollection')">
        <CollectionForm :collection="editingCollection" :submit="(payload) => actions.saveCollection(editingCollection?.id, payload)" @saved="onCollectionSaved" @cancel="collectionOpen = false" />
    </FormModal>
    <FormModal v-model:open="releaseOpen" :context="collection?.name" :title="release ? t('planning.form.editTitle') : t('planning.form.planTitle')">
        <ReleaseForm
            v-if="collection"
            :owner="{ kind: 'collection', id: collection.id }"
            :release="release"
            @saved="onReleaseSaved"
            @cancel="releaseOpen = false"
        />
    </FormModal>
    <FormModal v-model:open="gabaritsOpen" size="lg" :title="t('designs.page.gabarits')">
        <GabaritManager :gabarits="gabarits" :save="actions.saveGabarit" :remove="actions.removeGabarit" @saved="onGabaritSaved" @removed="onGabaritRemoved" />
    </FormModal>
</template>
