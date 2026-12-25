<script setup lang="ts">
import { SwitchRoot, SwitchThumb } from 'reka-ui';
</script>

<template>
    <SwitchRoot class="switch">
        <SwitchThumb class="switch__thumb" />
    </SwitchRoot>
</template>

<style scoped>
.switch {
    position: relative;
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    width: 2.25rem;
    height: 1.25rem;
    padding: 0.125rem;
    border: none;
    border-radius: var(--radius-pill);
    background: var(--color-border-strong);
    cursor: pointer;
    transition: background var(--transition);
}

.switch[data-state="checked"] { background: var(--color-accent); }

.switch__thumb {
    display: block;
    width: 1rem;
    height: 1rem;
    border-radius: 50%;
    background: var(--color-surface);
    box-shadow: var(--shadow-knob);
    transition: transform var(--transition);
}

.switch__thumb[data-state="checked"] { transform: translateX(1rem); }
</style>
