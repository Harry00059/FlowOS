<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MobNavIcon from './MobNavIcon.vue';

const page = usePage();

defineProps({
    items: { type: Array, default: () => [] },
});

const csrf = computed(() => page.props.csrf_token || '');
const logoutUrl = computed(() => page.props.flowos?.logoutUrl || '/logout');
</script>

<template>
    <nav
        v-if="items.length"
        class="mobile-bottom-nav"
        :class="{ 'mnav-six': items.length >= 6 }"
        aria-label="Primary"
        data-shell-mobile-nav
    >
        <template v-for="(row, idx) in items" :key="idx">
            <form
                v-if="(row.type || 'link') === 'logout'"
                method="post"
                :action="logoutUrl"
                class="logout-form-inline flex flex-1"
            >
                <input type="hidden" name="_token" :value="csrf" />
                <button type="submit" class="mob-nav-item flex w-full flex-col items-center justify-center">
                    <MobNavIcon :name="row.icon || 'logout'" />
                    {{ row.label || 'Out' }}
                </button>
            </form>
            <Link
                v-else-if="row.href"
                :href="row.href"
                class="mob-nav-item"
                :class="{ active: row.active }"
            >
                <MobNavIcon :name="row.icon || 'home'" />
                {{ row.label }}
            </Link>
        </template>
    </nav>
</template>
