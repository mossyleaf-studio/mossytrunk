<script setup>
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import BatchChannelPrice from '../products/BatchChannelPrice.vue';
import PriceFormatSelect from '../products/PriceFormatSelect.vue';
import { NO_FORMAT, channelPriceChangePayload, concernedBy, emptyChannelPriceChange } from '../../../composables/useChannelPrices.ts';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';

const props = defineProps({
    channel: { type: Object, required: true },
    channels: { type: Array, required: true },
    products: { type: Array, required: true },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const change = reactive({ ...emptyChannelPriceChange(), target: props.channel.id });
const priceFormat = ref(NO_FORMAT);
const concerned = computed(() => concernedBy(props.products, priceFormat.value));
const { saving, errors, run } = useFormSubmit();

async function onSubmit() {
    await run(async () => {
        const result = await props.submit({
            productIds: concerned.value.map((product) => product.id),
            channelPrice: channelPriceChangePayload(change),
            priceFormat: priceFormat.value === NO_FORMAT ? null : priceFormat.value,
        });
        emit('saved', result.updated);
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => [change, priceFormat.value]);
</script>

<template>
    <form class="channel-batch-price-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormError v-if="errors.form">{{ errors.form }}</FormError>
            <p class="channel-batch-price-form__intro">{{ t('channels.prices.batchIntro', concerned.length) }}</p>
            <PriceFormatSelect v-model="priceFormat" :products="products" :error="errors.priceFormat" />
            <BatchChannelPrice :model-value="change" :channels="channels" :products="products" :format="priceFormat" :errors="errors" />
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('channels.prices.apply', concerned.length) }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.channel-batch-price-form { display: flex; flex-direction: column; gap: var(--space-5); }
.channel-batch-price-form__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
