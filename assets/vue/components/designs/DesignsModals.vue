<script setup>
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import CollectionForm from './CollectionForm.vue';
import DesignForm from './DesignForm.vue';
import GabaritManager from './GabaritManager.vue';
import ReleaseForm from '../planning/ReleaseForm.vue';
import { visit } from '../../composables/useNavigation.js';
import { useSaved } from '../../composables/useSaved.js';

const dirty = reactive({});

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
    visit(`/designs/${id}`);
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
    <BaseModal v-model:open="designOpen" :dirty="dirty.designOpen" :title="t('designs.page.newDesign')">
        <DesignForm v-model:dirty="dirty.designOpen" :collections="collections" :gabarits="gabarits" :collection-id="designCollectionId" :submit="actions.createDesign" @saved="onDesignSaved" @cancel="designOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="collectionOpen" :dirty="dirty.collectionOpen" :title="editingCollection ? t('designs.page.editCollection') : t('designs.page.newCollection')">
        <CollectionForm v-model:dirty="dirty.collectionOpen" :collection="editingCollection" :submit="(payload) => actions.saveCollection(editingCollection?.id, payload)" @saved="onCollectionSaved" @cancel="collectionOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="releaseOpen" :dirty="dirty.releaseOpen" :title="release ? t('planning.form.editTitle') : t('planning.form.planTitle')">
        <ReleaseForm
            v-model:dirty="dirty.releaseOpen"
            v-if="collection"
            :owner="{ kind: 'collection', id: collection.id }"
            :release="release"
            @saved="onReleaseSaved"
            @cancel="releaseOpen = false"
        />
    </BaseModal>
    <BaseModal v-model:open="gabaritsOpen" :dirty="dirty.gabaritsOpen" :title="t('designs.page.gabarits')">
        <GabaritManager v-model:dirty="dirty.gabaritsOpen" :gabarits="gabarits" :save="actions.saveGabarit" :remove="actions.removeGabarit" @saved="onGabaritSaved" @removed="onGabaritRemoved" />
    </BaseModal>
</template>
