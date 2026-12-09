<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginationLink } from '@/lib/pos';

defineProps<{ links: PaginationLink[]; total?: number; from?: number | null; to?: number | null }>();

const label = (text: string): string =>
    text.replace('&laquo;', '«').replace('&raquo;', '»').replace('Previous', '').replace('Next', '').trim() || text;
</script>

<template>
    <div v-if="links.length > 3" class="pager">
        <span v-if="total !== undefined" style="border: 0; opacity: 1; margin-right: auto">
            {{ from ?? 0 }}–{{ to ?? 0 }} de {{ total }}
        </span>
        <template v-for="(link, i) in links" :key="i">
            <Link v-if="link.url" :href="link.url" :class="{ active: link.active }" preserve-scroll>
                {{ label(link.label) }}
            </Link>
            <span v-else>{{ label(link.label) }}</span>
        </template>
    </div>
</template>
