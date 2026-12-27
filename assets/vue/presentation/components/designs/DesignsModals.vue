<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import CollectionForm from './CollectionForm.vue';
import DesignForm from './DesignForm.vue';
import ReleaseEditor from '../planning/ReleaseEditor.vue';
import { leaveAfterSave } from '../../../application/useNavigation.ts';
import { useSaved } from '../../../application/useSaved.ts';
import type { DesignCollection } from '../../../domain/design.ts';
import type { Category } from '../../../domain/product.ts';
import type { Release } from '../../../domain/planning.ts';
import type { useDesignBoard } from '../../../application/useDesignBoard.ts';
import type { useReleaseActions } from '../../../application/useReleaseActions.ts';
import { present } from '../../../domain/present.ts';

const props = withDefaults(defineProps<{
    collections: DesignCollection[];
    categories: Category[];
    collection?: DesignCollection | null | undefined;
    release?: Release | null | undefined;
    actions: Pick<ReturnType<typeof useDesignBoard>, 'load' | 'createDesign' | 'startCollection' | 'saveCollection'>;
    releases: Pick<ReturnType<typeof useReleaseActions>, 'saved'>;
}>(), { collection: null, release: null });

const { t } = useI18n();
const done = useSaved({ reload: () => props.actions.load() });
const announced = useSaved();

const designOpen = ref(false);
const designCollectionId = ref('');
const collectionOpen = ref(false);
const editingCollection = ref<DesignCollection | null>(null);
const releaseOpen = ref(false);

function newDesign(collectionId = '') {
    designCollectionId.value = collectionId;
    designOpen.value = true;
}

function openCollection(target: DesignCollection | null = null) {
    editingCollection.value = target;
    collectionOpen.value = true;
}

function onDesignSaved({ name, id }: { name: string; id: string }) {
    designOpen.value = false;
    void announced(t('designs.page.started', { name }));
    leaveAfterSave(`/designs/${id}`);
}

async function onCollectionSaved(name: string) {
    collectionOpen.value = false;
    await done(t(editingCollection.value ? 'designs.page.collectionUpdated' : 'designs.page.collectionCreated', { name }));
}

async function onReleaseSaved() {
    const planned = !props.release;
    releaseOpen.value = false;
    await props.releases.saved(present(props.collection ?? undefined).name, planned);
}

defineExpose({ newDesign, openCollection, openRelease: () => { releaseOpen.value = true; } });
</script>

<template>
    <BaseModal v-model:open="designOpen" :title="t('designs.page.newDesign')">
        <DesignForm :collections="collections" :categories="categories" :collection-id="designCollectionId" :submit="actions.createDesign" :create-collection="actions.startCollection" @saved="onDesignSaved" @cancel="designOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="collectionOpen" size="sm" :context="editingCollection?.name" :title="editingCollection ? t('designs.page.editCollection') : t('designs.page.newCollection')">
        <CollectionForm :collection="editingCollection" :submit="(payload) => actions.saveCollection(editingCollection?.id ?? null, payload)" @saved="onCollectionSaved" @cancel="collectionOpen = false" />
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
