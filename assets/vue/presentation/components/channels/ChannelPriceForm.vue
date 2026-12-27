<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Cents } from '../../../domain/cents.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { ProductChoice } from '../../../domain/product.ts';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseSwitch from '../ui/BaseSwitch.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import { ownPriceOn, priceOn } from '../../../domain/useChannelPrices.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';

const props = defineProps<{
    product: ProductChoice;
    channel: SalesChannel;
    main: SalesChannel;
    format?: string | null;
    submit: (price: Cents | null, custom: boolean) => Promise<unknown>;
}>();
const emit = defineEmits<{ saved: [name: string]; cancel: [] }>();
const { t } = useI18n();

const follow = ref(!props.channel.main && ownPriceOn(props.product, props.channel, props.format) === null);
const price = ref<Cents | null>(priceOn(props.product, props.channel, props.format));
const { saving, errors, run } = useFormSubmit();
const shownPrice = computed(() => (follow.value ? priceOn(props.product, null, props.format) : price.value));

async function onSubmit() {
    await run(async () => {
        await props.submit(follow.value ? null : price.value, !follow.value);
        emit('saved', props.product.displayName);
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => [follow.value, price.value]);
</script>

<template>
    <form class="channel-price-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <label v-if="!channel.main" class="channel-price-form__follow">
                    <BaseSwitch v-model="follow" />
                    {{ t('channels.prices.follow', { main: main.name }) }}
                </label>
                <FormField :label="t('channels.prices.amount')" :error="errors['price']">
                    <BaseMoneyField
                        :model-value="shownPrice"
                        :disabled="follow"
                        class="control--short"
                        @update:model-value="(value) => (price = value)"
                    />
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('channels.prices.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.channel-price-form { display: flex; flex-direction: column; gap: var(--space-5); }
.channel-price-form__follow { display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); cursor: pointer; }
</style>
