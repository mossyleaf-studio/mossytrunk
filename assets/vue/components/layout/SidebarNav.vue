<script setup>
import { CalendarClock, CalendarDays, ChartNoAxesColumn, Landmark, LayoutDashboard, Palette, Percent, Receipt, Settings, Store, Tag, Truck } from '@lucide/vue';
import { NavigationMenuItem, NavigationMenuLink, NavigationMenuList, NavigationMenuRoot } from 'reka-ui';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const groups = [
    { label: null, links: [{ href: '/dashboard', label: 'layout.nav.dashboard', icon: LayoutDashboard }] },
    {
        label: 'layout.nav.sales',
        links: [
            { href: '/orders', label: 'layout.nav.orders', icon: Receipt },
            { href: '/events', label: 'layout.nav.events', icon: CalendarDays },
            { href: '/discounts', label: 'layout.nav.discounts', icon: Percent },
            { href: '/channels', label: 'layout.nav.channels', icon: Store },
        ],
    },
    {
        label: 'layout.nav.workshop',
        links: [
            { href: '/designs', label: 'layout.nav.designs', icon: Palette },
            { href: '/planning', label: 'layout.nav.planning', icon: CalendarClock },
            { href: '/products', label: 'layout.nav.products', icon: Tag },
            { href: '/supplier-orders', label: 'layout.nav.suppliers', icon: Truck },
        ],
    },
    {
        label: 'layout.nav.office',
        links: [
            { href: '/reports/products', label: 'layout.nav.productReports', icon: ChartNoAxesColumn },
            { href: '/accounting', label: 'layout.nav.accounting', icon: Landmark },
        ],
    },
    { label: null, bottom: true, links: [{ href: '/settings', label: 'layout.nav.settings', icon: Settings }] },
];

const currentPath = window.location.pathname;
const isActive = (href) => currentPath === href || currentPath.startsWith(`${href}/`);

const menu = ref(null);

function revealActiveLink() {
    const element = menu.value?.$el;
    const active = element?.querySelector('.sidebar-nav__link--active');
    if (!active || element.scrollWidth <= element.clientWidth) return;
    const link = active.getBoundingClientRect();
    element.scrollLeft += link.left - element.getBoundingClientRect().left - (element.clientWidth - link.width) / 2;
}

onMounted(revealActiveLink);
</script>

<template>
    <NavigationMenuRoot ref="menu" class="sidebar-nav" orientation="vertical" :aria-label="t('layout.nav.label')">
        <NavigationMenuList class="sidebar-nav__nav">
            <NavigationMenuItem
                v-for="(group, index) in groups"
                :key="group.label ?? index"
                :class="['sidebar-nav__group', { 'sidebar-nav__group--bottom': group.bottom }]"
            >
                <span v-if="group.label" :id="`nav-group-${index}`" class="sidebar-nav__group-label">{{ t(group.label) }}</span>
                <ul class="sidebar-nav__group-links" :aria-labelledby="group.label ? `nav-group-${index}` : undefined">
                    <li v-for="link in group.links" :key="link.href">
                        <NavigationMenuLink
                            :href="link.href"
                            :active="isActive(link.href)"
                            :class="['sidebar-nav__link', { 'sidebar-nav__link--active': isActive(link.href) }]"
                        >
                            <component :is="link.icon" class="sidebar-nav__icon" size="1.125rem" :stroke-width="1.75" aria-hidden="true" />
                            {{ t(link.label) }}
                        </NavigationMenuLink>
                    </li>
                </ul>
            </NavigationMenuItem>
        </NavigationMenuList>
    </NavigationMenuRoot>
</template>

<style scoped>
.sidebar-nav { display: flex; flex: 1; flex-direction: column; min-height: 0; overflow-y: auto; }
.sidebar-nav :deep(> div) { display: flex; flex: 1; flex-direction: column; }
.sidebar-nav :deep(.sidebar-nav__nav) { display: flex; flex: 1; flex-direction: column; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.sidebar-nav__group { display: flex; flex-direction: column; gap: var(--space-1); }
.sidebar-nav__group--bottom { margin-top: auto; }
.sidebar-nav__group-label { padding: 0 var(--space-3); color: var(--color-subtle); font-size: var(--font-size-xs); font-weight: 600; }
.sidebar-nav__group-links { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }

.sidebar-nav__link {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-2) var(--space-3);
    border-left: 0.125rem solid transparent;
    font-weight: 500;
    color: var(--color-muted);
    text-decoration: none;
    white-space: nowrap;
    transition: color var(--transition), background var(--transition), border-color var(--transition);
}

.sidebar-nav__link:hover { color: var(--color-ink); background: var(--color-bg); }

.sidebar-nav__link--active {
    color: var(--color-ink);
    background: var(--color-accent-soft);
    border-left-color: var(--color-accent);
}

.sidebar-nav__icon { flex-shrink: 0; color: var(--color-subtle); transition: color var(--transition); }
.sidebar-nav__link:hover .sidebar-nav__icon { color: var(--color-ink); }
.sidebar-nav__link--active .sidebar-nav__icon { color: var(--color-accent); }

@media (max-width: 53.75rem) {
    .sidebar-nav { grid-column: 1 / -1; grid-row: 2; min-width: 0; overflow-x: auto; scrollbar-width: none; }
    .sidebar-nav :deep(.sidebar-nav__nav) { flex-direction: row; flex-wrap: nowrap; gap: var(--space-1); }
    .sidebar-nav__group,
    .sidebar-nav__group-links { flex-direction: row; }
    .sidebar-nav__group--bottom { margin-top: 0; }
    .sidebar-nav__group-label { display: none; }
    .sidebar-nav__link { border-left: none; border-bottom: 0.125rem solid transparent; padding: var(--space-2); white-space: nowrap; }
    .sidebar-nav__link--active { border-bottom-color: var(--color-accent); }
}
</style>
